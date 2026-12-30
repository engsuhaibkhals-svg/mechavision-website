<?php
/**
 * Commerce module tests — CLI only:  php tests.php
 * Real assertions over the pure functions in lib.php (no database needed).
 * Prints PASS/FAIL per check and exits 0 only when everything passes.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require_once __DIR__ . '/lib.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $cond): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "PASS  $name\n";
    } else {
        $fail++;
        echo "FAIL  $name\n";
    }
}
function eq(string $name, $got, $want): void
{
    $shown = is_array($got) ? 'array(' . count($got) . ')' : var_export($got, true);
    check($name . ' (got ' . $shown . ')', $got === $want);
}
function feq(string $name, float $got, float $want): void
{
    check($name . " (got $got, want $want)", abs($got - $want) < 0.001);
}

/* money */
feq('round money', shop_round_money(1234.567), 1234.57);
feq('round money clamps negative', shop_round_money(-50), 0.0);
eq('money format whole', shop_money(185000), '185,000 IQD');
eq('money format no currency', shop_money(5000, ''), '5,000');
eq('discount percent', shop_discount_percent(80000, 100000), 20);
eq('discount percent none', shop_discount_percent(100000, 100000), 0);
eq('discount percent no compare', shop_discount_percent(100000, 0), 0);
feq('margin percent', shop_margin_percent(100000, 62000), 38.0);
feq('margin zero price', shop_margin_percent(0, 10), 0.0);

/* cart */
eq('clamp qty to stock', shop_clamp_qty(10, 4), 4);
eq('clamp qty zero', shop_clamp_qty(0, 4), 0);
eq('clamp qty cap 99', shop_clamp_qty(500, 500), 99);
$cart = shop_cart_add([], 1, 2, 10);
eq('cart add', $cart, [1 => 2]);
$cart = shop_cart_add($cart, 1, 3, 10);
eq('cart add accumulates', $cart, [1 => 5]);
$cart = shop_cart_add($cart, 2, 99, 3);
eq('cart add clamps to stock', $cart[2], 3);
eq('cart count', shop_cart_count($cart), 8);
$cart = shop_cart_set($cart, 1, 1, 10);
eq('cart set', $cart[1], 1);
$cart = shop_cart_set($cart, 1, 0, 10);
check('cart set zero removes', !isset($cart[1]));
eq('cart remove', shop_cart_remove([5 => 2, 6 => 1], 5), [6 => 1]);
$items = [
    ['product_id' => 1, 'price' => 100000, 'qty' => 2, 'category_id' => 2],
    ['product_id' => 2, 'price' => 25000, 'qty' => 4, 'category_id' => 5],
];
feq('cart subtotal', shop_cart_subtotal($items), 300000);
feq('eligible subtotal category', shop_eligible_subtotal($items, 2), 200000);
feq('eligible subtotal all', shop_eligible_subtotal($items, null), 300000);
[$ids, $added] = shop_wishlist_toggle([1, 2], 3);
check('wishlist add', $added && $ids === [1, 2, 3]);
[$ids, $added] = shop_wishlist_toggle($ids, 2);
check('wishlist remove', !$added && $ids === [1, 3]);

/* coupon */
$now = '2026-12-30 12:00:00';
$coupon = ['is_active' => 1, 'type' => 'percent', 'value' => 10, 'min_subtotal' => 50000,
    'max_discount' => 40000, 'usage_limit' => 0, 'used_count' => 0,
    'starts_at' => null, 'expires_at' => '2027-12-31 23:59:59', 'category_id' => null, 'free_shipping' => 0];
eq('coupon ok', shop_coupon_check($coupon, 300000, $now), [true, '']);
eq('coupon missing', shop_coupon_check(null, 300000, $now)[1], 'not_found');
eq('coupon min subtotal', shop_coupon_check($coupon, 40000, $now)[1], 'min_subtotal');
$expired = $coupon;
$expired['expires_at'] = '2026-01-01 00:00:00';
eq('coupon expired', shop_coupon_check($expired, 300000, $now)[1], 'expired');
$usedUp = $coupon;
$usedUp['usage_limit'] = 5;
$usedUp['used_count'] = 5;
eq('coupon used up', shop_coupon_check($usedUp, 300000, $now)[1], 'used_up');
$inactive = $coupon;
$inactive['is_active'] = 0;
eq('coupon inactive', shop_coupon_check($inactive, 300000, $now)[1], 'inactive');
$future = $coupon;
$future['starts_at'] = '2027-01-01 00:00:00';
eq('coupon not started', shop_coupon_check($future, 300000, $now)[1], 'not_started');
feq('percent discount capped', shop_coupon_discount($coupon, 300000), 30000);
$bigCap = $coupon;
$bigCap['value'] = 50;
feq('percent discount hits cap', shop_coupon_discount($bigCap, 300000), 40000);
$fixed = ['type' => 'fixed', 'value' => 5000, 'max_discount' => 0];
feq('fixed discount', shop_coupon_discount($fixed, 300000), 5000);
feq('fixed discount never exceeds base', shop_coupon_discount($fixed, 3000), 3000);

/* shipping + tax + totals */
$zone = ['flat_fee' => 5000, 'free_over' => 250000, 'eta_days_min' => 1, 'eta_days_max' => 2];
feq('shipping flat', shop_shipping_fee($zone, 100000), 5000);
feq('shipping free over threshold', shop_shipping_fee($zone, 250000), 0);
feq('shipping free coupon', shop_shipping_fee($zone, 100000, true), 0);
feq('shipping no zone', shop_shipping_fee(null, 100000), 0);
feq('tax 5%', shop_tax_amount(200000, 5), 10000);
feq('tax zero rate', shop_tax_amount(200000, 0), 0);
$totals = shop_order_totals($items, $coupon, $zone, 0, $now);
feq('totals subtotal', $totals['subtotal'], 300000);
feq('totals discount', $totals['discount'], 30000);
feq('totals shipping (270k >= 250k free)', $totals['shipping'], 0);
feq('totals total', $totals['total'], 270000);
$totals2 = shop_order_totals([['product_id' => 9, 'price' => 40000, 'qty' => 1, 'category_id' => 1]], null, $zone, 5, $now);
feq('totals small shipping', $totals2['shipping'], 5000);
feq('totals small tax', $totals2['tax'], 2000);
feq('totals small total', $totals2['total'], 47000);
$catCoupon = $coupon;
$catCoupon['category_id'] = 2;
$totals3 = shop_order_totals($items, $catCoupon, $zone, 0, $now);
feq('category coupon discounts eligible only', $totals3['discount'], 20000);
$shipCoupon = ['is_active' => 1, 'type' => 'percent', 'value' => 0, 'min_subtotal' => 0, 'max_discount' => 0,
    'usage_limit' => 0, 'used_count' => 0, 'starts_at' => null, 'expires_at' => null,
    'category_id' => null, 'free_shipping' => 1];
$totals4 = shop_order_totals([['product_id' => 9, 'price' => 40000, 'qty' => 1]], $shipCoupon, $zone, 0, $now);
feq('free-shipping coupon zeroes fee', $totals4['shipping'], 0);
check('totals reports coupon error', shop_order_totals($items, $expired, $zone, 0, $now)['coupon_error'] === 'expired');

/* catalogue helpers */
eq('stock status out', shop_stock_status(0, 3), 'out');
eq('stock status low', shop_stock_status(2, 3), 'low');
eq('stock status in', shop_stock_status(9, 3), 'in');
check('is new recent', shop_is_new('2026-12-25 10:00:00', $now));
check('is new old', !shop_is_new('2026-01-01 10:00:00', $now));
eq('stars 5', shop_rating_stars(5), '★★★★★');
eq('stars 3', shop_rating_stars(3.2), '★★★☆☆');
eq('slug basic', shop_slug('LENS AI Vision Kit!'), 'lens-ai-vision-kit');
check('slug fallback', str_starts_with(shop_slug('کامێرا', 'product'), 'product-'));
eq('sku normalize', shop_sku_normalize(' mv-lens 01 '), 'MV-LENS01');
check('sort whitelist price', str_contains(shop_sort_sql('price_asc'), 'p.price ASC'));
check('sort whitelist fallback', str_contains(shop_sort_sql('DROP TABLE'), 'is_featured'));
$f = shop_filter_params(['sort' => 'bogus', 'page' => -3, 'per_page' => 999, 'min' => 'abc', 'q' => ' cam ']);
eq('filter sort fallback', $f['sort'], 'new');
eq('filter page floor', $f['page'], 1);
eq('filter per_page fallback', $f['per_page'], 12);
eq('filter min invalid null', $f['min'], null);
eq('filter q trimmed', $f['q'], 'cam');
$pg = shop_pagination(50, 2, 12);
eq('pagination pages', $pg['pages'], 5);
eq('pagination offset', $pg['offset'], 12);
eq('pagination from/to', [$pg['from'], $pg['to']], [13, 24]);
eq('pagination clamps page', shop_pagination(10, 99, 12)['page'], 1);
eq('pagination empty', shop_pagination(0, 1, 12)['from'], 0);

/* validation */
eq('phone normalize local', shop_phone_normalize('0750 123 4567'), '+9647501234567');
eq('phone normalize intl', shop_phone_normalize('009647501234567'), '+9647501234567');
check('phone valid', shop_is_valid_phone('07501234567'));
check('phone invalid short', !shop_is_valid_phone('0750123'));
check('email valid', shop_is_valid_email('shada@example.com'));
check('email empty allowed', shop_is_valid_email(''));
check('email invalid', !shop_is_valid_email('not-an-email'));
$good = ['customer_name' => 'Shada Shakir', 'customer_phone' => '07501234567', 'customer_email' => '',
    'city' => 'Erbil', 'address' => '100m street, near park', 'shipping_zone_id' => 1, 'payment_method' => 'cod'];
eq('checkout valid', shop_validate_checkout($good), []);
$bad = $good;
$bad['customer_phone'] = '123';
$bad['city'] = '';
check('checkout errors', isset(shop_validate_checkout($bad)['customer_phone'], shop_validate_checkout($bad)['city']));
eq('review valid', shop_validate_review(['author_name' => 'Aram', 'rating' => 5, 'body' => 'Great kit']), []);
check('review rating range', isset(shop_validate_review(['author_name' => 'Aram', 'rating' => 9, 'body' => 'Great'])['rating']));
eq('product valid', shop_validate_product(['name_en' => 'Cam', 'sku' => 'MV-1', 'price' => 1000, 'stock' => 2]), []);
check('product compare below price', isset(shop_validate_product(
    ['name_en' => 'Cam', 'sku' => 'MV-1', 'price' => 1000, 'compare_price' => 500, 'stock' => 1])['compare_price']));

/* order lifecycle */
eq('order number', shop_order_number(7, '20261230'), 'MV-20261230-00007');
check('transition pending->confirmed', shop_can_transition('pending', 'confirmed'));
check('transition delivered->pending blocked', !shop_can_transition('delivered', 'pending'));
check('restock on cancel', shop_transition_restocks('processing', 'cancelled'));
check('no double restock', !shop_transition_restocks('cancelled', 'refunded'));
check('return eligible in window', shop_return_eligible('delivered', '2026-12-25 10:00:00', $now));
check('return not eligible late', !shop_return_eligible('delivered', '2026-11-01 10:00:00', $now));
check('return not eligible undelivered', !shop_return_eligible('shipped', '2026-12-29 10:00:00', $now));
eq('eta label range', shop_eta_label($zone, 'days'), '1–2 days');
eq('gallery list merges main first', shop_gallery_list("b.jpg\na.jpg", 'main.jpg'), ['main.jpg', 'b.jpg', 'a.jpg']);
eq('local fallback to en', shop_local(['name_ku' => '', 'name_en' => 'Camera'], 'name', 'ku'), 'Camera');
eq('local picks ku', shop_local(['name_ku' => 'کامێرا', 'name_en' => 'Camera'], 'name', 'ku'), 'کامێرا');

/* i18n + schema sanity */
$langs = require __DIR__ . '/lang.php';
check('lang has ku/ar/en', isset($langs['ku'], $langs['ar'], $langs['en']));
check('lang 80+ keys each', count($langs['ku']) >= 80 && count($langs['ar']) >= 80 && count($langs['en']) >= 80);
eq('lang keys in sync', array_keys($langs['ku']), array_keys($langs['en']));
eq('lang keys in sync ar', array_keys($langs['ar']), array_keys($langs['en']));
$schema = (string)file_get_contents(__DIR__ . '/schema.sql');
foreach (['mv_shop_categories', 'mv_shop_products', 'mv_shop_orders', 'mv_shop_order_items', 'mv_shop_wishlist',
          'mv_shop_reviews', 'mv_shop_returns', 'mv_shop_shipping_zones', 'mv_shop_tax_rates', 'mv_shop_coupons',
          'mv_shop_stock_movements', 'mv_shop_coupon_uses', 'mv_shop_order_events'] as $table) {
    check("schema defines $table", str_contains($schema, "CREATE TABLE IF NOT EXISTS $table"));
}
check('schema InnoDB utf8mb4', str_contains($schema, 'ENGINE=InnoDB') && str_contains($schema, 'utf8mb4_unicode_ci'));
check('schema seeds products', substr_count($schema, 'INSERT IGNORE INTO mv_shop_products') >= 20);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
