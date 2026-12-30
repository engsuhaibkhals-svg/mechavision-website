# Mechavision Support Module
Helpdesk for the Mechavision PHP platform: tickets with departments,
impact × urgency priority matrix, SLA policies with breach calculation,
a polling-based live-chat queue, canned replies, satisfaction (CSAT)
ratings, knowledge-base suggestions, agent assignment and statistics.
Kurdish Sorani / Arabic / English, full RTL, Living Eye black/red/silver.
Everything lives in this folder. Nothing outside it was modified.
## Files
| File | Purpose |
|---|---|
| `index.php` | Public page: submit ticket, track by code + email, reply, rate, live chat, FAQ search |
| `admin.php` | Agent console (platform admin session): queue, ticket detail, chat queue, departments, SLA, canned, KB, agents, stats |
| `lib.php` | Pure logic (SLA maths, priority matrix, codes, CSAT, assignment, KB ranking, chat queue, stats) + prepared-statement DB layer |
| `schema.sql` | `mv_sup_*` tables (utf8mb4 / utf8mb4_unicode_ci, `IF NOT EXISTS`) + seeds |
| `lang.php` | ~140 keys × ku/ar/en, one row per key so languages cannot drift |
| `module.css` | Living Eye theme, RTL-safe logical properties |
| `module.js` | Chat polling, queue filters, KB suggestions, toasts, star rating, canned insertion |
| `tests.php` | CLI assertions for the pure functions |
| `README.md` | This file |
## Install
1. Import `schema.sql` into the Mechavision database
   (phpMyAdmin → Import, or `mysql -u USER -p DBNAME < schema.sql`).
   It is safe to re-run: tables are `IF NOT EXISTS` and seeds use
   `INSERT IGNORE`, so existing tickets survive.
2. Open `modules/support/index.php` (public) and
   `modules/support/admin.php` (agents). Link to them from the site
   menu / admin sidebar when ready — this module does not edit core files.
3. Log in to the platform admin first; `admin.php` redirects to
   `../../admin/login.php` when `$_SESSION['admin_id']` is empty.
   Your agent row is created automatically on first visit.
4. Delete the three seeded demo tickets (`MV-2026-DEMO0x-9`) before
   going live, and tune SLA times in Admin → SLA policies.
If the tables are missing, both pages show a friendly "import
schema.sql" notice instead of crashing.
## How it works
### Tickets
- A visitor submits name, email, department, impact and urgency.
  Priority is derived from the classic matrix (high × high = critical,
  medium × medium = medium, low × low = low, …).
- The ticket gets a public code `MV-YYYY-XXXXXX-C` (last digit is a
  check digit; the alphabet avoids 0/O/1/I look-alikes). Tracking
  requires code **and** the same email — no requester account or
  password is stored.
- New tickets are auto-assigned to the least-loaded suitable agent
  (department match → online → load ratio → `max_open` cap) when one
  exists; agents can reassign, assign to themselves, or unassign.
- Agent replies stamp the first-response time; a requester reply on a
  resolved/closed ticket reopens it. Internal notes are agent-only and
  never appear on the public tracking page. Every status/assignment/
  priority change is written to the audit trail (`mv_sup_events`).
- After resolution the requester can leave a 1–5 star rating with a
  comment; CSAT counts scores ≥ 4 as satisfied.
### SLA
- One policy per priority: first-response minutes, resolution minutes,
  and whether the clock runs only in business hours
  (Sun–Thu 09:00–17:00, Iraq weekend Fri–Sat) or wall-clock 24/7.
  Defaults: critical 15m/4h wall-clock; high 1h/8h, medium 4h/24h,
  low 8h/72h business hours.
- Due dates are stamped onto the ticket at creation, so editing a
  policy later does not rewrite promises already made. Changing a
  ticket's priority recomputes its dues from creation time.
- States: `ok` → `warning` (≥75% of the window consumed) → `breached`;
  after the fact: `met` / `met_late`. The admin queue sorts breached
  tickets first, then warning, then priority, then age.
### Live chat — polling, honestly
Chat is **short polling, not WebSockets**: the visitor and agent pages
ask the server for new messages every ~3 seconds (`?api=chat_poll`),
and sending is a normal POST. Latency is a few seconds. This is
deliberate — it runs on plain PHP/MySQL hosting (XAMPP, shared hosting)
with no daemon, port or extra service. If Mechavision later gets a
server that can run a WebSocket process, only `module.js` and the two
`chat_poll`/`chat_send` endpoints need replacing; the tables stay.
- Visitors join a queue (waiting → active → ended) and see their
  position and an estimated wait. Agents accept from the chat queue
  (replying to a waiting chat also accepts it), can end the chat, or
  convert it into a ticket with the full transcript attached.
### Knowledge base & canned replies
- While a visitor types a ticket subject, matching FAQ answers are
  suggested live (`?api=kb`), ranked by question/keyword/answer token
  overlap with prefix matching. The FAQ tab has the same search.
- Canned replies are trilingual macros with `{{name}}`, `{{code}}`,
  `{{agent}}`, `{{department}}` placeholders, optionally scoped to a
  department; usage is counted.
### Statistics
Open / breached / at-risk counts, average first-response and resolution
times, CSAT and average score with distribution, tickets by status /
priority / department, today and last-7-days volume, recent ratings.
## Security notes
- All SQL is prepared statements; all output is escaped with `e()`.
- Every POST (forms and chat send) is CSRF-checked with the platform
  token. Admin pages require the platform admin session.
- No passwords are stored anywhere in this module. Agents link to
  existing admin accounts by `admin_id` only. Requesters authenticate
  by ticket code + email; chat visitors by a random session code kept
  in their PHP session.
- Public forms have a honeypot field and session rate limits
  (tickets 5/hour, tracking 20/10min, chat messages 30/min).
- Requester emails are masked (`s***@example.com`) in admin lists.
## Tests
```bash
php tests.php
```
Covers the priority matrix, status transitions, ticket-code check
digits, wall-clock and business-hours SLA maths (including the
Thu 16:30 + 60 business minutes = Sun 09:30 weekend roll), breach
states, queue ordering, CSAT, agent picking, canned placeholders, KB
ranking, chat-queue position/wait, validation, stats aggregation and
language-key parity. No database needed.
## Limits / honest notes
- Chat latency is polling-bound (~3s) and there is no typing indicator
  or file attachment support in tickets/chat.
- SLA business hours are fixed Sun–Thu 09:00–17:00 in `lib.php`
  (`SUP_BIZ_*` constants); public holidays are not modelled.
- Email notifications are not sent by this module — it relies on the
  tracking page. Wiring `sup_create_ticket()` / replies to the
  platform mailer is a small follow-up.
- Stats aggregate at most the newest 2,000 tickets in PHP; that is
  plenty for the current scale and keeps the maths identical to the
  tested pure function.
