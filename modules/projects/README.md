# Mechavision — Projects module / مۆدیولی پڕۆژەکان

Project management for the Mechavision PHP platform: projects, tasks and
subtasks, milestones, a drag-and-drop Kanban board, a Gantt view with
critical-path-lite, time tracking with a live timer, a file registry,
comments, labels, priorities, dependencies, and reports (workload,
burndown, velocity, forecast, budget burn). Kurdish / Arabic / English,
RTL, Living Eye black-red-silver.

بەڕێوەبردنی پڕۆژەکان بۆ پلاتفۆرمی Mechavision: پڕۆژە، ئەرک و ئەرکی
لاوەکی، قۆناغ، بۆردی کانبان بە ڕاکێشان، هێڵکاری گانت، شوێنکەوتنی کات
بە کاتژمێری زیندوو، تۆماری پەڕگە، لێدوان، نیشانە، پێشینە و ڕاپۆرت
(بارگرانی کار، کەمبوونەوەی کار، خێرایی و پێشبینی). کوردی / عەرەبی /
ئینگلیزی، لە ڕاستەوە بۆ چەپ.

## Install / دامەزراندن

1. Import `schema.sql` once in phpMyAdmin (database `mechavision`).
   It is safe to re-run: `IF NOT EXISTS` tables, `INSERT IGNORE` seeds.
   لە phpMyAdmin ـدا `schema.sql` یەک جار هاوردە بکە؛ دووبارەکردنەوەی سەلامەتە.
2. Public showcase: `modules/projects/index.php`
   پەڕەی گشتی پڕۆژەکان: `modules/projects/index.php`
3. Admin (platform login required): `modules/projects/admin.php`
   بەڕێوەبەر (پێویستی بە چوونەژوورەوەی پلاتفۆرمەکەیە): `modules/projects/admin.php`

Before the import, both pages show a setup notice instead of errors —
every read is guarded by `table_exists()`.

پێش هاوردەکردنەکە، هەردوو پەڕەکە ئاگاداریی دامەزراندن پیشان دەدەن
لەبری هەڵە.

## Files / پەڕگەکان

| File | What it does |
|---|---|
| `index.php` | Public showcase: public projects, real progress, detail view with tasks, milestones, public comments |
| `admin.php` | Auth + CSRF CRUD for projects/tasks/milestones/time/files/comments/labels/dependencies; Kanban, Gantt, time, reports, CSV export |
| `lib.php` | Pure logic (progress, overdue, health, burndown, workload, Gantt geometry, critical-path-lite, validation) + prepared-statement DB layer |
| `schema.sql` | `mv_pm_*` tables (utf8mb4_unicode_ci) + ku/ar/en Mechavision seeds |
| `lang.php` | 138 keys × ku/ar/en |
| `module.css` / `module.js` | Living Eye styles (logical properties, RTL-safe); Kanban drag, Gantt today-line, live timer, burndown canvas chart |
| `tests.php` | CLI assertions for the pure layer — no database needed |

## How the numbers work / ژمارەکان چۆن دەژمێردرێن

- **Progress** is weighted by `estimate_hours` (1h when unset). A parent
  task with subtasks is excluded so the same work is not counted twice.
  `in_progress` counts 50% and `review` 80% unless `progress_pct` is set.
- **Health**: `late` when the project itself is past due, `at_risk` when
  an open task is overdue or elapsed schedule time is 25+ points ahead
  of progress, otherwise `on_track`.
- **Burndown** reconstructs remaining tasks per day from `created_at` /
  `completed_at`; the ideal line burns the starting scope evenly.
- **Critical path (lite)** is the longest dependency chain weighted by
  remaining estimate. No calendars or resource levelling — it answers
  "which chain decides the finish", nothing more. Cycles are refused
  before insert and reported if found.
- **Timer**: one running timer per admin; starting a new one stops the
  old. Manual minute logs are also supported; entries can be billable.
- **Files** are a registry of references (https URL or site-relative
  path). `javascript:`, protocol-relative and `..` references are refused.

## Security / ئاسایش

- Admin requires `$_SESSION['admin_id']`, else redirect to
  `../../admin/login.php`. Every POST is CSRF-checked.
- All SQL is prepared; the only interpolated identifier is the delete
  table name, checked against a whitelist.
- All output is escaped with `e()`; colors and file references are
  validated; enum inputs fall back instead of passing through.
- No passwords are stored or handled by this module.

## Tests / تاقیکردنەوە

```bash
php modules/projects/tests.php   # 97 assertions, exit 0 = pass
for f in modules/projects/*.php; do php -l "$f"; done
```

## Seeds / داتای سەرەتایی

LENS / Shidat AI, the Mechavision website, «دڵی قەڵاکە» and the youth
opportunities platform, with milestones, tasks in ku/ar/en and six
labels — edit or delete them freely from the admin.
