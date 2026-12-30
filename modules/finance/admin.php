<?php
/**
 * Mechavision Finance — admin.
 * Auth: site admin session ($_SESSION['admin_id']), else login redirect.
 * Every POST is CSRF-checked; every query is prepared; output is escaped.
 * Tabs: dashboard | accounts | journal | ledger | invoices | budgets |
 *       rates | reports. Degrades to a notice before schema.sql is run.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: ../../admin/login.php');
    exit;
}
$lang = current_lang();
$t = fin_lang($lang);
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$ready = fin_tables_ready();
$tabs = ['dashboard', 'accounts', 'journal', 'ledger', 'invoices', 'budgets', 'rates', 'reports'];
$tab = in_array($_GET['tab'] ?? '', $tabs, true) ? $_GET['tab'] : 'dashboard';

function fin_flash(string $type, string $msg): void
{
    $_SESSION['fin_flash'] = ['type' => $type, 'msg' => $msg];
}
function fin_redirect(string $tab, array $extra = []): void
{
    $qs = http_build_query(array_merge(['tab' => $tab], $extra));
    header('Location: admin.php?' . $qs);
    exit;
}
function fin_post_str(string $key, int $max = 500): string
{
    return mb_substr(trim((string)($_POST[$key] ?? '')), 0, $max);
}
function fin_post_money(string $key): ?float
{
    $cents = fin_to_cents($_POST[$key] ?? '');
    return $cents === null ? null : fin_from_cents($cents);
}
function fin_post_date(string $key, ?string $default = null): ?string
{
    $v = trim((string)($_POST[$key] ?? ''));
    return fin_valid_date($v) ? $v : $default;
}
function fin_post_currency(string $key = 'currency'): string
{
    $v = strtoupper(trim((string)($_POST[$key] ?? 'USD')));
    return fin_valid_currency($v) ? $v : 'USD';
}
/* ------------------------------------------------------------------ */
/* CSV export (authenticated GET, read-only)                           */
/* ------------------------------------------------------------------ */
if ($ready && ($_GET['export'] ?? '') !== '') {
    $kind = (string)$_GET['export'];
    $rows = match ($kind) {
        'ledger'   => fin_ledger_db(null, null, null, 1000),
        'invoices' => fin_invoices_db(null, 1000),
        'journal'  => fin_journal_db(500),
        'accounts' => fin_account_balances_db(),
        default    => null,
    };
    if ($rows !== null) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="finance-' . $kind . '-' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Excel UTF-8 BOM for Kurdish/Arabic
        if ($rows !== []) {
            // Neutralise spreadsheet formula injection in text cells.
            $safe = static function ($v) {
                $s = (string)($v ?? '');
                return preg_match('/^[=+\-@\t]/', $s) ? "'" . $s : $s;
            };
            fputcsv($out, array_keys($rows[0]));
            foreach ($rows as $r) {
                fputcsv($out, array_map($safe, array_values($r)));
            }
        }
        fclose($out);
        exit;
    }
}
/* ------------------------------------------------------------------ */
/* POST actions                                                        */
/* ------------------------------------------------------------------ */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();
    if (!$ready) {
        fin_flash('err', $t['missing_tables']);
        fin_redirect($tab);
    }
    $action = (string)($_POST['action'] ?? '');
    $pdo = db();

    try {
        switch ($action) {

        /* ---- Accounts ---- */
        case 'account_save':
            $id = (int)($_POST['id'] ?? 0);
            $code = fin_post_str('code', 20);
            $type = in_array($_POST['type'] ?? '', FIN_ACCOUNT_TYPES, true) ? $_POST['type'] : 'asset';
            $opening = fin_post_money('opening_balance') ?? 0.0;
            if ($code === '' || fin_post_str('name_en', 190) === '') {
                fin_flash('err', $t['required']);
                fin_redirect('accounts');
            }
            $params = [$code, fin_post_str('name_ku', 190), fin_post_str('name_ar', 190),
                fin_post_str('name_en', 190), $type,
                (int)($_POST['parent_id'] ?? 0) ?: null, fin_post_currency(),
                fin_num($opening), fin_post_str('description'),
                isset($_POST['is_active']) ? 1 : 0];
            if ($id > 0) {
                $params[] = $id;
                $pdo->prepare('UPDATE mv_fin_accounts SET code=?,name_ku=?,name_ar=?,name_en=?,
                    type=?,parent_id=?,currency=?,opening_balance=?,description=?,is_active=?
                    WHERE id=?')->execute($params);
            } else {
                $pdo->prepare('INSERT INTO mv_fin_accounts
                    (code,name_ku,name_ar,name_en,type,parent_id,currency,opening_balance,description,is_active)
                    VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($params);
            }
            fin_flash('ok', $t['saved']);
            fin_redirect('accounts');

        case 'account_delete':
            // FK RESTRICT on journal lines protects accounts with history.
            $pdo->prepare('DELETE FROM mv_fin_accounts WHERE id=?')
                ->execute([(int)($_POST['id'] ?? 0)]);
            fin_flash('ok', $t['deleted']);
            fin_redirect('accounts');

        /* ---- Journal ---- */
        case 'journal_create':
            $accountIds = (array)($_POST['line_account'] ?? []);
            $debits = (array)($_POST['line_debit'] ?? []);
            $credits = (array)($_POST['line_credit'] ?? []);
            $memos = (array)($_POST['line_memo'] ?? []);
            $lines = [];
            foreach ($accountIds as $i => $aid) {
                $lines[] = [
                    'account_id' => (int)$aid,
                    'debit' => $debits[$i] ?? 0,
                    'credit' => $credits[$i] ?? 0,
                    'memo' => mb_substr(trim((string)($memos[$i] ?? '')), 0, 500),
                ];
            }
            $date = fin_post_date('entry_date', date('Y-m-d'));
            $result = fin_create_journal([
                'entry_date' => $date,
                'memo_ku' => fin_post_str('memo_ku'), 'memo_ar' => fin_post_str('memo_ar'),
                'memo_en' => fin_post_str('memo_en'), 'reference' => fin_post_str('reference', 120),
                'status' => ($_POST['status'] ?? 'posted') === 'draft' ? 'draft' : 'posted',
                'currency' => fin_post_currency(),
                'created_by' => (int)$_SESSION['admin_id'],
            ], $lines);
            if ($result['ok']) {
                fin_flash('ok', $t['saved'] . ' ' . $result['entry_no']);
            } else {
                fin_flash('err', $t['journal_must_balance'] . ' (' . implode(', ', $result['errors']) . ')');
            }
            fin_redirect('journal');

        case 'journal_status':
            $status = in_array($_POST['status'] ?? '', ['draft', 'posted', 'reversed'], true)
                ? $_POST['status'] : 'draft';
            $pdo->prepare('UPDATE mv_fin_journal_entries SET status=? WHERE id=?')
                ->execute([$status, (int)($_POST['id'] ?? 0)]);
            fin_flash('ok', $t['saved']);
            fin_redirect('journal');

        case 'journal_delete':
            $pdo->prepare('DELETE FROM mv_fin_journal_entries WHERE id=?')
                ->execute([(int)($_POST['id'] ?? 0)]);
            fin_flash('ok', $t['deleted']);
            fin_redirect('journal');

        /* ---- Ledger ---- */
        case 'ledger_save':
            $id = (int)($_POST['id'] ?? 0);
            $amount = fin_post_money('amount');
            if ($amount === null || $amount < 0) {
                fin_flash('err', $t['invalid_amount']);
                fin_redirect('ledger');
            }
            $params = [
                fin_post_date('entry_date', date('Y-m-d')),
                ($_POST['kind'] ?? '') === 'income' ? 'income' : 'expense',
                (int)($_POST['account_id'] ?? 0) ?: null,
                fin_post_str('category', 120), fin_num($amount), fin_post_currency(),
                in_array($_POST['method'] ?? '', ['cash', 'bank', 'transfer', 'card'], true)
                    ? $_POST['method'] : 'cash',
                fin_post_str('counterparty', 190), fin_post_str('reference', 120),
                fin_post_str('notes'),
            ];
            if ($id > 0) {
                $params[] = $id;
                $pdo->prepare('UPDATE mv_fin_transactions SET entry_date=?,kind=?,account_id=?,
                    category=?,amount=?,currency=?,method=?,counterparty=?,reference=?,notes=?
                    WHERE id=?')->execute($params);
            } else {
                $pdo->prepare('INSERT INTO mv_fin_transactions
                    (entry_date,kind,account_id,category,amount,currency,method,counterparty,reference,notes)
                    VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($params);
            }
            fin_flash('ok', $t['saved']);
            fin_redirect('ledger');

        case 'ledger_delete':
            $pdo->prepare('DELETE FROM mv_fin_transactions WHERE id=?')
                ->execute([(int)($_POST['id'] ?? 0)]);
            fin_flash('ok', $t['deleted']);
            fin_redirect('ledger');

        /* ---- Invoices ---- */
        case 'invoice_create':
            $descs = (array)($_POST['item_desc'] ?? []);
            $qtys = (array)($_POST['item_qty'] ?? []);
            $prices = (array)($_POST['item_price'] ?? []);
            $discs = (array)($_POST['item_disc'] ?? []);
            $items = [];
            foreach ($descs as $i => $desc) {
                if (trim((string)$desc) === '' && (float)($prices[$i] ?? 0) <= 0) {
                    continue;
                }
                $items[] = [
                    'description' => mb_substr(trim((string)$desc), 0, 500),
                    'quantity' => max(0.0, (float)($qtys[$i] ?? 1)),
                    'unit_price' => fin_from_cents(fin_to_cents($prices[$i] ?? 0) ?? 0),
                    'discount_pct' => max(0.0, min(100.0, (float)($discs[$i] ?? 0))),
                ];
            }
            if ($items === [] || fin_post_str('client_name', 190) === '') {
                fin_flash('err', $t['required']);
                fin_redirect('invoices');
            }
            $discountPct = max(0.0, min(100.0, (float)($_POST['discount_pct'] ?? 0)));
            $taxPct = max(0.0, min(100.0, (float)($_POST['tax_pct'] ?? 0)));
            $totals = fin_invoice_totals($items, $discountPct, $taxPct);
            $issue = fin_post_date('issue_date', date('Y-m-d'));
            $pdo->beginTransaction();
            $count = (int)(fin_query_one('SELECT COUNT(*) c FROM mv_fin_invoices')['c'] ?? 0);
            $invoiceNo = fin_post_str('invoice_no', 30) !== ''
                ? fin_post_str('invoice_no', 30)
                : fin_next_number('INV', $count + 1, (int)substr($issue, 0, 4));
            $pdo->prepare('INSERT INTO mv_fin_invoices
                (invoice_no,client_name,client_email,client_phone,issue_date,due_date,currency,
                 subtotal,discount_pct,discount_amount,tax_pct,tax_amount,total,paid_amount,status,notes)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,0,?,?)')
                ->execute([$invoiceNo, fin_post_str('client_name', 190),
                    fin_post_str('client_email', 190), fin_post_str('client_phone', 60),
                    $issue, fin_post_date('due_date'), fin_post_currency(),
                    fin_num($totals['subtotal']), $discountPct, fin_num($totals['discount_amount']),
                    $taxPct, fin_num($totals['tax_amount']), fin_num($totals['total']),
                    ($_POST['status'] ?? '') === 'draft' ? 'draft' : 'unpaid',
                    fin_post_str('notes', 1000)]);
            $invoiceId = (int)$pdo->lastInsertId();
            $itemSt = $pdo->prepare('INSERT INTO mv_fin_invoice_items
                (invoice_id,description,quantity,unit_price,discount_pct,line_total,sort_order)
                VALUES (?,?,?,?,?,?,?)');
            foreach ($items as $i => $item) {
                $itemSt->execute([$invoiceId, $item['description'], $item['quantity'],
                    fin_num($item['unit_price']), $item['discount_pct'],
                    fin_num($totals['lines'][$i] ?? 0), $i + 1]);
            }
            $pdo->commit();
            fin_flash('ok', $t['saved'] . ' ' . $invoiceNo);
            fin_redirect('invoices');

        case 'invoice_cancel':
            $pdo->prepare("UPDATE mv_fin_invoices SET status='cancelled' WHERE id=? AND status<>'paid'")
                ->execute([(int)($_POST['id'] ?? 0)]);
            fin_flash('ok', $t['saved']);
            fin_redirect('invoices');

        case 'invoice_delete':
            $pdo->prepare('DELETE FROM mv_fin_invoices WHERE id=?')
                ->execute([(int)($_POST['id'] ?? 0)]);
            fin_flash('ok', $t['deleted']);
            fin_redirect('invoices');

        case 'payment_add':
            $result = fin_record_payment(
                (int)($_POST['invoice_id'] ?? 0),
                $_POST['amount'] ?? '',
                fin_post_date('paid_on', date('Y-m-d')),
                (string)($_POST['method'] ?? 'cash'),
                fin_post_str('reference', 120),
                fin_post_str('notes')
            );
            if ($result['ok']) {
                fin_flash('ok', $t['saved']);
            } elseif (in_array('overpayment', $result['errors'], true)) {
                fin_flash('err', $t['overpayment']);
            } else {
                fin_flash('err', $t['invalid_amount']);
            }
            fin_redirect('invoices');

        case 'payment_delete':
            $paymentId = (int)($_POST['id'] ?? 0);
            $pay = fin_query_one('SELECT invoice_id FROM mv_fin_payments WHERE id=?', [$paymentId]);
            $pdo->prepare('DELETE FROM mv_fin_payments WHERE id=?')->execute([$paymentId]);
            if ($pay) {
                // Re-derive paid_amount/status from the surviving payments.
                $sum = fin_query_one(
                    'SELECT COALESCE(SUM(amount),0) s FROM mv_fin_payments WHERE invoice_id=?',
                    [(int)$pay['invoice_id']]
                )['s'] ?? 0;
                $inv = fin_query_one('SELECT total,due_date,status FROM mv_fin_invoices WHERE id=?',
                    [(int)$pay['invoice_id']]);
                if ($inv && !in_array($inv['status'], ['cancelled', 'draft'], true)) {
                    $status = fin_invoice_status($inv['total'], $sum, $inv['due_date']);
                    $pdo->prepare('UPDATE mv_fin_invoices SET paid_amount=?,status=? WHERE id=?')
                        ->execute([fin_num((float)$sum), $status, (int)$pay['invoice_id']]);
                }
            }
            fin_flash('ok', $t['deleted']);
            fin_redirect('invoices');

        /* ---- Budgets ---- */
        case 'budget_save':
            $id = (int)($_POST['id'] ?? 0);
            $amount = fin_post_money('amount');
            $month = (int)($_POST['period_month'] ?? 0);
            if ($amount === null || $amount < 0) {
                fin_flash('err', $t['invalid_amount']);
                fin_redirect('budgets');
            }
            $params = [fin_post_str('name_ku', 190), fin_post_str('name_ar', 190),
                fin_post_str('name_en', 190), (int)($_POST['account_id'] ?? 0) ?: null,
                fin_post_str('category', 120),
                ($_POST['kind'] ?? '') === 'income' ? 'income' : 'expense',
                max(2000, min(2100, (int)($_POST['period_year'] ?? date('Y')))),
                ($month >= 1 && $month <= 12) ? $month : null,
                fin_num($amount), fin_post_currency(), fin_post_str('notes')];
            if ($id > 0) {
                $params[] = $id;
                $pdo->prepare('UPDATE mv_fin_budgets SET name_ku=?,name_ar=?,name_en=?,account_id=?,
                    category=?,kind=?,period_year=?,period_month=?,amount=?,currency=?,notes=?
                    WHERE id=?')->execute($params);
            } else {
                $pdo->prepare('INSERT INTO mv_fin_budgets
                    (name_ku,name_ar,name_en,account_id,category,kind,period_year,period_month,amount,currency,notes)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute($params);
            }
            fin_flash('ok', $t['saved']);
            fin_redirect('budgets');

        case 'budget_delete':
            $pdo->prepare('DELETE FROM mv_fin_budgets WHERE id=?')
                ->execute([(int)($_POST['id'] ?? 0)]);
            fin_flash('ok', $t['deleted']);
            fin_redirect('budgets');

        /* ---- Currency rates ---- */
        case 'rate_save':
            $code = strtoupper(fin_post_str('code', 3));
            $rate = (float)($_POST['rate_per_usd'] ?? 0);
            if (!fin_valid_currency($code) || $rate <= 0) {
                fin_flash('err', $t['invalid_amount']);
                fin_redirect('rates');
            }
            if ($code === 'USD') {
                $rate = 1.0; // base currency is fixed by definition
            }
            $pdo->prepare('INSERT INTO mv_fin_currency_rates
                (code,name_ku,name_ar,name_en,symbol,rate_per_usd,decimals,is_active)
                VALUES (?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE name_ku=VALUES(name_ku),name_ar=VALUES(name_ar),
                    name_en=VALUES(name_en),symbol=VALUES(symbol),
                    rate_per_usd=VALUES(rate_per_usd),decimals=VALUES(decimals),
                    is_active=VALUES(is_active)')
                ->execute([$code, fin_post_str('name_ku', 120), fin_post_str('name_ar', 120),
                    fin_post_str('name_en', 120), fin_post_str('symbol', 10),
                    number_format($rate, 8, '.', ''),
                    max(0, min(4, (int)($_POST['decimals'] ?? 2))),
                    isset($_POST['is_active']) ? 1 : 0]);
            fin_flash('ok', $t['saved']);
            fin_redirect('rates');

        case 'rate_delete':
            $code = strtoupper(fin_post_str('code', 3));
            if ($code !== 'USD') {
                $pdo->prepare('DELETE FROM mv_fin_currency_rates WHERE code=?')->execute([$code]);
            }
            fin_flash('ok', $t['deleted']);
            fin_redirect('rates');

        default:
            fin_flash('err', $t['error']);
            fin_redirect($tab);
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fin_flash('err', $t['error'] . ' ' . $ex->getMessage());
        fin_redirect($tab);
    }
}
/* ------------------------------------------------------------------ */
/* Render helpers                                                      */
/* ------------------------------------------------------------------ */
$flash = $_SESSION['fin_flash'] ?? null;
unset($_SESSION['fin_flash']);
$accounts = $ready ? fin_accounts_db() : [];
$rates = fin_rates_db();

function fin_badge(string $status, array $t): string
{
    $label = $t[$status] ?? $status;
    return '<span class="fin-badge fin-badge-' . e($status) . '">' . e($label) . '</span>';
}
function fin_money_cell($amount, string $currency = 'USD'): string
{
    $cls = (float)$amount < 0 ? ' fin-neg' : '';
    return '<td class="num' . $cls . '">' . e(fin_format((float)$amount, $currency,
        (int)fin_currency_meta($currency)['decimals'])) . '</td>';
}
function fin_account_options(array $accounts, string $lang, $selected = null, bool $withNone = true): string
{
    global $t;
    $html = $withNone ? '<option value="0">' . e($t['none']) . '</option>' : '';
    foreach ($accounts as $a) {
        $html .= '<option value="' . (int)$a['id'] . '"'
            . ((int)$selected === (int)$a['id'] ? ' selected' : '') . '>'
            . e($a['code'] . ' — ' . fin_name($a, $lang)) . '</option>';
    }
    return $html;
}
function fin_currency_select(array $rates, string $selected = 'USD'): string
{
    $html = '';
    foreach (array_keys($rates) as $code) {
        $html .= '<option value="' . e($code) . '"'
            . ($code === $selected ? ' selected' : '') . '>' . e($code) . '</option>';
    }
    return $html;
}
function fin_delete_form(string $action, int $id, array $t, array $hidden = []): string
{
    $h = '';
    foreach ($hidden as $k => $v) {
        $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return '<form method="post" data-confirm="' . e($t['confirm_delete']) . '" style="display:inline">'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">' . $h
        . '<button class="fin-btn fin-btn-sm" type="submit">' . e($t['delete']) . '</button></form>';
}
function fin_table_open(array $t, string $export = ''): string
{
    $html = '<div data-fin-table><div class="fin-flex-between fin-mb">'
        . '<input class="fin-input fin-search" type="search" data-fin-search placeholder="'
        . e($t['search']) . '…">';
    if ($export !== '') {
        $html .= '<a class="fin-btn fin-btn-sm" href="?export=' . e($export) . '">'
            . e($t['export_csv']) . '</a>';
    }
    return $html . '</div><div class="fin-table-wrap"><table class="fin-table">';
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['admin_title']) ?> — Mechavision</title>
<link rel="stylesheet" href="module.css">
</head>
<body>
<main class="fin-wrap">
  <header class="fin-hero">
    <div class="fin-kicker"><span class="fin-eye"></span>MECHAVISION</div>
    <h1><?= e($t['admin_title']) ?></h1>
    <p><?= e($t['subtitle']) ?></p>
    <nav class="fin-lang">
      <?php foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $label): ?>
        <a href="?lang=<?= e($code) ?>&tab=<?= e($tab) ?>" class="<?= $code === $lang ? 'on' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <a href="index.php"><?= e($t['converter']) ?></a>
      <a href="../../admin/index.php"><?= e($t['back_site']) ?></a>
    </nav>
  </header>

  <?php if ($flash): ?>
    <div class="fin-alert <?= $flash['type'] === 'ok' ? 'fin-alert-ok' : 'fin-alert-err' ?>">
      <?= e($flash['msg']) ?>
    </div>
  <?php endif; ?>

  <?php if (!$ready): ?>
    <div class="fin-alert fin-alert-warn"><?= e($t['missing_tables']) ?></div>
  <?php endif; ?>

  <nav class="fin-tabs">
    <?php foreach ($tabs as $code): ?>
      <a href="?tab=<?= e($code) ?>" class="<?= $code === $tab ? 'on' : '' ?>"><?= e($t[$code] ?? $code) ?></a>
    <?php endforeach; ?>
  </nav>

<?php if ($tab === 'dashboard' && $ready):
    $dash = fin_dashboard_db();
    $series = fin_monthly_series(fin_ledger_db(null, null, null, 1000), 6);
    $chart = ['type' => 'bar',
        'labels' => array_column($series, 'month'),
        'series' => [
            ['name' => $t['income'], 'color' => '#2fbf71', 'values' => array_column($series, 'income')],
            ['name' => $t['expense'], 'color' => '#e11d2e', 'values' => array_column($series, 'expense')],
        ]];
    $aging = fin_aging(fin_invoices_db(null, 1000));
?>
  <div class="fin-grid fin-grid-4 fin-mb">
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['income']) ?> · <?= e($t['month']) ?></div>
      <div class="fin-stat fin-pos"><?= e(fin_format($dash['income_month'])) ?></div></div>
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['expense']) ?> · <?= e($t['month']) ?></div>
      <div class="fin-stat fin-neg"><?= e(fin_format($dash['expense_month'])) ?></div></div>
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['net']) ?> · <?= e($t['month']) ?></div>
      <div class="fin-stat <?= $dash['net_month'] < 0 ? 'fin-neg' : 'fin-pos' ?>"><?= e(fin_format($dash['net_month'])) ?></div></div>
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['receivables']) ?></div>
      <div class="fin-stat"><?= e(fin_format($dash['receivables'])) ?></div>
      <div class="fin-muted fin-small"><?= (int)$dash['unpaid_count'] ?> <?= e($t['unpaid']) ?> ·
        <?= (int)$dash['overdue_count'] ?> <?= e($t['overdue']) ?></div></div>
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['cash_balance']) ?> (1010)</div>
      <div class="fin-stat"><?= e(fin_format($dash['cash'])) ?></div></div>
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['bank_balance']) ?> (1020)</div>
      <div class="fin-stat"><?= e(fin_format($dash['bank'])) ?></div></div>
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['invoices']) ?></div>
      <div class="fin-stat"><?= (int)$dash['invoice_count'] ?></div></div>
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['journal']) ?></div>
      <div class="fin-stat"><?= (int)$dash['journal_count'] ?></div></div>
  </div>

  <section class="fin-card fin-mb">
    <h2><?= e($t['chart_income_expense']) ?></h2>
    <canvas class="fin-chart" data-fin-chart="<?= e(json_encode($chart, JSON_UNESCAPED_UNICODE)) ?>"></canvas>
  </section>

  <div class="fin-grid fin-grid-2">
    <section class="fin-card">
      <h2><?= e($t['aging']) ?></h2>
      <div class="fin-table-wrap"><table class="fin-table">
        <thead><tr><th><?= e($t['period']) ?></th><th class="num"><?= e($t['amount']) ?></th><th class="num">#</th></tr></thead>
        <tbody>
        <?php foreach (['current' => $t['current'], 'd1_30' => '1–30 ' . $t['days'],
                        'd31_60' => '31–60 ' . $t['days'], 'd61_90' => '61–90 ' . $t['days'],
                        'd90_plus' => '90+ ' . $t['days']] as $key => $label): ?>
          <tr><td><?= e($label) ?></td><?= fin_money_cell($aging[$key]['amount']) ?>
              <td class="num"><?= (int)$aging[$key]['count'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td><?= e($t['total']) ?></td><?= fin_money_cell($aging['total']['amount']) ?>
          <td class="num"><?= (int)$aging['total']['count'] ?></td></tr></tfoot>
      </table></div>
    </section>
    <section class="fin-card">
      <h2><?= e($t['rates']) ?></h2>
      <div class="fin-grid fin-grid-3">
        <?php foreach ($rates as $code => $r): ?>
          <div class="fin-rate-card">
            <div class="code"><?= e($code) ?></div>
            <div class="fin-muted fin-small">1 USD = <?= e(number_format((float)$r['rate_per_usd'], (float)$r['rate_per_usd'] < 10 ? 4 : 0)) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="fin-muted fin-small"><?= e($t['rates_note']) ?></p>
      <a class="fin-btn fin-btn-sm" href="?tab=reports"><?= e($t['reports']) ?></a>
      <a class="fin-btn fin-btn-sm" href="?tab=invoices"><?= e($t['add_payment']) ?></a>
    </section>
  </div>
<?php endif; ?>

<?php if ($tab === 'accounts' && $ready):
    $balances = fin_account_balances_db();
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = null;
    foreach ($accounts as $a) { if ((int)$a['id'] === $editId) { $edit = $a; } }
?>
  <section class="fin-card fin-mb">
    <h2><?= $edit ? e($t['edit']) : e($t['add']) ?> — <?= e($t['accounts']) ?></h2>
    <form method="post" class="fin-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="account_save">
      <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['code']) ?> *
          <input name="code" required maxlength="20" value="<?= e($edit['code'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['type']) ?>
          <select name="type">
            <?php foreach (FIN_ACCOUNT_TYPES as $type): ?>
              <option value="<?= e($type) ?>" <?= ($edit['type'] ?? '') === $type ? 'selected' : '' ?>><?= e($t[$type]) ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="fin-field"><?= e($t['parent_account']) ?>
          <select name="parent_id"><?= fin_account_options($accounts, $lang, $edit['parent_id'] ?? 0) ?></select></label>
        <label class="fin-field"><?= e($t['currency']) ?>
          <select name="currency"><?= fin_currency_select($rates, $edit['currency'] ?? 'USD') ?></select></label>
        <label class="fin-field"><?= e($t['opening_balance']) ?>
          <input type="number" step="any" name="opening_balance" value="<?= e(fin_num($edit['opening_balance'] ?? 0)) ?>"></label>
      </div>
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['name_ku']) ?><input name="name_ku" maxlength="190" value="<?= e($edit['name_ku'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['name_ar']) ?><input name="name_ar" maxlength="190" value="<?= e($edit['name_ar'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['name_en']) ?> *<input name="name_en" required maxlength="190" value="<?= e($edit['name_en'] ?? '') ?>"></label>
      </div>
      <label class="fin-field"><?= e($t['description']) ?>
        <input name="description" maxlength="500" value="<?= e($edit['description'] ?? '') ?>"></label>
      <label class="fin-flex"><input type="checkbox" name="is_active" value="1"
        <?= !$edit || $edit['is_active'] ? 'checked' : '' ?>> <?= e($t['active']) ?></label>
      <div class="fin-flex">
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($edit): ?><a class="fin-btn" href="?tab=accounts"><?= e($t['cancel']) ?></a><?php endif; ?>
      </div>
    </form>
  </section>

  <section class="fin-card">
    <h2><?= e($t['accounts']) ?></h2>
    <?php if ($balances === []): ?><p class="fin-muted"><?= e($t['no_data']) ?></p><?php else: ?>
    <?= fin_table_open($t, 'accounts') ?>
      <thead><tr><th><?= e($t['code']) ?></th><th><?= e($t['name']) ?></th><th><?= e($t['type']) ?></th>
        <th class="num"><?= e($t['debit']) ?></th><th class="num"><?= e($t['credit']) ?></th>
        <th class="num"><?= e($t['balance']) ?></th><th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr></thead>
      <tbody>
      <?php foreach ($balances as $a): ?>
        <tr>
          <td><?= e($a['code']) ?></td>
          <td><?= e(fin_name($a, $lang)) ?><div class="fin-muted fin-small"><?= e($a['name_en']) ?></div></td>
          <td><?= fin_badge((string)$a['type'], $t) ?></td>
          <?= fin_money_cell($a['debit_total'], $a['currency']) ?>
          <?= fin_money_cell($a['credit_total'], $a['currency']) ?>
          <?= fin_money_cell($a['balance'], $a['currency']) ?>
          <td><?= $a['is_active'] ? e($t['active']) : e($t['inactive']) ?></td>
          <td class="fin-flex">
            <a class="fin-btn fin-btn-sm" href="?tab=accounts&edit=<?= (int)$a['id'] ?>"><?= e($t['edit']) ?></a>
            <?= fin_delete_form('account_delete', (int)$a['id'], $t) ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($tab === 'journal' && $ready):
    $entries = fin_journal_db(200);
    $viewId = (int)($_GET['view'] ?? 0);
    $viewLines = $viewId > 0 ? fin_journal_lines_db($viewId) : [];
    $lineRow = static function () use ($accounts, $lang, $t) {
        return '<div class="fin-line-row">'
            . '<label class="fin-field">' . e($t['accounts']) . '<select name="line_account[]">'
            . fin_account_options($accounts, $lang, 0, false) . '</select></label>'
            . '<label class="fin-field">' . e($t['debit'])
            . '<input type="number" step="any" min="0" name="line_debit[]" data-line-debit value="0"></label>'
            . '<label class="fin-field">' . e($t['credit'])
            . '<input type="number" step="any" min="0" name="line_credit[]" data-line-credit value="0"></label>'
            . '<button class="fin-btn fin-btn-sm" type="button" data-line-remove>×</button></div>';
    };
?>
  <section class="fin-card fin-mb">
    <h2><?= e($t['add']) ?> — <?= e($t['journal']) ?></h2>
    <form method="post" class="fin-form" data-fin-journal>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="journal_create">
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['date']) ?>
          <input type="date" name="entry_date" required value="<?= e(date('Y-m-d')) ?>"></label>
        <label class="fin-field"><?= e($t['reference']) ?>
          <input name="reference" maxlength="120"></label>
        <label class="fin-field"><?= e($t['currency']) ?>
          <select name="currency"><?= fin_currency_select($rates) ?></select></label>
        <label class="fin-field"><?= e($t['status']) ?>
          <select name="status">
            <option value="posted"><?= e($t['posted']) ?></option>
            <option value="draft"><?= e($t['draft']) ?></option>
          </select></label>
      </div>
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['memo']) ?> (KU)<input name="memo_ku" maxlength="500"></label>
        <label class="fin-field"><?= e($t['memo']) ?> (AR)<input name="memo_ar" maxlength="500"></label>
        <label class="fin-field"><?= e($t['memo']) ?> (EN)<input name="memo_en" maxlength="500"></label>
      </div>
      <div data-journal-lines class="fin-grid">
        <?= $lineRow() ?><?= $lineRow() ?>
      </div>
      <template data-journal-template><?= $lineRow() ?></template>
      <div class="fin-flex-between">
        <button class="fin-btn" type="button" data-journal-add>+ <?= e($t['add_line']) ?></button>
        <span data-journal-status data-ok="<?= e($t['balanced']) ?>" data-bad="<?= e($t['unbalanced']) ?>"></span>
      </div>
      <p class="fin-muted fin-small"><?= e($t['journal_must_balance']) ?></p>
      <button class="fin-btn fin-btn-red" type="submit"><?= e($t['save']) ?></button>
    </form>
  </section>

  <?php if ($viewId > 0): ?>
  <section class="fin-card fin-mb">
    <h2><?= e($t['journal']) ?> #<?= $viewId ?></h2>
    <div class="fin-table-wrap"><table class="fin-table">
      <thead><tr><th><?= e($t['code']) ?></th><th><?= e($t['name']) ?></th>
        <th class="num"><?= e($t['debit']) ?></th><th class="num"><?= e($t['credit']) ?></th>
        <th><?= e($t['memo']) ?></th></tr></thead>
      <tbody>
      <?php $vd = 0; $vc = 0; foreach ($viewLines as $l): $vd += (float)$l['debit']; $vc += (float)$l['credit']; ?>
        <tr><td><?= e($l['account_code']) ?></td><td><?= e(fin_name($l, $lang)) ?></td>
          <?= fin_money_cell($l['debit']) ?><?= fin_money_cell($l['credit']) ?>
          <td><?= e($l['memo']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td colspan="2"><?= e($t['total']) ?></td>
        <?= fin_money_cell($vd) ?><?= fin_money_cell($vc) ?>
        <td><?= abs($vd - $vc) < 0.005 ? '✓ ' . e($t['balanced']) : '✗ ' . e($t['unbalanced']) ?></td></tr></tfoot>
    </table></div>
  </section>
  <?php endif; ?>

  <section class="fin-card">
    <h2><?= e($t['journal']) ?></h2>
    <?php if ($entries === []): ?><p class="fin-muted"><?= e($t['no_data']) ?></p><?php else: ?>
    <?= fin_table_open($t, 'journal') ?>
      <thead><tr><th><?= e($t['entry_no']) ?></th><th><?= e($t['date']) ?></th><th><?= e($t['memo']) ?></th>
        <th class="num"><?= e($t['debit']) ?></th><th class="num"><?= e($t['credit']) ?></th>
        <th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr></thead>
      <tbody>
      <?php foreach ($entries as $je): ?>
        <tr>
          <td><a href="?tab=journal&view=<?= (int)$je['id'] ?>"><?= e($je['entry_no']) ?></a></td>
          <td><?= e($je['entry_date']) ?></td>
          <td><?= e(fin_name($je, $lang, 'memo')) ?>
            <div class="fin-muted fin-small"><?= e($je['reference']) ?> · <?= (int)$je['line_count'] ?> <?= e($t['item']) ?></div></td>
          <?= fin_money_cell($je['total_debit'], $je['currency']) ?>
          <?= fin_money_cell($je['total_credit'], $je['currency']) ?>
          <td><?= fin_badge((string)$je['status'], $t) ?></td>
          <td class="fin-flex">
            <form method="post" style="display:inline"><?= csrf_field() ?>
              <input type="hidden" name="action" value="journal_status">
              <input type="hidden" name="id" value="<?= (int)$je['id'] ?>">
              <select name="status" class="fin-input" style="width:auto;display:inline-block;padding:4px">
                <?php foreach (['draft', 'posted', 'reversed'] as $s): ?>
                  <option value="<?= e($s) ?>" <?= $je['status'] === $s ? 'selected' : '' ?>><?= e($t[$s]) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="fin-btn fin-btn-sm" type="submit"><?= e($t['save']) ?></button>
            </form>
            <?= fin_delete_form('journal_delete', (int)$je['id'], $t) ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($tab === 'ledger' && $ready):
    $kindFilter = in_array($_GET['kind'] ?? '', ['income', 'expense'], true) ? $_GET['kind'] : null;
    $from = fin_valid_date($_GET['from'] ?? null) ? $_GET['from'] : null;
    $to = fin_valid_date($_GET['to'] ?? null) ? $_GET['to'] : null;
    $rows = fin_ledger_db($kindFilter, $from, $to, 500);
    $totals = fin_ledger_totals($rows);
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId > 0 ? fin_query_one('SELECT * FROM mv_fin_transactions WHERE id=?', [$editId]) : null;
?>
  <div class="fin-grid fin-grid-3 fin-mb">
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['income']) ?></div>
      <div class="fin-stat fin-pos"><?= e(fin_format($totals['income'])) ?></div></div>
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['expense']) ?></div>
      <div class="fin-stat fin-neg"><?= e(fin_format($totals['expense'])) ?></div></div>
    <div class="fin-card"><div class="fin-stat-label"><?= e($t['net']) ?></div>
      <div class="fin-stat <?= $totals['net'] < 0 ? 'fin-neg' : 'fin-pos' ?>"><?= e(fin_format($totals['net'])) ?></div></div>
  </div>

  <section class="fin-card fin-mb">
    <h2><?= $edit ? e($t['edit']) : e($t['add']) ?> — <?= e($t['ledger']) ?></h2>
    <form method="post" class="fin-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="ledger_save">
      <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['date']) ?>
          <input type="date" name="entry_date" required value="<?= e($edit['entry_date'] ?? date('Y-m-d')) ?>"></label>
        <label class="fin-field"><?= e($t['type']) ?>
          <select name="kind">
            <option value="income" <?= ($edit['kind'] ?? '') === 'income' ? 'selected' : '' ?>><?= e($t['income']) ?></option>
            <option value="expense" <?= ($edit['kind'] ?? 'expense') === 'expense' ? 'selected' : '' ?>><?= e($t['expense']) ?></option>
          </select></label>
        <label class="fin-field"><?= e($t['accounts']) ?>
          <select name="account_id"><?= fin_account_options($accounts, $lang, $edit['account_id'] ?? 0) ?></select></label>
        <label class="fin-field"><?= e($t['category']) ?>
          <input name="category" maxlength="120" value="<?= e($edit['category'] ?? '') ?>"></label>
      </div>
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['amount']) ?> *
          <input type="number" step="any" min="0" name="amount" required value="<?= e(fin_num($edit['amount'] ?? 0)) ?>"></label>
        <label class="fin-field"><?= e($t['currency']) ?>
          <select name="currency"><?= fin_currency_select($rates, $edit['currency'] ?? 'USD') ?></select></label>
        <label class="fin-field"><?= e($t['method']) ?>
          <select name="method">
            <?php foreach (['cash', 'bank', 'transfer', 'card'] as $m): ?>
              <option value="<?= e($m) ?>" <?= ($edit['method'] ?? '') === $m ? 'selected' : '' ?>><?= e($t[$m]) ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="fin-field"><?= e($t['counterparty']) ?>
          <input name="counterparty" maxlength="190" value="<?= e($edit['counterparty'] ?? '') ?>"></label>
      </div>
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['reference']) ?>
          <input name="reference" maxlength="120" value="<?= e($edit['reference'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['notes']) ?>
          <input name="notes" maxlength="500" value="<?= e($edit['notes'] ?? '') ?>"></label>
      </div>
      <div class="fin-flex">
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($edit): ?><a class="fin-btn" href="?tab=ledger"><?= e($t['cancel']) ?></a><?php endif; ?>
      </div>
    </form>
  </section>

  <section class="fin-card">
    <div class="fin-flex-between">
      <h2><?= e($t['ledger']) ?></h2>
      <form method="get" class="fin-flex">
        <input type="hidden" name="tab" value="ledger">
        <select name="kind" class="fin-input" style="width:auto">
          <option value=""><?= e($t['all']) ?></option>
          <option value="income" <?= $kindFilter === 'income' ? 'selected' : '' ?>><?= e($t['income']) ?></option>
          <option value="expense" <?= $kindFilter === 'expense' ? 'selected' : '' ?>><?= e($t['expense']) ?></option>
        </select>
        <input type="date" name="from" class="fin-input" style="width:auto" value="<?= e($from ?? '') ?>">
        <input type="date" name="to" class="fin-input" style="width:auto" value="<?= e($to ?? '') ?>">
        <button class="fin-btn fin-btn-sm" type="submit"><?= e($t['filter']) ?></button>
      </form>
    </div>
    <?php if ($rows === []): ?><p class="fin-muted"><?= e($t['no_data']) ?></p><?php else: ?>
    <?= fin_table_open($t, 'ledger') ?>
      <thead><tr><th><?= e($t['date']) ?></th><th><?= e($t['type']) ?></th><th><?= e($t['category']) ?></th>
        <th><?= e($t['counterparty']) ?></th><th><?= e($t['method']) ?></th>
        <th class="num"><?= e($t['amount']) ?></th><th><?= e($t['actions']) ?></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e($r['entry_date']) ?></td>
          <td><?= fin_badge((string)$r['kind'], $t) ?></td>
          <td><?= e($r['category']) ?>
            <div class="fin-muted fin-small"><?= e(trim(($r['account_code'] ?? '') . ' ' . fin_name($r, $lang))) ?></div></td>
          <td><?= e($r['counterparty']) ?><div class="fin-muted fin-small"><?= e($r['reference']) ?></div></td>
          <td><?= e($t[$r['method']] ?? $r['method']) ?></td>
          <?= fin_money_cell($r['kind'] === 'expense' ? -(float)$r['amount'] : (float)$r['amount'], $r['currency']) ?>
          <td class="fin-flex">
            <a class="fin-btn fin-btn-sm" href="?tab=ledger&edit=<?= (int)$r['id'] ?>"><?= e($t['edit']) ?></a>
            <?= fin_delete_form('ledger_delete', (int)$r['id'], $t) ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($tab === 'invoices' && $ready):
    $invoices = fin_invoices_db(null, 500);
    $payments = fin_payments_db(null, 100);
    $viewId = (int)($_GET['view'] ?? 0);
    $viewItems = $viewId > 0 ? fin_invoice_items_db($viewId) : [];
    $itemRow = static function () use ($t) {
        return '<div class="fin-item-row">'
            . '<label class="fin-field">' . e($t['item'])
            . '<input name="item_desc[]" maxlength="500"></label>'
            . '<label class="fin-field">' . e($t['quantity'])
            . '<input type="number" step="any" min="0" name="item_qty[]" data-item-qty value="1"></label>'
            . '<label class="fin-field">' . e($t['unit_price'])
            . '<input type="number" step="any" min="0" name="item_price[]" data-item-price value="0"></label>'
            . '<label class="fin-field">' . e($t['discount_pct'])
            . '<input type="number" step="any" min="0" max="100" name="item_disc[]" data-item-disc value="0"></label>'
            . '<button class="fin-btn fin-btn-sm" type="button" data-item-remove>×</button></div>';
    };
?>
  <section class="fin-card fin-mb">
    <h2><?= e($t['add']) ?> — <?= e($t['invoices']) ?></h2>
    <form method="post" class="fin-form" data-fin-invoice>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="invoice_create">
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['client']) ?> *
          <input name="client_name" required maxlength="190"></label>
        <label class="fin-field"><?= e($t['email']) ?>
          <input type="email" name="client_email" maxlength="190"></label>
        <label class="fin-field"><?= e($t['phone']) ?>
          <input name="client_phone" maxlength="60"></label>
        <label class="fin-field"><?= e($t['invoice_no']) ?>
          <input name="invoice_no" maxlength="30" placeholder="INV-<?= e(date('Y')) ?>-0001"></label>
      </div>
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['issue_date']) ?>
          <input type="date" name="issue_date" required value="<?= e(date('Y-m-d')) ?>"></label>
        <label class="fin-field"><?= e($t['due_date']) ?>
          <input type="date" name="due_date" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>"></label>
        <label class="fin-field"><?= e($t['currency']) ?>
          <select name="currency"><?= fin_currency_select($rates) ?></select></label>
        <label class="fin-field"><?= e($t['discount_pct']) ?>
          <input type="number" step="any" min="0" max="100" name="discount_pct" data-inv-discount value="0"></label>
        <label class="fin-field"><?= e($t['tax_pct']) ?>
          <input type="number" step="any" min="0" max="100" name="tax_pct" data-inv-tax value="0"></label>
      </div>
      <div data-invoice-items class="fin-grid"><?= $itemRow() ?></div>
      <template data-invoice-template><?= $itemRow() ?></template>
      <div class="fin-flex-between">
        <button class="fin-btn" type="button" data-invoice-add>+ <?= e($t['add_item']) ?></button>
        <span class="fin-balance-live" data-invoice-totals></span>
      </div>
      <label class="fin-field"><?= e($t['notes']) ?><input name="notes" maxlength="1000"></label>
      <button class="fin-btn fin-btn-red" type="submit"><?= e($t['save']) ?></button>
    </form>
  </section>

  <?php if ($viewId > 0 && $viewItems !== []): ?>
  <section class="fin-card fin-mb">
    <h2><?= e($t['invoices']) ?> #<?= $viewId ?></h2>
    <div class="fin-table-wrap"><table class="fin-table">
      <thead><tr><th><?= e($t['item']) ?></th><th class="num"><?= e($t['quantity']) ?></th>
        <th class="num"><?= e($t['unit_price']) ?></th><th class="num"><?= e($t['discount_pct']) ?></th>
        <th class="num"><?= e($t['total']) ?></th></tr></thead>
      <tbody>
      <?php foreach ($viewItems as $item): ?>
        <tr><td><?= e($item['description']) ?></td>
          <td class="num"><?= e(rtrim(rtrim(number_format((float)$item['quantity'], 3), '0'), '.')) ?></td>
          <?= fin_money_cell($item['unit_price']) ?>
          <td class="num"><?= e(number_format((float)$item['discount_pct'], 1)) ?>%</td>
          <?= fin_money_cell($item['line_total']) ?></tr>
      <?php endforeach; ?>
      </tbody></table></div>
  </section>
  <?php endif; ?>

  <section class="fin-card fin-mb">
    <h2><?= e($t['invoices']) ?></h2>
    <?php if ($invoices === []): ?><p class="fin-muted"><?= e($t['no_data']) ?></p><?php else: ?>
    <?= fin_table_open($t, 'invoices') ?>
      <thead><tr><th><?= e($t['invoice_no']) ?></th><th><?= e($t['client']) ?></th>
        <th><?= e($t['due_date']) ?></th><th class="num"><?= e($t['total']) ?></th>
        <th class="num"><?= e($t['paid']) ?></th><th class="num"><?= e($t['remaining']) ?></th>
        <th><?= e($t['status']) ?></th><th><?= e($t['actions']) ?></th></tr></thead>
      <tbody>
      <?php foreach ($invoices as $inv): ?>
        <tr>
          <td><a href="?tab=invoices&view=<?= (int)$inv['id'] ?>"><?= e($inv['invoice_no']) ?></a>
            <div class="fin-muted fin-small"><?= e($inv['issue_date']) ?></div></td>
          <td><?= e($inv['client_name']) ?>
            <div class="fin-muted fin-small"><?= e($inv['client_email']) ?></div></td>
          <td><?= e($inv['due_date'] ?? '—') ?></td>
          <?= fin_money_cell($inv['total'], $inv['currency']) ?>
          <?= fin_money_cell($inv['paid_amount'], $inv['currency']) ?>
          <?= fin_money_cell($inv['remaining'], $inv['currency']) ?>
          <td><?= fin_badge((string)$inv['computed_status'], $t) ?></td>
          <td>
            <?php if ((float)$inv['remaining'] > 0 && $inv['computed_status'] !== 'cancelled'): ?>
            <form method="post" class="fin-flex">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="payment_add">
              <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">
              <input type="number" step="any" min="0" name="amount" required
                     class="fin-input" style="width:110px" placeholder="<?= e($t['amount']) ?>"
                     max="<?= e(fin_num($inv['remaining'])) ?>">
              <input type="date" name="paid_on" class="fin-input" style="width:auto" value="<?= e(date('Y-m-d')) ?>">
              <select name="method" class="fin-input" style="width:auto">
                <?php foreach (['cash', 'bank', 'transfer', 'card'] as $m): ?>
                  <option value="<?= e($m) ?>"><?= e($t[$m]) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="fin-btn fin-btn-sm fin-btn-red" type="submit"><?= e($t['add_payment']) ?></button>
            </form>
            <?php endif; ?>
            <div class="fin-flex fin-mt">
              <?php if ($inv['computed_status'] !== 'paid' && $inv['computed_status'] !== 'cancelled'): ?>
              <form method="post" data-confirm="<?= e($t['confirm_delete']) ?>" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="invoice_cancel">
                <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
                <button class="fin-btn fin-btn-sm" type="submit"><?= e($t['cancelled']) ?></button>
              </form>
              <?php endif; ?>
              <?= fin_delete_form('invoice_delete', (int)$inv['id'], $t) ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div></div>
    <?php endif; ?>
  </section>

  <section class="fin-card">
    <h2><?= e($t['payments']) ?></h2>
    <?php if ($payments === []): ?><p class="fin-muted"><?= e($t['no_data']) ?></p><?php else: ?>
    <div class="fin-table-wrap"><table class="fin-table">
      <thead><tr><th><?= e($t['date']) ?></th><th><?= e($t['invoice_no']) ?></th>
        <th><?= e($t['client']) ?></th><th><?= e($t['method']) ?></th>
        <th><?= e($t['reference']) ?></th><th class="num"><?= e($t['amount']) ?></th>
        <th><?= e($t['actions']) ?></th></tr></thead>
      <tbody>
      <?php foreach ($payments as $p): ?>
        <tr><td><?= e($p['paid_on']) ?></td><td><?= e($p['invoice_no']) ?></td>
          <td><?= e($p['client_name'] ?? '') ?></td>
          <td><?= e($t[$p['method']] ?? $p['method']) ?></td>
          <td><?= e($p['reference']) ?></td>
          <?= fin_money_cell($p['amount']) ?>
          <td><?= fin_delete_form('payment_delete', (int)$p['id'], $t) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($tab === 'budgets' && $ready):
    $year = max(2000, min(2100, (int)($_GET['year'] ?? date('Y'))));
    $budgets = fin_budgets_db($year);
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId > 0 ? fin_query_one('SELECT * FROM mv_fin_budgets WHERE id=?', [$editId]) : null;
?>
  <section class="fin-card fin-mb">
    <h2><?= $edit ? e($t['edit']) : e($t['add']) ?> — <?= e($t['budgets']) ?></h2>
    <form method="post" class="fin-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="budget_save">
      <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['name_ku']) ?><input name="name_ku" maxlength="190" value="<?= e($edit['name_ku'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['name_ar']) ?><input name="name_ar" maxlength="190" value="<?= e($edit['name_ar'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['name_en']) ?><input name="name_en" maxlength="190" value="<?= e($edit['name_en'] ?? '') ?>"></label>
      </div>
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['accounts']) ?>
          <select name="account_id"><?= fin_account_options($accounts, $lang, $edit['account_id'] ?? 0) ?></select></label>
        <label class="fin-field"><?= e($t['category']) ?><input name="category" maxlength="120" value="<?= e($edit['category'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['type']) ?><select name="kind">
          <option value="expense" <?= ($edit['kind'] ?? 'expense') === 'expense' ? 'selected' : '' ?>><?= e($t['expense']) ?></option>
          <option value="income" <?= ($edit['kind'] ?? '') === 'income' ? 'selected' : '' ?>><?= e($t['income']) ?></option>
        </select></label>
        <label class="fin-field"><?= e($t['year']) ?>
          <input type="number" name="period_year" min="2000" max="2100" value="<?= (int)($edit['period_year'] ?? $year) ?>"></label>
        <label class="fin-field"><?= e($t['month']) ?> (0 = <?= e($t['year']) ?>)
          <input type="number" name="period_month" min="0" max="12" value="<?= (int)($edit['period_month'] ?? 0) ?>"></label>
        <label class="fin-field"><?= e($t['amount']) ?> *
          <input type="number" step="any" min="0" name="amount" required value="<?= e(fin_num($edit['amount'] ?? 0)) ?>"></label>
        <label class="fin-field"><?= e($t['currency']) ?>
          <select name="currency"><?= fin_currency_select($rates, $edit['currency'] ?? 'USD') ?></select></label>
      </div>
      <div class="fin-flex"><button class="fin-btn fin-btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($edit): ?><a class="fin-btn" href="?tab=budgets"><?= e($t['cancel']) ?></a><?php endif; ?></div>
    </form>
  </section>
  <section class="fin-card">
    <div class="fin-flex-between"><h2><?= e($t['budgets']) ?> — <?= $year ?></h2>
      <form method="get" class="fin-flex"><input type="hidden" name="tab" value="budgets">
        <input type="number" name="year" class="fin-input" style="width:110px" value="<?= $year ?>">
        <button class="fin-btn fin-btn-sm" type="submit"><?= e($t['filter']) ?></button></form></div>
    <?php if ($budgets === []): ?><p class="fin-muted"><?= e($t['no_data']) ?></p><?php else: ?>
    <?= fin_table_open($t) ?>
      <thead><tr><th><?= e($t['name']) ?></th><th><?= e($t['period']) ?></th><th><?= e($t['type']) ?></th>
        <th class="num"><?= e($t['budgeted']) ?></th><th class="num"><?= e($t['actual']) ?></th>
        <th class="num"><?= e($t['variance']) ?></th><th><?= e($t['used_pct']) ?></th>
        <th><?= e($t['actions']) ?></th></tr></thead><tbody>
      <?php foreach ($budgets as $b): $v = $b['variance']; ?>
        <tr>
          <td><?= e(fin_name($b, $lang)) ?><div class="fin-muted fin-small">
            <?= e(trim(($b['account_code'] ?? '') . ' ' . ($b['category'] ?? ''))) ?></div></td>
          <td><?= (int)$b['period_year'] ?><?= $b['period_month'] ? '-' . str_pad((string)$b['period_month'], 2, '0', STR_PAD_LEFT) : '' ?></td>
          <td><?= fin_badge((string)$b['kind'], $t) ?></td>
          <?= fin_money_cell($v['budget'], $b['currency']) ?>
          <?= fin_money_cell($v['actual'], $b['currency']) ?>
          <td class="num <?= $v['favourable'] ? 'fin-pos' : 'fin-neg' ?>"><?= e(fin_format($v['variance'], $b['currency'])) ?></td>
          <td><div class="fin-bar <?= $v['over'] ? 'over' : '' ?>">
              <span style="width:<?= e(min(100, max(0, $v['used_pct']))) ?>%"></span></div>
            <span class="fin-small"><?= e(number_format($v['used_pct'], 1)) ?>%</span></td>
          <td class="fin-flex">
            <a class="fin-btn fin-btn-sm" href="?tab=budgets&edit=<?= (int)$b['id'] ?>"><?= e($t['edit']) ?></a>
            <?= fin_delete_form('budget_delete', (int)$b['id'], $t) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($tab === 'rates' && $ready):
    $editCode = strtoupper(trim((string)($_GET['edit'] ?? '')));
    $edit = $rates[$editCode] ?? null;
?>
  <section class="fin-card fin-mb">
    <h2><?= $edit ? e($t['edit']) : e($t['add']) ?> — <?= e($t['rates']) ?></h2>
    <form method="post" class="fin-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="rate_save">
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['code']) ?> *
          <input name="code" required maxlength="3" pattern="[A-Za-z]{3}" value="<?= e($edit['code'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['symbol']) ?><input name="symbol" maxlength="10" value="<?= e($edit['symbol'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['rate_per_usd']) ?> *
          <input type="number" step="any" min="0" name="rate_per_usd" required
                 value="<?= e(rtrim(rtrim(number_format((float)($edit['rate_per_usd'] ?? 1), 8, '.', ''), '0'), '.')) ?>"></label>
        <label class="fin-field"><?= e($t['decimals']) ?>
          <input type="number" name="decimals" min="0" max="4" value="<?= (int)($edit['decimals'] ?? 2) ?>"></label>
      </div>
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['name_ku']) ?><input name="name_ku" maxlength="120" value="<?= e($edit['name_ku'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['name_ar']) ?><input name="name_ar" maxlength="120" value="<?= e($edit['name_ar'] ?? '') ?>"></label>
        <label class="fin-field"><?= e($t['name_en']) ?><input name="name_en" maxlength="120" value="<?= e($edit['name_en'] ?? '') ?>"></label>
      </div>
      <label class="fin-flex"><input type="checkbox" name="is_active" value="1"
        <?= !$edit || !empty($edit['is_active']) ? 'checked' : '' ?>> <?= e($t['active']) ?></label>
      <p class="fin-muted fin-small"><?= e($t['rates_note']) ?> 1 USD = 1310 IQD · 1 USD = 0.92 EUR</p>
      <div class="fin-flex"><button class="fin-btn fin-btn-red" type="submit"><?= e($t['save']) ?></button>
        <?php if ($edit): ?><a class="fin-btn" href="?tab=rates"><?= e($t['cancel']) ?></a><?php endif; ?></div>
    </form>
  </section>
  <section class="fin-card"><h2><?= e($t['rates']) ?></h2>
    <div class="fin-table-wrap"><table class="fin-table">
      <thead><tr><th><?= e($t['code']) ?></th><th><?= e($t['name']) ?></th><th><?= e($t['symbol']) ?></th>
        <th class="num"><?= e($t['rate_per_usd']) ?></th><th class="num">100 USD =</th>
        <th><?= e($t['updated']) ?></th><th><?= e($t['actions']) ?></th></tr></thead><tbody>
      <?php foreach ($rates as $code => $r): ?>
        <tr><td><strong><?= e($code) ?></strong></td><td><?= e(fin_name($r, $lang)) ?></td>
          <td><?= e($r['symbol'] ?? '') ?></td>
          <td class="num"><?= e(number_format((float)$r['rate_per_usd'], 8)) ?></td>
          <td class="num"><?= e(fin_format(fin_convert(100, 'USD', $code, fin_rate_map($rates)) ?? 0, $code, (int)($r['decimals'] ?? 2))) ?></td>
          <td><?= e(substr((string)($r['updated_at'] ?? '—'), 0, 16)) ?></td>
          <td class="fin-flex">
            <a class="fin-btn fin-btn-sm" href="?tab=rates&edit=<?= e($code) ?>"><?= e($t['edit']) ?></a>
            <?php if ($code !== 'USD'): ?>
            <form method="post" data-confirm="<?= e($t['confirm_delete']) ?>" style="display:inline">
              <?= csrf_field() ?><input type="hidden" name="action" value="rate_delete">
              <input type="hidden" name="code" value="<?= e($code) ?>">
              <button class="fin-btn fin-btn-sm" type="submit"><?= e($t['delete']) ?></button></form>
            <?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
  </section>
<?php endif; ?>

<?php if ($tab === 'reports' && $ready):
    $from = fin_valid_date($_GET['from'] ?? null) ? $_GET['from'] : date('Y-01-01');
    $to = fin_valid_date($_GET['to'] ?? null) ? $_GET['to'] : date('Y-m-d');
    $balances = fin_account_balances_db($from, $to);
    $pl = fin_profit_loss($balances);
    $bs = fin_balance_sheet($balances, $pl['net']);
    $trial = fin_trial_balance($balances);
    $tax = fin_tax_summary(fin_invoices_db(null, 1000));
    $fcStart = max(-1e9, min(1e9, (float)($_GET['fc_start'] ?? fin_dashboard_db()['cash'] + fin_dashboard_db()['bank'])));
    $fcIn = max(0.0, (float)($_GET['fc_in'] ?? 1000));
    $fcOut = max(0.0, (float)($_GET['fc_out'] ?? 700));
    $fcMonths = max(1, min(24, (int)($_GET['fc_months'] ?? 6)));
    $fcGrowth = max(-50.0, min(100.0, (float)($_GET['fc_growth'] ?? 0)));
    $forecast = fin_cashflow_forecast($fcStart, $fcIn, $fcOut, $fcMonths, $fcGrowth, 0,
        fin_forecast_oneoffs_db($fcMonths));
    $low = fin_forecast_low_point($forecast);
    $fcChart = ['type' => 'line', 'color' => '#e11d2e',
        'labels' => array_column($forecast, 'month'),
        'values' => array_column($forecast, 'closing')];
    $plRows = static function (array $rows) {
        $h = '';
        foreach ($rows as $r) {
            $h .= '<tr><td>' . e($r['code']) . '</td><td>' . e($r['name_en']) . '</td>'
                . fin_money_cell($r['balance'], $r['currency'] ?? 'USD') . '</tr>';
        }
        return $h ?: '<tr><td colspan="3" class="fin-muted">—</td></tr>';
    };
?>
  <form method="get" class="fin-flex fin-mb">
    <input type="hidden" name="tab" value="reports">
    <label><?= e($t['from_date']) ?> <input type="date" name="from" class="fin-input" style="width:auto" value="<?= e($from) ?>"></label>
    <label><?= e($t['to_date']) ?> <input type="date" name="to" class="fin-input" style="width:auto" value="<?= e($to) ?>"></label>
    <button class="fin-btn fin-btn-red" type="submit"><?= e($t['filter']) ?></button>
    <button class="fin-btn" type="button" onclick="window.print()">🖨</button>
  </form>

  <div class="fin-grid fin-grid-2 fin-mb">
    <section class="fin-card"><h2><?= e($t['profit_loss']) ?></h2>
      <div class="fin-table-wrap"><table class="fin-table">
        <thead><tr><th><?= e($t['code']) ?></th><th><?= e($t['revenue']) ?></th><th class="num"><?= e($t['amount']) ?></th></tr></thead>
        <tbody><?= $plRows($pl['revenue_rows']) ?></tbody>
        <tfoot><tr><td colspan="2"><?= e($t['income']) ?></td><?= fin_money_cell($pl['revenue']) ?></tr></tfoot>
      </table></div>
      <div class="fin-table-wrap fin-mt"><table class="fin-table">
        <thead><tr><th><?= e($t['code']) ?></th><th><?= e($t['expense']) ?></th><th class="num"><?= e($t['amount']) ?></th></tr></thead>
        <tbody><?= $plRows($pl['expense_rows']) ?></tbody>
        <tfoot><tr><td colspan="2"><?= e($t['expense']) ?></td><?= fin_money_cell($pl['expenses']) ?></tr></tfoot>
      </table></div>
      <div class="fin-result fin-mt"><div class="fin-stat-label"><?= e($t['net']) ?></div>
        <div class="fin-big <?= $pl['net'] < 0 ? 'fin-neg' : 'fin-pos' ?>"><?= e(fin_format($pl['net'])) ?></div>
        <div class="fin-muted"><?= e($t['margin']) ?>: <?= e(number_format($pl['margin_pct'], 2)) ?>%</div></div>
    </section>

    <section class="fin-card"><h2><?= e($t['balance_sheet']) ?></h2>
      <div class="fin-table-wrap"><table class="fin-table">
        <thead><tr><th><?= e($t['code']) ?></th><th><?= e($t['asset']) ?></th><th class="num"><?= e($t['amount']) ?></th></tr></thead>
        <tbody><?= $plRows($bs['assets']) ?></tbody>
        <tfoot><tr><td colspan="2"><?= e($t['total']) ?> — <?= e($t['asset']) ?></td><?= fin_money_cell($bs['total_assets']) ?></tr></tfoot>
      </table></div>
      <div class="fin-table-wrap fin-mt"><table class="fin-table">
        <tbody>
          <tr><td colspan="2"><?= e($t['liability']) ?></td><?= fin_money_cell($bs['total_liabilities']) ?></tr>
          <tr><td colspan="2"><?= e($t['equity']) ?></td><?= fin_money_cell($bs['total_equity']) ?></tr>
          <tr><td colspan="2"><?= e($t['net']) ?> (<?= e($t['period']) ?>)</td><?= fin_money_cell($bs['retained_earnings']) ?></tr>
        </tbody>
        <tfoot><tr><td colspan="2"><?= e($t['liability']) ?> + <?= e($t['equity']) ?></td>
          <?= fin_money_cell($bs['liab_plus_equity']) ?></tr></tfoot>
      </table></div>
      <p class="<?= $bs['balanced'] ? 'fin-pos' : 'fin-neg' ?>">
        <?= $bs['balanced'] ? '✓ ' . e($t['balanced']) : '✗ ' . e($t['difference']) . ': ' . e(fin_format($bs['difference'])) ?>
      </p>
      <h3><?= e($t['trial_balance']) ?></h3>
      <p class="fin-muted"><?= e($t['debit']) ?>: <?= e(fin_format($trial['debit'])) ?> ·
        <?= e($t['credit']) ?>: <?= e(fin_format($trial['credit'])) ?> ·
        <?= $trial['balanced'] ? '✓ ' . e($t['balanced']) : '✗ ' . e($t['unbalanced']) ?></p>
    </section>
  </div>

  <div class="fin-grid fin-grid-2 fin-mb">
    <section class="fin-card"><h2><?= e($t['tax_summary']) ?></h2>
      <?php if ($tax['by_rate'] === []): ?><p class="fin-muted"><?= e($t['no_data']) ?></p><?php else: ?>
      <div class="fin-table-wrap"><table class="fin-table">
        <thead><tr><th><?= e($t['tax_pct']) ?></th><th class="num"><?= e($t['subtotal']) ?></th>
          <th class="num"><?= e($t['tax_amount']) ?></th><th class="num">#</th></tr></thead><tbody>
        <?php foreach ($tax['by_rate'] as $r): ?>
          <tr><td><?= e(number_format($r['tax_pct'], 2)) ?>%</td>
            <?= fin_money_cell($r['taxable']) ?><?= fin_money_cell($r['tax']) ?>
            <td class="num"><?= (int)$r['count'] ?></td></tr>
        <?php endforeach; ?></tbody>
        <tfoot><tr><td><?= e($t['total']) ?> (<?= e(number_format($tax['effective_pct'], 2)) ?>%)</td>
          <?= fin_money_cell($tax['taxable']) ?><?= fin_money_cell($tax['tax']) ?><td></td></tr></tfoot>
      </table></div><?php endif; ?>
    </section>

    <section class="fin-card"><h2><?= e($t['cashflow']) ?></h2>
      <form method="get" class="fin-form">
        <input type="hidden" name="tab" value="reports">
        <input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>">
        <div class="fin-form-row">
          <label class="fin-field"><?= e($t['starting_balance']) ?>
            <input type="number" step="any" name="fc_start" value="<?= e(fin_num($fcStart)) ?>"></label>
          <label class="fin-field"><?= e($t['monthly_income']) ?>
            <input type="number" step="any" min="0" name="fc_in" value="<?= e(fin_num($fcIn)) ?>"></label>
          <label class="fin-field"><?= e($t['monthly_expense']) ?>
            <input type="number" step="any" min="0" name="fc_out" value="<?= e(fin_num($fcOut)) ?>"></label>
          <label class="fin-field"><?= e($t['months']) ?>
            <input type="number" name="fc_months" min="1" max="24" value="<?= $fcMonths ?>"></label>
          <label class="fin-field"><?= e($t['growth_pct']) ?>
            <input type="number" step="any" name="fc_growth" value="<?= e(fin_num($fcGrowth)) ?>"></label>
        </div>
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['forecast']) ?></button>
      </form>
      <canvas class="fin-chart fin-chart-sm fin-mt"
        data-fin-chart="<?= e(json_encode($fcChart, JSON_UNESCAPED_UNICODE)) ?>"></canvas>
      <?php if ($low !== null): ?>
        <p class="<?= $low['closing'] < 0 ? 'fin-neg' : 'fin-muted' ?>">
          <?= e($t['closing']) ?> ↓ <?= e($low['month']) ?>: <?= e(fin_format($low['closing'])) ?></p>
      <?php endif; ?>
      <div class="fin-table-wrap"><table class="fin-table">
        <thead><tr><th><?= e($t['month']) ?></th><th class="num"><?= e($t['opening']) ?></th>
          <th class="num"><?= e($t['inflow']) ?></th><th class="num"><?= e($t['outflow']) ?></th>
          <th class="num"><?= e($t['closing']) ?></th></tr></thead><tbody>
        <?php foreach ($forecast as $f): ?>
          <tr><td><?= e($f['month']) ?></td><?= fin_money_cell($f['opening']) ?>
            <?= fin_money_cell($f['inflow']) ?><?= fin_money_cell($f['outflow']) ?>
            <?= fin_money_cell($f['closing']) ?></tr>
        <?php endforeach; ?></tbody></table></div>
      <p class="fin-muted fin-small"><?= e($t['receivables']) ?> → <?= e($t['inflow']) ?> (<?= e($t['due_date']) ?>)</p>
    </section>
  </div>
<?php endif; ?>

  <footer class="fin-footer"><span class="fin-eye"></span>Mechavision — <?= e($t['admin_title']) ?></footer>
</main>
<script src="module.js" defer></script>
</body>
</html>
