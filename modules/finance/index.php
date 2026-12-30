<?php
/**
 * Mechavision Finance — public page.
 * Currency converter (USD/IQD/EUR, live in JS + server fallback) and
 * pricing finance tools: loan/installments, margin, break-even, ROI,
 * discount+tax, savings goal. No sign-in; calculations via GET so a
 * result can be shared as a link. Rates come from mv_fin_currency_rates
 * when available, otherwise built-in defaults.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/lib.php';

$lang = current_lang();
$t = fin_lang($lang);
$dir = is_rtl($lang) ? 'rtl' : 'ltr';
$rates = fin_rates_db();
$rateMap = fin_rate_map($rates);

/** Read a bounded float GET param. */
function fin_get_float(string $key, float $default, float $min, float $max): float
{
    $v = $_GET[$key] ?? null;
    if ($v === null || !is_numeric(str_replace(',', '', (string)$v))) {
        return $default;
    }
    return max($min, min($max, (float)str_replace(',', '', (string)$v)));
}
function fin_get_int(string $key, int $default, int $min, int $max): int
{
    return (int)fin_get_float($key, (float)$default, (float)$min, (float)$max);
}
function fin_get_currency(string $key, string $default, array $rates): string
{
    $v = strtoupper(trim((string)($_GET[$key] ?? $default)));
    return isset($rates[$v]) ? $v : $default;
}

/* --- Converter (server-side result; JS keeps it live) --- */
$convAmount = fin_get_float('amount', 100, 0, 1000000000);
$convFrom = fin_get_currency('from', 'USD', $rates);
$convTo = fin_get_currency('to', 'IQD', $rates);
$convResult = fin_convert($convAmount, $convFrom, $convTo, $rateMap);
$convCross = fin_cross_rate($convFrom, $convTo, $rateMap);

/* --- Tools --- */
$loanPrincipal = fin_get_float('principal', 1000, 0, 100000000);
$loanRate = fin_get_float('loan_rate', 0, 0, 100);
$loanMonths = fin_get_int('loan_months', 12, 1, 600);
$loan = fin_loan($loanPrincipal, $loanRate, $loanMonths);

$marginCost = fin_get_float('cost', 80, 0, 100000000);
$marginPrice = fin_get_float('price', 100, 0, 100000000);
$margin = fin_margin($marginCost, $marginPrice);

$beFixed = fin_get_float('fixed', 500, 0, 100000000);
$bePrice = fin_get_float('be_price', 50, 0, 1000000);
$beVariable = fin_get_float('variable', 30, 0, 1000000);
$breakEven = fin_break_even($beFixed, $bePrice, $beVariable);

$roiInvestment = fin_get_float('investment', 1000, 0, 100000000);
$roiGain = fin_get_float('gain', 1300, 0, 100000000);
$roiMonthly = fin_get_float('monthly_gain', 100, 0, 10000000);
$roi = fin_roi($roiInvestment, $roiGain, $roiMonthly);

$discPrice = fin_get_float('disc_price', 200, 0, 100000000);
$discPct = fin_get_float('discount', 10, 0, 100);
$taxPct = fin_get_float('tax', 5, 0, 100);
$discTax = fin_discount_tax($discPrice, $discPct, $taxPct);

$savGoal = fin_get_float('goal', 5000, 0, 100000000);
$savSaved = fin_get_float('saved', 500, 0, 100000000);
$savMonths = fin_get_int('sav_months', 12, 1, 600);
$savings = fin_savings_goal($savGoal, $savSaved, $savMonths);

/* JSON for the live converter (rates only — no user data). */
$ratesJson = [];
foreach ($rates as $code => $r) {
    $ratesJson[$code] = [
        'rate' => (float)$r['rate_per_usd'],
        'decimals' => (int)($r['decimals'] ?? fin_currency_meta($code)['decimals']),
        'symbol' => (string)($r['symbol'] ?? $code),
    ];
}

function fin_currency_options(array $rates, string $selected, string $lang): string
{
    $html = '';
    foreach ($rates as $code => $r) {
        $label = $code . ' — ' . fin_name($r, $lang);
        $html .= '<option value="' . e($code) . '"'
            . ($code === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html;
}
function fin_field(string $label, string $name, $value, string $step = 'any'): string
{
    return '<label class="fin-field">' . e($label)
        . '<input type="number" step="' . e($step) . '" min="0" name="' . e($name)
        . '" value="' . e(fin_num((float)$value, str_contains((string)$value, '.') ? 2 : 0)) . '"></label>';
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= e($dir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['title']) ?> — Mechavision</title>
<meta name="description" content="<?= e($t['public_intro']) ?>">
<link rel="stylesheet" href="module.css">
</head>
<body>
<main class="fin-wrap">

  <header class="fin-hero">
    <div class="fin-kicker"><span class="fin-eye"></span>MECHAVISION</div>
    <h1><?= e($t['title']) ?></h1>
    <p><?= e($t['public_intro']) ?></p>
    <nav class="fin-lang" aria-label="Language">
      <?php foreach (['ku' => 'کوردی', 'ar' => 'العربية', 'en' => 'English'] as $code => $label): ?>
        <a href="?lang=<?= e($code) ?>" class="<?= $code === $lang ? 'on' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <a href="../../index.php"><?= e($t['back_site']) ?></a>
      <a href="admin.php"><?= e($t['admin_title']) ?></a>
    </nav>
  </header>

  <!-- Currency converter -->
  <section class="fin-card fin-mb" data-fin-converter
           data-rates="<?= e(json_encode($ratesJson, JSON_UNESCAPED_UNICODE)) ?>">
    <h2><?= e($t['converter']) ?></h2>
    <form method="get" class="fin-form">
      <input type="hidden" name="lang" value="<?= e($lang) ?>">
      <div class="fin-form-row">
        <label class="fin-field"><?= e($t['amount']) ?>
          <input type="number" step="any" min="0" name="amount" data-conv-amount
                 value="<?= e(fin_num($convAmount, 2)) ?>">
        </label>
        <label class="fin-field"><?= e($t['from']) ?>
          <select name="from" data-conv-from><?= fin_currency_options($rates, $convFrom, $lang) ?></select>
        </label>
        <label class="fin-field"><?= e($t['to']) ?>
          <select name="to" data-conv-to><?= fin_currency_options($rates, $convTo, $lang) ?></select>
        </label>
      </div>
      <div class="fin-flex">
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['convert']) ?></button>
        <button class="fin-btn" type="button" data-conv-swap>⇄ <?= e($t['swap']) ?></button>
        <button class="fin-btn fin-btn-ghost" type="button" data-conv-copy
                data-copied="<?= e($t['copied']) ?>"><?= e($t['copy']) ?></button>
      </div>
    </form>
    <div class="fin-result fin-mt" aria-live="polite">
      <div class="fin-stat-label"><?= e($t['result']) ?></div>
      <div class="fin-big" data-conv-result>
        <?= $convResult === null ? '—' : e(fin_format($convResult, $convTo, (int)$ratesJson[$convTo]['decimals'])) ?>
      </div>
      <div class="fin-muted fin-small" data-conv-rate>
        <?php if ($convCross !== null): ?>
          1 <?= e($convFrom) ?> = <?= e(number_format($convCross, $convCross < 0.01 ? 6 : 4)) ?> <?= e($convTo) ?>
        <?php endif; ?>
      </div>
    </div>

    <h3 class="fin-mt"><?= e($t['rates']) ?></h3>
    <div class="fin-grid fin-grid-3">
      <?php foreach ($rates as $code => $r): ?>
        <div class="fin-card fin-rate-card">
          <div class="sym"><?= e($r['symbol'] ?? $code) ?></div>
          <div class="code"><?= e($code) ?></div>
          <div><?= e(fin_name($r, $lang)) ?></div>
          <div class="fin-muted fin-small">
            1 USD = <?= e(number_format((float)$r['rate_per_usd'], (float)$r['rate_per_usd'] < 10 ? 4 : 0)) ?> <?= e($code) ?>
          </div>
          <?php if (!empty($r['updated_at'])): ?>
            <div class="fin-muted fin-small"><?= e($t['updated']) ?>: <?= e(substr((string)$r['updated_at'], 0, 16)) ?></div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="fin-muted fin-small"><?= e($t['rates_note']) ?></p>
  </section>

  <h2 class="fin-mb"><?= e($t['tools']) ?></h2>
  <div class="fin-grid fin-grid-2">

    <!-- Loan / installments -->
    <section class="fin-card">
      <h2><?= e($t['loan']) ?></h2>
      <form method="get" class="fin-form">
        <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="fin-form-row">
          <?= fin_field($t['principal'] . ' (USD)', 'principal', $loanPrincipal) ?>
          <?= fin_field($t['annual_rate'], 'loan_rate', $loanRate) ?>
          <?= fin_field($t['months'], 'loan_months', $loanMonths, '1') ?>
        </div>
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['calculate']) ?></button>
      </form>
      <div class="fin-result fin-mt">
        <div class="fin-stat-label"><?= e($t['monthly_payment']) ?></div>
        <div class="fin-big"><?= e(fin_format($loan['monthly_payment'])) ?></div>
        <div class="fin-muted">
          <?= e($t['total_paid']) ?>: <?= e(fin_format($loan['total_paid'])) ?> ·
          <?= e($t['total_interest']) ?>: <?= e(fin_format($loan['total_interest'])) ?>
        </div>
      </div>
      <?php if (count($loan['schedule']) > 1): ?>
      <details class="fin-mt">
        <summary><?= e($t['payments']) ?> (<?= count($loan['schedule']) ?>)</summary>
        <div class="fin-table-wrap fin-mt">
          <table class="fin-table">
            <thead><tr>
              <th>#</th><th class="num"><?= e($t['amount']) ?></th>
              <th class="num"><?= e($t['total_interest']) ?></th>
              <th class="num"><?= e($t['balance']) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach (array_slice($loan['schedule'], 0, 24) as $row): ?>
              <tr>
                <td><?= (int)$row['month'] ?></td>
                <td class="num"><?= e(fin_format($row['payment'])) ?></td>
                <td class="num"><?= e(fin_format($row['interest'])) ?></td>
                <td class="num"><?= e(fin_format($row['balance'])) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </details>
      <?php endif; ?>
    </section>

    <!-- Margin & pricing -->
    <section class="fin-card">
      <h2><?= e($t['margin_tool']) ?></h2>
      <form method="get" class="fin-form">
        <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="fin-form-row">
          <?= fin_field($t['cost'] . ' (USD)', 'cost', $marginCost) ?>
          <?= fin_field($t['price'] . ' (USD)', 'price', $marginPrice) ?>
        </div>
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['calculate']) ?></button>
      </form>
      <div class="fin-result fin-mt">
        <div class="fin-stat-label"><?= e($t['profit']) ?></div>
        <div class="fin-big <?= $margin['profit'] < 0 ? 'fin-neg' : 'fin-pos' ?>">
          <?= e(fin_format($margin['profit'])) ?>
        </div>
        <div class="fin-muted">
          <?= e($t['margin']) ?>: <?= e(number_format($margin['margin_pct'], 2)) ?>% ·
          <?= e($t['markup']) ?>: <?= e(number_format($margin['markup_pct'], 2)) ?>%
        </div>
      </div>
    </section>

    <!-- Break-even -->
    <section class="fin-card">
      <h2><?= e($t['breakeven']) ?></h2>
      <form method="get" class="fin-form">
        <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="fin-form-row">
          <?= fin_field($t['fixed_costs'] . ' (USD)', 'fixed', $beFixed) ?>
          <?= fin_field($t['price'] . ' (USD)', 'be_price', $bePrice) ?>
          <?= fin_field($t['variable_cost'] . ' (USD)', 'variable', $beVariable) ?>
        </div>
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['calculate']) ?></button>
      </form>
      <div class="fin-result fin-mt">
        <?php if ($breakEven === null): ?>
          <div class="fin-neg"><?= e($t['error']) ?> — <?= e($t['price']) ?> ≤ <?= e($t['variable_cost']) ?></div>
        <?php else: ?>
          <div class="fin-stat-label"><?= e($t['units_needed']) ?></div>
          <div class="fin-big"><?= e(number_format($breakEven['units_needed'])) ?></div>
          <div class="fin-muted">
            <?= e($t['revenue']) ?>: <?= e(fin_format($breakEven['revenue_needed'])) ?> ·
            <?= e($t['profit']) ?>/<?= e($t['item']) ?>: <?= e(fin_format($breakEven['contribution'])) ?>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- ROI -->
    <section class="fin-card">
      <h2><?= e($t['roi_tool']) ?></h2>
      <form method="get" class="fin-form">
        <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="fin-form-row">
          <?= fin_field($t['investment'] . ' (USD)', 'investment', $roiInvestment) ?>
          <?= fin_field($t['gain'] . ' (USD)', 'gain', $roiGain) ?>
          <?= fin_field($t['monthly_gain'] . ' (USD)', 'monthly_gain', $roiMonthly) ?>
        </div>
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['calculate']) ?></button>
      </form>
      <div class="fin-result fin-mt">
        <div class="fin-stat-label"><?= e($t['roi']) ?></div>
        <div class="fin-big <?= $roi['roi_pct'] < 0 ? 'fin-neg' : 'fin-pos' ?>">
          <?= e(number_format($roi['roi_pct'], 2)) ?>%
        </div>
        <div class="fin-muted">
          <?= e($t['profit']) ?>: <?= e(fin_format($roi['net_gain'])) ?>
          <?php if ($roi['payback_months'] !== null): ?>
            · <?= e($t['payback']) ?>: <?= e(number_format($roi['payback_months'], 1)) ?>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <!-- Discount & tax -->
    <section class="fin-card">
      <h2><?= e($t['discount_tool']) ?></h2>
      <form method="get" class="fin-form">
        <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="fin-form-row">
          <?= fin_field($t['price'] . ' (USD)', 'disc_price', $discPrice) ?>
          <?= fin_field($t['discount_pct'], 'discount', $discPct) ?>
          <?= fin_field($t['tax_pct'], 'tax', $taxPct) ?>
        </div>
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['calculate']) ?></button>
      </form>
      <div class="fin-result fin-mt">
        <div class="fin-stat-label"><?= e($t['total']) ?></div>
        <div class="fin-big"><?= e(fin_format($discTax['total'])) ?></div>
        <div class="fin-muted">
          <?= e($t['subtotal']) ?>: <?= e(fin_format($discTax['subtotal'])) ?> ·
          <?= e($t['discount_amount']) ?>: −<?= e(fin_format($discTax['discount_amount'])) ?> ·
          <?= e($t['tax_amount']) ?>: +<?= e(fin_format($discTax['tax_amount'])) ?>
        </div>
      </div>
    </section>

    <!-- Savings goal -->
    <section class="fin-card">
      <h2><?= e($t['forecast']) ?> — <?= e($t['cash_balance']) ?></h2>
      <form method="get" class="fin-form">
        <input type="hidden" name="lang" value="<?= e($lang) ?>">
        <div class="fin-form-row">
          <?= fin_field($t['total'] . ' (USD)', 'goal', $savGoal) ?>
          <?= fin_field($t['paid'] . ' (USD)', 'saved', $savSaved) ?>
          <?= fin_field($t['months'], 'sav_months', $savMonths, '1') ?>
        </div>
        <button class="fin-btn fin-btn-red" type="submit"><?= e($t['calculate']) ?></button>
      </form>
      <div class="fin-result fin-mt">
        <div class="fin-stat-label"><?= e($t['monthly_payment']) ?></div>
        <div class="fin-big"><?= e(fin_format($savings['monthly_deposit'])) ?></div>
        <div class="fin-muted"><?= e($t['remaining']) ?>: <?= e(fin_format($savings['remaining'])) ?></div>
      </div>
    </section>
  </div>

  <!-- FAQ -->
  <section class="fin-mt">
    <h2><?= e($t['faq_title']) ?></h2>
    <div class="fin-grid">
      <?php foreach ([1, 2, 3] as $i): ?>
        <details class="fin-faq">
          <summary><?= e($t['faq' . $i . '_q']) ?></summary>
          <p><?= e($t['faq' . $i . '_a']) ?></p>
        </details>
      <?php endforeach; ?>
    </div>
  </section>

  <footer class="fin-footer">
    <span class="fin-eye"></span>Mechavision — <?= e($t['subtitle']) ?>
  </footer>
</main>
<script src="module.js" defer></script>
</body>
</html>
