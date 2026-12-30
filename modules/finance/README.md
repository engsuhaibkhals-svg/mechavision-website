# Mechavision Finance

Chart of accounts, double-entry journal, income/expense ledger, extended
invoices with payments, budgets vs actual, tax summary, USD/IQD/EUR currency
rates + converter, cashflow forecast, and P&L / balance-sheet-lite reports.
Kurdish (Sorani) / Arabic / English, RTL-aware, Living Eye black/red/silver.

## Install

1. Import `schema.sql` into the site database (phpMyAdmin or
   `mysql mechavision < schema.sql`). It is safe to re-run: tables use
   `IF NOT EXISTS`, seeds use `INSERT IGNORE`, and re-importing never
   overwrites an admin-edited exchange rate.
2. Open `modules/finance/` for the public converter + pricing tools.
3. Open `modules/finance/admin.php` (site admin login required) to manage
   accounts, journal entries, ledger, invoices/payments, budgets and rates,
   and to view reports. Delete the `SEED` sample rows after testing.

Before the schema is imported the public page still works with built-in
rates (USD 1, IQD 1310, EUR 0.92) and the admin shows an import notice.

## Files

| File | Purpose |
|---|---|
| `index.php` | Public converter (live JS + server fallback) and tools: loan/installments, margin/markup, break-even, ROI/payback, discount+tax, savings goal |
| `admin.php` | Auth + CSRF CRUD for every entity, dashboard, charts, CSV export, reports (P&L, balance-lite, trial balance, tax, aging, forecast) |
| `lib.php` | Pure money/journal/P&L/budget/conversion/invoice/forecast/pricing math + prepared-statement DB layer |
| `schema.sql` | `mv_fin_*` tables (utf8mb4) + seeded accounts, rates, balanced sample journal, invoice, budgets |
| `lang.php` | 181 UI keys in ku/ar/en (identical key sets) |
| `module.css` / `module.js` | Living Eye theme (RTL logical properties); converter, canvas bar/line charts, datatable search/sort, journal & invoice line editors with live totals |
| `tests.php` | CLI assertions for the pure layer: `php tests.php` |

## Money rules

- Stored as `DECIMAL(19,2)`; rates `DECIMAL(19,8)`.
  `rate_per_usd` means *1 USD = rate units* (IQD 1310, EUR 0.92).
  Conversion always goes through USD and rounds half-up once, to the target
  currency's decimals (IQD 0, USD/EUR 2).
- Journal balance, invoice totals and installment splits are computed in
  integer cents, so float error can never unbalance an entry. A journal
  entry must have ≥2 lines, one side per line, and equal debit/credit
  totals — enforced in the browser, in `lib.php`, and by a DB `CHECK`.
- Invoice tax applies to the discounted subtotal; per-line discounts round
  per line. Payments cannot exceed the remaining balance (checked inside a
  transaction with `SELECT … FOR UPDATE`).
- Only `posted` journal entries affect account balances, P&L and the
  balance sheet; `draft`/`reversed` entries are excluded. Cash/bank
  dashboard cards read accounts `1010`/`1020` by seed convention.
- Budget actuals come from the ledger, matched by account when the budget
  names one, otherwise by category text, within the budget period.
- The cashflow forecast adds unpaid invoices as inflow in their due month.

## Security

Admin session required (`../../admin/login.php` redirect), CSRF on every
POST, prepared statements everywhere, escaped output, CSV formula-injection
neutralised, no passwords stored in this module.
