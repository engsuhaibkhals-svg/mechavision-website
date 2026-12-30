<?php
/**
 * Mechavision Commerce — admin.
 * Auth: reuses the platform admin session; the platform require_admin()
 * redirects relative to admin/, so from modules/commerce/ we check the
 * session ourselves and redirect to ../../admin/login.php.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}
$lang = current_lang();
$t = shop_lang_strings($lang);
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$adminName = (string)($_SESSION['admin_name'] ?? 'admin');
$tabs = ['dashboard', 'products', 'categories', 'orders', 'returns', 'zones', 'tax', 'coupons', 'inventory', 'reviews'];
$tab = (string)($_GET['tab'] ?? 'dashboard');
$tab = in_array($tab, $tabs, true) ? $tab : 'dashboard';
$ready = shop_tables_ready();

function admin_url(array $params = []): string
{
    global $lang;
    return 'admin.php?' . http_build_query(array_merge(['lang' => $lang], $params));
}
function admin_redirect(string $tab, string $msg = '', array $extra = []): void
{
    if ($msg !== '') {
        $_SESSION['shop_admin_flash'] = $msg;
    }
    header('Location: ' . admin_url(array_merge(['tab' => $tab], $extra)));
    exit;
}

/* ------------------------------------------------------------ POST actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($action) {
            case 'save_product':
                $errors = shop_validate_product($_POST);
                if ($errors !== []) {
                    admin_redirect('products', $t['required'] . ' (' . implode(', ', array_keys($errors)) . ')',
                        $id ? ['edit' => $id] : ['new' => 1]);
                }
                shop_save_product($_POST, $id);
                admin_redirect('products', $t['saved']);
            case 'delete_product':
                shop_delete_product($id);
                admin_redirect('products', $t['deleted']);
            case 'save_category':
                shop_save_category($_POST, $id);
                admin_redirect('categories', $t['saved']);
            case 'delete_category':
                shop_delete_category($id);
                admin_redirect('categories', $t['deleted']);
            case 'order_status':
                shop_update_order_status($id, (string)$_POST['status'], (string)($_POST['payment_status'] ?? 'unpaid'),
                    (string)($_POST['internal_note'] ?? ''), $adminName);
                admin_redirect('orders', $t['saved'], ['order' => $id]);
            case 'return_update':
                shop_update_return($id, (string)$_POST['status'], (float)($_POST['refund_amount'] ?? 0),
                    (string)($_POST['admin_note'] ?? ''));
                admin_redirect('returns', $t['saved']);
            case 'save_zone':
                shop_save_zone($_POST, $id);
                admin_redirect('zones', $t['saved']);
            case 'delete_zone':
                shop_delete_zone($id);
                admin_redirect('zones', $t['deleted']);
            case 'save_tax':
                shop_save_tax_rate($_POST, $id);
                admin_redirect('tax', $t['saved']);
            case 'delete_tax':
                shop_delete_tax_rate($id);
                admin_redirect('tax', $t['deleted']);
            case 'save_coupon':
                if (trim((string)($_POST['code'] ?? '')) === '') {
                    admin_redirect('coupons', $t['required']);
                }
                shop_save_coupon($_POST, $id);
                admin_redirect('coupons', $t['saved']);
            case 'delete_coupon':
                shop_delete_coupon($id);
                admin_redirect('coupons', $t['deleted']);
            case 'adjust_stock':
                shop_adjust_stock($id, (int)($_POST['delta'] ?? 0), (string)($_POST['reason'] ?? 'adjust'),
                    (string)($_POST['note'] ?? ''));
                admin_redirect('inventory', $t['saved']);
            case 'review_approve':
                shop_moderate_review($id, true);
                admin_redirect('reviews', $t['saved']);
            case 'review_delete':
                shop_moderate_review($id, false);
                admin_redirect('reviews', $t['deleted']);
        }
    } catch (Throwable $ex) {
        admin_redirect($tab, '⚠ ' . $ex->getMessage());
    }
}
$flashMsg = $_SESSION['shop_admin_flash'] ?? '';
unset($_SESSION['shop_admin_flash']);

/* ----------------------------------------------------------------- layout */
function admin_start(): void
{
    global $lang, $t, $dir, $tab, $tabs, $flashMsg, $adminName;
    $labels = ['dashboard' => 'dashboard', 'products' => 'products', 'categories' => 'categories',
        'orders' => 'orders', 'returns' => 'returns', 'zones' => 'zones', 'tax' => 'tax_rates',
        'coupons' => 'coupons', 'inventory' => 'inventory', 'reviews' => 'reviews'];
    ?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['admin']) ?> — Mechavision</title>
<link rel="icon" href="../../assets/img/logo.webp">
<link rel="stylesheet" href="../../assets/css/style.css">
<link rel="stylesheet" href="module.css">
</head>
<body data-flash="<?= e($flashMsg) ?>">
<header class="shop-topbar"><div class="inner">
  <a class="shop-brand" href="<?= e(admin_url()) ?>"><img src="../../assets/img/logo.webp" alt="">MECHA<b>VISION</b></a>
  <nav class="shop-nav">
    <span style="color:var(--muted)">◉ <?= e($adminName) ?></span>
    <a href="../../admin/index.php"><?= e($t['dashboard']) ?> ↗</a>
    <a href="index.php?lang=<?= e($lang) ?>" target="_blank"><?= e($t['shop']) ?> ↗</a>
    <span class="langs">
      <?php foreach (['ku', 'ar', 'en'] as $l): ?>
      <a href="<?= e(admin_url(['tab' => $tab, 'lang' => $l])) ?>" class="<?= $lang === $l ? 'on' : '' ?>"><?= strtoupper($l) ?></a>
      <?php endforeach; ?>
    </span>
  </nav>
</div></header>
<main class="shop-wrap">
<div class="shop-head" style="margin-bottom:24px">
  <p class="kicker">◉ MECHAVISION</p><h1><?= e($t['admin']) ?></h1>
</div>
<?php if ($flashMsg !== ''): ?><div class="alert ok"><?= e($flashMsg) ?></div><?php endif; ?>
<nav class="admin-tabs">
  <?php foreach ($tabs as $tb): ?>
  <a href="<?= e(admin_url(['tab' => $tb])) ?>" class="<?= $tab === $tb ? 'on' : '' ?>"><?= e($t[$labels[$tb]]) ?></a>
  <?php endforeach; ?>
</nav>
<?php
}
function admin_end(): void
{
    echo '</main><script src="module.js"></script></body></html>';
}
function shop_field(string $label, string $name, $value, string $type = 'text', string $extra = ''): void
{
    echo '<div class="field"><label>' . e($label) . '</label><input type="' . e($type) . '" name="' . e($name)
        . '" value="' . e((string)$value) . '" ' . $extra . '></div>';
}
function area(string $label, string $name, $value, int $rows = 3): void
{
    echo '<div class="field full"><label>' . e($label) . '</label><textarea name="' . e($name)
        . '" rows="' . $rows . '">' . e((string)$value) . '</textarea></div>';
}
function check(string $label, string $name, $value): void
{
    echo '<div class="field"><label class="check" style="display:flex;gap:8px;align-items:center;padding-top:30px">'
        . '<input type="checkbox" name="' . e($name) . '" value="1" style="width:auto;accent-color:var(--red)"'
        . (!empty($value) ? ' checked' : '') . '> ' . e($label) . '</label></div>';
}
function delete_form(string $action, int $id): void
{
    global $t;
    echo '<form method="post" class="inline-form" data-confirm="' . e($t['confirm_delete']) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="mini-btn danger" type="submit">' . e($t['delete']) . '</button></form>';
}

admin_start();
if (!$ready) {
    echo '<div class="empty-box"><span class="big">◉</span><h2>' . e($t['tables_missing']) . '</h2><p>'
        . e($t['tables_missing_hint']) . '</p></div>';
    admin_end();
    exit;
}

/* ============================================================ DASHBOARD == */
if ($tab === 'dashboard') {
    $s = shop_dashboard_stats();
    $cards = [
        [shop_money($s['revenue'], $t['currency']), $t['revenue']],
        [shop_money($s['revenue_7d'], $t['currency']), $t['sales_7d']],
        [(string)$s['orders_today'], $t['orders_today']],
        [(string)$s['pending'], $t['pending_orders']],
        [shop_money($s['avg_order'], $t['currency']), $t['avg_order']],
        [(string)$s['products'], $t['products']],
        [(string)$s['low_stock'], $t['low_stock_items']],
        [(string)$s['returns_open'], $t['returns']],
        [(string)$s['reviews_pending'], $t['reviews']],
        [shop_money($s['inventory_value'], $t['currency']), $t['inventory']],
    ];
    echo '<div class="stat-grid">';
    foreach ($cards as [$v, $label]) {
        echo '<div class="stat-card"><b>' . e($v) . '</b><span>' . e($label) . '</span></div>';
    }
    echo '</div><p style="color:var(--muted);margin-bottom:26px">' . e($t['conversion_note']) . '</p>';
    ?>
<div class="checkout-grid">
<section class="panel" style="margin-top:0"><h2><?= e($t['top_products']) ?></h2>
<div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['product']) ?></th><th><?= e($t['qty']) ?></th><th><?= e($t['revenue']) ?></th><th><?= e($t['stock']) ?></th></tr>
<?php foreach (shop_top_products() as $p): ?>
<tr><td><?= e(shop_local($p, 'name', $lang)) ?> <span class="cart-item-sku">(<?= e($p['sku']) ?>)</span></td>
<td><?= (int)$p['units'] ?></td><td><?= e(shop_money((float)$p['revenue'], $t['currency'])) ?></td>
<td><?= (int)$p['stock'] ?></td></tr>
<?php endforeach; ?></table></div></section>
<section class="panel" style="margin-top:0"><h2><?= e($t['recent_orders']) ?></h2>
<div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['order_number']) ?></th><th><?= e($t['customer']) ?></th><th><?= e($t['total']) ?></th><th><?= e($t['status']) ?></th></tr>
<?php foreach (shop_admin_orders('', '', 8) as $o): ?>
<tr><td><a href="<?= e(admin_url(['tab' => 'orders', 'order' => $o['id']])) ?>"><?= e($o['order_number']) ?></a></td>
<td><?= e($o['customer_name']) ?></td><td><?= e(shop_money((float)$o['total'], $t['currency'])) ?></td>
<td><span class="status-pill status-<?= e($o['status']) ?>"><?= e($t['status_' . $o['status']]) ?></span></td></tr>
<?php endforeach; ?></table></div></section>
</div>
<?php
    $low = shop_low_stock_products();
    if ($low): ?>
<section class="panel"><h2>⚠ <?= e($t['low_stock_items']) ?></h2>
<div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['product']) ?></th><th><?= e($t['sku']) ?></th><th><?= e($t['stock']) ?></th><th></th></tr>
<?php foreach ($low as $p): ?>
<tr><td><?= e(shop_local($p, 'name', $lang)) ?></td><td><?= e($p['sku']) ?></td>
<td><b style="color:#ffb02e"><?= (int)$p['stock'] ?></b> / <?= (int)$p['low_stock_at'] ?></td>
<td><a class="mini-btn" href="<?= e(admin_url(['tab' => 'inventory'])) ?>"><?= e($t['adjust_stock']) ?></a></td></tr>
<?php endforeach; ?></table></div></section>
<?php endif;
}

/* ============================================================= PRODUCTS == */
if ($tab === 'products') {
    $editId = (int)($_GET['edit'] ?? 0);
    if ($editId > 0 || isset($_GET['new'])) {
        $p = $editId > 0 ? (shop_product_by_id($editId, false) ?? []) : [];
        $cats = shop_categories(false);
        $taxes = shop_tax_rates();
        ?>
<section class="panel" style="margin-top:0"><h2><?= $editId ? e($t['edit']) : e($t['add']) ?> — <?= e($t['product']) ?></h2>
<form method="post"><?= csrf_field() ?>
<input type="hidden" name="action" value="save_product"><input type="hidden" name="id" value="<?= $editId ?>">
<div class="form-grid">
<?php
        shop_field($t['name_ku'], 'name_ku', $p['name_ku'] ?? '');
        shop_field($t['name_ar'], 'name_ar', $p['name_ar'] ?? '');
        shop_field($t['name_en'], 'name_en', $p['name_en'] ?? '');
        shop_field($t['sku'] . ' *', 'sku', $p['sku'] ?? '');
        shop_field($t['slug'], 'slug', $p['slug'] ?? '');
        shop_field($t['brand'], 'brand', $p['brand'] ?? 'Mechavision');
        ?>
<div class="field"><label><?= e($t['categories']) ?></label><select name="category_id">
  <option value=""><?= e($t['all_categories']) ?></option>
  <?php foreach ($cats as $c): ?>
  <option value="<?= (int)$c['id'] ?>" <?= (int)($p['category_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e(shop_local($c, 'name', $lang)) ?></option>
  <?php endforeach; ?></select></div>
<div class="field"><label><?= e($t['tax_rates']) ?></label><select name="tax_rate_id">
  <option value="">—</option>
  <?php foreach ($taxes as $tx): ?>
  <option value="<?= (int)$tx['id'] ?>" <?= (int)($p['tax_rate_id'] ?? 0) === (int)$tx['id'] ? 'selected' : '' ?>><?= e(shop_local($tx, 'name', $lang)) ?> (<?= e((string)$tx['rate_percent']) ?>%)</option>
  <?php endforeach; ?></select></div>
<?php
        shop_field($t['price'] . ' (' . $t['currency'] . ') *', 'price', $p['price'] ?? '', 'number', 'min="0" step="any" required');
        shop_field($t['compare_price'], 'compare_price', $p['compare_price'] ?? 0, 'number', 'min="0" step="any"');
        shop_field($t['cost_price'], 'cost_price', $p['cost_price'] ?? 0, 'number', 'min="0" step="any"');
        shop_field($t['stock'], 'stock', $p['stock'] ?? 0, 'number', 'min="0"');
        shop_field($t['low_stock_at'], 'low_stock_at', $p['low_stock_at'] ?? 3, 'number', 'min="0"');
        shop_field($t['sort_order'], 'sort_order', $p['sort_order'] ?? 0, 'number');
        shop_field($t['image_url'], 'image_url', $p['image_url'] ?? '', 'url');
        check($t['is_featured'], 'is_featured', $p['is_featured'] ?? 0);
        check($t['is_active'], 'is_active', $p['is_active'] ?? 1);
        area($t['gallery_urls'], 'gallery', $p['gallery'] ?? '', 3);
        area($t['desc_ku'], 'desc_ku', $p['desc_ku'] ?? '');
        area($t['desc_ar'], 'desc_ar', $p['desc_ar'] ?? '');
        area($t['desc_en'], 'desc_en', $p['desc_en'] ?? '');
        area($t['specs'], 'specs', $p['specs'] ?? '', 2);
        ?>
</div>
<button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
<a class="btn btn-ghost" href="<?= e(admin_url(['tab' => 'products'])) ?>"><?= e($t['back']) ?></a>
</form></section>
<?php
    } else {
        $q = trim((string)($_GET['q'] ?? ''));
        ?>
<form method="get" class="filter-bar">
  <input type="hidden" name="tab" value="products"><input type="hidden" name="lang" value="<?= e($lang) ?>">
  <div class="field grow"><label><?= e($t['search']) ?></label>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e($t['search_ph']) ?>"></div>
  <button class="btn btn-red" type="submit"><?= e($t['search']) ?></button>
  <a class="btn btn-ghost" href="<?= e(admin_url(['tab' => 'products', 'new' => 1])) ?>">+ <?= e($t['add']) ?></a>
</form>
<section class="panel" style="margin-top:0"><div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['product']) ?></th><th><?= e($t['sku']) ?></th><th><?= e($t['price']) ?></th>
<th><?= e($t['stock']) ?></th><th><?= e($t['rating']) ?></th><th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr>
<?php foreach (shop_admin_products($q) as $p): ?>
<tr>
<td><b><?= e(shop_local($p, 'name', $lang)) ?></b><div class="cart-item-sku"><?= e($p['cat_en'] ?? '') ?> · <?= e($p['slug']) ?></div></td>
<td><?= e($p['sku']) ?></td>
<td><?= e(shop_money((float)$p['price'], $t['currency'])) ?>
<?php if ((float)$p['compare_price'] > (float)$p['price']): ?><div class="was"><?= e(shop_money((float)$p['compare_price'])) ?></div><?php endif; ?></td>
<td><b style="color:<?= (int)$p['stock'] <= (int)$p['low_stock_at'] ? '#ffb02e' : 'var(--green)' ?>"><?= (int)$p['stock'] ?></b></td>
<td><?= e(shop_rating_stars((float)$p['rating_avg'])) ?> <?= number_format((float)$p['rating_avg'], 1) ?></td>
<td><?= !empty($p['is_active']) ? '✓ ' . e($t['active']) : e($t['inactive']) ?><?= !empty($p['is_featured']) ? ' · ★' : '' ?></td>
<td><a class="mini-btn" href="<?= e(admin_url(['tab' => 'products', 'edit' => $p['id']])) ?>"><?= e($t['edit']) ?></a>
<?php delete_form('delete_product', (int)$p['id']); ?></td>
</tr>
<?php endforeach; ?></table></div></section>
<?php
    }
}

/* =========================================================== CATEGORIES == */
if ($tab === 'categories') {
    $editId = (int)($_GET['edit'] ?? 0);
    $cats = shop_categories(false);
    $edit = null;
    foreach ($cats as $c) {
        if ((int)$c['id'] === $editId) {
            $edit = $c;
        }
    }
    ?>
<section class="panel" style="margin-top:0"><h2><?= $edit ? e($t['edit']) : e($t['add']) ?> — <?= e($t['categories']) ?></h2>
<form method="post"><?= csrf_field() ?>
<input type="hidden" name="action" value="save_category"><input type="hidden" name="id" value="<?= $editId ?>">
<div class="form-grid">
<?php
        shop_field($t['name_ku'], 'name_ku', $edit['name_ku'] ?? '');
        shop_field($t['name_ar'], 'name_ar', $edit['name_ar'] ?? '');
        shop_field($t['name_en'], 'name_en', $edit['name_en'] ?? '');
        shop_field($t['slug'], 'slug', $edit['slug'] ?? '');
    field('Icon', 'icon', $edit['icon'] ?? '◉');
        shop_field($t['sort_order'], 'sort_order', $edit['sort_order'] ?? 0, 'number');
    check($t['is_active'], 'is_active', $edit['is_active'] ?? 1);
    ?>
</div>
<button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
<?php if ($edit): ?><a class="btn btn-ghost" href="<?= e(admin_url(['tab' => 'categories'])) ?>"><?= e($t['back']) ?></a><?php endif; ?>
</form></section>
<section class="panel"><div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['categories']) ?></th><th><?= e($t['slug']) ?></th><th><?= e($t['products']) ?></th>
<th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr>
<?php foreach ($cats as $c): ?>
<tr><td><?= e($c['icon']) ?> <b><?= e(shop_local($c, 'name', $lang)) ?></b></td>
<td><?= e($c['slug']) ?></td><td><?= (int)$c['product_count'] ?></td>
<td><?= !empty($c['is_active']) ? '✓ ' . e($t['active']) : e($t['inactive']) ?></td>
<td><a class="mini-btn" href="<?= e(admin_url(['tab' => 'categories', 'edit' => $c['id']])) ?>"><?= e($t['edit']) ?></a>
<?php delete_form('delete_category', (int)$c['id']); ?></td></tr>
<?php endforeach; ?></table></div></section>
<?php
}

/* =============================================================== ORDERS == */
if ($tab === 'orders') {
    $orderId = (int)($_GET['order'] ?? 0);
    if ($orderId > 0 && ($o = shop_order_by_id($orderId))) {
        ?>
<section class="panel" style="margin-top:0">
<h2><?= e($t['order']) ?> <?= e($o['order_number']) ?>
<span class="status-pill status-<?= e($o['status']) ?>"><?= e($t['status_' . $o['status']]) ?></span></h2>
<table class="meta-table">
<tr><td><?= e($t['customer']) ?></td><td><?= e($o['customer_name']) ?> · <?= e($o['customer_phone']) ?>
<?= $o['customer_email'] ? ' · ' . e($o['customer_email']) : '' ?></td></tr>
<tr><td><?= e($t['address']) ?></td><td><?= e($o['city']) ?> — <?= e($o['address']) ?></td></tr>
<tr><td><?= e($t['shipping_zone']) ?></td><td><?= e($o['zone_en'] ?? '') ?></td></tr>
<tr><td><?= e($t['payment_method']) ?></td><td><?= e($t['pay_' . $o['payment_method']] ?? $o['payment_method']) ?>
· <?= e($t['pay_' . $o['payment_status']] ?? $o['payment_status']) ?></td></tr>
<tr><td><?= e($t['coupon']) ?></td><td><?= e($o['coupon_code'] ?: '—') ?></td></tr>
<tr><td><?= e($t['notes']) ?></td><td><?= e($o['notes'] ?? '') ?></td></tr>
<tr><td><?= e($t['date']) ?></td><td><?= e((string)$o['created_at']) ?></td></tr>
</table>
<div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['product']) ?></th><th><?= e($t['sku']) ?></th><th><?= e($t['unit_price']) ?></th>
<th><?= e($t['qty']) ?></th><th><?= e($t['line_total']) ?></th></tr>
<?php foreach (shop_order_items($orderId) as $it): ?>
<tr><td><?= e($it['name_snapshot']) ?></td><td><?= e($it['sku']) ?></td>
<td><?= e(shop_money((float)$it['unit_price'], $t['currency'])) ?></td><td><?= (int)$it['qty'] ?></td>
<td><?= e(shop_money((float)$it['line_total'], $t['currency'])) ?></td></tr>
<?php endforeach; ?></table></div>
<div class="totals">
<div class="row"><span><?= e($t['subtotal']) ?></span><span><?= e(shop_money((float)$o['subtotal'], $t['currency'])) ?></span></div>
<div class="row"><span><?= e($t['discount']) ?></span><span class="neg">−<?= e(shop_money((float)$o['discount'], $t['currency'])) ?></span></div>
<div class="row"><span><?= e($t['shipping']) ?></span><span><?= e(shop_money((float)$o['shipping_fee'], $t['currency'])) ?></span></div>
<div class="row"><span><?= e($t['tax']) ?></span><span><?= e(shop_money((float)$o['tax_amount'], $t['currency'])) ?></span></div>
<div class="row grand"><span><?= e($t['total']) ?></span><span><?= e(shop_money((float)$o['total'], $t['currency'])) ?></span></div>
</div>
<h2 style="margin-top:30px"><?= e($t['update_status']) ?></h2>
<form method="post"><?= csrf_field() ?>
<input type="hidden" name="action" value="order_status"><input type="hidden" name="id" value="<?= $orderId ?>">
<div class="form-grid">
<div class="field"><label><?= e($t['status']) ?></label><select name="status">
<?php foreach (SHOP_ORDER_STATUSES as $s): ?>
<option value="<?= e($s) ?>" <?= $o['status'] === $s ? 'selected' : '' ?>><?= e($t['status_' . $s]) ?></option>
<?php endforeach; ?></select></div>
<div class="field"><label><?= e($t['payment_status']) ?></label><select name="payment_status">
<?php foreach (SHOP_PAYMENT_STATUSES as $s): ?>
<option value="<?= e($s) ?>" <?= $o['payment_status'] === $s ? 'selected' : '' ?>><?= e($t['pay_' . $s]) ?></option>
<?php endforeach; ?></select></div>
<?php area($t['internal_note'], 'internal_note', $o['internal_note'] ?? '', 2); ?>
</div>
<button class="btn btn-red" type="submit"><?= e($t['update_status']) ?></button>
<a class="btn btn-ghost" href="<?= e(admin_url(['tab' => 'orders'])) ?>"><?= e($t['back']) ?></a>
</form>
<h2 style="margin-top:30px"><?= e($t['status']) ?> — <?= e($t['date']) ?></h2>
<div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['date']) ?></th><th><?= e($t['status']) ?></th><th><?= e($t['reason']) ?></th><th><?= e($t['customer']) ?></th></tr>
<?php foreach (shop_order_events($orderId) as $ev): ?>
<tr><td><?= e((string)$ev['created_at']) ?></td>
<td><?= e($ev['old_status']) ?> → <b><?= e($ev['new_status']) ?></b></td>
<td><?= e($ev['note']) ?></td><td><?= e($ev['admin_name']) ?></td></tr>
<?php endforeach; ?></table></div>
</section>
<?php
    } else {
        $status = (string)($_GET['status'] ?? '');
        $q = trim((string)($_GET['q'] ?? ''));
        ?>
<form method="get" class="filter-bar">
<input type="hidden" name="tab" value="orders"><input type="hidden" name="lang" value="<?= e($lang) ?>">
<div class="field grow"><label><?= e($t['search']) ?></label>
<input type="search" name="q" value="<?= e($q) ?>" placeholder="MV-… / <?= e($t['phone']) ?>"></div>
<div class="field"><label><?= e($t['filter_status']) ?></label><select name="status">
<option value=""><?= e($t['all']) ?></option>
<?php foreach (SHOP_ORDER_STATUSES as $s): ?>
<option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($t['status_' . $s]) ?></option>
<?php endforeach; ?></select></div>
<button class="btn btn-red" type="submit"><?= e($t['apply']) ?></button>
</form>
<section class="panel" style="margin-top:0"><div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['order_number']) ?></th><th><?= e($t['customer']) ?></th><th><?= e($t['items']) ?></th>
<th><?= e($t['total']) ?></th><th><?= e($t['payment_status']) ?></th><th><?= e($t['status']) ?></th><th><?= e($t['date']) ?></th><th></th></tr>
<?php foreach (shop_admin_orders($status, $q) as $o): ?>
<tr><td><b><?= e($o['order_number']) ?></b></td>
<td><?= e($o['customer_name']) ?><div class="cart-item-sku"><?= e($o['customer_phone']) ?> · <?= e($o['city']) ?></div></td>
<td><?= (int)$o['item_lines'] ?></td>
<td><?= e(shop_money((float)$o['total'], $t['currency'])) ?></td>
<td><?= e($t['pay_' . $o['payment_status']] ?? $o['payment_status']) ?></td>
<td><span class="status-pill status-<?= e($o['status']) ?>"><?= e($t['status_' . $o['status']]) ?></span></td>
<td><?= e(substr((string)$o['created_at'], 0, 16)) ?></td>
<td><a class="mini-btn" href="<?= e(admin_url(['tab' => 'orders', 'order' => $o['id']])) ?>"><?= e($t['view']) ?></a></td></tr>
<?php endforeach; ?></table></div></section>
<?php
    }
}

/* ============================================================== RETURNS == */
if ($tab === 'returns') {
    $status = (string)($_GET['status'] ?? '');
    ?>
<nav class="cat-chips">
<a href="<?= e(admin_url(['tab' => 'returns'])) ?>" class="<?= $status === '' ? 'on' : '' ?>"><?= e($t['all']) ?></a>
<?php foreach (SHOP_RETURN_STATUSES as $s): ?>
<a href="<?= e(admin_url(['tab' => 'returns', 'status' => $s])) ?>" class="<?= $status === $s ? 'on' : '' ?>"><?= e($s) ?></a>
<?php endforeach; ?></nav>
<section class="panel" style="margin-top:0"><div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['order_number']) ?></th><th><?= e($t['customer']) ?></th><th><?= e($t['return_reason']) ?></th>
<th><?= e($t['status']) ?></th><th><?= e($t['refund_amount']) ?></th><th><?= e($t['actions']) ?></th></tr>
<?php foreach (shop_admin_returns($status) as $r): ?>
<tr><td><a href="<?= e(admin_url(['tab' => 'orders', 'order' => $r['order_id']])) ?>"><?= e($r['order_number']) ?></a>
<div class="cart-item-sku"><?= e(substr((string)$r['created_at'], 0, 16)) ?></div></td>
<td><?= e($r['customer_name']) ?><div class="cart-item-sku"><?= e($r['customer_phone']) ?></div></td>
<td><?= e(mb_substr((string)$r['reason'], 0, 160)) ?></td>
<td colspan="3">
<form method="post" class="inline-form"><?= csrf_field() ?>
<input type="hidden" name="action" value="return_update"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<select name="status"><?php foreach (SHOP_RETURN_STATUSES as $s): ?>
<option value="<?= e($s) ?>" <?= $r['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
<input type="number" name="refund_amount" min="0" step="any" value="<?= e((string)$r['refund_amount']) ?>" style="width:130px" aria-label="<?= e($t['refund_amount']) ?>">
<input type="text" name="admin_note" value="<?= e($r['admin_note']) ?>" placeholder="<?= e($t['internal_note']) ?>">
<button class="mini-btn primary" type="submit"><?= e($t['save']) ?></button>
</form></td></tr>
<?php endforeach; ?></table></div></section>
<?php
}

/* ================================================================ ZONES == */
if ($tab === 'zones') {
    $editId = (int)($_GET['edit'] ?? 0);
    $zones = shop_zones(false);
    $edit = null;
    foreach ($zones as $z) {
        if ((int)$z['id'] === $editId) {
            $edit = $z;
        }
    }
    ?>
<section class="panel" style="margin-top:0"><h2><?= $edit ? e($t['edit']) : e($t['add']) ?> — <?= e($t['zones']) ?></h2>
<form method="post"><?= csrf_field() ?>
<input type="hidden" name="action" value="save_zone"><input type="hidden" name="id" value="<?= $editId ?>">
<div class="form-grid">
<?php
        shop_field($t['name_ku'], 'name_ku', $edit['name_ku'] ?? '');
        shop_field($t['name_ar'], 'name_ar', $edit['name_ar'] ?? '');
        shop_field($t['name_en'], 'name_en', $edit['name_en'] ?? '');
        shop_field($t['cities'], 'cities', $edit['cities'] ?? '');
        shop_field($t['flat_fee'] . ' (' . $t['currency'] . ')', 'flat_fee', $edit['flat_fee'] ?? 0, 'number', 'min="0" step="any"');
        shop_field($t['free_over'], 'free_over', $edit['free_over'] ?? 0, 'number', 'min="0" step="any"');
        shop_field($t['eta_days'] . ' min', 'eta_days_min', $edit['eta_days_min'] ?? 1, 'number', 'min="0"');
        shop_field($t['eta_days'] . ' max', 'eta_days_max', $edit['eta_days_max'] ?? 3, 'number', 'min="0"');
        shop_field($t['sort_order'], 'sort_order', $edit['sort_order'] ?? 0, 'number');
    check($t['is_active'], 'is_active', $edit['is_active'] ?? 1);
    ?>
</div>
<button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
<?php if ($edit): ?><a class="btn btn-ghost" href="<?= e(admin_url(['tab' => 'zones'])) ?>"><?= e($t['back']) ?></a><?php endif; ?>
</form></section>
<section class="panel"><div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['zones']) ?></th><th><?= e($t['flat_fee']) ?></th><th><?= e($t['free_over']) ?></th>
<th><?= e($t['delivery_estimate']) ?></th><th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr>
<?php foreach ($zones as $z): ?>
<tr><td><b><?= e(shop_local($z, 'name', $lang)) ?></b><div class="cart-item-sku"><?= e($z['cities']) ?></div></td>
<td><?= e(shop_money((float)$z['flat_fee'], $t['currency'])) ?></td>
<td><?= (float)$z['free_over'] > 0 ? e(shop_money((float)$z['free_over'], $t['currency'])) : '—' ?></td>
<td><?= e(shop_eta_label($z, $t['days'])) ?></td>
<td><?= !empty($z['is_active']) ? '✓ ' . e($t['active']) : e($t['inactive']) ?></td>
<td><a class="mini-btn" href="<?= e(admin_url(['tab' => 'zones', 'edit' => $z['id']])) ?>"><?= e($t['edit']) ?></a>
<?php delete_form('delete_zone', (int)$z['id']); ?></td></tr>
<?php endforeach; ?></table></div></section>
<?php
}

/* ================================================================== TAX == */
if ($tab === 'tax') {
    $editId = (int)($_GET['edit'] ?? 0);
    $rates = shop_tax_rates();
    $edit = null;
    foreach ($rates as $r) {
        if ((int)$r['id'] === $editId) {
            $edit = $r;
        }
    }
    ?>
<section class="panel" style="margin-top:0"><h2><?= $edit ? e($t['edit']) : e($t['add']) ?> — <?= e($t['tax_rates']) ?></h2>
<form method="post"><?= csrf_field() ?>
<input type="hidden" name="action" value="save_tax"><input type="hidden" name="id" value="<?= $editId ?>">
<div class="form-grid">
<?php
        shop_field($t['name_ku'], 'name_ku', $edit['name_ku'] ?? '');
        shop_field($t['name_ar'], 'name_ar', $edit['name_ar'] ?? '');
        shop_field($t['name_en'], 'name_en', $edit['name_en'] ?? '');
        shop_field($t['rate_percent'], 'rate_percent', $edit['rate_percent'] ?? 0, 'number', 'min="0" max="100" step="any"');
    check('Default', 'is_default', $edit['is_default'] ?? 0);
    check($t['is_active'], 'is_active', $edit['is_active'] ?? 1);
    ?>
</div>
<button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
<?php if ($edit): ?><a class="btn btn-ghost" href="<?= e(admin_url(['tab' => 'tax'])) ?>"><?= e($t['back']) ?></a><?php endif; ?>
</form></section>
<section class="panel"><div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['tax_rates']) ?></th><th><?= e($t['rate_percent']) ?></th><th>Default</th>
<th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr>
<?php foreach ($rates as $r): ?>
<tr><td><b><?= e(shop_local($r, 'name', $lang)) ?></b></td><td><?= e((string)$r['rate_percent']) ?>%</td>
<td><?= !empty($r['is_default']) ? '★' : '' ?></td>
<td><?= !empty($r['is_active']) ? '✓ ' . e($t['active']) : e($t['inactive']) ?></td>
<td><a class="mini-btn" href="<?= e(admin_url(['tab' => 'tax', 'edit' => $r['id']])) ?>"><?= e($t['edit']) ?></a>
<?php delete_form('delete_tax', (int)$r['id']); ?></td></tr>
<?php endforeach; ?></table></div></section>
<?php
}

/* ============================================================== COUPONS == */
if ($tab === 'coupons') {
    $editId = (int)($_GET['edit'] ?? 0);
    $coupons = shop_coupons();
    $cats = shop_categories(false);
    $edit = null;
    foreach ($coupons as $c) {
        if ((int)$c['id'] === $editId) {
            $edit = $c;
        }
    }
    ?>
<section class="panel" style="margin-top:0"><h2><?= $edit ? e($t['edit']) : e($t['add']) ?> — <?= e($t['coupons']) ?></h2>
<form method="post"><?= csrf_field() ?>
<input type="hidden" name="action" value="save_coupon"><input type="hidden" name="id" value="<?= $editId ?>">
<div class="form-grid">
<?php
        shop_field($t['code'] . ' *', 'code', $edit['code'] ?? '', 'text', 'required style="text-transform:uppercase"');
    ?>
<div class="field"><label><?= e($t['type']) ?></label><select name="type">
<option value="percent" <?= ($edit['type'] ?? 'percent') === 'percent' ? 'selected' : '' ?>><?= e($t['percent']) ?></option>
<option value="fixed" <?= ($edit['type'] ?? '') === 'fixed' ? 'selected' : '' ?>><?= e($t['fixed']) ?></option>
</select></div>
<div class="field"><label><?= e($t['category_only']) ?></label><select name="category_id">
<option value=""><?= e($t['all_categories']) ?></option>
<?php foreach ($cats as $c): ?>
<option value="<?= (int)$c['id'] ?>" <?= (int)($edit['category_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e(shop_local($c, 'name', $lang)) ?></option>
<?php endforeach; ?></select></div>
<?php
        shop_field($t['value'], 'value', $edit['value'] ?? 0, 'number', 'min="0" step="any"');
        shop_field($t['min_subtotal'], 'min_subtotal', $edit['min_subtotal'] ?? 0, 'number', 'min="0" step="any"');
        shop_field($t['max_discount'], 'max_discount', $edit['max_discount'] ?? 0, 'number', 'min="0" step="any"');
        shop_field($t['usage_limit'], 'usage_limit', $edit['usage_limit'] ?? 0, 'number', 'min="0"');
        shop_field($t['starts_at'], 'starts_at', isset($edit['starts_at']) && $edit['starts_at'] ? str_replace(' ', 'T', substr((string)$edit['starts_at'], 0, 16)) : '', 'datetime-local');
        shop_field($t['expires_at'], 'expires_at', isset($edit['expires_at']) && $edit['expires_at'] ? str_replace(' ', 'T', substr((string)$edit['expires_at'], 0, 16)) : '', 'datetime-local');
    check($t['free_shipping_coupon'], 'free_shipping', $edit['free_shipping'] ?? 0);
    check($t['is_active'], 'is_active', $edit['is_active'] ?? 1);
    ?>
</div>
<button class="btn btn-red" type="submit"><?= e($t['save']) ?></button>
<?php if ($edit): ?><a class="btn btn-ghost" href="<?= e(admin_url(['tab' => 'coupons'])) ?>"><?= e($t['back']) ?></a><?php endif; ?>
</form></section>
<section class="panel"><div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['code']) ?></th><th><?= e($t['type']) ?></th><th><?= e($t['value']) ?></th>
<th><?= e($t['min_subtotal']) ?></th><th><?= e($t['used_count']) ?></th><th><?= e($t['expires_at']) ?></th>
<th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr>
<?php foreach ($coupons as $c): ?>
<tr><td><b><?= e($c['code']) ?></b><?= !empty($c['free_shipping']) ? ' 🚚' : '' ?>
<div class="cart-item-sku"><?= e($c['cat_en'] ?? $t['all_categories']) ?></div></td>
<td><?= e($t[$c['type'] === 'percent' ? 'percent' : 'fixed']) ?></td>
<td><?= $c['type'] === 'percent' ? e((string)$c['value']) . '%' : e(shop_money((float)$c['value'], $t['currency'])) ?></td>
<td><?= e(shop_money((float)$c['min_subtotal'], $t['currency'])) ?></td>
<td><?= (int)$c['used_count'] ?><?= (int)$c['usage_limit'] ? ' / ' . (int)$c['usage_limit'] : '' ?></td>
<td><?= e($c['expires_at'] ? substr((string)$c['expires_at'], 0, 10) : '—') ?></td>
<td><?= !empty($c['is_active']) ? '✓ ' . e($t['active']) : e($t['inactive']) ?></td>
<td><a class="mini-btn" href="<?= e(admin_url(['tab' => 'coupons', 'edit' => $c['id']])) ?>"><?= e($t['edit']) ?></a>
<?php delete_form('delete_coupon', (int)$c['id']); ?></td></tr>
<?php endforeach; ?></table></div></section>
<?php
}

/* ============================================================ INVENTORY == */
if ($tab === 'inventory') {
    ?>
<section class="panel" style="margin-top:0"><h2><?= e($t['inventory']) ?></h2>
<div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['product']) ?></th><th><?= e($t['sku']) ?></th><th><?= e($t['stock']) ?></th>
<th><?= e($t['adjust_stock']) ?></th></tr>
<?php foreach (shop_admin_products() as $p): ?>
<tr><td><b><?= e(shop_local($p, 'name', $lang)) ?></b></td><td><?= e($p['sku']) ?></td>
<td><b style="color:<?= (int)$p['stock'] <= (int)$p['low_stock_at'] ? '#ffb02e' : 'var(--green)' ?>"><?= (int)$p['stock'] ?></b>
<span class="cart-item-sku">/ <?= (int)$p['low_stock_at'] ?></span></td>
<td><form method="post" class="inline-form"><?= csrf_field() ?>
<input type="hidden" name="action" value="adjust_stock"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
<input type="number" name="delta" value="0" style="width:90px" aria-label="<?= e($t['adjust_qty']) ?>">
<select name="reason">
<?php foreach (['restock', 'adjust', 'damage', 'return'] as $r): ?>
<option value="<?= e($r) ?>"><?= e($r) ?></option><?php endforeach; ?></select>
<input type="text" name="note" placeholder="<?= e($t['reason']) ?>">
<button class="mini-btn primary" type="submit"><?= e($t['save']) ?></button>
</form></td></tr>
<?php endforeach; ?></table></div></section>
<section class="panel"><h2><?= e($t['stock_movements']) ?></h2>
<div class="table-scroll"><table class="data-table">
<tr><th><?= e($t['date']) ?></th><th><?= e($t['product']) ?></th><th>Δ</th><th><?= e($t['stock']) ?></th>
<th><?= e($t['reason']) ?></th><th><?= e($t['notes']) ?></th></tr>
<?php foreach (shop_stock_movements() as $m): ?>
<tr><td><?= e(substr((string)$m['created_at'], 0, 16)) ?></td>
<td><?= e($m['name_en']) ?> <span class="cart-item-sku">(<?= e($m['sku']) ?>)</span></td>
<td><b style="color:<?= (int)$m['delta'] >= 0 ? 'var(--green)' : '#ff8b9b' ?>"><?= (int)$m['delta'] >= 0 ? '+' : '' ?><?= (int)$m['delta'] ?></b></td>
<td><?= (int)$m['stock_after'] ?></td><td><?= e($m['reason']) ?></td>
<td><?= e($m['note']) ?><?= $m['admin_name'] ? ' · ' . e($m['admin_name']) : '' ?></td></tr>
<?php endforeach; ?></table></div></section>
<?php
}

/* ============================================================== REVIEWS == */
if ($tab === 'reviews') {
    $pendingOnly = isset($_GET['pending']);
    ?>
<nav class="cat-chips">
<a href="<?= e(admin_url(['tab' => 'reviews'])) ?>" class="<?= !$pendingOnly ? 'on' : '' ?>"><?= e($t['all']) ?></a>
<a href="<?= e(admin_url(['tab' => 'reviews', 'pending' => 1])) ?>" class="<?= $pendingOnly ? 'on' : '' ?>"><?= e($t['status_pending']) ?></a>
</nav>
<section class="panel" style="margin-top:0">
<?php $reviews = shop_admin_reviews($pendingOnly); ?>
<?php if ($reviews === []): ?><p style="color:var(--muted)"><?= e($t['no_reviews']) ?></p><?php endif; ?>
<?php foreach ($reviews as $r): ?>
<div class="review">
<div class="review-head"><b><?= e($r['author_name']) ?></b>
<span class="stars"><?= e(shop_rating_stars((float)$r['rating'])) ?></span>
<span class="status-pill <?= !empty($r['is_approved']) ? 'status-delivered' : 'status-pending' ?>">
<?= !empty($r['is_approved']) ? e($t['active']) : e($t['status_pending']) ?></span>
<a href="index.php?view=product&slug=<?= e($r['slug']) ?>&lang=<?= e($lang) ?>" target="_blank"><?= e($r['name_en']) ?> ↗</a>
<span style="color:var(--muted);font-size:.85rem"><?= e(substr((string)$r['created_at'], 0, 10)) ?> · 👍 <?= (int)$r['helpful_count'] ?></span></div>
<?php if (trim((string)$r['title']) !== ''): ?><p><b><?= e($r['title']) ?></b></p><?php endif; ?>
<p><?= nl2br(e((string)$r['body'])) ?></p>
<div style="display:flex;gap:8px;margin-top:10px">
<?php if (empty($r['is_approved'])): ?>
<form method="post" class="inline-form"><?= csrf_field() ?>
<input type="hidden" name="action" value="review_approve"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<button class="mini-btn primary" type="submit">✓ <?= e($t['approve']) ?></button></form>
<?php endif; ?>
<form method="post" class="inline-form" data-confirm="<?= e($t['confirm_delete']) ?>"><?= csrf_field() ?>
<input type="hidden" name="action" value="review_delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<button class="mini-btn danger" type="submit"><?= e($t['reject']) ?> / <?= e($t['delete']) ?></button></form>
</div></div>
<?php endforeach; ?>
</section>
<?php
}

admin_end();
