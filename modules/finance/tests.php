<?php
/**
 * Mechavision Finance — CLI tests for the pure layer of lib.php.
 * Run:  php tests.php        (exit 0 = all pass, 1 = failures)
 * No database needed; DB helpers must also degrade gracefully without one.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require __DIR__ . '/lib.php';

$pass = 0;
$fail = 0;
function ok(bool $cond, string $name): void
{
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ok   {$name}\n"; }
    else { $fail++; echo "  FAIL {$name}\n"; }
}
function eq($expected, $actual, string $name): void
{
    ok($expected === $actual,
        $name . ($expected === $actual ? '' : ' — expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true)));
}
function near(float $expected, ?float $actual, string $name, float $eps = 0.005): void
{
    ok($actual !== null && abs($expected - $actual) <= $eps,
        $name . ' — expected ~' . $expected . ', got ' . var_export($actual, true));
}

echo "Money parsing / rounding\n";
eq(125050, fin_to_cents('1,250.50'), 'thousands separator');
eq(131000, fin_to_cents('١٣١٠'), 'Arabic-Indic digits');
eq(-505, fin_to_cents('-5.05'), 'negative');
eq(101, fin_to_cents('1.005'), 'half-up at 3rd decimal (exact, no float)');
eq(100, fin_to_cents('1.004'), 'rounds down below half');
eq(null, fin_to_cents('abc'), 'non-numeric rejected');
eq(null, fin_to_cents(''), 'empty rejected');
eq(0, fin_to_cents('0.00'), 'zero');
near(2.68, fin_round2(2.675), 'fin_round2 half-up');

echo "Currency conversion (USD base, IQD 1310, EUR 0.92)\n";
$rates = fin_default_rates();
eq(131000.0, fin_convert(100, 'USD', 'IQD', $rates), '100 USD -> 131,000 IQD');
eq(100.0, fin_convert(131000, 'IQD', 'USD', $rates), '131,000 IQD -> 100 USD');
eq(92.0, fin_convert(100, 'USD', 'EUR', $rates), '100 USD -> 92 EUR');
near(142391.0, fin_convert(100, 'EUR', 'IQD', $rates), '100 EUR -> IQD via USD', 1.0);
eq(50.0, fin_convert(50, 'USD', 'USD', $rates), 'same currency identity');
eq(null, fin_convert(50, 'USD', 'XXX', $rates), 'unknown currency rejected');
eq(null, fin_convert('nope', 'USD', 'IQD', $rates), 'bad amount rejected');
near(1310.0, fin_cross_rate('USD', 'IQD', $rates), 'cross rate USD/IQD');
near(0.000763, fin_cross_rate('IQD', 'USD', $rates), 'cross rate IQD/USD', 0.000001);
// Round trip loses at most the IQD whole-dinar rounding.
$roundTrip = fin_convert(fin_convert(37.25, 'USD', 'IQD', $rates), 'IQD', 'USD', $rates);
near(37.25, $roundTrip, 'USD->IQD->USD round trip', 0.01);

echo "Double-entry journal balance\n";
$balanced = fin_journal_balance([
    ['account_id' => 1, 'debit' => '2000.00', 'credit' => 0],
    ['account_id' => 8, 'debit' => 0, 'credit' => '2000.00'],
]);
ok($balanced['balanced'], 'simple balanced entry');
eq(200000, $balanced['debit_cents'], 'debit cents exact');
$split = fin_journal_balance([
    ['account_id' => 14, 'debit' => '100.10', 'credit' => 0],
    ['account_id' => 15, 'debit' => '0.20', 'credit' => 0],
    ['account_id' => 1, 'debit' => 0, 'credit' => '100.30'],
]);
ok($split['balanced'], 'split entry with tricky cents (0.10+0.20) balances');
$unbalanced = fin_journal_balance([
    ['account_id' => 1, 'debit' => 100, 'credit' => 0],
    ['account_id' => 8, 'debit' => 0, 'credit' => 99.99],
]);
ok(!$unbalanced['balanced'] && $unbalanced['diff_cents'] === 1, 'one cent off is unbalanced');
ok(!fin_journal_balance([['account_id' => 1, 'debit' => 5, 'credit' => 5],
    ['account_id' => 2, 'debit' => 0, 'credit' => 5]])['balanced'], 'both-sides line rejected');
ok(!fin_journal_balance([['account_id' => 1, 'debit' => 5, 'credit' => 0]])['balanced'],
    'single line rejected');
ok(!fin_journal_balance([['account_id' => 0, 'debit' => 5, 'credit' => 0],
    ['account_id' => 2, 'debit' => 0, 'credit' => 5]])['balanced'], 'missing account rejected');
ok(!fin_journal_balance([['account_id' => 1, 'debit' => -5, 'credit' => 0],
    ['account_id' => 2, 'debit' => 0, 'credit' => -5]])['balanced'], 'negative amounts rejected');
ok(fin_journal_balance([['account_id' => 1, 'debit' => 5, 'credit' => 0],
    ['account_id' => 2, 'debit' => 0, 'credit' => 5],
    ['account_id' => 0, 'debit' => 0, 'credit' => 0]])['balanced'], 'blank editor row ignored');

echo "Account balances / trial balance / P&L / balance sheet\n";
eq(1700.0, fin_account_balance('asset', 2000, 300), 'asset debit-normal');
eq(750.0, fin_account_balance('revenue', 0, 750), 'revenue credit-normal');
eq(-50.0, fin_account_balance('expense', 0, 50), 'expense over-credited goes negative');
$accounts = [
    ['code' => '1010', 'type' => 'asset', 'balance' => 1700, 'debit_total' => 2000, 'credit_total' => 300, 'opening_balance' => 0],
    ['code' => '1020', 'type' => 'asset', 'balance' => 750, 'debit_total' => 750, 'credit_total' => 0, 'opening_balance' => 0],
    ['code' => '3010', 'type' => 'equity', 'balance' => 2000, 'debit_total' => 0, 'credit_total' => 2000, 'opening_balance' => 0],
    ['code' => '4020', 'type' => 'revenue', 'balance' => 750, 'debit_total' => 0, 'credit_total' => 750, 'opening_balance' => 0],
    ['code' => '5020', 'type' => 'expense', 'balance' => 300, 'debit_total' => 300, 'credit_total' => 0, 'opening_balance' => 0],
];
$trial = fin_trial_balance($accounts);
ok($trial['balanced'] && $trial['debit'] === 3050.0, 'trial balance ties out');
$pl = fin_profit_loss($accounts);
eq(750.0, $pl['revenue'], 'P&L revenue');
eq(300.0, $pl['expenses'], 'P&L expenses');
eq(450.0, $pl['net'], 'P&L net profit');
eq(60.0, $pl['margin_pct'], 'P&L margin %');
$bs = fin_balance_sheet($accounts, $pl['net']);
eq(2450.0, $bs['total_assets'], 'balance sheet assets');
ok($bs['balanced'], 'assets = equity + retained earnings');
ok(!fin_balance_sheet($accounts, 0)['balanced'], 'missing retained earnings unbalances');

echo "Ledger + monthly series\n";
$ledger = [
    ['entry_date' => '2026-12-03', 'kind' => 'income', 'amount' => 750],
    ['entry_date' => '2026-12-10', 'kind' => 'expense', 'amount' => 300],
    ['entry_date' => '2026-11-15', 'kind' => 'expense', 'amount' => 45],
];
$totals = fin_ledger_totals($ledger);
eq(405.0, $totals['net'], 'ledger net');
$series = fin_monthly_series($ledger, 3, '2026-12');
eq(3, count($series), 'series length');
eq('2026-10', $series[0]['month'], 'series zero-filled oldest month');
eq(450.0, $series[2]['net'], 'series December net');

echo "Budget variance\n";
$v = fin_budget_variance(350, 300, 'expense');
ok($v['favourable'] && !$v['over'] && $v['remaining'] === 50.0, 'under-spent expense favourable');
near(85.7, $v['used_pct'], 'used %', 0.05);
$v2 = fin_budget_variance(350, 400, 'expense');
ok($v2['over'] && !$v2['favourable'], 'over-spent expense flagged');
ok(fin_budget_variance(1000, 1200, 'income')['favourable'], 'income above target favourable');
eq(0.0, fin_budget_variance(0, 0)['used_pct'], 'zero budget safe');

echo "Invoice totals / tax / status / aging\n";
$inv = fin_invoice_totals([
    ['quantity' => 2, 'unit_price' => 250],
    ['quantity' => 1, 'unit_price' => 100],
], 10, 5);
eq(600.0, $inv['subtotal'], 'invoice subtotal (seed example)');
eq(60.0, $inv['discount_amount'], 'invoice discount');
eq(27.0, $inv['tax_amount'], 'tax on discounted amount');
eq(567.0, $inv['total'], 'invoice total re-adds exactly');
$lineDisc = fin_invoice_totals([['quantity' => 3, 'unit_price' => '33.33', 'discount_pct' => 10]]);
eq(89.99, $lineDisc['subtotal'], 'per-line discount rounding');
eq('paid', fin_invoice_status(567, 567, '2026-01-01', '2026-02-01'), 'paid beats overdue');
eq('overdue', fin_invoice_status(567, 200, '2026-01-01', '2026-02-01'), 'overdue detected');
eq('partial', fin_invoice_status(567, 200, '2026-03-01', '2026-02-01'), 'partial detected');
eq('unpaid', fin_invoice_status(567, 0, '2026-03-01', '2026-02-01'), 'unpaid detected');
eq('cancelled', fin_invoice_status(567, 0, null, null, 'cancelled'), 'cancelled preserved');
eq(367.0, fin_invoice_remaining(567, 200), 'remaining balance');
eq(0.0, fin_invoice_remaining(100, 150), 'remaining never negative');
$aging = fin_aging([
    ['total' => 100, 'paid_amount' => 0, 'due_date' => '2026-12-20', 'status' => 'unpaid'],
    ['total' => 200, 'paid_amount' => 50, 'due_date' => '2026-11-01', 'status' => 'partial'],
    ['total' => 999, 'paid_amount' => 999, 'due_date' => '2026-01-01', 'status' => 'paid'],
], '2026-12-15');
eq(100.0, $aging['current']['amount'], 'aging current bucket');
eq(150.0, $aging['d31_60']['amount'], 'aging 31-60 bucket');
eq(250.0, $aging['total']['amount'], 'aging excludes paid');
$tax = fin_tax_summary([
    ['subtotal' => 600, 'discount_amount' => 60, 'tax_pct' => 5, 'tax_amount' => 27, 'status' => 'partial'],
    ['subtotal' => 100, 'discount_amount' => 0, 'tax_pct' => 0, 'tax_amount' => 0, 'status' => 'paid'],
    ['subtotal' => 500, 'discount_amount' => 0, 'tax_pct' => 5, 'tax_amount' => 25, 'status' => 'cancelled'],
]);
eq(27.0, $tax['tax'], 'tax summary excludes cancelled');
eq(2, count($tax['by_rate']), 'tax grouped by rate');

echo "Cashflow forecast\n";
$fc = fin_cashflow_forecast(1000, 500, 700, 3, 0, 0, [], '2027-01');
eq(800.0, $fc[0]['closing'], 'forecast month 1 closing');
eq(400.0, $fc[2]['closing'], 'forecast month 3 closing');
$fc2 = fin_cashflow_forecast(0, 100, 0, 2, 10, 0, ['2027-02' => ['in' => 50]], '2027-01');
eq(260.0, $fc2[1]['closing'], 'growth + one-off inflow');
eq('2027-03', fin_forecast_low_point(fin_cashflow_forecast(100, 0, 60, 3, 0, 0, [], '2027-01'))['month'],
    'low point found');

echo "Pricing tools\n";
$loan0 = fin_loan(1200, 0, 12);
eq(100.0, $loan0['monthly_payment'], '0% loan even split');
eq(0.0, $loan0['total_interest'], '0% loan no interest');
$loan = fin_loan(10000, 12, 12);
near(888.49, $loan['monthly_payment'], 'amortized payment', 0.01);
near(0.0, $loan['schedule'][11]['balance'], 'schedule ends at zero', 0.01);
$paidSum = array_sum(array_column($loan['schedule'], 'payment'));
near($loan['total_paid'], $paidSum, 'schedule sums to total paid', 0.01);
eq([33.34, 33.33, 33.33], fin_installments(100, 3), 'installment remainder to first row');
eq(100.0, array_sum(fin_installments('100.00', 7)), 'installments always sum to total');
$m = fin_margin(80, 100);
eq(20.0, $m['margin_pct'], 'margin on price');
eq(25.0, $m['markup_pct'], 'markup on cost');
eq(100.0, fin_price_for_margin(80, 20), 'price for target margin');
eq(null, fin_price_for_margin(80, 100), '100% margin impossible');
$be = fin_break_even(500, 50, 30);
eq(25, $be['units_needed'], 'break-even units');
eq(null, fin_break_even(500, 30, 30), 'no contribution, no break-even');
$roi = fin_roi(1000, 1300, 100);
eq(30.0, $roi['roi_pct'], 'ROI %');
eq(10.0, $roi['payback_months'], 'payback months');
eq(189.0, fin_discount_tax(200, 10, 5)['total'], 'discount then tax');
eq(375.0, fin_savings_goal(5000, 500, 12)['monthly_deposit'], 'savings goal monthly');
eq(null, fin_change_pct(0, 5), 'change from zero undefined');
eq('INV-2026-0007', fin_next_number('inv', 7, 2026), 'document numbering');
ok(fin_valid_date('2026-02-28') && !fin_valid_date('2026-02-30'), 'strict date validation');

echo "Language + graceful DB absence\n";
foreach (['ku', 'ar', 'en'] as $code) {
    $strings = fin_lang($code);
    ok(count($strings) >= 80 && ($strings['title'] ?? '') !== '', "lang {$code} has 80+ keys");
}
$all = require __DIR__ . '/lang.php';
ok(array_keys($all['ku']) === array_keys($all['ar'])
    && array_keys($all['ar']) === array_keys($all['en']), 'identical keys in ku/ar/en');
ok(fin_is_rtl('ku') && fin_is_rtl('ar') && !fin_is_rtl('en'), 'RTL flags');
ok(!fin_tables_ready(), 'tables not ready without DB (no fatal)');
eq([], fin_accounts_db(), 'accounts degrade to empty');
eq([], fin_invoices_db(), 'invoices degrade to empty');
ok(isset(fin_rates_db()['IQD']), 'rates fall back to defaults');
eq(['ok' => false, 'errors' => ['missing_tables']],
    fin_record_payment(1, 10, '2026-01-01', 'cash'), 'payment refuses without tables');
ok(!fin_create_journal(['entry_date' => '2026-01-01'], [
    ['account_id' => 1, 'debit' => 5, 'credit' => 0],
    ['account_id' => 2, 'debit' => 0, 'credit' => 4],
])['ok'], 'unbalanced journal refused before DB');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
