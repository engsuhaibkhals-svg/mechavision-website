# Mechavision Community Module
Forum, members, badges, points/levels, leaderboard, groups, polls, events
with RSVP, and private messages (lite) for the Mechavision PHP platform.
Trilingual (Kurdish Sorani / Arabic / English), RTL-aware, Living Eye
black/red/silver design. PHP 8.3 + MySQL, no external dependencies.
## Install
1. Import `schema.sql` into the existing Mechavision database
   (phpMyAdmin → Import, or `mysql -u USER -p DBNAME < schema.sql`).
   It creates only `mv_com_*` tables (`utf8mb4_unicode_ci`,
   `CREATE TABLE IF NOT EXISTS`) and seeds categories + badges in
   ku/ar/en. It is safe to re-run.
2. Open `modules/community/index.php` in the browser.
   Until the schema is imported, both pages show a friendly
   "not installed yet" notice instead of errors.
3. Register the first member account from the forum UI
   (`index.php?view=register`). **No member accounts are seeded and
   there is no default password** — passwords are stored only as
   `password_hash()` values.
4. Moderate from `modules/community/admin.php` (requires the normal
   platform admin login; guests are redirected to `../../admin/login.php`).
   Pin a welcome topic there after creating it in the forum.
## Files
| File | Purpose |
| --- | --- |
| `index.php` | Public forum: categories, topics, replies, likes, reports, register/login/logout, leaderboard, member profiles, groups + group posts, polls + voting, events + RSVP, private messages, search |
| `admin.php` | Admin/moderation: stats dashboard, topics, posts, members (ban/mute/role/points), badges (CRUD, award/revoke), groups, polls, events, categories, reports queue |
| `lib.php` | Pure logic (points, levels, badge rules, poll maths, password wrappers, validation) + prepared-statement DB helpers + shared layout/render blocks |
| `schema.sql` | 18 `mv_com_*` tables + ku/ar/en category and badge seeds |
| `lang.php` | 149 UI strings × ku/ar/en with identical keys |
| `module.css` | Living Eye theme, logical properties for RTL/LTR |
| `module.js` | Progressive enhancement: poll bars, character counters, count-ups, leaderboard highlight, extra poll options, thread scroll |
| `tests.php` | CLI assertions for the pure logic (`php tests.php`) |
| `README.md` | This file |
## How it works
### Accounts & security
- Member accounts are local to this module (`mv_com_members`) and use a
  **separate session key** (`mv_com_member_id`) from the platform admin
  session (`admin_id`). Logging into the community never grants admin
  access, and vice versa.
- Passwords: `password_hash()` / `password_verify()` only; stale hashes
  are transparently upgraded on login. No plaintext anywhere.
- Every POST is CSRF-checked (`csrf_check()`), every query is a prepared
  statement, every output is escaped with `e()`.
- Login attempts reuse the platform `login_attempts` lockout when present.
- Anti-spam: banned/muted members cannot post; more than 10 topics+replies
  in 5 minutes is blocked. Members can report topics/posts/group
  posts/messages; reports land in the admin queue.
### Points & levels
Points are awarded through one ledger (`mv_com_points_log`), so every
award or admin adjustment is auditable:
| Action | Points |
| --- | ---: |
| Register | +10 |
| New topic | +15 |
| Reply / group post | +5 |
| Create poll / event / group | +10 |
| Vote in a poll / join a group / daily login | +2 |
| RSVP "yes" to an event | +3 |
| Like received | +1 |
| Complete profile (bio) | +5 |
Levels 1–10 at 0 / 50 / 150 / 350 / 700 / 1200 / 2000 / 3200 / 5000 /
8000 points (Newcomer → Mechavision Legend, names in all 3 languages).
The stored level is refreshed on every award; progress bars show the
way to the next level.
### Badges
15 badges (first topic, 10/50 topics, first reply, 25/100 replies,
10/50 likes received, 10 poll votes, 5 event RSVPs, 3 groups,
500/2000 points, 1-year veteran, first-50 early member). Rules live in
`com_badge_rules()` (lib.php); names/descriptions live in the DB in
ku/ar/en so admins can rename them. Badges are auto-granted after every
points award and can also be awarded/revoked manually in admin.
### Forum
8 seeded categories (Announcements, Mechatronics & Robotics, AI Vision,
Programming, Show Your Project, Study Help, Ideas, General Talk).
Topics support pin/lock/hide, view counts, likes and reports; replies
support likes and reports. Search covers title + body.
### Groups
Any member can create a group (becomes its admin), join/leave others,
and post on the group wall. Group member lists show points; admins can
hide/delete groups and moderate group posts.
### Polls
2–8 options, optional end date, one vote per member (enforced by a
unique key), live percentage bars with winner highlighting, results
visible after voting or when closed. Admins can close/reopen/hide/delete.
### Events (extended)
Title, description, location, start time, optional capacity. RSVP
states: yes / maybe / no; capacity is enforced for "yes". Attendee list
shows yes first, then maybe. Admins can cancel/hide/delete.
### Private messages (lite)
1-to-1 threads between members, inbox with unread counts and last-message
preview, read ticks (✓ / ✓✓), per-side soft delete. No attachments —
deliberately lite.
## URLs
```
index.php                              forum home
index.php?view=category&id=2           category topics
index.php?view=topic&id=1              topic + replies
index.php?view=new_topic               create topic (login)
index.php?view=register | login        member auth   index.php?view=leaderboard | members   rankings
index.php?view=member&id=1             public profile   index.php?view=profile                 my profile + points history
index.php?view=groups | group&id=1     groups   index.php?view=polls | poll&id=1 | new_poll
index.php?view=events | event&id=1 | new_event   index.php?view=messages | thread&id=2  private messages
index.php?view=search&q=robot          search topics   admin.php?tab=dashboard|topics|posts|members|badges|groups|polls|events|categories|reports
```
Add `&lang=ku|ar|en` anywhere; the platform language switcher/session
is honoured via `current_lang()`.
## Tests
```bash
php modules/community/tests.php
```
Covers points, level thresholds/progress, badge rules (including exact
thresholds and the early-member rule), poll percentages/ties/open-closed
logic, password hashing/verification, username/email/password
validation, time-ago, mute/ban posting rules, language key parity
(ku = ar = en, no empty strings), and static schema checks (all tables
present, `utf8mb4_unicode_ci`, **no seeded members/passwords**).
No database is needed to run the tests.
## Notes & limits
- Own layout (does not include the site header/footer) so the module can
  be dropped in or removed without touching platform files.
- Graceful when tables are missing: install notice + per-table checklist
  in admin.
- Avatars are generated initials with a deterministic colour — no uploads,
  so no upload-security surface.
- Deleting a member cascades to their topics, posts, votes, RSVPs and
  messages (foreign keys). Prefer ban/mute for moderation history.
