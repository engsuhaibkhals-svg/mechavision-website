<?php
/**
 * Mechavision Finance — core library.
 *
 * Two layers:
 *  1. Pure functions (no DB, no globals): money parsing/rounding, double-entry
 *     balance checks, P&L / balance-sheet-lite aggregation, budget variance,
 *     currency conversion, invoice totals + tax, aging, cashflow forecast and
 *     the public pricing tools (loan, margin, break-even, ROI, installments).
 *     These are unit-tested by tests.php on the CLI.
 *  2. DB helpers: prepared statements only, every call guarded by
 *     fin_tables_ready() so pages degrade gracefully before schema.sql runs.
 *
 * Money rules (important):
 *  - Stored in MySQL as DECIMAL(19,2); exchange rates DECIMAL(19,8).
 *  - Pure math is done on integer minor units (cents) wherever a sum must be
 *    exact (journal balance, invoice totals, installment splits) so binary
 *    float error can never make a balanced journal look unbalanced.
 *  - Rounding is half-up (away from zero for positives), applied once at the
 *    documented step — per invoice line, then tax on the discounted subtotal.
 *  - Currency conversion goes through USD: rate_per_usd means
 *    "1 USD = rate units of this currency" (USD 1, IQD 1310, EUR 0.92).
 */
declare(strict_types=1);

/* ------------------------------------------------------------------ */
/* Language / escaping                                                 */
/* ------------------------------------------------------------------ */

function fin_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}
/** @return array<string,string> UI strings for ku|ar|en (en fallback per key) */
function fin_lang(string $lang): array
{
    static $all = null;
    if ($all === null) {
        $all = require __DIR__ . '/lang.php';
    }
    $lang = in_array($lang, ['ku', 'ar', 'en'], true) ? $lang : 'ku';
    return array_merge($all['en'] ?? [], $all[$lang] ?? []);
}
function fin_is_rtl(string $lang): bool
{
    return $lang === 'ku' || $lang === 'ar';
}
/** Pick name_ku/name_ar/name_en from a DB row with sensible fallbacks. */
function fin_name(array $row, string $lang, string $base = 'name'): string
{
    foreach ([$base . '_' . $lang, $base . '_en', $base . '_ku', $base . '_ar', $base] as $k) {
        if (isset($row[$k]) && trim((string)$row[$k]) !== '') {
            return (string)$row[$k];
        }
    }
    return '';
}
/* ------------------------------------------------------------------ */
/* Money: parsing, rounding, formatting                                */
/* ------------------------------------------------------------------ */

/**
 * Parse a user/DB money value into integer cents, exactly.
 * Accepts "1,250.5", "1250.50", Arabic-Indic digits, a leading minus and
 * surrounding spaces. Returns null when the text is not a number.
 */
function fin_to_cents($v): ?int
{
    if (is_int($v)) {
        return $v * 100;
    }
    if (is_float($v)) {
        return (int)round($v * 100, 0, PHP_ROUND_HALF_UP);
    }
    $s = trim((string)$v);
    if ($s === '') {
        return null;
    }
    // Normalise Arabic-Indic (٠١٢٣) and Eastern Arabic (۰۱۲۳) digits.
    $s = strtr($s, [
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
        '٫'=>'.', '٬'=>'', ','=>'', ' '=>'', "\u{00A0}"=>'',
    ]);
    if (!preg_match('/^-?\d+(\.\d+)?$/', $s)) {
        return null;
    }
    $neg = str_starts_with($s, '-');
    $s = ltrim($s, '-');
    [$whole, $frac] = array_pad(explode('.', $s, 2), 2, '');
    // Round half-up at the third decimal using digit inspection (exact).
    $cents = (int)$whole * 100 + (int)str_pad(substr($frac, 0, 2), 2, '0');
    if (isset($frac[2]) && $frac[2] >= '5') {
        $cents++;
    }
    return $neg ? -$cents : $cents;
}
/** Cents -> float with 2 decimals (for display / DECIMAL binding). */
function fin_from_cents(int $cents): float
{
    return $cents / 100;
}
/** Round a float to 2 decimals, half-up. */
function fin_round2(float $v): float
{
    return round($v, 2, PHP_ROUND_HALF_UP);
}
/** Format money with thousands separators; IQD-style 0 decimals optional. */
function fin_format($amount, string $currency = 'USD', int $decimals = 2): string
{
    $meta = fin_currency_meta($currency);
    $dec = $decimals >= 0 ? $decimals : (int)$meta['decimals'];
    return number_format((float)$amount, $dec, '.', ',') . ' ' . $meta['symbol'];
}
/** Plain number for form values (no separators, dot decimal). */
function fin_num($amount, int $decimals = 2): string
{
    return number_format((float)$amount, $decimals, '.', '');
}
/* ------------------------------------------------------------------ */
/* Currencies & conversion                                             */
/* ------------------------------------------------------------------ */

/** Built-in fallback rates, used until schema.sql is imported / edited. */
function fin_default_rates(): array
{
    return [
        'USD' => ['code'=>'USD','symbol'=>'$','decimals'=>2,'rate_per_usd'=>1.0,
                  'name_ku'=>'دۆلاری ئەمریکی','name_ar'=>'الدولار الأمريكي','name_en'=>'US Dollar'],
        'IQD' => ['code'=>'IQD','symbol'=>'د.ع','decimals'=>0,'rate_per_usd'=>1310.0,
                  'name_ku'=>'دیناری عێراقی','name_ar'=>'الدينار العراقي','name_en'=>'Iraqi Dinar'],
        'EUR' => ['code'=>'EUR','symbol'=>'€','decimals'=>2,'rate_per_usd'=>0.92,
                  'name_ku'=>'یۆرۆ','name_ar'=>'اليورو','name_en'=>'Euro'],
    ];
}
function fin_currency_meta(string $code): array
{
    $code = strtoupper(trim($code));
    $defaults = fin_default_rates();
    return $defaults[$code] ?? ['code'=>$code,'symbol'=>$code,'decimals'=>2,'rate_per_usd'=>0.0,
        'name_ku'=>$code,'name_ar'=>$code,'name_en'=>$code];
}
function fin_valid_currency(string $code): bool
{
    return (bool)preg_match('/^[A-Z]{3}$/', strtoupper(trim($code)));
}
/**
 * Normalise a rate map into code => rate_per_usd (float > 0).
 * Accepts DB rows (list of arrays) or a plain code=>rate map.
 */
function fin_rate_map(array $rates): array
{
    $map = [];
    foreach ($rates as $k => $r) {
        if (is_array($r)) {
            $code = strtoupper((string)($r['code'] ?? ''));
            $rate = (float)($r['rate_per_usd'] ?? 0);
        } else {
            $code = strtoupper((string)$k);
            $rate = (float)$r;
        }
        if (fin_valid_currency($code) && $rate > 0) {
            $map[$code] = $rate;
        }
    }
    if (!isset($map['USD'])) {
        $map['USD'] = 1.0;
    }
    return $map;
}
/** Cross rate: how many units of $to one unit of $from buys. Null if unknown. */
function fin_cross_rate(string $from, string $to, array $rates): ?float
{
    $map = fin_rate_map($rates);
    $from = strtoupper(trim($from));
    $to = strtoupper(trim($to));
    if (!isset($map[$from], $map[$to])) {
        return null;
    }
    return $map[$to] / $map[$from];
}
/**
 * Convert an amount between currencies through USD.
 * Rounded half-up to the target currency's decimals (IQD 0, USD/EUR 2).
 * Returns null for unknown currencies or a non-numeric amount.
 */
function fin_convert($amount, string $from, string $to, array $rates): ?float
{
    $cents = fin_to_cents($amount);
    if ($cents === null) {
        return null;
    }
    $cross = fin_cross_rate($from, $to, $rates);
    if ($cross === null) {
        return null;
    }
    $dec = (int)fin_currency_meta($to)['decimals'];
    // Keep full precision until the single final rounding.
    $raw = ($cents / 100) * $cross;
    return round($raw, $dec, PHP_ROUND_HALF_UP);
}
/* ------------------------------------------------------------------ */
/* Double-entry journal (pure)                                         */
/* ------------------------------------------------------------------ */

const FIN_ACCOUNT_TYPES = ['asset', 'liability', 'equity', 'revenue', 'expense'];

/** Normal balance side: assets/expenses are debit-normal, the rest credit. */
function fin_normal_side(string $type): string
{
    return in_array($type, ['asset', 'expense'], true) ? 'debit' : 'credit';
}
/**
 * Check a set of journal lines for double-entry balance.
 * Each line: ['account_id'=>int,'debit'=>mixed,'credit'=>mixed].
 * Exact integer-cent comparison — no float tolerance games.
 *
 * @return array{debit_cents:int,credit_cents:int,diff_cents:int,balanced:bool,errors:string[]}
 */
function fin_journal_balance(array $lines): array
{
    $debit = 0;
    $credit = 0;
    $errors = [];
    $usable = 0;
    foreach (array_values($lines) as $i => $line) {
        $n = $i + 1;
        $d = fin_to_cents($line['debit'] ?? 0);
        $c = fin_to_cents($line['credit'] ?? 0);
        if ($d === null || $c === null) {
            $errors[] = "line_{$n}_invalid_amount";
            continue;
        }
        if ($d < 0 || $c < 0) {
            $errors[] = "line_{$n}_negative";
            continue;
        }
        if ($d > 0 && $c > 0) {
            $errors[] = "line_{$n}_both_sides";
            continue;
        }
        if ($d === 0 && $c === 0) {
            continue; // blank editor row — ignored, not an error
        }
        if (empty($line['account_id'])) {
            $errors[] = "line_{$n}_no_account";
            continue;
        }
        $usable++;
        $debit += $d;
        $credit += $c;
    }
    if ($usable < 2) {
        $errors[] = 'needs_two_lines';
    }
    if ($debit === 0 && $credit === 0) {
        $errors[] = 'zero_entry';
    }
    $diff = $debit - $credit;
    if ($diff !== 0) {
        $errors[] = 'unbalanced';
    }
    return [
        'debit_cents'  => $debit,
        'credit_cents' => $credit,
        'diff_cents'   => $diff,
        'balanced'     => $errors === [] && $diff === 0,
        'errors'       => $errors,
    ];
}
/** Signed balance of one account from its debit/credit totals. */
function fin_account_balance(string $type, $debitTotal, $creditTotal, $opening = 0): float
{
    $d = fin_to_cents($debitTotal) ?? 0;
    $c = fin_to_cents($creditTotal) ?? 0;
    $o = fin_to_cents($opening) ?? 0;
    $signed = fin_normal_side($type) === 'debit' ? ($o + $d - $c) : ($o + $c - $d);
    return fin_from_cents($signed);
}
/**
 * Trial balance from account rows carrying debit_total / credit_total.
 * @return array{rows:array,debit:float,credit:float,balanced:bool}
 */
function fin_trial_balance(array $accounts): array
{
    $rows = [];
    $td = 0;
    $tc = 0;
    foreach ($accounts as $a) {
        $d = fin_to_cents($a['debit_total'] ?? 0) ?? 0;
        $c = fin_to_cents($a['credit_total'] ?? 0) ?? 0;
        $td += $d;
        $tc += $c;
        $a['balance'] = fin_account_balance((string)($a['type'] ?? 'asset'), $d / 100, $c / 100, $a['opening_balance'] ?? 0);
        $rows[] = $a;
    }
    return ['rows'=>$rows, 'debit'=>fin_from_cents($td), 'credit'=>fin_from_cents($tc),
            'balanced'=> $td === $tc];
}
/* ------------------------------------------------------------------ */
/* P&L and balance-sheet-lite (pure aggregation)                       */
/* ------------------------------------------------------------------ */

/**
 * Profit & loss from account rows with a signed 'balance'
 * (revenue/expense balances are positive in their normal direction).
 */
function fin_profit_loss(array $accounts): array
{
    $revenue = [];
    $expenses = [];
    $revCents = 0;
    $expCents = 0;
    foreach ($accounts as $a) {
        $bal = fin_to_cents($a['balance'] ?? 0) ?? 0;
        if (($a['type'] ?? '') === 'revenue') {
            $revenue[] = $a;
            $revCents += $bal;
        } elseif (($a['type'] ?? '') === 'expense') {
            $expenses[] = $a;
            $expCents += $bal;
        }
    }
    $net = $revCents - $expCents;
    return [
        'revenue_rows' => $revenue,
        'expense_rows' => $expenses,
        'revenue'      => fin_from_cents($revCents),
        'expenses'     => fin_from_cents($expCents),
        'net'          => fin_from_cents($net),
        'margin_pct'   => $revCents !== 0 ? round($net / abs($revCents) * 100, 2) : 0.0,
    ];
}
/**
 * Balance sheet (lite): assets vs liabilities + equity + retained earnings
 * (current-period net profit). 'balanced' tells whether the books tie out.
 */
function fin_balance_sheet(array $accounts, float $netProfit = 0.0): array
{
    $groups = ['asset'=>[], 'liability'=>[], 'equity'=>[]];
    $sums = ['asset'=>0, 'liability'=>0, 'equity'=>0];
    foreach ($accounts as $a) {
        $type = (string)($a['type'] ?? '');
        if (!isset($groups[$type])) {
            continue;
        }
        $groups[$type][] = $a;
        $sums[$type] += fin_to_cents($a['balance'] ?? 0) ?? 0;
    }
    $retained = fin_to_cents($netProfit) ?? 0;
    $liabEquity = $sums['liability'] + $sums['equity'] + $retained;
    return [
        'assets'            => $groups['asset'],
        'liabilities'       => $groups['liability'],
        'equity'            => $groups['equity'],
        'total_assets'      => fin_from_cents($sums['asset']),
        'total_liabilities' => fin_from_cents($sums['liability']),
        'total_equity'      => fin_from_cents($sums['equity']),
        'retained_earnings' => fin_from_cents($retained),
        'liab_plus_equity'  => fin_from_cents($liabEquity),
        'difference'        => fin_from_cents($sums['asset'] - $liabEquity),
        'balanced'          => $sums['asset'] === $liabEquity,
    ];
}
/* ------------------------------------------------------------------ */
/* Ledger aggregation (income / expense)                               */
/* ------------------------------------------------------------------ */

/** Sum ledger rows by kind. Rows: ['kind'=>'income|expense','amount'=>..] */
function fin_ledger_totals(array $rows): array
{
    $income = 0;
    $expense = 0;
    foreach ($rows as $r) {
        $cents = fin_to_cents($r['amount'] ?? 0) ?? 0;
        if (($r['kind'] ?? '') === 'income') {
            $income += $cents;
        } elseif (($r['kind'] ?? '') === 'expense') {
            $expense += $cents;
        }
    }
    return ['income'=>fin_from_cents($income), 'expense'=>fin_from_cents($expense),
            'net'=>fin_from_cents($income - $expense)];
}
/**
 * Monthly income/expense series for charts. Rows need entry_date + kind.
 * Returns the last $months months ending at $endMonth (Y-m), zero-filled,
 * oldest first: [['month'=>'2026-12','income'=>..,'expense'=>..,'net'=>..],…]
 */
function fin_monthly_series(array $rows, int $months = 6, ?string $endMonth = null): array
{
    $months = max(1, min(36, $months));
    $end = $endMonth !== null && preg_match('/^\d{4}-\d{2}$/', $endMonth)
        ? DateTimeImmutable::createFromFormat('!Y-m', $endMonth)
        : new DateTimeImmutable('first day of this month');
    $buckets = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $key = $end->modify("-{$i} months")->format('Y-m');
        $buckets[$key] = ['month'=>$key, 'income'=>0, 'expense'=>0];
    }
    foreach ($rows as $r) {
        $key = substr((string)($r['entry_date'] ?? ''), 0, 7);
        if (!isset($buckets[$key])) {
            continue;
        }
        $cents = fin_to_cents($r['amount'] ?? 0) ?? 0;
        if (($r['kind'] ?? '') === 'income') {
            $buckets[$key]['income'] += $cents;
        } elseif (($r['kind'] ?? '') === 'expense') {
            $buckets[$key]['expense'] += $cents;
        }
    }
    $out = [];
    foreach ($buckets as $b) {
        $out[] = ['month'=>$b['month'], 'income'=>fin_from_cents($b['income']),
                  'expense'=>fin_from_cents($b['expense']),
                  'net'=>fin_from_cents($b['income'] - $b['expense'])];
    }
    return $out;
}
/* ------------------------------------------------------------------ */
/* Budgets                                                             */
/* ------------------------------------------------------------------ */

/**
 * Budget vs actual variance.
 * For expenses, spending less than budget is favourable; for income,
 * earning more than budget is favourable. variance = actual - budget.
 */
function fin_budget_variance($budget, $actual, string $kind = 'expense'): array
{
    $b = fin_to_cents($budget) ?? 0;
    $a = fin_to_cents($actual) ?? 0;
    $variance = $a - $b;
    $favourable = $kind === 'income' ? $variance >= 0 : $variance <= 0;
    return [
        'budget'      => fin_from_cents($b),
        'actual'      => fin_from_cents($a),
        'variance'    => fin_from_cents($variance),
        'remaining'   => fin_from_cents($b - $a),
        'used_pct'    => $b !== 0 ? round($a / abs($b) * 100, 1) : ($a === 0 ? 0.0 : 100.0),
        'over'        => $kind === 'expense' && $a > $b,
        'favourable'  => $favourable,
    ];
}
/* ------------------------------------------------------------------ */
/* Invoices: totals, tax, status, aging                                */
/* ------------------------------------------------------------------ */

/**
 * Invoice totals from line items.
 * Item: ['quantity'=>num,'unit_price'=>money,'discount_pct'=>0..100]
 * Line total = round2(qty × price × (1 − line discount%)).
 * Then invoice discount% on subtotal, then tax% on the discounted amount.
 * Every step is integer cents, so the printed total always re-adds exactly.
 */
function fin_invoice_totals(array $items, float $discountPct = 0.0, float $taxPct = 0.0): array
{
    $discountPct = max(0.0, min(100.0, $discountPct));
    $taxPct = max(0.0, min(100.0, $taxPct));
    $subtotal = 0;
    $lines = [];
    foreach ($items as $item) {
        $qty = (float)($item['quantity'] ?? 0);
        $priceCents = fin_to_cents($item['unit_price'] ?? 0) ?? 0;
        $lineDisc = max(0.0, min(100.0, (float)($item['discount_pct'] ?? 0)));
        if ($qty <= 0 || $priceCents < 0) {
            $lines[] = 0.0;
            continue;
        }
        $lineCents = (int)round($qty * $priceCents * (1 - $lineDisc / 100), 0, PHP_ROUND_HALF_UP);
        $subtotal += $lineCents;
        $lines[] = fin_from_cents($lineCents);
    }
    $discount = (int)round($subtotal * $discountPct / 100, 0, PHP_ROUND_HALF_UP);
    $taxable = $subtotal - $discount;
    $tax = (int)round($taxable * $taxPct / 100, 0, PHP_ROUND_HALF_UP);
    return [
        'lines'           => $lines,
        'subtotal'        => fin_from_cents($subtotal),
        'discount_pct'    => $discountPct,
        'discount_amount' => fin_from_cents($discount),
        'taxable'         => fin_from_cents($taxable),
        'tax_pct'         => $taxPct,
        'tax_amount'      => fin_from_cents($tax),
        'total'           => fin_from_cents($taxable + $tax),
    ];
}
/** Derive invoice status from total / paid / due date (stored status wins for cancelled/draft). */
function fin_invoice_status($total, $paid, ?string $dueDate, ?string $today = null, string $stored = ''): string
{
    if (in_array($stored, ['cancelled', 'draft'], true)) {
        return $stored;
    }
    $t = fin_to_cents($total) ?? 0;
    $p = fin_to_cents($paid) ?? 0;
    if ($t > 0 && $p >= $t) {
        return 'paid';
    }
    $today = $today ?? date('Y-m-d');
    if ($dueDate !== null && $dueDate !== '' && $dueDate < $today && $p < $t) {
        return 'overdue';
    }
    return $p > 0 ? 'partial' : 'unpaid';
}
/** Remaining balance, never negative. */
function fin_invoice_remaining($total, $paid): float
{
    return fin_from_cents(max(0, (fin_to_cents($total) ?? 0) - (fin_to_cents($paid) ?? 0)));
}
/**
 * Receivables aging buckets from invoices with total/paid_amount/due_date.
 * Buckets: current (not due), 1-30, 31-60, 61-90, 90+ days overdue.
 */
function fin_aging(array $invoices, ?string $today = null): array
{
    $todayTs = strtotime($today ?? date('Y-m-d')) ?: time();
    $buckets = ['current'=>0, 'd1_30'=>0, 'd31_60'=>0, 'd61_90'=>0, 'd90_plus'=>0];
    $counts = array_fill_keys(array_keys($buckets), 0);
    foreach ($invoices as $inv) {
        if (in_array((string)($inv['status'] ?? ''), ['cancelled', 'draft', 'paid'], true)) {
            continue;
        }
        $remaining = (fin_to_cents($inv['total'] ?? 0) ?? 0) - (fin_to_cents($inv['paid_amount'] ?? 0) ?? 0);
        if ($remaining <= 0) {
            continue;
        }
        $due = strtotime((string)($inv['due_date'] ?? '')) ?: $todayTs;
        $days = (int)floor(($todayTs - $due) / 86400);
        $key = $days <= 0 ? 'current' : ($days <= 30 ? 'd1_30' : ($days <= 60 ? 'd31_60' : ($days <= 90 ? 'd61_90' : 'd90_plus')));
        $buckets[$key] += $remaining;
        $counts[$key]++;
    }
    $out = [];
    foreach ($buckets as $k => $cents) {
        $out[$k] = ['amount'=>fin_from_cents($cents), 'count'=>$counts[$k]];
    }
    $out['total'] = ['amount'=>fin_from_cents(array_sum($buckets)), 'count'=>array_sum($counts)];
    return $out;
}
/**
 * Tax summary over invoices: taxable base, tax charged, effective rate,
 * grouped by tax_pct. Cancelled/draft invoices are excluded.
 */
function fin_tax_summary(array $invoices): array
{
    $byRate = [];
    $taxable = 0;
    $tax = 0;
    foreach ($invoices as $inv) {
        if (in_array((string)($inv['status'] ?? ''), ['cancelled', 'draft'], true)) {
            continue;
        }
        $base = (fin_to_cents($inv['subtotal'] ?? 0) ?? 0) - (fin_to_cents($inv['discount_amount'] ?? 0) ?? 0);
        $t = fin_to_cents($inv['tax_amount'] ?? 0) ?? 0;
        $rate = number_format((float)($inv['tax_pct'] ?? 0), 2, '.', '');
        $byRate[$rate] ??= ['tax_pct'=>(float)$rate, 'taxable'=>0, 'tax'=>0, 'count'=>0];
        $byRate[$rate]['taxable'] += $base;
        $byRate[$rate]['tax'] += $t;
        $byRate[$rate]['count']++;
        $taxable += $base;
        $tax += $t;
    }
    ksort($byRate);
    foreach ($byRate as &$r) {
        $r['taxable'] = fin_from_cents($r['taxable']);
        $r['tax'] = fin_from_cents($r['tax']);
    }
    unset($r);
    return [
        'by_rate'       => array_values($byRate),
        'taxable'       => fin_from_cents($taxable),
        'tax'           => fin_from_cents($tax),
        'effective_pct' => $taxable !== 0 ? round($tax / abs($taxable) * 100, 2) : 0.0,
    ];
}
/* ------------------------------------------------------------------ */
/* Cashflow forecast                                                   */
/* ------------------------------------------------------------------ */

/**
 * Month-by-month cashflow forecast.
 * $oneOffs: ['Y-m' => ['in'=>amount,'out'=>amount], …] e.g. a big invoice due.
 * Income/expense grow by their monthly % (can be negative).
 * @return array<int,array{month:string,opening:float,inflow:float,outflow:float,net:float,closing:float}>
 */
function fin_cashflow_forecast(
    float $startingBalance,
    float $monthlyIncome,
    float $monthlyExpense,
    int $months = 6,
    float $incomeGrowthPct = 0.0,
    float $expenseGrowthPct = 0.0,
    array $oneOffs = [],
    ?string $startMonth = null
): array {
    $months = max(1, min(36, $months));
    $start = $startMonth !== null && preg_match('/^\d{4}-\d{2}$/', $startMonth)
        ? DateTimeImmutable::createFromFormat('!Y-m', $startMonth)
        : new DateTimeImmutable('first day of next month');
    $balance = fin_to_cents($startingBalance) ?? 0;
    $income = (float)$monthlyIncome;
    $expense = (float)$monthlyExpense;
    $out = [];
    for ($i = 0; $i < $months; $i++) {
        $key = $start->modify("+{$i} months")->format('Y-m');
        if ($i > 0) {
            $income *= (1 + $incomeGrowthPct / 100);
            $expense *= (1 + $expenseGrowthPct / 100);
        }
        $inCents = (fin_to_cents(fin_round2($income)) ?? 0)
            + (fin_to_cents($oneOffs[$key]['in'] ?? 0) ?? 0);
        $outCents = (fin_to_cents(fin_round2($expense)) ?? 0)
            + (fin_to_cents($oneOffs[$key]['out'] ?? 0) ?? 0);
        $opening = $balance;
        $balance += $inCents - $outCents;
        $out[] = [
            'month'   => $key,
            'opening' => fin_from_cents($opening),
            'inflow'  => fin_from_cents($inCents),
            'outflow' => fin_from_cents($outCents),
            'net'     => fin_from_cents($inCents - $outCents),
            'closing' => fin_from_cents($balance),
        ];
    }
    return $out;
}
/** Lowest closing balance in a forecast — the cash crunch warning number. */
function fin_forecast_low_point(array $forecast): ?array
{
    $low = null;
    foreach ($forecast as $row) {
        if ($low === null || $row['closing'] < $low['closing']) {
            $low = $row;
        }
    }
    return $low;
}
/* ------------------------------------------------------------------ */
/* Public pricing tools (pure)                                         */
/* ------------------------------------------------------------------ */

/**
 * Fixed monthly payment (amortization). At 0% it is an even split.
 * Last payment absorbs rounding so payments sum to total_paid exactly.
 */
function fin_loan(float $principal, float $annualRatePct, int $months): array
{
    $months = max(1, min(600, $months));
    $principal = max(0.0, $principal);
    $r = max(0.0, $annualRatePct) / 100 / 12;
    if ($r <= 0.0) {
        $payment = $principal / $months;
    } else {
        $payment = $principal * $r / (1 - pow(1 + $r, -$months));
    }
    $payment = fin_round2($payment);
    // Build the schedule in cents; final row clears the remaining balance.
    $balance = fin_to_cents($principal) ?? 0;
    $payCents = fin_to_cents($payment) ?? 0;
    $schedule = [];
    $totalPaid = 0;
    $totalInterest = 0;
    for ($m = 1; $m <= $months && $balance > 0; $m++) {
        $interest = (int)round($balance * $r, 0, PHP_ROUND_HALF_UP);
        $due = $balance + $interest;
        $pay = ($m === $months || $payCents >= $due) ? $due : $payCents;
        $principalPart = $pay - $interest;
        $balance -= $principalPart;
        $totalPaid += $pay;
        $totalInterest += $interest;
        $schedule[] = [
            'month'     => $m,
            'payment'   => fin_from_cents($pay),
            'interest'  => fin_from_cents($interest),
            'principal' => fin_from_cents($principalPart),
            'balance'   => fin_from_cents(max(0, $balance)),
        ];
    }
    return [
        'monthly_payment' => $payment,
        'total_paid'      => fin_from_cents($totalPaid),
        'total_interest'  => fin_from_cents($totalInterest),
        'schedule'        => $schedule,
    ];
}
/** Split an amount into N installments; remainder cents go to early rows. */
function fin_installments($total, int $count): array
{
    $count = max(1, min(120, $count));
    $cents = fin_to_cents($total) ?? 0;
    $base = intdiv($cents, $count);
    $remainder = $cents - $base * $count;
    $out = [];
    for ($i = 0; $i < $count; $i++) {
        $out[] = fin_from_cents($base + ($i < $remainder ? 1 : 0));
    }
    return $out;
}
/** Margin (on price) vs markup (on cost) — the classic pricing confusion. */
function fin_margin(float $cost, float $price): array
{
    $profit = fin_round2($price - $cost);
    return [
        'profit'     => $profit,
        'margin_pct' => $price != 0.0 ? round($profit / abs($price) * 100, 2) : 0.0,
        'markup_pct' => $cost != 0.0 ? round($profit / abs($cost) * 100, 2) : 0.0,
    ];
}
/** Price needed for a target margin % on price, given cost. Null if >=100%. */
function fin_price_for_margin(float $cost, float $marginPct): ?float
{
    if ($marginPct >= 100.0) {
        return null;
    }
    return fin_round2($cost / (1 - $marginPct / 100));
}
/** Break-even units = fixed / (price − variable). Null when contribution <= 0. */
function fin_break_even(float $fixedCosts, float $price, float $variableCost): ?array
{
    $contribution = $price - $variableCost;
    if ($contribution <= 0) {
        return null;
    }
    $units = $fixedCosts / $contribution;
    return [
        'contribution'   => fin_round2($contribution),
        'units_exact'    => round($units, 2),
        'units_needed'   => (int)ceil($units),
        'revenue_needed' => fin_round2(ceil($units) * $price),
    ];
}
/** ROI % and simple payback in months. */
function fin_roi(float $investment, float $gain, float $monthlyGain = 0.0): array
{
    return [
        'net_gain'       => fin_round2($gain - $investment),
        'roi_pct'        => $investment != 0.0 ? round(($gain - $investment) / abs($investment) * 100, 2) : 0.0,
        'payback_months' => $monthlyGain > 0 ? round($investment / $monthlyGain, 1) : null,
    ];
}
/** Discount then tax on a single price (public calculator). */
function fin_discount_tax(float $price, float $discountPct, float $taxPct): array
{
    $t = fin_invoice_totals(
        [['quantity' => 1, 'unit_price' => $price]],
        $discountPct,
        $taxPct
    );
    return [
        'subtotal'        => $t['subtotal'],
        'discount_amount' => $t['discount_amount'],
        'tax_amount'      => $t['tax_amount'],
        'total'           => $t['total'],
        'saved'           => $t['discount_amount'],
    ];
}
/** Savings goal: monthly deposit needed, optionally with annual yield. */
function fin_savings_goal(float $goal, float $alreadySaved, int $months, float $annualYieldPct = 0.0): array
{
    $months = max(1, min(600, $months));
    $remaining = max(0.0, $goal - $alreadySaved);
    $r = max(0.0, $annualYieldPct) / 100 / 12;
    if ($r <= 0.0) {
        $monthly = $remaining / $months;
    } else {
        // Future value of current savings grows; deposit covers the rest.
        $grown = $alreadySaved * pow(1 + $r, $months);
        $need = max(0.0, $goal - $grown);
        $monthly = $need * $r / (pow(1 + $r, $months) - 1);
    }
    return [
        'remaining'       => fin_round2($remaining),
        'monthly_deposit' => fin_round2($monthly),
        'months'          => $months,
    ];
}
/** Percentage change, safe on a zero base. */
function fin_change_pct(float $from, float $to): ?float
{
    if ($from == 0.0) {
        return $to == 0.0 ? 0.0 : null;
    }
    return round(($to - $from) / abs($from) * 100, 2);
}
/** Validate a Y-m-d date string strictly. */
function fin_valid_date(?string $d): bool
{
    if ($d === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    [$y, $m, $day] = array_map('intval', explode('-', $d));
    return checkdate($m, $day, $y);
}
/** Next document number like JE-2026-0007 / INV-2026-0007 from a count. */
function fin_next_number(string $prefix, int $sequence, ?int $year = null): string
{
    return sprintf('%s-%d-%04d', strtoupper($prefix), $year ?? (int)date('Y'), max(1, $sequence));
}
/* ------------------------------------------------------------------ */
/* DB layer — prepared statements, graceful when tables are missing   */
/* ------------------------------------------------------------------ */

function fin_tables(): array
{
    return ['mv_fin_accounts', 'mv_fin_journal_entries', 'mv_fin_journal_lines',
            'mv_fin_transactions', 'mv_fin_invoices', 'mv_fin_invoice_items',
            'mv_fin_payments', 'mv_fin_budgets', 'mv_fin_currency_rates'];
}
function fin_tables_ready(): bool
{
    if (!function_exists('table_exists') || !function_exists('db') || !fin_db_available()) {
        return false;
    }
    try {
        foreach (fin_tables() as $t) {
            if (!table_exists($t)) {
                return false;
            }
        }
        return true;
    } catch (Throwable $ex) {
        return false;
    }
}
/** Run a prepared SELECT; returns [] on any failure (missing table etc.). */
function fin_query(string $sql, array $params = []): array
{
    if (!function_exists('db')) {
        return [];
    }
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll() ?: [];
    } catch (Throwable $ex) {
        return [];
    }
}
function fin_query_one(string $sql, array $params = []): ?array
{
    $rows = fin_query($sql, $params);
    return $rows[0] ?? null;
}
/** Currency rates from DB, falling back to built-in defaults per code. */
function fin_rates_db(): array
{
    $rates = fin_default_rates();
    if (fin_db_available() && function_exists('table_exists') && table_exists('mv_fin_currency_rates')) {
        foreach (fin_query('SELECT * FROM mv_fin_currency_rates WHERE is_active=1 ORDER BY code') as $r) {
            $code = strtoupper((string)$r['code']);
            if ((float)$r['rate_per_usd'] > 0) {
                $rates[$code] = $r;
            }
        }
    }
    // Stable display order: USD, IQD, EUR, then anything extra A-Z.
    $ordered = [];
    foreach (['USD', 'IQD', 'EUR'] as $c) {
        if (isset($rates[$c])) {
            $ordered[$c] = $rates[$c];
            unset($rates[$c]);
        }
    }
    ksort($rates);
    return $ordered + $rates;
}
/** All accounts, optionally only active ones. */
function fin_accounts_db(bool $activeOnly = false): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    $sql = 'SELECT * FROM mv_fin_accounts' . ($activeOnly ? ' WHERE is_active=1' : '')
         . ' ORDER BY code, id';
    return fin_query($sql);
}
/**
 * Accounts with posted journal totals and signed balances.
 * Draft/reversed entries never touch balances.
 */
function fin_account_balances_db(?string $from = null, ?string $to = null): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    $where = "je.status='posted'";
    $params = [];
    if ($from !== null && fin_valid_date($from)) {
        $where .= ' AND je.entry_date >= ?';
        $params[] = $from;
    }
    if ($to !== null && fin_valid_date($to)) {
        $where .= ' AND je.entry_date <= ?';
        $params[] = $to;
    }
    // Subquery join: only lines of matching (posted, in-range) entries
    // contribute; accounts with no activity still appear with zeroes.
    $sql = "SELECT a.*,
                   COALESCE(SUM(x.debit),0)  AS debit_total,
                   COALESCE(SUM(x.credit),0) AS credit_total
            FROM mv_fin_accounts a
            LEFT JOIN (
                SELECT jl.account_id, jl.debit, jl.credit
                FROM mv_fin_journal_lines jl
                JOIN mv_fin_journal_entries je ON je.id = jl.entry_id
                WHERE {$where}
            ) x ON x.account_id = a.id
            GROUP BY a.id
            ORDER BY a.code, a.id";
    $rows = fin_query($sql, $params);
    foreach ($rows as &$r) {
        $r['balance'] = fin_account_balance(
            (string)$r['type'], $r['debit_total'], $r['credit_total'], $r['opening_balance']
        );
    }
    unset($r);
    return $rows;
}
/** Journal entries with line counts and totals, newest first. */
function fin_journal_db(int $limit = 100): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    $limit = max(1, min(500, $limit));
    return fin_query(
        "SELECT je.*, COUNT(jl.id) AS line_count,
                COALESCE(SUM(jl.debit),0) AS total_debit,
                COALESCE(SUM(jl.credit),0) AS total_credit
         FROM mv_fin_journal_entries je
         LEFT JOIN mv_fin_journal_lines jl ON jl.entry_id = je.id
         GROUP BY je.id
         ORDER BY je.entry_date DESC, je.id DESC
         LIMIT {$limit}"
    );
}
function fin_journal_lines_db(int $entryId): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    return fin_query(
        "SELECT jl.*, a.code AS account_code, a.name_ku, a.name_ar, a.name_en, a.type AS account_type
         FROM mv_fin_journal_lines jl
         JOIN mv_fin_accounts a ON a.id = jl.account_id
         WHERE jl.entry_id = ?
         ORDER BY jl.line_no, jl.id",
        [$entryId]
    );
}
/**
 * Create a journal entry + lines in one transaction.
 * Refuses unbalanced entries (returns ['ok'=>false,'errors'=>[…]]).
 */
function fin_create_journal(array $entry, array $lines): array
{
    $check = fin_journal_balance($lines);
    if (!$check['balanced']) {
        return ['ok' => false, 'errors' => $check['errors']];
    }
    if (!fin_tables_ready()) {
        return ['ok' => false, 'errors' => ['missing_tables']];
    }
    try {
        $pdo = db();
        $pdo->beginTransaction();
        $count = (int)(fin_query_one('SELECT COUNT(*) c FROM mv_fin_journal_entries')['c'] ?? 0);
        $entryNo = trim((string)($entry['entry_no'] ?? '')) !== ''
            ? (string)$entry['entry_no']
            : fin_next_number('JE', $count + 1, (int)substr((string)$entry['entry_date'], 0, 4));
        $st = $pdo->prepare(
            'INSERT INTO mv_fin_journal_entries
             (entry_no, entry_date, memo_ku, memo_ar, memo_en, reference, status, currency, created_by)
             VALUES (?,?,?,?,?,?,?,?,?)'
        );
        $st->execute([
            $entryNo, $entry['entry_date'],
            $entry['memo_ku'] ?? '', $entry['memo_ar'] ?? '', $entry['memo_en'] ?? '',
            $entry['reference'] ?? '',
            in_array($entry['status'] ?? '', ['draft', 'posted'], true) ? $entry['status'] : 'posted',
            strtoupper((string)($entry['currency'] ?? 'USD')),
            $entry['created_by'] ?? null,
        ]);
        $entryId = (int)$pdo->lastInsertId();
        $lineSt = $pdo->prepare(
            'INSERT INTO mv_fin_journal_lines (entry_id, account_id, debit, credit, memo, line_no)
             VALUES (?,?,?,?,?,?)'
        );
        $no = 1;
        foreach ($lines as $line) {
            $d = fin_to_cents($line['debit'] ?? 0) ?? 0;
            $c = fin_to_cents($line['credit'] ?? 0) ?? 0;
            if ($d === 0 && $c === 0) {
                continue;
            }
            $lineSt->execute([$entryId, (int)$line['account_id'],
                fin_num(fin_from_cents($d)), fin_num(fin_from_cents($c)),
                (string)($line['memo'] ?? ''), $no++]);
        }
        $pdo->commit();
        return ['ok' => true, 'id' => $entryId, 'entry_no' => $entryNo];
    } catch (Throwable $ex) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'errors' => ['db_error']];
    }
}
/** Ledger rows (income/expense), newest first, optional kind/date filter. */
function fin_ledger_db(?string $kind = null, ?string $from = null, ?string $to = null, int $limit = 200): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    $where = [];
    $params = [];
    if (in_array($kind, ['income', 'expense'], true)) {
        $where[] = 't.kind = ?';
        $params[] = $kind;
    }
    if ($from !== null && fin_valid_date($from)) {
        $where[] = 't.entry_date >= ?';
        $params[] = $from;
    }
    if ($to !== null && fin_valid_date($to)) {
        $where[] = 't.entry_date <= ?';
        $params[] = $to;
    }
    $limit = max(1, min(1000, $limit));
    $sql = "SELECT t.*, a.code AS account_code, a.name_ku, a.name_ar, a.name_en
            FROM mv_fin_transactions t
            LEFT JOIN mv_fin_accounts a ON a.id = t.account_id"
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . " ORDER BY t.entry_date DESC, t.id DESC LIMIT {$limit}";
    return fin_query($sql, $params);
}
function fin_invoices_db(?string $status = null, int $limit = 200): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    $params = [];
    $where = '';
    if ($status !== null && in_array($status, ['draft','unpaid','partial','paid','overdue','cancelled'], true)) {
        $where = ' WHERE status = ?';
        $params[] = $status;
    }
    $limit = max(1, min(1000, $limit));
    $rows = fin_query("SELECT * FROM mv_fin_invoices{$where} ORDER BY issue_date DESC, id DESC LIMIT {$limit}", $params);
    foreach ($rows as &$r) {
        $r['computed_status'] = fin_invoice_status($r['total'], $r['paid_amount'], $r['due_date'], null, (string)$r['status']);
        $r['remaining'] = fin_invoice_remaining($r['total'], $r['paid_amount']);
    }
    unset($r);
    return $rows;
}
function fin_invoice_items_db(int $invoiceId): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    return fin_query('SELECT * FROM mv_fin_invoice_items WHERE invoice_id=? ORDER BY sort_order, id', [$invoiceId]);
}
function fin_payments_db(?int $invoiceId = null, int $limit = 200): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    $limit = max(1, min(1000, $limit));
    if ($invoiceId !== null) {
        return fin_query(
            "SELECT p.*, i.invoice_no FROM mv_fin_payments p
             JOIN mv_fin_invoices i ON i.id=p.invoice_id
             WHERE p.invoice_id=? ORDER BY p.paid_on DESC, p.id DESC LIMIT {$limit}",
            [$invoiceId]
        );
    }
    return fin_query(
        "SELECT p.*, i.invoice_no, i.client_name FROM mv_fin_payments p
         JOIN mv_fin_invoices i ON i.id=p.invoice_id
         ORDER BY p.paid_on DESC, p.id DESC LIMIT {$limit}"
    );
}
/**
 * Record a payment against an invoice and refresh paid_amount/status.
 * Rejects overpayment beyond the remaining balance.
 */
function fin_record_payment(int $invoiceId, $amount, string $paidOn, string $method, string $reference = '', string $notes = ''): array
{
    $cents = fin_to_cents($amount);
    if ($cents === null || $cents <= 0) {
        return ['ok' => false, 'errors' => ['invalid_amount']];
    }
    if (!fin_valid_date($paidOn)) {
        return ['ok' => false, 'errors' => ['invalid_date']];
    }
    if (!fin_tables_ready()) {
        return ['ok' => false, 'errors' => ['missing_tables']];
    }
    try {
        $pdo = db();
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM mv_fin_invoices WHERE id=? FOR UPDATE');
        $st->execute([$invoiceId]);
        $inv = $st->fetch();
        if (!$inv) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['not_found']];
        }
        $remaining = (fin_to_cents($inv['total']) ?? 0) - (fin_to_cents($inv['paid_amount']) ?? 0);
        if ($cents > $remaining) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['overpayment']];
        }
        $pdo->prepare(
            'INSERT INTO mv_fin_payments (invoice_id, amount, paid_on, method, reference, notes)
             VALUES (?,?,?,?,?,?)'
        )->execute([$invoiceId, fin_num(fin_from_cents($cents)), $paidOn,
            in_array($method, ['cash','bank','transfer','card'], true) ? $method : 'cash',
            $reference, $notes]);
        $newPaid = (fin_to_cents($inv['paid_amount']) ?? 0) + $cents;
        $status = fin_invoice_status($inv['total'], fin_from_cents($newPaid), $inv['due_date']);
        $pdo->prepare('UPDATE mv_fin_invoices SET paid_amount=?, status=? WHERE id=?')
            ->execute([fin_num(fin_from_cents($newPaid)), $status, $invoiceId]);
        $pdo->commit();
        return ['ok' => true, 'status' => $status, 'paid_amount' => fin_from_cents($newPaid)];
    } catch (Throwable $ex) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'errors' => ['db_error']];
    }
}
/** Budgets joined with actual ledger spend for their period/category. */
function fin_budgets_db(?int $year = null): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    $params = [];
    $where = '';
    if ($year !== null) {
        $where = ' WHERE b.period_year = ?';
        $params[] = $year;
    }
    $budgets = fin_query(
        "SELECT b.*, a.code AS account_code, a.name_ku, a.name_ar, a.name_en
         FROM mv_fin_budgets b LEFT JOIN mv_fin_accounts a ON a.id=b.account_id
         {$where} ORDER BY b.period_year DESC, b.period_month, b.id",
        $params
    );
    foreach ($budgets as &$b) {
        // Actual = ledger rows of same kind in the period, matched by account
        // when the budget names one, otherwise by category text.
        $sql = 'SELECT COALESCE(SUM(amount),0) s FROM mv_fin_transactions
                WHERE kind=? AND YEAR(entry_date)=?';
        $p = [$b['kind'], (int)$b['period_year']];
        if (!empty($b['period_month'])) {
            $sql .= ' AND MONTH(entry_date)=?';
            $p[] = (int)$b['period_month'];
        }
        if (!empty($b['account_id'])) {
            $sql .= ' AND account_id=?';
            $p[] = (int)$b['account_id'];
        } elseif (trim((string)$b['category']) !== '') {
            $sql .= ' AND category=?';
            $p[] = (string)$b['category'];
        }
        $actual = fin_query_one($sql, $p)['s'] ?? 0;
        $b['actual'] = (float)$actual;
        $b['variance'] = fin_budget_variance($b['amount'], $actual, (string)$b['kind']);
    }
    unset($b);
    return $budgets;
}
/** Dashboard headline numbers (this month + receivables + cash/bank). */
function fin_dashboard_db(): array
{
    $empty = ['income_month'=>0.0,'expense_month'=>0.0,'net_month'=>0.0,
              'receivables'=>0.0,'unpaid_count'=>0,'overdue_count'=>0,
              'cash'=>0.0,'bank'=>0.0,'invoice_count'=>0,'journal_count'=>0];
    if (!fin_tables_ready()) {
        return $empty;
    }
    $month = fin_query(
        "SELECT kind, COALESCE(SUM(amount),0) s FROM mv_fin_transactions
         WHERE entry_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01') GROUP BY kind"
    );
    $out = $empty;
    foreach ($month as $r) {
        $out[$r['kind'] . '_month'] = (float)$r['s'];
    }
    $out['net_month'] = fin_round2($out['income_month'] - $out['expense_month']);
    $inv = fin_query_one(
        "SELECT COALESCE(SUM(total-paid_amount),0) recv,
                SUM(status IN ('unpaid','partial','overdue')) unpaid,
                SUM(status='overdue' OR (due_date < CURDATE() AND status IN ('unpaid','partial'))) overdue,
                COUNT(*) total
         FROM mv_fin_invoices WHERE status NOT IN ('cancelled','draft')"
    ) ?? [];
    $out['receivables'] = (float)($inv['recv'] ?? 0);
    $out['unpaid_count'] = (int)($inv['unpaid'] ?? 0);
    $out['overdue_count'] = (int)($inv['overdue'] ?? 0);
    $out['invoice_count'] = (int)($inv['total'] ?? 0);
    $out['journal_count'] = (int)(fin_query_one('SELECT COUNT(*) c FROM mv_fin_journal_entries')['c'] ?? 0);
    // Cash / bank balances come from the chart of accounts (codes 1010/1020
    // by seed convention, falling back to name match).
    foreach (fin_account_balances_db() as $a) {
        if ($a['code'] === '1010') {
            $out['cash'] = (float)$a['balance'];
        }
        if ($a['code'] === '1020') {
            $out['bank'] = (float)$a['balance'];
        }
    }
    return $out;
}
/** One-off forecast inputs: unpaid invoices due per month (inflow). */
function fin_forecast_oneoffs_db(int $months = 6): array
{
    if (!fin_tables_ready()) {
        return [];
    }
    $rows = fin_query(
        "SELECT DATE_FORMAT(due_date,'%Y-%m') ym, COALESCE(SUM(total-paid_amount),0) s
         FROM mv_fin_invoices
         WHERE status IN ('unpaid','partial','overdue')
           AND due_date >= CURDATE() AND due_date < DATE_ADD(CURDATE(), INTERVAL ? MONTH)
         GROUP BY ym",
        [max(1, min(36, $months))]
    );
    $out = [];
    foreach ($rows as $r) {
        $out[$r['ym']] = ['in' => (float)$r['s'], 'out' => 0.0];
    }
    return $out;
}
/**
 * Is MySQL reachable at all? The site's db() die()s on connection failure,
 * so probe with a throwaway PDO first; finance pages then fall back to
 * built-in rates / a "import schema.sql" notice instead of a dead page.
 */
function fin_db_available(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    if (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER')) {
        return $ok = false;
    }
    try {
        $probe = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            defined('DB_PASS') ? DB_PASS : '',
            [PDO::ATTR_TIMEOUT => 2, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $probe = null;
        $ok = true;
    } catch (Throwable $ex) {
        $ok = false;
    }
    return $ok;
}