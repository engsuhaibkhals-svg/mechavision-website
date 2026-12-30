# Mechavision HR Module

Human resources for the Mechavision PHP platform: employees, departments,
positions, attendance check-in/out, leave requests + balances, payroll-lite
(salary, allowances, deductions, overtime, bonus, tax, printable payslips),
recruitment-extended (openings, candidates pipeline, interviews), performance
reviews, goals, announcements, and org-chart data. Trilingual Kurdish Sorani /
Arabic / English with RTL, Living Eye black/red/silver, no external assets.

## Files

| File | Purpose |
|---|---|
| `index.php` | Public page: team directory (search + department filter), announcements, org chart, departments, open positions with apply form |
| `admin.php` | Admin (main-site session, `$_SESSION['admin_id']`): dashboard charts, CRUD for every entity, attendance report + calendar, leave approve/reject, payroll runs + payslip print, candidate pipeline + hire, reviews + goals |
| `lib.php` | Pure maths (payroll, leave days/balance, attendance hours/overtime/lateness, rating average, goal progress, candidate score, org tree) + prepared-statement DB helpers |
| `schema.sql` | 16 `mv_hr_*` tables (`utf8mb4_unicode_ci`, `IF NOT EXISTS`) + seed data |
| `lang.php` | 220 keys × ku/ar/en, identical key sets |
| `module.css` / `module.js` | Module styles; clock, attendance calendar, canvas bar/donut charts, org-chart renderer, live filter, CSV export |
| `tests.php` | CLI assertions for the pure layer + lang/schema sanity (no DB needed) |

## Install

1. Import the main `database.sql` first (creates the `mechavision` database).
2. Import this module into the same database:
   `mysql -u root mechavision < modules/hr/schema.sql`
   (or phpMyAdmin → Import). Safe to re-run: creates use `IF NOT EXISTS`
   and seeds use `INSERT IGNORE`, so existing data is never overwritten.
3. Open `modules/hr/index.php` (public) and `modules/hr/admin.php`
   (redirects to `../../admin/login.php` when not signed in as admin).

Before the schema is imported both pages degrade gracefully: the public page
shows the four-person team with an install notice, and admin shows which
tables are missing instead of crashing.

## Seed data

Departments (Leadership, Engineering & Robotics, Computer Vision & AI,
Operations), positions, the four Mechavision team members — Suhaib Kh Shakir
(owner/lead), Osman E Taha, Ariva W Osman, Ruzha A Nuradin — plus two sample
staff rows (marked "Sample …", not public, edit or delete them), leave types
(annual 21, sick 10, unpaid, maternity, emergency, study) with current-year
balances, two open positions, a welcome announcement, and one seed goal.
Seed salaries are placeholders in IQD/month — set real values in admin.
No passwords are stored anywhere in this module.

## How the pieces work

- **Attendance** — quick check-in/out for today (late after 09:00 + 15 min
  grace), manual entries, per-employee month calendar, monthly report with
  present/absent/late/leave counts, total hours and overtime. Weekend is
  Friday–Saturday (Kurdistan/Iraq) everywhere: leave counting, working days,
  calendar shading.
- **Leave** — requests compute working days automatically (half-day support,
  overlap detection). Approving checks the paid-leave balance (with a
  `force` override) and moves days into `used_days`; un-approving moves them
  back. Balances track entitled + carried + adjustment − used, with pending
  shown separately.
- **Payroll-lite** — per-employee recurring allowances/deductions (fixed or
  % of base). A run snapshots every active employee for a month:
  gross = base + allowances + overtime (hours × hourly rate × rate, default
  1.5×) + bonus; net = gross − absent-day deduction − deductions − tax,
  floored at 0 with any shortfall kept in the calculation. Runs move
  draft → approved → paid; each payslip prints cleanly (print stylesheet)
  and exports to CSV.
- **Recruitment** — public applications (CSRF + honeypot + duplicate and
  rate checks) land in the candidate pipeline
  (new → screening → interview → technical → offer → hired/rejected).
  Interviews carry scores; candidate score weights rating, experience and
  interview average. "Hire" creates the employee record (probation, next
  `MV-###` code, leave balances) from the candidate + opening.
- **Performance** — six-criteria reviews (quality, productivity, teamwork,
  communication, initiative, punctuality) with computed overall + stars,
  strengths/improvements and recommendation; goals with target/current,
  progress bars and overdue flags, per employee or department.
- **Org chart** — derived from `manager_id`; cycle-safe tree building,
  collapsible rendering on both public and admin pages. The employee form
  refuses self-management and manager cycles.

## Security notes

Admin requires the main admin session; every POST is CSRF-checked; every
query is a prepared statement; all output is escaped with `e()`; enum/status
inputs are allow-listed; the public apply form has a honeypot, per-session
rate limit and duplicate detection. Salary data only appears in admin and
payslips, never on the public page.

## Tests

```bash
php modules/hr/tests.php   # 132 assertions, exit 0 = pass
php -l modules/hr/*.php
```
