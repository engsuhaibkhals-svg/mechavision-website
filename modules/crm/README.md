# Mechavision CRM — لید و پایپلاین

CRM module for the Mechavision PHP platform: leads with explainable
scoring, a 7-stage pipeline board, deals, activities + client
timeline, quotations with items and a printable view, tags,
segments, email lists/campaigns, follow-up reminders, and funnel
reports. Kurdish / Arabic (RTL) / English, Living Eye design
(black `#050506`, red `#e8102e`, silver).

## Install — دانان

1. Import `schema.sql` into the platform database (phpMyAdmin or
   `mysql db < schema.sql`). It creates 15 `mv_crm_*` tables
   (InnoDB, `utf8mb4_unicode_ci`, `IF NOT EXISTS`) with realistic
   ku/ar/en seed data; re-importing is safe.
2. Public page: `modules/crm/index.php` — lead capture (scored,
   honeypot + rate limit), quotation request, newsletter segment
   signup.
3. Admin: `modules/crm/admin.php` — uses the platform admin
   session (`$_SESSION['admin_id']`), redirects to
   `../../admin/login.php` when signed out. CSRF on every POST,
   prepared statements only.
4. Before importing the schema both pages still render and show a
   "tables not installed" notice instead of crashing.

## بەکارهێنان

- **تابلۆی پایپلاین**: مامەڵەکان بە drag بگوازەرەوە یان بە مینووی
  قۆناغەکە لەسەر کارتەکە (بێ JavaScript ـیش کار دەکات).
- **لیدەکان**: نمرەی ٠–١٠٠ بە هۆکارەکانەوە (بودجە، کات، کۆمپانیا،
  تەلەفۆن، نامە، تیم، جۆر، سەرچاوە) — گەرم ≥٧٠، مامناوەند ≥٤٠.
- **نرخنامەکان**: بڕگەکان زیادبکە، داشکاندن و باج دیاری بکە،
  کۆی گشتی بە زیندوویی دەژمێردرێت و چاپ دەکرێت (MV-Q-YYYY-NNNN).
- **بەشەکان**: یاساکان وەک `score gte 70` یان `tags has_tag vip`
  لیدەکان هەڵدەبژێرن.
- **کەمپینەکان**: ناردنەکان دەخرێنە ڕیز (`queued`) بە token ـەوە؛
  ناردنی ڕاستەقینە ئەرکی mailer ـی هۆستەکەیە.

## Files

| File | Purpose |
|---|---|
| `index.php` | Public lead / quote / newsletter forms |
| `admin.php` | Board, CRUD, builder, campaigns, reports, print |
| `lib.php` | Pure logic (scoring, pipeline, funnel, totals, segments) + DB helpers |
| `schema.sql` | 15 tables + seed |
| `lang.php` | 124 keys × ku/ar/en |
| `module.css` / `module.js` | Living Eye styles; kanban drag, filters, funnel canvas |
| `tests.php` | CLI assertions, no DB needed |

## Tests — تاقیکردنەوە

```bash
php tests.php   # exit 0 = all pass
php -l index.php && php -l admin.php && php -l lib.php
```

## Notes

- No passwords are stored or handled anywhere in this module.
- Subscriber/campaign tokens are random hex for unsubscribe and
  open/click tracking links.
- Quotation totals: line discount → subtotal → quote discount →
  tax, rounded half-up to 2dp at each step (`crm_quotation_totals`).
- Lead score decays −2/week while a lead sits untouched in an open
  stage (`crm_decayed_score`).
