<?php
/**
 * Mechavision Commerce — business logic.
 *
 * Two layers:
 *  1. Pure functions (shop_cart_*, shop_order_totals, validation, …) — no DB,
 *     no globals; unit-tested by tests.php via `php tests.php`.
 *  2. DB functions (prepared statements only) — used by index.php / admin.php
 *     after includes/functions.php has been loaded (db(), table_exists()).
 * Money is Iraqi dinar (IQD), rounded to whole dinars at total level.
 */
declare(strict_types=1);

if (!function_exists('e')) {
    function e($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

const SHOP_ORDER_STATUSES = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'refunded'];
const SHOP_PAYMENT_METHODS = ['cod', 'bank', 'card'];
const SHOP_PAYMENT_STATUSES = ['unpaid', 'paid', 'refunded'];
const SHOP_RETURN_STATUSES = ['requested', 'approved', 'rejected', 'received', 'refunded'];
const SHOP_MAX_QTY_PER_LINE = 99;

/* ------------------------------------------------------------------ i18n */

function shop_lang_strings(string $lang): array
{
    static $all = null;
    if ($all === null) {
        $all = require __DIR__ . '/lang.php';
    }
    return $all[$lang] ?? $all['en'];
}

function shop_t(array $t, string $key): string
{
    return $t[$key] ?? $key;
}

/** Pick name_ku/name_ar/name_en (etc.) with English then Kurdish fallback. */
function shop_local(array $row, string $base, string $lang): string
{
    foreach ([$lang, 'en', 'ku', 'ar'] as $l) {
        $v = trim((string)($row[$base . '_' . $l] ?? ''));
        if ($v !== '') {
            return $v;
        }
    }
    return '';
}

/* ----------------------------------------------------------------- money */

function shop_round_money(float $amount): float
{
    return round(max(0.0, $amount), 2);
}

/** "185,000 IQD" / with a language currency label when supplied. */
function shop_money(float $amount, string $currency = 'IQD'): string
{
    $n = number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    return $currency === '' ? $n : $n . ' ' . $currency;
}

function shop_discount_percent(float $price, float $compare): int
{
    if ($compare <= 0 || $price >= $compare) {
        return 0;
    }
    return (int)round((1 - $price / $compare) * 100);
}

function shop_margin_percent(float $price, float $cost): float
{
    if ($price <= 0) {
        return 0.0;
    }
    return round(($price - $cost) / $price * 100, 1);
}

/* ------------------------------------------------------------------ cart */
/* Session cart shape: [product_id => qty]. Pure helpers return a new cart. */

function shop_clamp_qty(int $qty, int $stock): int
{
    if ($qty < 1) {
        return 0;
    }
    return min($qty, SHOP_MAX_QTY_PER_LINE, max(0, $stock));
}

function shop_cart_add(array $cart, int $productId, int $qty, int $stock): array
{
    $current = (int)($cart[$productId] ?? 0);
    $next = shop_clamp_qty($current + max(1, $qty), $stock);
    if ($next < 1) {
        unset($cart[$productId]);
    } else {
        $cart[$productId] = $next;
    }
    return $cart;
}

function shop_cart_set(array $cart, int $productId, int $qty, int $stock): array
{
    $next = shop_clamp_qty($qty, $stock);
    if ($next < 1) {
        unset($cart[$productId]);
    } else {
        $cart[$productId] = $next;
    }
    return $cart;
}

function shop_cart_remove(array $cart, int $productId): array
{
    unset($cart[$productId]);
    return $cart;
}

function shop_cart_count(array $cart): int
{
    $n = 0;
    foreach ($cart as $qty) {
        $n += max(0, (int)$qty);
    }
    return $n;
}

/** Items: list of ['price'=>float,'qty'=>int, ...]. */
function shop_cart_subtotal(array $items): float
{
    $sum = 0.0;
    foreach ($items as $it) {
        $sum += max(0.0, (float)($it['price'] ?? 0)) * max(0, (int)($it['qty'] ?? 0));
    }
    return shop_round_money($sum);
}

/** Subtotal of lines a category-scoped coupon may discount. */
function shop_eligible_subtotal(array $items, ?int $categoryId): float
{
    if ($categoryId === null || $categoryId < 1) {
        return shop_cart_subtotal($items);
    }
    $sum = 0.0;
    foreach ($items as $it) {
        if ((int)($it['category_id'] ?? 0) === $categoryId) {
            $sum += max(0.0, (float)$it['price']) * max(0, (int)$it['qty']);
        }
    }
    return shop_round_money($sum);
}

function shop_wishlist_toggle(array $ids, int $productId): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (in_array($productId, $ids, true)) {
        return [array_values(array_diff($ids, [$productId])), false];
    }
    $ids[] = $productId;
    return [$ids, true];
}

/* ---------------------------------------------------------------- coupon */

/**
 * Validate a coupon row against a subtotal at a moment in time.
 * Returns [bool $ok, string $errorCode] — errorCode '' when ok.
 */
function shop_coupon_check(?array $coupon, float $subtotal, ?string $now = null): array
{
    if ($coupon === null) {
        return [false, 'not_found'];
    }
    if (empty($coupon['is_active'])) {
        return [false, 'inactive'];
    }
    $now = $now ?? date('Y-m-d H:i:s');
    if (!empty($coupon['starts_at']) && $now < (string)$coupon['starts_at']) {
        return [false, 'not_started'];
    }
    if (!empty($coupon['expires_at']) && $now > (string)$coupon['expires_at']) {
        return [false, 'expired'];
    }
    $limit = (int)($coupon['usage_limit'] ?? 0);
    if ($limit > 0 && (int)($coupon['used_count'] ?? 0) >= $limit) {
        return [false, 'used_up'];
    }
    if ($subtotal < (float)($coupon['min_subtotal'] ?? 0)) {
        return [false, 'min_subtotal'];
    }
    return [true, ''];
}

/** Discount amount for a (already validated) coupon over its eligible base. */
function shop_coupon_discount(array $coupon, float $eligibleSubtotal): float
{
    if ($eligibleSubtotal <= 0) {
        return 0.0;
    }
    $value = max(0.0, (float)($coupon['value'] ?? 0));
    if (($coupon['type'] ?? 'percent') === 'percent') {
        $discount = $eligibleSubtotal * min(100.0, $value) / 100;
    } else {
        $discount = $value;
    }
    $cap = (float)($coupon['max_discount'] ?? 0);
    if ($cap > 0) {
        $discount = min($discount, $cap);
    }
    return shop_round_money(min($discount, $eligibleSubtotal));
}

/* -------------------------------------------------------- shipping & tax */

function shop_shipping_fee(?array $zone, float $subtotalAfterDiscount, bool $freeShippingCoupon = false): float
{
    if ($zone === null || $freeShippingCoupon) {
        return 0.0;
    }
    $freeOver = (float)($zone['free_over'] ?? 0);
    if ($freeOver > 0 && $subtotalAfterDiscount >= $freeOver) {
        return 0.0;
    }
    return shop_round_money((float)($zone['flat_fee'] ?? 0));
}

function shop_tax_amount(float $taxable, float $ratePercent): float
{
    if ($taxable <= 0 || $ratePercent <= 0) {
        return 0.0;
    }
    return shop_round_money($taxable * min(100.0, $ratePercent) / 100);
}

/**
 * Full order totals. $coupon/$zone are DB rows or null; $taxRatePercent is
 * the applicable rate. Tax applies to (subtotal - discount), not shipping.
 */
function shop_order_totals(array $items, ?array $coupon, ?array $zone, float $taxRatePercent, ?string $now = null): array
{
    $subtotal = shop_cart_subtotal($items);
    $discount = 0.0;
    $couponError = '';
    $freeShipping = false;
    if ($coupon !== null) {
        [$ok, $couponError] = shop_coupon_check($coupon, $subtotal, $now);
        if ($ok) {
            $eligible = shop_eligible_subtotal($items, isset($coupon['category_id']) && $coupon['category_id'] !== null ? (int)$coupon['category_id'] : null);
            $discount = shop_coupon_discount($coupon, $eligible);
            $freeShipping = !empty($coupon['free_shipping']);
        }
    }
    $afterDiscount = shop_round_money($subtotal - $discount);
    $shipping = $subtotal > 0 ? shop_shipping_fee($zone, $afterDiscount, $freeShipping) : 0.0;
    $tax = shop_tax_amount($afterDiscount, $taxRatePercent);
    return [
        'subtotal' => $subtotal,
        'discount' => $discount,
        'shipping' => $shipping,
        'tax' => $tax,
        'total' => shop_round_money($afterDiscount + $shipping + $tax),
        'coupon_error' => $couponError,
        'free_shipping' => $freeShipping,
        'item_count' => shop_cart_count(array_column($items, 'qty', 'product_id') ?: []),
    ];
}

/* ------------------------------------------------------------- catalogue */

function shop_stock_status(int $stock, int $lowAt): string
{
    if ($stock <= 0) {
        return 'out';
    }
    return $stock <= max(0, $lowAt) ? 'low' : 'in';
}

function shop_is_new(?string $createdAt, ?string $now = null, int $days = 30): bool
{
    if (!$createdAt) {
        return false;
    }
    $created = strtotime($createdAt);
    $nowTs = $now ? strtotime($now) : time();
    return $created !== false && $nowTs - $created <= $days * 86400 && $created <= $nowTs;
}

function shop_rating_stars(float $avg): string
{
    $full = (int)round(max(0.0, min(5.0, $avg)));
    return str_repeat('★', $full) . str_repeat('☆', 5 - $full);
}

function shop_slug(string $text, string $fallbackPrefix = 'item'): string
{
    $s = strtolower(trim($text));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    return $s !== '' ? substr($s, 0, 150) : $fallbackPrefix . '-' . date('YmdHis');
}

function shop_sku_normalize(string $sku): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', trim($sku)) ?? '');
}

function shop_sort_sql(string $sort, string $lang = 'en'): string
{
    $nameCol = in_array($lang, ['ku', 'ar', 'en'], true) ? 'name_' . $lang : 'name_en';
    return match ($sort) {
        'price_asc' => 'p.price ASC, p.id DESC',
        'price_desc' => 'p.price DESC, p.id DESC',
        'rating' => 'p.rating_avg DESC, p.rating_count DESC',
        'popular' => 'p.sold_count DESC, p.id DESC',
        'name' => "p.$nameCol ASC, p.id ASC",
        default => 'p.is_featured DESC, p.sort_order ASC, p.id DESC',
    };
}

/** Sanitize public listing filters from $_GET-like input. */
function shop_filter_params(array $get): array
{
    $sorts = ['new', 'price_asc', 'price_desc', 'rating', 'popular', 'name'];
    return [
        'q' => mb_substr(trim((string)($get['q'] ?? '')), 0, 120),
        'category' => preg_replace('/[^a-z0-9\-]/', '', strtolower((string)($get['category'] ?? ''))) ?? '',
        'sort' => in_array($get['sort'] ?? '', $sorts, true) ? $get['sort'] : 'new',
        'min' => isset($get['min']) && is_numeric($get['min']) ? max(0.0, (float)$get['min']) : null,
        'max' => isset($get['max']) && is_numeric($get['max']) ? max(0.0, (float)$get['max']) : null,
        'in_stock' => !empty($get['in_stock']),
        'on_sale' => !empty($get['on_sale']),
        'page' => max(1, (int)($get['page'] ?? 1)),
        'per_page' => in_array((int)($get['per_page'] ?? 12), [12, 24, 48], true) ? (int)($get['per_page'] ?? 12) : 12,
    ];
}

function shop_pagination(int $total, int $page, int $perPage): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    return [
        'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages,
        'offset' => ($page - 1) * $perPage,
        'has_prev' => $page > 1, 'has_next' => $page < $pages,
        'from' => $total === 0 ? 0 : ($page - 1) * $perPage + 1,
        'to' => min($total, $page * $perPage),
    ];
}

/* ------------------------------------------------------------ validation */

function shop_phone_normalize(string $phone): string
{
    $p = preg_replace('/[^\d+]/', '', trim($phone)) ?? '';
    if (str_starts_with($p, '00964')) {
        $p = '+964' . substr($p, 5);
    } elseif (str_starts_with($p, '964') && strlen($p) >= 12) {
        $p = '+' . $p;
    } elseif (str_starts_with($p, '07') && strlen($p) === 11) {
        $p = '+964' . substr($p, 1);
    }
    return $p;
}

function shop_is_valid_phone(string $phone): bool
{
    $p = shop_phone_normalize($phone);
    return (bool)preg_match('/^\+9647\d{9}$/', $p) || (bool)preg_match('/^\+\d{8,15}$/', $p);
}

function shop_is_valid_email(string $email): bool
{
    return $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/** Returns field => error-key map; empty array means valid. */
function shop_validate_checkout(array $d): array
{
    $errors = [];
    if (mb_strlen(trim((string)($d['customer_name'] ?? ''))) < 3) {
        $errors['customer_name'] = 'required';
    }
    if (!shop_is_valid_phone((string)($d['customer_phone'] ?? ''))) {
        $errors['customer_phone'] = 'invalid_phone';
    }
    if (!shop_is_valid_email(trim((string)($d['customer_email'] ?? '')))) {
        $errors['customer_email'] = 'invalid_email';
    }
    if (mb_strlen(trim((string)($d['city'] ?? ''))) < 2) {
        $errors['city'] = 'required';
    }
    if (mb_strlen(trim((string)($d['address'] ?? ''))) < 5) {
        $errors['address'] = 'required';
    }
    if ((int)($d['shipping_zone_id'] ?? 0) < 1) {
        $errors['shipping_zone_id'] = 'required';
    }
    if (!in_array($d['payment_method'] ?? 'cod', SHOP_PAYMENT_METHODS, true)) {
        $errors['payment_method'] = 'required';
    }
    return $errors;
}

function shop_validate_review(array $d): array
{
    $errors = [];
    if (mb_strlen(trim((string)($d['author_name'] ?? ''))) < 2) {
        $errors['author_name'] = 'required';
    }
    $rating = (int)($d['rating'] ?? 0);
    if ($rating < 1 || $rating > 5) {
        $errors['rating'] = 'required';
    }
    if (mb_strlen(trim((string)($d['body'] ?? ''))) < 4) {
        $errors['body'] = 'required';
    }
    if (!shop_is_valid_email(trim((string)($d['author_email'] ?? '')))) {
        $errors['author_email'] = 'invalid_email';
    }
    return $errors;
}

function shop_validate_product(array $d): array
{
    $errors = [];
    if (trim((string)($d['name_en'] ?? '')) === '' && trim((string)($d['name_ku'] ?? '')) === '') {
        $errors['name_en'] = 'required';
    }
    if (shop_sku_normalize((string)($d['sku'] ?? '')) === '') {
        $errors['sku'] = 'required';
    }
    if (!is_numeric($d['price'] ?? null) || (float)$d['price'] < 0) {
        $errors['price'] = 'required';
    }
    if ((int)($d['stock'] ?? 0) < 0) {
        $errors['stock'] = 'required';
    }
    $compare = (float)($d['compare_price'] ?? 0);
    if ($compare > 0 && $compare < (float)($d['price'] ?? 0)) {
        $errors['compare_price'] = 'required';
    }
    return $errors;
}

/* --------------------------------------------------------- order lifecycle */

function shop_order_number(int $sequence, ?string $date = null): string
{
    $date = $date ?? date('Ymd');
    return 'MV-' . $date . '-' . str_pad((string)max(1, $sequence), 5, '0', STR_PAD_LEFT);
}

function shop_can_transition(string $from, string $to): bool
{
    $map = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['processing', 'cancelled'],
        'processing' => ['shipped', 'cancelled'],
        'shipped' => ['delivered'],
        'delivered' => ['refunded'],
        'cancelled' => [],
        'refunded' => [],
    ];
    return in_array($to, $map[$from] ?? [], true);
}

/** Stock goes back when an order is cancelled/refunded from a live state. */
function shop_transition_restocks(string $from, string $to): bool
{
    return in_array($to, ['cancelled', 'refunded'], true)
        && !in_array($from, ['cancelled', 'refunded'], true);
}

function shop_return_eligible(string $orderStatus, ?string $deliveredAt, ?string $now = null, int $windowDays = 14): bool
{
    if ($orderStatus !== 'delivered' || !$deliveredAt) {
        return false;
    }
    $delivered = strtotime($deliveredAt);
    $nowTs = $now ? strtotime($now) : time();
    return $delivered !== false && $nowTs - $delivered <= $windowDays * 86400;
}

function shop_eta_label(?array $zone, string $daysWord): string
{
    if ($zone === null) {
        return '';
    }
    $min = max(0, (int)($zone['eta_days_min'] ?? 1));
    $max = max($min, (int)($zone['eta_days_max'] ?? $min));
    return ($min === $max ? (string)$min : $min . '–' . $max) . ' ' . $daysWord;
}

function shop_gallery_list(?string $gallery, string $mainImage = ''): array
{
    $urls = [];
    foreach (preg_split('/\r\n|\r|\n/', (string)$gallery) ?: [] as $line) {
        $line = trim($line);
        if ($line !== '') {
            $urls[] = $line;
        }
    }
    if ($mainImage !== '' && !in_array($mainImage, $urls, true)) {
        array_unshift($urls, $mainImage);
    }
    return array_values(array_unique($urls));
}

/* ============================================================ DB layer == */

function shop_tables_ready(): bool
{
    if (!function_exists('db') || !function_exists('table_exists')) {
        return false;
    }
    try {
        return table_exists('mv_shop_products') && table_exists('mv_shop_orders');
    } catch (Throwable) {
        return false;
    }
}

function shop_categories(bool $activeOnly = true): array
{
    $sql = 'SELECT c.*, (SELECT COUNT(*) FROM mv_shop_products p WHERE p.category_id = c.id AND p.is_active = 1) AS product_count
            FROM mv_shop_categories c' . ($activeOnly ? ' WHERE c.is_active = 1' : '') . ' ORDER BY c.sort_order, c.id';
    return db()->query($sql)->fetchAll();
}

function shop_category_by_slug(string $slug): ?array
{
    $st = db()->prepare('SELECT * FROM mv_shop_categories WHERE slug = ? AND is_active = 1');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

/** Public listing. Returns ['rows'=>…, 'pagination'=>…]. */
function shop_products(array $f, string $lang): array
{
    $where = ['p.is_active = 1'];
    $args = [];
    if (($f['category'] ?? '') !== '') {
        $where[] = 'c.slug = ?';
        $args[] = $f['category'];
    }
    if (($f['q'] ?? '') !== '') {
        $where[] = '(p.name_ku LIKE ? OR p.name_ar LIKE ? OR p.name_en LIKE ? OR p.sku LIKE ? OR p.brand LIKE ?)';
        $like = '%' . $f['q'] . '%';
        array_push($args, $like, $like, $like, $like, $like);
    }
    if (($f['min'] ?? null) !== null) {
        $where[] = 'p.price >= ?';
        $args[] = $f['min'];
    }
    if (($f['max'] ?? null) !== null) {
        $where[] = 'p.price <= ?';
        $args[] = $f['max'];
    }
    if (!empty($f['in_stock'])) {
        $where[] = 'p.stock > 0';
    }
    if (!empty($f['on_sale'])) {
        $where[] = 'p.compare_price > p.price';
    }
    $from = 'FROM mv_shop_products p LEFT JOIN mv_shop_categories c ON c.id = p.category_id WHERE ' . implode(' AND ', $where);
    $st = db()->prepare('SELECT COUNT(*) ' . $from);
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $pg = shop_pagination($total, (int)($f['page'] ?? 1), (int)($f['per_page'] ?? 12));
    $sql = 'SELECT p.*, c.slug AS category_slug, c.name_ku AS cat_ku, c.name_ar AS cat_ar, c.name_en AS cat_en '
        . $from . ' ORDER BY ' . shop_sort_sql((string)($f['sort'] ?? 'new'), $lang) . ' LIMIT ? OFFSET ?';
    $st = db()->prepare($sql);
    $i = 1;
    foreach ($args as $a) {
        $st->bindValue($i++, $a);
    }
    $st->bindValue($i++, $pg['per_page'], PDO::PARAM_INT);
    $st->bindValue($i, $pg['offset'], PDO::PARAM_INT);
    $st->execute();
    return ['rows' => $st->fetchAll(), 'pagination' => $pg];
}

function shop_product_by_slug(string $slug): ?array
{
    $st = db()->prepare('SELECT p.*, c.slug AS category_slug, c.name_ku AS cat_ku, c.name_ar AS cat_ar, c.name_en AS cat_en
        FROM mv_shop_products p LEFT JOIN mv_shop_categories c ON c.id = p.category_id
        WHERE p.slug = ? AND p.is_active = 1');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

function shop_product_by_id(int $id, bool $activeOnly = true): ?array
{
    $st = db()->prepare('SELECT * FROM mv_shop_products WHERE id = ?' . ($activeOnly ? ' AND is_active = 1' : ''));
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function shop_related_products(array $product, int $limit = 4): array
{
    $st = db()->prepare('SELECT * FROM mv_shop_products WHERE is_active = 1 AND id <> ? AND category_id <=> ?
        ORDER BY sold_count DESC, rating_avg DESC LIMIT ?');
    $st->bindValue(1, (int)$product['id'], PDO::PARAM_INT);
    $st->bindValue(2, $product['category_id'] !== null ? (int)$product['category_id'] : null, $product['category_id'] !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
    $st->bindValue(3, max(1, $limit), PDO::PARAM_INT);
    $st->execute();
    $rows = $st->fetchAll();
    if (count($rows) < $limit) { // top up with featured items from other categories
        $st = db()->prepare('SELECT * FROM mv_shop_products WHERE is_active = 1 AND id <> ? ORDER BY is_featured DESC, sold_count DESC LIMIT ?');
        $st->bindValue(1, (int)$product['id'], PDO::PARAM_INT);
        $st->bindValue(2, $limit, PDO::PARAM_INT);
        $st->execute();
        foreach ($st->fetchAll() as $r) {
            if (count($rows) >= $limit) {
                break;
            }
            if (!in_array((int)$r['id'], array_map(fn($x) => (int)$x['id'], $rows), true)) {
                $rows[] = $r;
            }
        }
    }
    return $rows;
}

/** Turn the session cart into priced lines, dropping dead/inactive products. */
function shop_cart_detailed(array $cart, string $lang): array
{
    $ids = array_filter(array_map('intval', array_keys($cart)), fn($id) => $id > 0);
    if ($ids === []) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT * FROM mv_shop_products WHERE is_active = 1 AND id IN ($marks)");
    $st->execute(array_values($ids));
    $byId = [];
    foreach ($st->fetchAll() as $row) {
        $byId[(int)$row['id']] = $row;
    }
    $items = [];
    foreach ($cart as $id => $qty) {
        $id = (int)$id;
        if (!isset($byId[$id])) {
            continue;
        }
        $p = $byId[$id];
        $qty = shop_clamp_qty((int)$qty, (int)$p['stock']);
        if ($qty < 1) {
            continue;
        }
        $items[] = [
            'product_id' => $id, 'sku' => $p['sku'], 'name' => shop_local($p, 'name', $lang),
            'name_en' => $p['name_en'], 'price' => (float)$p['price'], 'qty' => $qty,
            'stock' => (int)$p['stock'], 'category_id' => $p['category_id'] !== null ? (int)$p['category_id'] : null,
            'image_url' => $p['image_url'], 'slug' => $p['slug'],
            'line_total' => shop_round_money((float)$p['price'] * $qty),
        ];
    }
    return $items;
}

function shop_coupon_by_code(string $code): ?array
{
    $st = db()->prepare('SELECT * FROM mv_shop_coupons WHERE code = ?');
    $st->execute([strtoupper(trim($code))]);
    return $st->fetch() ?: null;
}

function shop_zones(bool $activeOnly = true): array
{
    return db()->query('SELECT * FROM mv_shop_shipping_zones' . ($activeOnly ? ' WHERE is_active = 1' : '')
        . ' ORDER BY sort_order, id')->fetchAll();
}

function shop_zone_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM mv_shop_shipping_zones WHERE id = ? AND is_active = 1');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function shop_default_tax_rate(): float
{
    try {
        $st = db()->query('SELECT rate_percent FROM mv_shop_tax_rates WHERE is_active = 1 ORDER BY is_default DESC, id LIMIT 1');
        $v = $st->fetchColumn();
        return $v === false ? 0.0 : (float)$v;
    } catch (Throwable) {
        return 0.0;
    }
}

/**
 * Create an order in one transaction: re-checks stock with row locks,
 * decrements stock, writes items/events/movements and consumes the coupon.
 * Throws RuntimeException('stock_error'|'cart_empty'|'coupon_invalid').
 * Returns ['id'=>int,'order_number'=>string].
 */
function shop_create_order(array $customer, array $items, array $totals, ?array $coupon, string $lang): array
{
    if ($items === []) {
        throw new RuntimeException('cart_empty');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($items as $it) {
            $st = $pdo->prepare('SELECT stock, price FROM mv_shop_products WHERE id = ? AND is_active = 1 FOR UPDATE');
            $st->execute([(int)$it['product_id']]);
            $row = $st->fetch();
            if (!$row || (int)$row['stock'] < (int)$it['qty']) {
                throw new RuntimeException('stock_error');
            }
        }
        if ($coupon !== null) {
            $st = $pdo->prepare('SELECT * FROM mv_shop_coupons WHERE id = ? FOR UPDATE');
            $st->execute([(int)$coupon['id']]);
            $fresh = $st->fetch() ?: null;
            [$ok] = shop_coupon_check($fresh, (float)$totals['subtotal']);
            if (!$ok) {
                throw new RuntimeException('coupon_invalid');
            }
            $coupon = $fresh;
        }
        $seq = (int)$pdo->query('SELECT COUNT(*) FROM mv_shop_orders WHERE DATE(created_at) = CURDATE()')->fetchColumn() + 1;
        $number = shop_order_number($seq);
        $st = $pdo->prepare('INSERT INTO mv_shop_orders
            (order_number, customer_name, customer_email, customer_phone, city, address, notes, shipping_zone_id,
             coupon_code, subtotal, discount, shipping_fee, tax_amount, total, payment_method, lang, ip)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $st->execute([
            $number, $customer['customer_name'], $customer['customer_email'] ?? '',
            shop_phone_normalize((string)$customer['customer_phone']), $customer['city'], $customer['address'],
            $customer['notes'] ?? '', (int)$customer['shipping_zone_id'],
            $coupon['code'] ?? '', $totals['subtotal'], $totals['discount'], $totals['shipping'],
            $totals['tax'], $totals['total'], $customer['payment_method'] ?? 'cod', $lang,
            function_exists('client_ip') ? client_ip() : '',
        ]);
        $orderId = (int)$pdo->lastInsertId();
        $itemSt = $pdo->prepare('INSERT INTO mv_shop_order_items (order_id, product_id, sku, name_snapshot, unit_price, qty, line_total)
            VALUES (?,?,?,?,?,?,?)');
        $stockSt = $pdo->prepare('UPDATE mv_shop_products SET stock = stock - ?, sold_count = sold_count + ? WHERE id = ?');
        $moveSt = $pdo->prepare('INSERT INTO mv_shop_stock_movements (product_id, order_id, delta, stock_after, reason, note)
            VALUES (?,?,?,?,?,?)');
        foreach ($items as $it) {
            $itemSt->execute([$orderId, (int)$it['product_id'], $it['sku'], $it['name'], $it['price'], (int)$it['qty'], $it['line_total']]);
            $stockSt->execute([(int)$it['qty'], (int)$it['qty'], (int)$it['product_id']]);
            $after = (int)$pdo->query('SELECT stock FROM mv_shop_products WHERE id = ' . (int)$it['product_id'])->fetchColumn();
            $moveSt->execute([(int)$it['product_id'], $orderId, -(int)$it['qty'], $after, 'sale', 'Order ' . $number]);
        }
        $pdo->prepare('INSERT INTO mv_shop_order_events (order_id, old_status, new_status, note) VALUES (?,?,?,?)')
            ->execute([$orderId, '', 'pending', 'Order placed from shop']);
        if ($coupon !== null) {
            $pdo->prepare('UPDATE mv_shop_coupons SET used_count = used_count + 1 WHERE id = ?')->execute([(int)$coupon['id']]);
            $pdo->prepare('INSERT INTO mv_shop_coupon_uses (coupon_id, order_id, phone, discount) VALUES (?,?,?,?)')
                ->execute([(int)$coupon['id'], $orderId, shop_phone_normalize((string)$customer['customer_phone']), $totals['discount']]);
        }
        $pdo->commit();
        return ['id' => $orderId, 'order_number' => $number];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function shop_order_by_number_phone(string $number, string $phone): ?array
{
    $st = db()->prepare('SELECT o.*, z.name_ku AS zone_ku, z.name_ar AS zone_ar, z.name_en AS zone_en,
            z.eta_days_min, z.eta_days_max
        FROM mv_shop_orders o LEFT JOIN mv_shop_shipping_zones z ON z.id = o.shipping_zone_id
        WHERE o.order_number = ? AND o.customer_phone = ?');
    $st->execute([strtoupper(trim($number)), shop_phone_normalize($phone)]);
    return $st->fetch() ?: null;
}

function shop_order_items(int $orderId): array
{
    $st = db()->prepare('SELECT * FROM mv_shop_order_items WHERE order_id = ? ORDER BY id');
    $st->execute([$orderId]);
    return $st->fetchAll();
}

function shop_order_events(int $orderId): array
{
    $st = db()->prepare('SELECT * FROM mv_shop_order_events WHERE order_id = ? ORDER BY id');
    $st->execute([$orderId]);
    return $st->fetchAll();
}

function shop_reviews_for(int $productId, int $limit = 30): array
{
    $st = db()->prepare('SELECT * FROM mv_shop_reviews WHERE product_id = ? AND is_approved = 1
        ORDER BY helpful_count DESC, id DESC LIMIT ?');
    $st->bindValue(1, $productId, PDO::PARAM_INT);
    $st->bindValue(2, $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}

function shop_add_review(int $productId, array $d, string $lang): int
{
    $st = db()->prepare('INSERT INTO mv_shop_reviews (product_id, author_name, author_email, rating, title, body, lang)
        VALUES (?,?,?,?,?,?,?)');
    $st->execute([$productId, trim((string)$d['author_name']), trim((string)($d['author_email'] ?? '')),
        max(1, min(5, (int)$d['rating'])), mb_substr(trim((string)($d['title'] ?? '')), 0, 220),
        trim((string)$d['body']), $lang]);
    return (int)db()->lastInsertId();
}

function shop_mark_review_helpful(int $reviewId): void
{
    db()->prepare('UPDATE mv_shop_reviews SET helpful_count = helpful_count + 1 WHERE id = ? AND is_approved = 1')
        ->execute([$reviewId]);
}

/** Recompute a product's rating cache from approved reviews. */
function shop_refresh_product_rating(int $productId): void
{
    $st = db()->prepare('SELECT COALESCE(AVG(rating),0), COUNT(*) FROM mv_shop_reviews WHERE product_id = ? AND is_approved = 1');
    $st->execute([$productId]);
    [$avg, $count] = $st->fetch(PDO::FETCH_NUM);
    db()->prepare('UPDATE mv_shop_products SET rating_avg = ?, rating_count = ? WHERE id = ?')
        ->execute([round((float)$avg, 2), (int)$count, $productId]);
}

function shop_wishlist_products(array $ids): array
{
    $ids = array_filter(array_map('intval', $ids), fn($id) => $id > 0);
    if ($ids === []) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT * FROM mv_shop_products WHERE is_active = 1 AND id IN ($marks) ORDER BY FIELD(id, $marks)");
    $st->execute([...array_values($ids), ...array_values($ids)]);
    return $st->fetchAll();
}

/** Mirror the session wishlist into mv_shop_wishlist (keyed by session hash). */
function shop_wishlist_sync(string $sessionKey, array $ids): void
{
    $key = hash('sha256', $sessionKey);
    db()->prepare('DELETE FROM mv_shop_wishlist WHERE session_key = ?')->execute([$key]);
    $st = db()->prepare('INSERT IGNORE INTO mv_shop_wishlist (session_key, product_id) VALUES (?,?)');
    foreach (array_unique(array_map('intval', $ids)) as $id) {
        if ($id > 0) {
            $st->execute([$key, $id]);
        }
    }
}

function shop_request_return(int $orderId, string $phone, string $reason): int
{
    $st = db()->prepare('INSERT INTO mv_shop_returns (order_id, customer_phone, reason) VALUES (?,?,?)');
    $st->execute([$orderId, shop_phone_normalize($phone), mb_substr(trim($reason), 0, 2000)]);
    return (int)db()->lastInsertId();
}

/* ------------------------------------------------------------ admin DB --- */

function shop_dashboard_stats(): array
{
    $one = fn(string $sql) => db()->query($sql)->fetchColumn();
    return [
        'revenue' => (float)$one("SELECT COALESCE(SUM(total),0) FROM mv_shop_orders WHERE status NOT IN ('cancelled','refunded')"),
        'revenue_7d' => (float)$one("SELECT COALESCE(SUM(total),0) FROM mv_shop_orders WHERE status NOT IN ('cancelled','refunded') AND created_at >= NOW() - INTERVAL 7 DAY"),
        'orders_total' => (int)$one('SELECT COUNT(*) FROM mv_shop_orders'),
        'orders_today' => (int)$one('SELECT COUNT(*) FROM mv_shop_orders WHERE DATE(created_at) = CURDATE()'),
        'pending' => (int)$one("SELECT COUNT(*) FROM mv_shop_orders WHERE status = 'pending'"),
        'products' => (int)$one('SELECT COUNT(*) FROM mv_shop_products WHERE is_active = 1'),
        'low_stock' => (int)$one('SELECT COUNT(*) FROM mv_shop_products WHERE is_active = 1 AND stock <= low_stock_at'),
        'out_of_stock' => (int)$one('SELECT COUNT(*) FROM mv_shop_products WHERE is_active = 1 AND stock <= 0'),
        'returns_open' => (int)$one("SELECT COUNT(*) FROM mv_shop_returns WHERE status = 'requested'"),
        'reviews_pending' => (int)$one('SELECT COUNT(*) FROM mv_shop_reviews WHERE is_approved = 0'),
        'avg_order' => (float)$one("SELECT COALESCE(AVG(total),0) FROM mv_shop_orders WHERE status NOT IN ('cancelled','refunded')"),
        'inventory_value' => (float)$one('SELECT COALESCE(SUM(price * stock),0) FROM mv_shop_products WHERE is_active = 1'),
    ];
}

function shop_top_products(int $limit = 8): array
{
    $st = db()->prepare('SELECT p.*, COALESCE(SUM(i.line_total),0) AS revenue, COALESCE(SUM(i.qty),0) AS units
        FROM mv_shop_products p LEFT JOIN mv_shop_order_items i ON i.product_id = p.id
        GROUP BY p.id ORDER BY units DESC, p.sold_count DESC LIMIT ?');
    $st->bindValue(1, $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}

function shop_admin_products(string $q = ''): array
{
    if ($q === '') {
        return db()->query('SELECT p.*, c.name_en AS cat_en FROM mv_shop_products p
            LEFT JOIN mv_shop_categories c ON c.id = p.category_id ORDER BY p.sort_order, p.id DESC')->fetchAll();
    }
    $st = db()->prepare('SELECT p.*, c.name_en AS cat_en FROM mv_shop_products p
        LEFT JOIN mv_shop_categories c ON c.id = p.category_id
        WHERE p.name_en LIKE ? OR p.name_ku LIKE ? OR p.sku LIKE ? ORDER BY p.id DESC');
    $like = '%' . $q . '%';
    $st->execute([$like, $like, $like]);
    return $st->fetchAll();
}

function shop_save_product(array $d, int $id = 0): int
{
    $slug = shop_slug((string)($d['slug'] ?? '') ?: (string)($d['name_en'] ?? ''));
    $args = [
        !empty($d['category_id']) ? (int)$d['category_id'] : null,
        shop_sku_normalize((string)$d['sku']), $slug,
        trim((string)($d['name_ku'] ?? '')), trim((string)($d['name_ar'] ?? '')), trim((string)($d['name_en'] ?? '')),
        trim((string)($d['desc_ku'] ?? '')), trim((string)($d['desc_ar'] ?? '')), trim((string)($d['desc_en'] ?? '')),
        trim((string)($d['specs'] ?? '')), trim((string)($d['brand'] ?? 'Mechavision')),
        (float)$d['price'], (float)($d['compare_price'] ?? 0), (float)($d['cost_price'] ?? 0),
        !empty($d['tax_rate_id']) ? (int)$d['tax_rate_id'] : null,
        (int)($d['stock'] ?? 0), max(0, (int)($d['low_stock_at'] ?? 3)),
        trim((string)($d['image_url'] ?? '')), trim((string)($d['gallery'] ?? '')),
        !empty($d['is_featured']) ? 1 : 0, !empty($d['is_active']) ? 1 : 0, (int)($d['sort_order'] ?? 0),
    ];
    if ($id > 0) {
        $old = shop_product_by_id($id, false);
        db()->prepare('UPDATE mv_shop_products SET category_id=?, sku=?, slug=?, name_ku=?, name_ar=?, name_en=?,
            desc_ku=?, desc_ar=?, desc_en=?, specs=?, brand=?, price=?, compare_price=?, cost_price=?, tax_rate_id=?,
            stock=?, low_stock_at=?, image_url=?, gallery=?, is_featured=?, is_active=?, sort_order=? WHERE id=?')
            ->execute([...$args, $id]);
        $delta = (int)($d['stock'] ?? 0) - (int)($old['stock'] ?? 0);
        if ($delta !== 0) {
            shop_record_movement($id, $delta, (int)$d['stock'], 'adjust', 'Edited in admin');
        }
        return $id;
    }
    db()->prepare('INSERT INTO mv_shop_products (category_id, sku, slug, name_ku, name_ar, name_en, desc_ku, desc_ar,
        desc_en, specs, brand, price, compare_price, cost_price, tax_rate_id, stock, low_stock_at, image_url, gallery,
        is_featured, is_active, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($args);
    $newId = (int)db()->lastInsertId();
    shop_record_movement($newId, (int)($d['stock'] ?? 0), (int)($d['stock'] ?? 0), 'initial', 'Created in admin');
    return $newId;
}

function shop_delete_product(int $id): void
{
    db()->prepare('DELETE FROM mv_shop_products WHERE id = ?')->execute([$id]);
}

function shop_save_category(array $d, int $id = 0): int
{
    $args = [shop_slug((string)($d['slug'] ?? '') ?: (string)($d['name_en'] ?? '')),
        trim((string)($d['name_ku'] ?? '')), trim((string)($d['name_ar'] ?? '')), trim((string)($d['name_en'] ?? '')),
        trim((string)($d['icon'] ?? '◉')), (int)($d['sort_order'] ?? 0), !empty($d['is_active']) ? 1 : 0];
    if ($id > 0) {
        db()->prepare('UPDATE mv_shop_categories SET slug=?, name_ku=?, name_ar=?, name_en=?, icon=?, sort_order=?, is_active=? WHERE id=?')
            ->execute([...$args, $id]);
        return $id;
    }
    db()->prepare('INSERT INTO mv_shop_categories (slug, name_ku, name_ar, name_en, icon, sort_order, is_active)
        VALUES (?,?,?,?,?,?,?)')->execute($args);
    return (int)db()->lastInsertId();
}

function shop_delete_category(int $id): void
{
    db()->prepare('DELETE FROM mv_shop_categories WHERE id = ?')->execute([$id]);
}

function shop_admin_orders(string $status = '', string $q = '', int $limit = 100): array
{
    $where = [];
    $args = [];
    if (in_array($status, SHOP_ORDER_STATUSES, true)) {
        $where[] = 'o.status = ?';
        $args[] = $status;
    }
    if ($q !== '') {
        $where[] = '(o.order_number LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)';
        $like = '%' . $q . '%';
        array_push($args, $like, $like, $like);
    }
    $sql = 'SELECT o.*, (SELECT COUNT(*) FROM mv_shop_order_items i WHERE i.order_id = o.id) AS item_lines
        FROM mv_shop_orders o' . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY o.id DESC LIMIT ?';
    $st = db()->prepare($sql);
    $i = 1;
    foreach ($args as $a) {
        $st->bindValue($i++, $a);
    }
    $st->bindValue($i, max(1, $limit), PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}

function shop_order_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT o.*, z.name_en AS zone_en FROM mv_shop_orders o
        LEFT JOIN mv_shop_shipping_zones z ON z.id = o.shipping_zone_id WHERE o.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Change order status; restocks items once when cancelling/refunding. */
function shop_update_order_status(int $orderId, string $newStatus, string $paymentStatus, string $note, string $adminName): void
{
    $order = shop_order_by_id($orderId);
    if (!$order || !in_array($newStatus, SHOP_ORDER_STATUSES, true)) {
        throw new RuntimeException('order_not_found');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if (shop_transition_restocks((string)$order['status'], $newStatus)) {
            foreach (shop_order_items($orderId) as $it) {
                if (empty($it['product_id'])) {
                    continue;
                }
                $pdo->prepare('UPDATE mv_shop_products SET stock = stock + ?, sold_count = GREATEST(0, sold_count - ?) WHERE id = ?')
                    ->execute([(int)$it['qty'], (int)$it['qty'], (int)$it['product_id']]);
                $after = (int)$pdo->query('SELECT stock FROM mv_shop_products WHERE id = ' . (int)$it['product_id'])->fetchColumn();
                $pdo->prepare('INSERT INTO mv_shop_stock_movements (product_id, order_id, delta, stock_after, reason, note, admin_name)
                    VALUES (?,?,?,?,?,?,?)')->execute([(int)$it['product_id'], $orderId, (int)$it['qty'], $after,
                    $newStatus === 'refunded' ? 'return' : 'cancel', 'Order ' . $order['order_number'] . ' ' . $newStatus, $adminName]);
            }
        }
        $pdo->prepare('UPDATE mv_shop_orders SET status = ?, payment_status = ?, internal_note = ? WHERE id = ?')
            ->execute([$newStatus, in_array($paymentStatus, SHOP_PAYMENT_STATUSES, true) ? $paymentStatus : $order['payment_status'],
                mb_substr($note, 0, 2000), $orderId]);
        $pdo->prepare('INSERT INTO mv_shop_order_events (order_id, old_status, new_status, note, admin_name) VALUES (?,?,?,?,?)')
            ->execute([$orderId, $order['status'], $newStatus, mb_substr($note, 0, 500), $adminName]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function shop_record_movement(int $productId, int $delta, int $stockAfter, string $reason, string $note = '', ?int $orderId = null): void
{
    $reasons = ['initial', 'sale', 'return', 'adjust', 'damage', 'restock', 'cancel'];
    db()->prepare('INSERT INTO mv_shop_stock_movements (product_id, order_id, delta, stock_after, reason, note, admin_name)
        VALUES (?,?,?,?,?,?,?)')->execute([$productId, $orderId, $delta, $stockAfter,
        in_array($reason, $reasons, true) ? $reason : 'adjust', mb_substr($note, 0, 500),
        (string)($_SESSION['admin_name'] ?? '')]);
}

function shop_adjust_stock(int $productId, int $delta, string $reason, string $note): int
{
    $p = shop_product_by_id($productId, false);
    if (!$p) {
        throw new RuntimeException('product_not_found');
    }
    $after = max(0, (int)$p['stock'] + $delta);
    db()->prepare('UPDATE mv_shop_products SET stock = ? WHERE id = ?')->execute([$after, $productId]);
    shop_record_movement($productId, $after - (int)$p['stock'], $after, $reason, $note);
    return $after;
}

function shop_low_stock_products(): array
{
    return db()->query('SELECT * FROM mv_shop_products WHERE is_active = 1 AND stock <= low_stock_at
        ORDER BY stock ASC, sold_count DESC')->fetchAll();
}

function shop_stock_movements(int $limit = 80): array
{
    $st = db()->prepare('SELECT m.*, p.sku, p.name_en FROM mv_shop_stock_movements m
        JOIN mv_shop_products p ON p.id = m.product_id ORDER BY m.id DESC LIMIT ?');
    $st->bindValue(1, $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}

function shop_admin_returns(string $status = ''): array
{
    $sql = 'SELECT r.*, o.order_number, o.customer_name, o.total FROM mv_shop_returns r
        JOIN mv_shop_orders o ON o.id = r.order_id';
    if (in_array($status, SHOP_RETURN_STATUSES, true)) {
        $st = db()->prepare($sql . ' WHERE r.status = ? ORDER BY r.id DESC');
        $st->execute([$status]);
        return $st->fetchAll();
    }
    return db()->query($sql . ' ORDER BY r.id DESC')->fetchAll();
}

function shop_update_return(int $id, string $status, float $refund, string $note): void
{
    if (!in_array($status, SHOP_RETURN_STATUSES, true)) {
        throw new RuntimeException('bad_status');
    }
    db()->prepare('UPDATE mv_shop_returns SET status = ?, refund_amount = ?, admin_note = ? WHERE id = ?')
        ->execute([$status, max(0.0, $refund), mb_substr($note, 0, 500), $id]);
}

function shop_save_zone(array $d, int $id = 0): int
{
    $args = [trim((string)($d['name_ku'] ?? '')), trim((string)($d['name_ar'] ?? '')), trim((string)($d['name_en'] ?? '')),
        trim((string)($d['cities'] ?? '')), max(0.0, (float)($d['flat_fee'] ?? 0)), max(0.0, (float)($d['free_over'] ?? 0)),
        max(0, (int)($d['eta_days_min'] ?? 1)), max(0, (int)($d['eta_days_max'] ?? 3)),
        (int)($d['sort_order'] ?? 0), !empty($d['is_active']) ? 1 : 0];
    if ($id > 0) {
        db()->prepare('UPDATE mv_shop_shipping_zones SET name_ku=?, name_ar=?, name_en=?, cities=?, flat_fee=?, free_over=?,
            eta_days_min=?, eta_days_max=?, sort_order=?, is_active=? WHERE id=?')->execute([...$args, $id]);
        return $id;
    }
    db()->prepare('INSERT INTO mv_shop_shipping_zones (name_ku, name_ar, name_en, cities, flat_fee, free_over,
        eta_days_min, eta_days_max, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($args);
    return (int)db()->lastInsertId();
}

function shop_delete_zone(int $id): void
{
    db()->prepare('DELETE FROM mv_shop_shipping_zones WHERE id = ?')->execute([$id]);
}

function shop_tax_rates(): array
{
    return db()->query('SELECT * FROM mv_shop_tax_rates ORDER BY is_default DESC, id')->fetchAll();
}

function shop_save_tax_rate(array $d, int $id = 0): int
{
    $args = [trim((string)($d['name_ku'] ?? '')), trim((string)($d['name_ar'] ?? '')), trim((string)($d['name_en'] ?? '')),
        max(0.0, min(100.0, (float)($d['rate_percent'] ?? 0))), !empty($d['is_default']) ? 1 : 0,
        !empty($d['is_active']) ? 1 : 0];
    if (!empty($d['is_default'])) {
        db()->exec('UPDATE mv_shop_tax_rates SET is_default = 0');
    }
    if ($id > 0) {
        db()->prepare('UPDATE mv_shop_tax_rates SET name_ku=?, name_ar=?, name_en=?, rate_percent=?, is_default=?, is_active=? WHERE id=?')
            ->execute([...$args, $id]);
        return $id;
    }
    db()->prepare('INSERT INTO mv_shop_tax_rates (name_ku, name_ar, name_en, rate_percent, is_default, is_active)
        VALUES (?,?,?,?,?,?)')->execute($args);
    return (int)db()->lastInsertId();
}

function shop_delete_tax_rate(int $id): void
{
    db()->prepare('DELETE FROM mv_shop_tax_rates WHERE id = ?')->execute([$id]);
}

function shop_coupons(): array
{
    return db()->query('SELECT c.*, cat.name_en AS cat_en FROM mv_shop_coupons c
        LEFT JOIN mv_shop_categories cat ON cat.id = c.category_id ORDER BY c.id DESC')->fetchAll();
}

function shop_save_coupon(array $d, int $id = 0): int
{
    $args = [strtoupper(trim((string)$d['code'])),
        in_array($d['type'] ?? '', ['percent', 'fixed'], true) ? $d['type'] : 'percent',
        max(0.0, (float)($d['value'] ?? 0)), max(0.0, (float)($d['min_subtotal'] ?? 0)),
        max(0.0, (float)($d['max_discount'] ?? 0)),
        !empty($d['category_id']) ? (int)$d['category_id'] : null,
        !empty($d['free_shipping']) ? 1 : 0, max(0, (int)($d['usage_limit'] ?? 0)),
        !empty($d['starts_at']) ? str_replace('T', ' ', (string)$d['starts_at']) : null,
        !empty($d['expires_at']) ? str_replace('T', ' ', (string)$d['expires_at']) : null,
        !empty($d['is_active']) ? 1 : 0];
    if ($id > 0) {
        db()->prepare('UPDATE mv_shop_coupons SET code=?, type=?, value=?, min_subtotal=?, max_discount=?, category_id=?,
            free_shipping=?, usage_limit=?, starts_at=?, expires_at=?, is_active=? WHERE id=?')->execute([...$args, $id]);
        return $id;
    }
    db()->prepare('INSERT INTO mv_shop_coupons (code, type, value, min_subtotal, max_discount, category_id, free_shipping,
        usage_limit, starts_at, expires_at, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute($args);
    return (int)db()->lastInsertId();
}

function shop_delete_coupon(int $id): void
{
    db()->prepare('DELETE FROM mv_shop_coupons WHERE id = ?')->execute([$id]);
}

function shop_admin_reviews(bool $pendingOnly = false): array
{
    $sql = 'SELECT r.*, p.name_en, p.slug FROM mv_shop_reviews r JOIN mv_shop_products p ON p.id = r.product_id';
    if ($pendingOnly) {
        $sql .= ' WHERE r.is_approved = 0';
    }
    return db()->query($sql . ' ORDER BY r.id DESC LIMIT 100')->fetchAll();
}

function shop_moderate_review(int $id, bool $approve): void
{
    $st = db()->prepare('SELECT product_id FROM mv_shop_reviews WHERE id = ?');
    $st->execute([$id]);
    $pid = (int)$st->fetchColumn();
    if ($approve) {
        db()->prepare('UPDATE mv_shop_reviews SET is_approved = 1 WHERE id = ?')->execute([$id]);
    } else {
        db()->prepare('DELETE FROM mv_shop_reviews WHERE id = ?')->execute([$id]);
    }
    if ($pid > 0) {
        shop_refresh_product_rating($pid);
    }
}
