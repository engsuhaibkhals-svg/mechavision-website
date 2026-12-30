<?php
/**
 * Mechavision Commerce — public shop.
 * Views: shop (listing) · product · cart · checkout · wishlist · track
 * Cart & wishlist live in the session; orders are created via lib.php.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

$lang = current_lang();
$t = shop_lang_strings($lang);
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$view = (string)($_GET['view'] ?? 'shop');
$view = in_array($view, ['shop', 'product', 'cart', 'checkout', 'wishlist', 'track'], true) ? $view : 'shop';
$_SESSION['shop_cart'] = is_array($_SESSION['shop_cart'] ?? null) ? $_SESSION['shop_cart'] : [];
$_SESSION['shop_wishlist'] = is_array($_SESSION['shop_wishlist'] ?? null) ? $_SESSION['shop_wishlist'] : [];
$ready = shop_tables_ready();
$errors = [];
$old = [];
$trackedOrder = null;
$openCart = false;

function shop_url(array $params = []): string
{
    global $lang;
    return 'index.php?' . http_build_query(array_merge(['lang' => $lang], $params));
}
function shop_redirect(array $params = []): void
{
    header('Location: ' . shop_url($params));
    exit;
}
function shop_flash(string $msg): void
{
    $_SESSION['shop_flash'] = $msg;
}

/* ------------------------------------------------------------ POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $pid = (int)($_POST['product_id'] ?? 0);
    if ($action === 'add_cart' || $action === 'buy_now') {
        $p = shop_product_by_id($pid);
        if ($p && (int)$p['stock'] > 0) {
            $_SESSION['shop_cart'] = shop_cart_add($_SESSION['shop_cart'], $pid, max(1, (int)($_POST['qty'] ?? 1)), (int)$p['stock']);
            shop_flash($t['added_to_cart']);
        } else {
            shop_flash($t['out_of_stock']);
        }
        if ($action === 'buy_now') {
            shop_redirect(['view' => 'checkout']);
        }
        $_SESSION['shop_open_cart'] = true;
        shop_redirect(array_filter(['view' => $_POST['back_view'] ?? 'shop', 'slug' => $_POST['back_slug'] ?? null]));
    }
    if ($action === 'update_cart') {
        foreach ((array)($_POST['qty'] ?? []) as $id => $qty) {
            $p = shop_product_by_id((int)$id);
            if ($p) {
                $_SESSION['shop_cart'] = shop_cart_set($_SESSION['shop_cart'], (int)$id, (int)$qty, (int)$p['stock']);
            }
        }
        shop_flash($t['cart_updated']);
        shop_redirect(['view' => 'cart']);
    }
    if ($action === 'remove_item') {
        $_SESSION['shop_cart'] = shop_cart_remove($_SESSION['shop_cart'], $pid);
        shop_flash($t['item_removed']);
        shop_redirect(['view' => 'cart']);
    }
    if ($action === 'toggle_wishlist') {
        [$_SESSION['shop_wishlist'], $added] = shop_wishlist_toggle($_SESSION['shop_wishlist'], $pid);
        shop_wishlist_sync(session_id(), $_SESSION['shop_wishlist']);
        shop_flash($added ? $t['added_wishlist'] : $t['removed_wishlist']);
        shop_redirect(array_filter(['view' => $_POST['back_view'] ?? 'shop', 'slug' => $_POST['back_slug'] ?? null]));
    }
    if ($action === 'apply_coupon') {
        $code = strtoupper(trim((string)($_POST['coupon_code'] ?? '')));
        $coupon = $code !== '' ? shop_coupon_by_code($code) : null;
        $items = shop_cart_detailed($_SESSION['shop_cart'], $lang);
        [$ok] = shop_coupon_check($coupon, shop_cart_subtotal($items));
        if ($ok) {
            $_SESSION['shop_coupon'] = $code;
            shop_flash($t['coupon_applied']);
        } else {
            unset($_SESSION['shop_coupon']);
            shop_flash($t['coupon_invalid']);
        }
        shop_redirect(['view' => $_POST['back_view'] ?? 'cart']);
    }
    if ($action === 'remove_coupon') {
        unset($_SESSION['shop_coupon']);
        shop_flash($t['coupon_removed']);
        shop_redirect(['view' => 'cart']);
    }
    if ($action === 'add_review') {
        $p = shop_product_by_id($pid);
        $errors = shop_validate_review($_POST);
        if ($p && $errors === []) {
            shop_add_review($pid, $_POST, $lang);
            shop_flash($t['review_thanks']);
            shop_redirect(['view' => 'product', 'slug' => $p['slug']]);
        }
        $view = 'product';
        $_GET['slug'] = $p['slug'] ?? '';
        $old = $_POST;
    }
    if ($action === 'helpful') {
        $rid = (int)($_POST['review_id'] ?? 0);
        $seen = $_SESSION['shop_helpful'] ?? [];
        if ($rid > 0 && !in_array($rid, $seen, true)) {
            shop_mark_review_helpful($rid);
            $seen[] = $rid;
            $_SESSION['shop_helpful'] = $seen;
        }
        shop_flash($t['thanks_helpful']);
        shop_redirect(['view' => 'product', 'slug' => (string)($_POST['back_slug'] ?? '')]);
    }
    if ($action === 'request_return') {
        $order = shop_order_by_number_phone((string)($_POST['order_number'] ?? ''), (string)($_POST['phone'] ?? ''));
        if ($order && mb_strlen(trim((string)($_POST['reason'] ?? ''))) >= 4) {
            shop_request_return((int)$order['id'], (string)$_POST['phone'], (string)$_POST['reason']);
            shop_flash($t['return_sent']);
        } else {
            shop_flash($t['order_not_found']);
        }
        shop_redirect(['view' => 'track']);
    }
    if ($action === 'place_order') {
        $old = $_POST;
        $errors = shop_validate_checkout($_POST);
        $items = shop_cart_detailed($_SESSION['shop_cart'], $lang);
        if ($items === []) {
            shop_flash($t['cart_empty']);
            shop_redirect(['view' => 'shop']);
        }
        $zone = shop_zone_by_id((int)($_POST['shipping_zone_id'] ?? 0));
        if ($zone === null) {
            $errors['shipping_zone_id'] = 'required';
        }
        $coupon = !empty($_SESSION['shop_coupon']) ? shop_coupon_by_code((string)$_SESSION['shop_coupon']) : null;
        $totals = shop_order_totals($items, $coupon, $zone, shop_default_tax_rate());
        if ($coupon !== null && $totals['coupon_error'] !== '') {
            unset($_SESSION['shop_coupon']);
            $coupon = null;
            $totals = shop_order_totals($items, null, $zone, shop_default_tax_rate());
            $errors['coupon'] = 'coupon_invalid';
        }
        if ($errors === []) {
            try {
                $created = shop_create_order([
                    'customer_name' => trim((string)$_POST['customer_name']),
                    'customer_email' => trim((string)($_POST['customer_email'] ?? '')),
                    'customer_phone' => (string)$_POST['customer_phone'],
                    'city' => trim((string)$_POST['city']),
                    'address' => trim((string)$_POST['address']),
                    'notes' => trim((string)($_POST['notes'] ?? '')),
                    'shipping_zone_id' => (int)$_POST['shipping_zone_id'],
                    'payment_method' => (string)($_POST['payment_method'] ?? 'cod'),
                ], $items, $totals, $coupon, $lang);
                $_SESSION['shop_cart'] = [];
                unset($_SESSION['shop_coupon']);
                $_SESSION['shop_last_order'] = $created + ['phone' => (string)$_POST['customer_phone'], 'total' => $totals['total']];
                shop_redirect(['view' => 'track', 'placed' => '1']);
            } catch (RuntimeException $ex) {
                $errors['order'] = $ex->getMessage() === 'stock_error' ? 'stock_error' : 'coupon_invalid';
            }
        }
        $view = 'checkout';
    }
}
if ($view === 'track' && $ready && isset($_GET['order_number'], $_GET['phone'])) {
    $trackedOrder = shop_order_by_number_phone((string)$_GET['order_number'], (string)$_GET['phone']);
}
$openCart = !empty($_SESSION['shop_open_cart']);
unset($_SESSION['shop_open_cart']);
$flashMsg = $_SESSION['shop_flash'] ?? '';
unset($_SESSION['shop_flash']);

/* ----------------------------------------------------------------- layout */
function shop_page_start(string $title): void
{
    global $lang, $t, $dir, $view, $flashMsg, $openCart;
    $cartCount = shop_cart_count($_SESSION['shop_cart'] ?? []);
    $wishCount = count($_SESSION['shop_wishlist'] ?? []);
    ?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — Mechavision</title>
<link rel="icon" href="../../assets/img/logo.webp">
<link rel="stylesheet" href="../../assets/css/style.css">
<link rel="stylesheet" href="module.css">
</head>
<body data-flash="<?= e($flashMsg) ?>" data-open-cart="<?= $openCart ? '1' : '0' ?>">
<header class="shop-topbar"><div class="inner">
  <a class="shop-brand" href="<?= e(shop_url()) ?>"><img src="../../assets/img/logo.webp" alt="">MECHA<b>VISION</b></a>
  <nav class="shop-nav">
    <a href="../../index.php?lang=<?= e($lang) ?>" class="hide-sm"><?= e($t['home']) ?></a>
    <a href="<?= e(shop_url()) ?>" class="<?= $view === 'shop' || $view === 'product' ? 'on' : '' ?>"><?= e($t['shop']) ?></a>
    <a href="<?= e(shop_url(['view' => 'wishlist'])) ?>" class="<?= $view === 'wishlist' ? 'on' : '' ?> hide-sm">♥ <?= e($t['wishlist']) ?><?= $wishCount ? ' (' . $wishCount . ')' : '' ?></a>
    <a href="<?= e(shop_url(['view' => 'track'])) ?>" class="<?= $view === 'track' ? 'on' : '' ?> hide-sm"><?= e($t['track_order']) ?></a>
    <span class="langs">
      <?php foreach (['ku', 'ar', 'en'] as $l): ?>
      <a href="<?= e(shop_url(['view' => $view, 'lang' => $l])) ?>" class="<?= $lang === $l ? 'on' : '' ?>"><?= strtoupper($l) ?></a>
      <?php endforeach; ?>
    </span>
    <button type="button" class="cart-btn" data-open-cart>🛒 <?= e($t['cart']) ?>
      <?php if ($cartCount): ?><span class="cart-count"><?= $cartCount ?></span><?php endif; ?>
    </button>
  </nav>
</div></header>
<main class="shop-wrap">
<?php
}

function shop_page_end(array $drawerItems, array $drawerTotals): void
{
    global $t, $lang;
    ?>
</main>
<div class="drawer-backdrop" data-close-cart></div>
<aside class="cart-drawer" aria-label="<?= e($t['your_cart']) ?>">
  <h2><?= e($t['your_cart']) ?> <button type="button" class="drawer-close" data-close-cart>✕</button></h2>
  <div class="drawer-items">
    <?php if ($drawerItems === []): ?>
      <p style="color:var(--muted)"><?= e($t['cart_empty']) ?></p>
    <?php endif; ?>
    <?php foreach ($drawerItems as $it): ?>
    <div class="drawer-item">
      <div class="thumb"><?php if ($it['image_url']): ?><img src="<?= e($it['image_url']) ?>" alt=""><?php else: ?>◉<?php endif; ?></div>
      <div><b><?= e($it['name']) ?></b>
      <span><?= (int)$it['qty'] ?> × <?= e(shop_money((float)$it['price'], $t['currency'])) ?></span></div>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="drawer-foot">
    <div class="row"><span><?= e($t['subtotal']) ?></span><span><?= e(shop_money((float)$drawerTotals['subtotal'], $t['currency'])) ?></span></div>
    <a class="btn btn-red" style="text-align:center" href="<?= e(shop_url(['view' => 'checkout'])) ?>"><?= e($t['checkout']) ?></a>
    <a class="btn btn-ghost" style="text-align:center" href="<?= e(shop_url(['view' => 'cart'])) ?>"><?= e($t['your_cart']) ?></a>
  </div>
</aside>
<footer><div class="wrap">
  <a class="brand" href="../../index.php">MECHA<b>VISION</b></a>
  <p><?= e($t['secure_note']) ?></p>
</div></footer>
<script src="module.js"></script>
</body>
</html>
<?php
}

function shop_product_card(array $p): void
{
    global $t, $lang;
    $name = shop_local($p, 'name', $lang);
    $status = shop_stock_status((int)$p['stock'], (int)$p['low_stock_at']);
    $off = shop_discount_percent((float)$p['price'], (float)$p['compare_price']);
    $inWish = in_array((int)$p['id'], array_map('intval', $_SESSION['shop_wishlist'] ?? []), true);
    ?>
<article class="product-card">
  <div class="badges">
    <?php if ($off): ?><span class="pbadge sale">−<?= $off ?>%</span><?php endif; ?>
    <?php if (shop_is_new($p['created_at'] ?? null)): ?><span class="pbadge new"><?= e($t['new_badge']) ?></span><?php endif; ?>
    <?php if (!empty($p['is_featured'])): ?><span class="pbadge feat">★ <?= e($t['featured']) ?></span><?php endif; ?>
  </div>
  <a class="product-media" href="<?= e(shop_url(['view' => 'product', 'slug' => $p['slug']])) ?>">
    <?php if ($p['image_url']): ?><img src="<?= e($p['image_url']) ?>" alt="<?= e($name) ?>" loading="lazy">
    <?php else: ?><span class="eye-mark">◉</span><?php endif; ?>
  </a>
  <span class="cat"><?= e(shop_local(['name_ku' => $p['cat_ku'] ?? '', 'name_ar' => $p['cat_ar'] ?? '', 'name_en' => $p['cat_en'] ?? ''], 'name', $lang)) ?></span>
  <h3><a href="<?= e(shop_url(['view' => 'product', 'slug' => $p['slug']])) ?>"><?= e($name) ?></a></h3>
  <div class="stars"><?= e(shop_rating_stars((float)$p['rating_avg'])) ?>
    <span class="n"><?= number_format((float)$p['rating_avg'], 1) ?> (<?= (int)$p['rating_count'] ?>)</span></div>
  <p class="desc"><?= e(mb_substr(shop_local($p, 'desc', $lang), 0, 110)) ?></p>
  <div class="price-row">
    <span class="price"><?= e(shop_money((float)$p['price'])) ?> <span class="cur"><?= e($t['currency']) ?></span></span>
    <?php if ($off): ?><span class="was"><?= e(shop_money((float)$p['compare_price'])) ?></span>
    <span class="save"><?= e($t['you_save']) ?> <?= e(shop_money((float)$p['compare_price'] - (float)$p['price'], $t['currency'])) ?></span><?php endif; ?>
  </div>
  <p class="stock-line <?= e($status) ?>">
    <?= $status === 'out' ? e($t['out_of_stock']) : ($status === 'low' ? e($t['low_stock']) . ' — ' . (int)$p['stock'] . ' ' . e($t['left']) : '✓ ' . e($t['in_stock'])) ?>
  </p>
  <div class="card-actions">
    <form method="post"><?= csrf_field() ?>
      <input type="hidden" name="action" value="add_cart">
      <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
      <button class="btn btn-red" type="submit" <?= $status === 'out' ? 'disabled' : '' ?>><?= e($t['add_to_cart']) ?></button>
    </form>
    <form method="post"><?= csrf_field() ?>
      <input type="hidden" name="action" value="toggle_wishlist">
      <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
      <button class="wish-btn <?= $inWish ? 'on' : '' ?>" type="submit" title="<?= e($t['wishlist']) ?>"><?= $inWish ? '♥' : '♡' ?></button>
    </form>
  </div>
</article>
<?php
}

function shop_totals_box(array $totals, ?array $zone, bool $showCouponForm, string $backView): void
{
    global $t;
    ?>
<div class="totals">
  <div class="row"><span><?= e($t['subtotal']) ?></span><span><?= e(shop_money((float)$totals['subtotal'], $t['currency'])) ?></span></div>
  <?php if ($totals['discount'] > 0): ?>
  <div class="row"><span><?= e($t['discount']) ?> (<?= e($_SESSION['shop_coupon'] ?? '') ?>)</span>
    <span class="neg">−<?= e(shop_money((float)$totals['discount'], $t['currency'])) ?></span></div>
  <?php endif; ?>
  <div class="row"><span><?= e($t['shipping']) ?><?= $zone ? ' · ' . e(shop_eta_label($zone, $t['days'])) : '' ?></span>
    <span data-shipping-preview data-currency="<?= e($t['currency']) ?>" data-free-label="<?= e($t['free']) ?>"
      data-after-discount="<?= e((string)($totals['subtotal'] - $totals['discount'])) ?>">
      <?= $totals['shipping'] <= 0 ? e($t['free']) : e(shop_money((float)$totals['shipping'], $t['currency'])) ?></span></div>
  <?php if ($totals['tax'] > 0): ?>
  <div class="row"><span><?= e($t['tax']) ?></span><span><?= e(shop_money((float)$totals['tax'], $t['currency'])) ?></span></div>
  <?php endif; ?>
  <div class="row grand"><span><?= e($t['total']) ?></span>
    <span data-total-preview data-base-total="<?= e((string)($totals['total'] - $totals['shipping'])) ?>"><?= e(shop_money((float)$totals['total'], $t['currency'])) ?></span></div>
  <?php if ($showCouponForm): ?>
    <?php if (!empty($_SESSION['shop_coupon'])): ?>
    <form method="post" class="coupon-row"><?= csrf_field() ?>
      <input type="hidden" name="action" value="remove_coupon">
      <input type="text" value="<?= e($_SESSION['shop_coupon']) ?>" readonly aria-label="<?= e($t['coupon']) ?>">
      <button class="btn btn-ghost" type="submit"><?= e($t['remove']) ?></button>
    </form>
    <?php else: ?>
    <form method="post" class="coupon-row"><?= csrf_field() ?>
      <input type="hidden" name="action" value="apply_coupon">
      <input type="hidden" name="back_view" value="<?= e($backView) ?>">
      <input type="text" name="coupon_code" placeholder="<?= e($t['coupon']) ?>" aria-label="<?= e($t['coupon']) ?>">
      <button class="btn btn-ghost" type="submit"><?= e($t['apply_coupon']) ?></button>
    </form>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php
}

/* ------------------------------------------------------------- page data */
$drawerItems = $ready ? shop_cart_detailed($_SESSION['shop_cart'], $lang) : [];
$drawerTotals = shop_order_totals($drawerItems, null, null, 0);
$coupon = $ready && !empty($_SESSION['shop_coupon']) ? shop_coupon_by_code((string)$_SESSION['shop_coupon']) : null;
$taxRate = $ready ? shop_default_tax_rate() : 0.0;

if (!$ready) {
    shop_page_start($t['shop']);
    echo '<div class="empty-box"><span class="big">◉</span><h2>' . e($t['tables_missing']) . '</h2><p>'
        . e($t['tables_missing_hint']) . '</p></div>';
    shop_page_end([], $drawerTotals);
    exit;
}

/* ================================================================ SHOP == */
if ($view === 'shop') {
    $f = shop_filter_params($_GET);
    $categories = shop_categories();
    $result = shop_products($f, $lang);
    $pg = $result['pagination'];
    shop_page_start($t['shop']);
    ?>
<div class="shop-head">
  <p class="kicker">◉ MECHAVISION</p>
  <h1><?= e($t['shop_title']) ?></h1>
  <p><?= e($t['shop_sub']) ?></p>
</div>
<nav class="cat-chips">
  <a href="<?= e(shop_url()) ?>" class="<?= $f['category'] === '' ? 'on' : '' ?>"><?= e($t['all_categories']) ?></a>
  <?php foreach ($categories as $c): ?>
  <a href="<?= e(shop_url(['category' => $c['slug']])) ?>" class="<?= $f['category'] === $c['slug'] ? 'on' : '' ?>">
    <?= e($c['icon']) ?> <?= e(shop_local($c, 'name', $lang)) ?> <span class="n">(<?= (int)$c['product_count'] ?>)</span></a>
  <?php endforeach; ?>
</nav>
<form class="filter-bar" method="get" data-filter-form>
  <input type="hidden" name="lang" value="<?= e($lang) ?>">
  <?php if ($f['category'] !== ''): ?><input type="hidden" name="category" value="<?= e($f['category']) ?>"><?php endif; ?>
  <div class="field grow"><label for="q"><?= e($t['search']) ?></label>
    <input id="q" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e($t['search_ph']) ?>"></div>
  <div class="field"><label for="sort"><?= e($t['sort']) ?></label>
    <select id="sort" name="sort">
      <?php foreach (['new' => 'sort_new', 'price_asc' => 'sort_price_asc', 'price_desc' => 'sort_price_desc',
                      'rating' => 'sort_rating', 'popular' => 'sort_popular', 'name' => 'sort_name'] as $k => $label): ?>
      <option value="<?= e($k) ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= e($t[$label]) ?></option>
      <?php endforeach; ?>
    </select></div>
  <div class="field"><label for="min"><?= e($t['min_price']) ?></label>
    <input id="min" type="number" name="min" min="0" value="<?= $f['min'] !== null ? e((string)$f['min']) : '' ?>"></div>
  <div class="field"><label for="max"><?= e($t['max_price']) ?></label>
    <input id="max" type="number" name="max" min="0" value="<?= $f['max'] !== null ? e((string)$f['max']) : '' ?>"></div>
  <div class="field"><label for="per_page"><?= e($t['per_page']) ?></label>
    <select id="per_page" name="per_page">
      <?php foreach ([12, 24, 48] as $n): ?><option value="<?= $n ?>" <?= $f['per_page'] === $n ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
    </select></div>
  <label class="check"><input type="checkbox" name="in_stock" value="1" <?= $f['in_stock'] ? 'checked' : '' ?>> <?= e($t['in_stock_only']) ?></label>
  <label class="check"><input type="checkbox" name="on_sale" value="1" <?= $f['on_sale'] ? 'checked' : '' ?>> <?= e($t['on_sale_only']) ?></label>
  <button class="btn btn-red" type="submit"><?= e($t['apply']) ?></button>
  <a class="btn btn-ghost" href="<?= e(shop_url()) ?>"><?= e($t['clear_filters']) ?></a>
</form>
<p class="results-line"><?= $pg['from'] ?>–<?= $pg['to'] ?> / <?= $pg['total'] ?> <?= e($t['results']) ?></p>
<?php if ($result['rows'] === []): ?>
  <div class="empty-box"><span class="big">◉</span><p><?= e($t['no_products']) ?></p>
  <p style="margin-top:16px"><a class="btn btn-ghost" href="<?= e(shop_url()) ?>"><?= e($t['clear_filters']) ?></a></p></div>
<?php else: ?>
<div class="product-grid">
  <?php foreach ($result['rows'] as $p) {
      shop_product_card($p);
  } ?>
</div>
<?php if ($pg['pages'] > 1): ?>
<nav class="pagination">
  <?php $base = array_filter(['category' => $f['category'], 'q' => $f['q'], 'sort' => $f['sort'],
      'min' => $f['min'], 'max' => $f['max'], 'in_stock' => $f['in_stock'] ? 1 : null,
      'on_sale' => $f['on_sale'] ? 1 : null, 'per_page' => $f['per_page']], fn($v) => $v !== null && $v !== ''); ?>
  <?php if ($pg['has_prev']): ?><a href="<?= e(shop_url($base + ['page' => $pg['page'] - 1])) ?>">‹ <?= e($t['prev']) ?></a><?php endif; ?>
  <?php for ($i = 1; $i <= $pg['pages']; $i++): ?>
    <?php if ($i === $pg['page']): ?><span class="on"><?= $i ?></span>
    <?php elseif (abs($i - $pg['page']) <= 2 || $i === 1 || $i === $pg['pages']): ?>
      <a href="<?= e(shop_url($base + ['page' => $i])) ?>"><?= $i ?></a>
    <?php elseif (abs($i - $pg['page']) === 3): ?><span>…</span><?php endif; ?>
  <?php endfor; ?>
  <?php if ($pg['has_next']): ?><a href="<?= e(shop_url($base + ['page' => $pg['page'] + 1])) ?>"><?= e($t['next']) ?> ›</a><?php endif; ?>
</nav>
<?php endif; endif; ?>
<?php
    shop_page_end($drawerItems, $drawerTotals);
    exit;
}

/* ============================================================= PRODUCT == */
if ($view === 'product') {
    $p = shop_product_by_slug((string)($_GET['slug'] ?? ''));
    if ($p === null) {
        shop_page_start($t['product']);
        echo '<div class="empty-box"><span class="big">◉</span><p>' . e($t['no_products']) . '</p>'
            . '<p style="margin-top:16px"><a class="btn btn-red" href="' . e(shop_url()) . '">' . e($t['continue_shopping']) . '</a></p></div>';
        shop_page_end($drawerItems, $drawerTotals);
        exit;
    }
    $name = shop_local($p, 'name', $lang);
    $status = shop_stock_status((int)$p['stock'], (int)$p['low_stock_at']);
    $off = shop_discount_percent((float)$p['price'], (float)$p['compare_price']);
    $gallery = shop_gallery_list($p['gallery'] ?? '', (string)$p['image_url']);
    $reviews = shop_reviews_for((int)$p['id']);
    $related = shop_related_products($p);
    $inWish = in_array((int)$p['id'], array_map('intval', $_SESSION['shop_wishlist']), true);
    shop_page_start($name);
    ?>
<p class="results-line"><a href="<?= e(shop_url()) ?>"><?= e($t['shop']) ?></a> /
  <a href="<?= e(shop_url(['category' => $p['category_slug'] ?? ''])) ?>"><?= e(shop_local(['name_ku' => $p['cat_ku'], 'name_ar' => $p['cat_ar'], 'name_en' => $p['cat_en']], 'name', $lang)) ?></a>
  / <?= e($name) ?></p>
<div class="detail-grid">
  <div>
    <div class="gallery-main" title="<?= e($t['zoom_hint']) ?>">
      <?php if ($gallery): ?><img src="<?= e($gallery[0]) ?>" alt="<?= e($name) ?>">
      <?php else: ?><span class="eye-mark">◉</span><?php endif; ?>
    </div>
    <?php if (count($gallery) > 1): ?>
    <div class="gallery-thumbs">
      <?php foreach ($gallery as $i => $url): ?>
      <button type="button" class="<?= $i === 0 ? 'on' : '' ?>" data-full="<?= e($url) ?>"><img src="<?= e($url) ?>" alt=""></button>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="detail-info">
    <span class="cat"><?= e($p['brand']) ?> · <?= e($t['sku']) ?>: <?= e($p['sku']) ?></span>
    <h1><?= e($name) ?></h1>
    <div class="stars"><?= e(shop_rating_stars((float)$p['rating_avg'])) ?>
      <span class="n"><?= number_format((float)$p['rating_avg'], 1) ?> · <?= (int)$p['rating_count'] ?> <?= e($t['reviews']) ?>
      · <?= (int)$p['sold_count'] ?> <?= e($t['sort_popular']) ?></span></div>
    <div class="price-row">
      <span class="price" style="font-size:2rem"><?= e(shop_money((float)$p['price'])) ?> <span class="cur"><?= e($t['currency']) ?></span></span>
      <?php if ($off): ?><span class="was"><?= e(shop_money((float)$p['compare_price'])) ?></span>
      <span class="save">−<?= $off ?>% · <?= e($t['you_save']) ?> <?= e(shop_money((float)$p['compare_price'] - (float)$p['price'], $t['currency'])) ?></span><?php endif; ?>
    </div>
    <p class="stock-line <?= e($status) ?>">
      <?= $status === 'out' ? e($t['out_of_stock']) : ($status === 'low' ? e($t['low_stock']) . ' — ' . (int)$p['stock'] . ' ' . e($t['left']) : '✓ ' . e($t['in_stock']) . ' (' . (int)$p['stock'] . ')') ?>
    </p>
    <p style="color:var(--silver)"><?= nl2br(e(shop_local($p, 'desc', $lang))) ?></p>
    <table class="meta-table">
      <tr><td><?= e($t['brand']) ?></td><td><?= e($p['brand']) ?></td></tr>
      <tr><td><?= e($t['sku']) ?></td><td><?= e($p['sku']) ?></td></tr>
      <?php if (trim((string)$p['specs']) !== ''): ?><tr><td><?= e($t['specs']) ?></td><td><?= e($p['specs']) ?></td></tr><?php endif; ?>
      <tr><td><?= e($t['secure_note']) ?></td><td>✓</td></tr>
    </table>
    <form method="post" class="buy-row"><?= csrf_field() ?>
      <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
      <input type="hidden" name="back_view" value="product">
      <input type="hidden" name="back_slug" value="<?= e($p['slug']) ?>">
      <span class="qty-picker">
        <button type="button" data-step="-1" aria-label="-">−</button>
        <input type="number" name="qty" value="1" min="1" max="<?= max(1, min(99, (int)$p['stock'])) ?>" aria-label="<?= e($t['quantity']) ?>">
        <button type="button" data-step="1" aria-label="+">+</button>
      </span>
      <button class="btn btn-red" type="submit" name="action" value="add_cart" <?= $status === 'out' ? 'disabled' : '' ?>><?= e($t['add_to_cart']) ?></button>
      <button class="btn btn-ghost" type="submit" name="action" value="buy_now" <?= $status === 'out' ? 'disabled' : '' ?>><?= e($t['buy_now']) ?></button>
    </form>
    <form method="post"><?= csrf_field() ?>
      <input type="hidden" name="action" value="toggle_wishlist">
      <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
      <input type="hidden" name="back_view" value="product">
      <input type="hidden" name="back_slug" value="<?= e($p['slug']) ?>">
      <button class="mini-btn" type="submit"><?= $inWish ? '♥ ' . e($t['in_wishlist']) : '♡ ' . e($t['add_wishlist']) ?></button>
    </form>
  </div>
</div>

<section class="panel">
  <h2><?= e($t['reviews']) ?> (<?= count($reviews) ?>)</h2>
  <?php if ($reviews === []): ?><p style="color:var(--muted)"><?= e($t['no_reviews']) ?></p><?php endif; ?>
  <?php foreach ($reviews as $r): ?>
  <div class="review">
    <div class="review-head"><b><?= e($r['author_name']) ?></b>
      <span class="stars"><?= e(shop_rating_stars((float)$r['rating'])) ?></span>
      <?php if (!empty($r['is_verified'])): ?><span class="verified">✓ <?= e($t['verified_buyer']) ?></span><?php endif; ?>
      <span style="color:var(--muted);font-size:.85rem"><?= e(substr((string)$r['created_at'], 0, 10)) ?></span>
    </div>
    <?php if (trim((string)$r['title']) !== ''): ?><p><b><?= e($r['title']) ?></b></p><?php endif; ?>
    <p><?= nl2br(e((string)$r['body'])) ?></p>
    <form method="post" style="margin-top:10px"><?= csrf_field() ?>
      <input type="hidden" name="action" value="helpful">
      <input type="hidden" name="review_id" value="<?= (int)$r['id'] ?>">
      <input type="hidden" name="back_slug" value="<?= e($p['slug']) ?>">
      <button class="helpful-btn" type="submit">👍 <?= e($t['mark_helpful']) ?> (<?= (int)$r['helpful_count'] ?>)</button>
    </form>
  </div>
  <?php endforeach; ?>
  <h2 style="margin-top:34px"><?= e($t['write_review']) ?></h2>
  <form method="post"><?= csrf_field() ?>
    <input type="hidden" name="action" value="add_review">
    <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
    <div class="form-grid">
      <div class="field"><label><?= e($t['your_name']) ?> *</label>
        <input type="text" name="author_name" value="<?= e($old['author_name'] ?? '') ?>" required>
        <?php if (isset($errors['author_name'])): ?><span class="err"><?= e($t['required']) ?></span><?php endif; ?></div>
      <div class="field"><label><?= e($t['your_email']) ?></label>
        <input type="email" name="author_email" value="<?= e($old['author_email'] ?? '') ?>">
        <?php if (isset($errors['author_email'])): ?><span class="err"><?= e($t['invalid_email']) ?></span><?php endif; ?></div>
      <div class="field"><label><?= e($t['rating']) ?> *</label>
        <input type="hidden" name="rating" value="<?= e((string)($old['rating'] ?? 5)) ?>">
        <div class="star-input"><?php for ($i = 1; $i <= 5; $i++): ?><button type="button" aria-label="<?= $i ?> <?= e($t['stars']) ?>">★</button><?php endfor; ?></div>
      </div>
      <div class="field"><label><?= e($t['review_title']) ?></label>
        <input type="text" name="title" value="<?= e($old['title'] ?? '') ?>"></div>
      <div class="field full"><label><?= e($t['review_body']) ?> *</label>
        <textarea name="body" rows="4" required><?= e($old['body'] ?? '') ?></textarea>
        <?php if (isset($errors['body'])): ?><span class="err"><?= e($t['required']) ?></span><?php endif; ?></div>
    </div>
    <button class="btn btn-red" type="submit"><?= e($t['submit_review']) ?></button>
  </form>
</section>

<?php if ($related): ?>
<section style="margin-top:44px"><h2 style="margin-bottom:20px"><?= e($t['related']) ?></h2>
<div class="product-grid"><?php foreach ($related as $r) {
    $r += ['cat_ku' => '', 'cat_ar' => '', 'cat_en' => ''];
    shop_product_card($r);
} ?></div></section>
<?php endif; ?>
<div class="lightbox"><img src="" alt=""></div>
<?php
    shop_page_end($drawerItems, $drawerTotals);
    exit;
}

/* ================================================================ CART == */
if ($view === 'cart') {
    $items = $drawerItems;
    $totals = shop_order_totals($items, $coupon, null, $taxRate);
    shop_page_start($t['your_cart']);
    ?>
<div class="shop-head"><p class="kicker">◉ MECHAVISION</p><h1><?= e($t['your_cart']) ?></h1></div>
<?php if ($items === []): ?>
  <div class="empty-box"><span class="big">🛒</span><p><?= e($t['cart_empty']) ?></p>
  <p style="margin-top:16px"><a class="btn btn-red" href="<?= e(shop_url()) ?>"><?= e($t['continue_shopping']) ?></a></p></div>
<?php else: ?>
<form method="post"><?= csrf_field() ?>
  <input type="hidden" name="action" value="update_cart">
  <div class="table-scroll"><table class="cart-table">
    <tr><th><?= e($t['product']) ?></th><th><?= e($t['unit_price']) ?></th><th><?= e($t['quantity']) ?></th>
        <th><?= e($t['line_total']) ?></th><th></th></tr>
    <?php foreach ($items as $it): ?>
    <tr data-line-price="<?= e((string)$it['price']) ?>">
      <td><a class="cart-item-name" href="<?= e(shop_url(['view' => 'product', 'slug' => $it['slug']])) ?>"><?= e($it['name']) ?></a>
        <div class="cart-item-sku"><?= e($t['sku']) ?>: <?= e($it['sku']) ?></div></td>
      <td><?= e(shop_money((float)$it['price'], $t['currency'])) ?></td>
      <td><span class="qty-picker">
        <button type="button" data-step="-1">−</button>
        <input type="number" name="qty[<?= (int)$it['product_id'] ?>]" value="<?= (int)$it['qty'] ?>"
               min="0" max="<?= max(1, min(99, (int)$it['stock'])) ?>" aria-label="<?= e($t['quantity']) ?>">
        <button type="button" data-step="1">+</button></span></td>
      <td><span data-line-total><?= e(shop_money((float)$it['line_total'])) ?></span> <?= e($t['currency']) ?></td>
      <td><button class="mini-btn danger" type="submit" form="remove-<?= (int)$it['product_id'] ?>"><?= e($t['remove']) ?></button></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:20px">
    <button class="btn btn-ghost" type="submit"><?= e($t['update_cart']) ?></button>
    <a class="btn btn-ghost" href="<?= e(shop_url()) ?>"><?= e($t['continue_shopping']) ?></a>
  </div>
</form>
<?php foreach ($items as $it): ?>
<form method="post" id="remove-<?= (int)$it['product_id'] ?>" data-confirm="<?= e($t['confirm_delete']) ?>"><?= csrf_field() ?>
  <input type="hidden" name="action" value="remove_item">
  <input type="hidden" name="product_id" value="<?= (int)$it['product_id'] ?>">
</form>
<?php endforeach; ?>
<?php shop_totals_box($totals, null, true, 'cart'); ?>
<div style="text-align:end;margin-top:22px">
  <a class="btn btn-red" href="<?= e(shop_url(['view' => 'checkout'])) ?>"><?= e($t['checkout']) ?> ←</a>
</div>
<?php endif; ?>
<?php
    shop_page_end($drawerItems, $drawerTotals);
    exit;
}

/* ============================================================ CHECKOUT == */
if ($view === 'checkout') {
    $items = $drawerItems;
    if ($items === []) {
        shop_flash($t['cart_empty']);
        shop_redirect(['view' => 'shop']);
    }
    $zones = shop_zones();
    $selectedZoneId = (int)($old['shipping_zone_id'] ?? ($_GET['zone'] ?? ($zones[0]['id'] ?? 0)));
    $zone = shop_zone_by_id($selectedZoneId) ?? ($zones[0] ?? null);
    $totals = shop_order_totals($items, $coupon, $zone, $taxRate);
    shop_page_start($t['checkout_title']);
    ?>
<div class="shop-head"><p class="kicker">◉ MECHAVISION</p><h1><?= e($t['checkout_title']) ?></h1>
<p><?= e($t['secure_note']) ?></p></div>
<?php if (isset($errors['order'])): ?><div class="alert err"><?= e($t[$errors['order']]) ?></div><?php endif; ?>
<?php if (isset($errors['coupon'])): ?><div class="alert err"><?= e($t['coupon_invalid']) ?></div><?php endif; ?>
<div class="checkout-grid">
<form method="post" class="panel" style="margin-top:0" data-toast-submit="<?= e($t['place_order']) ?>…"><?= csrf_field() ?>
  <input type="hidden" name="action" value="place_order">
  <h2><?= e($t['billing']) ?></h2>
  <div class="form-grid">
    <div class="field"><label><?= e($t['full_name']) ?> *</label>
      <input type="text" name="customer_name" value="<?= e($old['customer_name'] ?? '') ?>" required
             class="<?= isset($errors['customer_name']) ? 'bad' : '' ?>">
      <?php if (isset($errors['customer_name'])): ?><span class="err"><?= e($t['required']) ?></span><?php endif; ?></div>
    <div class="field"><label><?= e($t['phone']) ?> *</label>
      <input type="tel" name="customer_phone" value="<?= e($old['customer_phone'] ?? '') ?>" placeholder="0750 000 0000" required
             class="<?= isset($errors['customer_phone']) ? 'bad' : '' ?>">
      <?php if (isset($errors['customer_phone'])): ?><span class="err"><?= e($t['invalid_phone']) ?></span><?php endif; ?></div>
    <div class="field"><label><?= e($t['your_email']) ?></label>
      <input type="email" name="customer_email" value="<?= e($old['customer_email'] ?? '') ?>"
             class="<?= isset($errors['customer_email']) ? 'bad' : '' ?>">
      <?php if (isset($errors['customer_email'])): ?><span class="err"><?= e($t['invalid_email']) ?></span><?php endif; ?></div>
    <div class="field"><label><?= e($t['city']) ?> *</label>
      <input type="text" name="city" value="<?= e($old['city'] ?? '') ?>" required
             class="<?= isset($errors['city']) ? 'bad' : '' ?>">
      <?php if (isset($errors['city'])): ?><span class="err"><?= e($t['required']) ?></span><?php endif; ?></div>
    <div class="field full"><label><?= e($t['address']) ?> *</label>
      <textarea name="address" rows="2" required class="<?= isset($errors['address']) ? 'bad' : '' ?>"><?= e($old['address'] ?? '') ?></textarea>
      <?php if (isset($errors['address'])): ?><span class="err"><?= e($t['required']) ?></span><?php endif; ?></div>
    <div class="field full"><label><?= e($t['shipping_zone']) ?> *</label>
      <select name="shipping_zone_id" required>
        <?php foreach ($zones as $z): ?>
        <option value="<?= (int)$z['id'] ?>" data-fee="<?= e((string)$z['flat_fee']) ?>"
                data-free-over="<?= e((string)$z['free_over']) ?>"
                <?= $zone && (int)$z['id'] === (int)$zone['id'] ? 'selected' : '' ?>>
          <?= e(shop_local($z, 'name', $lang)) ?> — <?= e(shop_money((float)$z['flat_fee'], $t['currency'])) ?>
          · <?= e(shop_eta_label($z, $t['days'])) ?>
          <?php if ((float)$z['free_over'] > 0): ?>· <?= e($t['free_shipping_over']) ?> <?= e(shop_money((float)$z['free_over'], $t['currency'])) ?><?php endif; ?>
        </option>
        <?php endforeach; ?>
      </select>
      <?php if (isset($errors['shipping_zone_id'])): ?><span class="err"><?= e($t['required']) ?></span><?php endif; ?></div>
    <div class="field full"><label><?= e($t['payment_method']) ?></label>
      <div class="pay-options">
        <?php foreach (['cod' => 'pay_cod', 'card' => 'pay_card', 'bank' => 'pay_bank'] as $k => $label): ?>
        <label><input type="radio" name="payment_method" value="<?= e($k) ?>"
          <?= ($old['payment_method'] ?? 'cod') === $k ? 'checked' : '' ?>> <?= e($t[$label]) ?></label>
        <?php endforeach; ?>
      </div></div>
    <div class="field full"><label><?= e($t['notes']) ?></label>
      <textarea name="notes" rows="2"><?= e($old['notes'] ?? '') ?></textarea></div>
  </div>
  <button class="btn btn-red" type="submit" style="width:100%;text-align:center"><?= e($t['place_order']) ?></button>
</form>
<aside class="panel" style="margin-top:0">
  <h2><?= e($t['order_summary']) ?></h2>
  <?php foreach ($items as $it): ?>
  <div style="display:flex;justify-content:space-between;gap:14px;padding:9px 0;border-bottom:1px dashed #26262e">
    <span><?= e($it['name']) ?> <span style="color:var(--muted)">× <?= (int)$it['qty'] ?></span></span>
    <b><?= e(shop_money((float)$it['line_total'], $t['currency'])) ?></b>
  </div>
  <?php endforeach; ?>
  <?php shop_totals_box($totals, $zone, true, 'checkout'); ?>
  <p style="color:var(--muted);font-size:.9rem;margin-top:16px"><?= e($t['secure_note']) ?></p>
</aside>
</div>
<?php
    shop_page_end($drawerItems, $drawerTotals);
    exit;
}

/* ============================================================ WISHLIST == */
if ($view === 'wishlist') {
    $products = shop_wishlist_products($_SESSION['shop_wishlist']);
    shop_page_start($t['wishlist']);
    ?>
<div class="shop-head"><p class="kicker">♥ MECHAVISION</p><h1><?= e($t['wishlist']) ?></h1></div>
<?php if ($products === []): ?>
  <div class="empty-box"><span class="big">♡</span><p><?= e($t['wishlist_empty']) ?></p>
  <p style="margin-top:16px"><a class="btn btn-red" href="<?= e(shop_url()) ?>"><?= e($t['continue_shopping']) ?></a></p></div>
<?php else: ?>
<div class="product-grid">
  <?php foreach ($products as $p) {
      $p += ['cat_ku' => '', 'cat_ar' => '', 'cat_en' => ''];
      shop_product_card($p);
  } ?>
</div>
<?php endif; ?>
<?php
    shop_page_end($drawerItems, $drawerTotals);
    exit;
}

/* =============================================================== TRACK == */
$last = $_SESSION['shop_last_order'] ?? null;
shop_page_start($t['track_order']);
?>
<?php if (!empty($_GET['placed']) && $last): ?>
<div class="panel order-success" style="margin-top:0">
  <div class="tick">✓</div>
  <h1><?= e($t['order_placed']) ?></h1>
  <p style="color:var(--muted);margin:12px 0"><?= e($t['order_number']) ?></p>
  <p class="order-number" data-copy="<?= e($last['order_number']) ?>" title="copy"><?= e($last['order_number']) ?></p>
  <p style="color:var(--silver);margin-top:14px"><?= e($t['total']) ?>:
    <b><?= e(shop_money((float)$last['total'], $t['currency'])) ?></b></p>
  <p style="color:var(--muted);margin-top:8px"><?= e($t['order_thanks']) ?></p>
  <p style="margin-top:22px"><a class="btn btn-red" href="<?= e(shop_url()) ?>"><?= e($t['continue_shopping']) ?></a></p>
</div>
<?php endif; ?>
<div class="shop-head" style="margin-top:<?= !empty($_GET['placed']) ? '44px' : '0' ?>">
  <p class="kicker">◉ MECHAVISION</p><h1><?= e($t['track_order']) ?></h1><p><?= e($t['track_hint']) ?></p>
</div>
<form method="get" class="panel" style="max-width:640px;margin-inline:auto">
  <input type="hidden" name="lang" value="<?= e($lang) ?>">
  <input type="hidden" name="view" value="track">
  <div class="form-grid">
    <div class="field"><label><?= e($t['order_number']) ?></label>
      <input type="text" name="order_number" value="<?= e($_GET['order_number'] ?? ($last['order_number'] ?? '')) ?>"
             placeholder="MV-20261230-00001" required></div>
    <div class="field"><label><?= e($t['phone']) ?></label>
      <input type="tel" name="phone" value="<?= e($_GET['phone'] ?? ($last['phone'] ?? '')) ?>" required></div>
  </div>
  <button class="btn btn-red" type="submit"><?= e($t['track']) ?></button>
</form>
<?php if (isset($_GET['order_number'], $_GET['phone']) && $trackedOrder === null): ?>
  <div class="alert err" style="max-width:640px;margin:22px auto 0"><?= e($t['order_not_found']) ?></div>
<?php endif; ?>
<?php if ($trackedOrder): ?>
<?php $steps = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];
      $currentIdx = array_search($trackedOrder['status'], $steps, true); ?>
<section class="panel">
  <h2><?= e($t['order_number']) ?>: <?= e($trackedOrder['order_number']) ?>
    <span class="status-pill status-<?= e($trackedOrder['status']) ?>"><?= e($t['status_' . $trackedOrder['status']]) ?></span></h2>
  <?php if ($currentIdx !== false): ?>
  <div class="timeline-steps">
    <?php foreach ($steps as $i => $s): ?>
    <span class="<?= $i < $currentIdx ? 'done' : ($i === $currentIdx ? 'now' : '') ?>"><?= e($t['status_' . $s]) ?></span>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <table class="meta-table">
    <tr><td><?= e($t['customer']) ?></td><td><?= e($trackedOrder['customer_name']) ?> · <?= e($trackedOrder['city']) ?></td></tr>
    <tr><td><?= e($t['shipping_zone']) ?></td>
        <td><?= e(shop_local(['name_ku' => $trackedOrder['zone_ku'] ?? '', 'name_ar' => $trackedOrder['zone_ar'] ?? '', 'name_en' => $trackedOrder['zone_en'] ?? ''], 'name', $lang)) ?>
            · <?= e($t['delivery_estimate']) ?>: <?= e(shop_eta_label($trackedOrder, $t['days'])) ?></td></tr>
    <tr><td><?= e($t['payment_method']) ?></td><td><?= e($t['pay_' . $trackedOrder['payment_method']] ?? $trackedOrder['payment_method']) ?>
        · <?= e($t['pay_' . $trackedOrder['payment_status']] ?? $trackedOrder['payment_status']) ?></td></tr>
    <tr><td><?= e($t['date']) ?></td><td><?= e((string)$trackedOrder['created_at']) ?></td></tr>
  </table>
  <div class="table-scroll"><table class="cart-table">
    <tr><th><?= e($t['product']) ?></th><th><?= e($t['qty']) ?></th><th><?= e($t['line_total']) ?></th></tr>
    <?php foreach (shop_order_items((int)$trackedOrder['id']) as $it): ?>
    <tr><td><?= e($it['name_snapshot']) ?> <span class="cart-item-sku">(<?= e($it['sku']) ?>)</span></td>
        <td><?= (int)$it['qty'] ?></td>
        <td><?= e(shop_money((float)$it['line_total'], $t['currency'])) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?php shop_totals_box([
      'subtotal' => (float)$trackedOrder['subtotal'], 'discount' => (float)$trackedOrder['discount'],
      'shipping' => (float)$trackedOrder['shipping_fee'], 'tax' => (float)$trackedOrder['tax_amount'],
      'total' => (float)$trackedOrder['total'],
  ], null, false, 'track'); ?>
  <?php if ($trackedOrder['status'] === 'delivered'): ?>
  <h2 style="margin-top:36px"><?= e($t['request_return']) ?></h2>
  <form method="post"><?= csrf_field() ?>
    <input type="hidden" name="action" value="request_return">
    <input type="hidden" name="order_number" value="<?= e($trackedOrder['order_number']) ?>">
    <input type="hidden" name="phone" value="<?= e($_GET['phone'] ?? '') ?>">
    <div class="field"><label><?= e($t['return_reason']) ?> *</label>
      <textarea name="reason" rows="3" required></textarea></div>
    <button class="btn btn-ghost" type="submit"><?= e($t['request_return']) ?></button>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php
shop_page_end($drawerItems, $drawerTotals);
