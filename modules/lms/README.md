# Mechavision LMS — ئەکادیمیا / الأكاديمية / Academy

Learning management for the Mechavision PHP platform: courses with
modules & lessons, quizzes, assignments, progress tracking,
discussions, instructors, grades and printable certificates with a
public verification code. Kurdish (Sorani) / Arabic / English, full
RTL, Living Eye black–red–silver, no external fonts or CDN.

## Files

| File | What it is |
|---|---|
| `index.php` | Public academy: catalog + search/filter, course detail, enroll-by-email, lesson view (video embed), quiz taking + result review, assignment submission, per-course discussions, my-learning progress, certificate view/print + verify |
| `admin.php` | Admin (main-site `$_SESSION['admin_id']`, else redirect to `../../admin/login.php`): dashboard stats, CRUD for courses / modules / lessons / quizzes / questions / assignments / instructors, grade submissions with feedback, enrollments with progress & grades, certificate revoke/restore, discussion pin/hide/delete |
| `lib.php` | Core: pure quiz scoring, progress %, certificate codes, grade/letter/GPA calculation + prepared-statement DB layer |
| `schema.sql` | 14 `mv_lms_*` tables (`utf8mb4_unicode_ci`, `IF NOT EXISTS`) + seed: 2 instructors, 3 courses (mechatronics, computer vision, robotics), 5 modules, 9 lessons, 2 quizzes with 6 questions, 2 assignments — all ku/ar/en |
| `lang.php` | UI strings, 160 keys × ku/ar/en (parity asserted by tests) |
| `module.css` | Own layout, logical properties for RTL, print stylesheet for certificates |
| `module.js` | Quiz countdown timer (auto-submit, survives refresh), animated progress bars, option picking + answered counter, lesson ←/→ keyboard nav (RTL-aware), live catalog filter, certificate-code formatting |
| `tests.php` | CLI assertions for the pure layer (no DB needed) |

## Install

```bash
mysql -u root mechavision < modules/lms/schema.sql
```

Then open `modules/lms/index.php` (public) and
`modules/lms/admin.php` (after logging into the main admin).
Before the schema is imported the public page shows sample courses
with a clear notice and the admin shows the import command — nothing
crashes.

## How students work (no passwords)

Students enroll with **name + email only**; there is no student
password anywhere in this module. Progress, attempts, submissions
and certificates are tied to the email, kept in the session
(`$_SESSION['lms_email']`). "My learning" re-identifies by email.
This is a deliberate low-friction choice for free community courses —
it means anyone who knows an email can see that student's progress,
so do not put paid/private content behind it without adding real
accounts.

## Rules worth knowing

- **Quiz scoring** (`lms_score_quiz`): `single`, `truefalse`,
  `multiple` (exact set match, no partial credit) and `short`
  (case/space/punctuation-tolerant match against accepted answers).
  Points are weighted; pass mark, time limit and max attempts are
  per quiz (0 = unlimited).
- **Progress**: completed lessons ÷ total lessons; "continue" jumps
  to the first unfinished lesson.
- **Grades**: course grade = quiz best-scores 60% + graded
  assignments 40%, renormalised when one side is missing; letter
  grade A+…F and 4.0 GPA points included.
- **Certificate**: issued automatically when every lesson is done
  **and** every active quiz is passed (also claimable from the
  course page). Code format `MV-XXXX-XXXX-XXXX-C` — random payload
  from an unambiguous alphabet (no I/L/O/0/1) plus a checksum
  character, so typos are rejected before a DB lookup. Verify at
  `index.php?view=verify&code=…`; admins can revoke/restore.
  Print button produces a clean certificate-only page (Save as PDF).
- **Admin question editor**: one option per line, start the correct
  option(s) with `*`. For `short`, each line is an accepted answer.
  Option text entered this way is stored for all three languages;
  refine per-language option text in the DB if needed (seed data
  already has full ku/ar/en options).
- **Video**: YouTube/Vimeo URLs become privacy embeds, direct
  `.mp4`/`.webm` plays inline, anything non-http(s) is dropped.

## Security notes

- All SQL is prepared statements; all output escaped with `e()`;
  every POST is CSRF-checked (`csrf_check()`); admin requires the
  main-site admin session.
- No plaintext (or any) passwords are stored in this module.
- Certificate codes are random and not derived from personal data.
- Discussion/assignment text is length-capped and rendered escaped.

## Tests

```bash
php modules/lms/tests.php   # 134 assertions, exit 0 = pass
for f in modules/lms/*.php; do php -l "$f"; done
```

Covers scoring (all question types), progress, attempts, grades,
certificate checksum/tamper rejection, catalog filtering, language
parity, graceful behaviour without a database, and schema sanity.
