# Mechavision — System Module (Platform)

Platform layer for the Mechavision PHP site: roles & permissions,
feature flags, DB translations, media/file registries, scheduler +
job queue, webhooks, API v2, extended audit, backup registry,
health checks and a notifications centre.
Languages: Kurdish Sorani (ku, RTL), Arabic (ar, RTL), English (en).
Design: Living Eye — black / red / silver, own layout, no external assets.

## Files

| File | Purpose |
|---|---|
| `index.php` | Public status page: public-safe health, public flags, API v2 docs |
| `admin.php` | Admin panel (core login + CSRF + permission checks), 15 tabs |
| `api.php` | API v2 JSON endpoints with hashed keys, scopes, rate limiting |
| `lib.php` | Pure helpers (permissions, flags, cron, rate window, signatures, safe paths) + DB layer |
| `schema.sql` | 20 `mv_sys_*` tables (`utf8mb4_unicode_ci`, `IF NOT EXISTS`) + ku/ar/en seeds |
| `lang.php` | 182 UI strings × ku/ar/en (DB rows override at runtime) |
| `module.css` / `module.js` | RTL-safe styles (logical properties); health refresh, matrix toggles, copy buttons |
| `tests.php` | CLI assertions for the pure logic — no DB needed |

## Install

1. Import `schema.sql` into the site database (phpMyAdmin or
   `mysql mechavision < modules/system/schema.sql`). Safe to re-run:
   tables use `IF NOT EXISTS`, seeds use `INSERT IGNORE`.
2. Open `modules/system/index.php` for the public status page.
3. Open `modules/system/admin.php` (redirects to `../../admin/login.php`
   when not signed in).
4. In **Media** and **Files**, press *Scan & register* to fill the
   registries from `assets/uploads/` and `assets/`.
5. Optionally import `lang.php` strings into the translations manager
   (Translations tab → *Scan & register: lang.php → DB*).

Everything degrades gracefully before the import: pages render,
health reports the missing tables, API public endpoints still answer,
and write actions ask for the schema import instead of crashing.

## Roles & permissions

Seeded roles: `owner` (every permission, not editable in the matrix —
lockout guard), `admin`, `editor`, `support`, `viewer`.
28 seeded permissions across system/roles/flags/translations/media/
jobs/webhooks/api/notifications. The **Matrix** tab edits grants with
column/row toggles and unsaved-change highlighting; the **Roles** tab
manages roles, permissions and admin→role assignments.

`sys_can('flags.manage')` resolution: session role `owner` always
passes; otherwise assigned `mv_sys_admin_roles` decide (exact match,
`*`, or prefix wildcard like `system.*`); before assignments exist,
logged-in admins keep read (`*.view`) access so nobody is locked out.

## Feature flags

Flags have trilingual names, rollout %, environment
(`all`/`production`/`staging`/`development`), allow/deny role lists
and an optional active window. Rollout is deterministic per subject
(`crc32(flag:subject) % 100`), so a user consistently sees one state.
Check in code: `sys_flag_enabled('system.api_v2')`.
Public flags (`is_public = 1`) appear on the status page and in
`api.php?resource=flags`.

## Translations manager

`mv_sys_translations` rows override `lang.php` via
`sys_translation_get('system.title', 'ku')` (fallback: requested →
ku → en → file → key). The admin tab shows ku/ar/en coverage %,
search and group filters, and one-click import of the module strings.

## Media & file registries

Scans are confined to `assets/` and `assets/uploads/`:
`sys_safe_relative_path()` rejects traversal, absolute paths,
backslashes and dotfiles, and the scanner skips symlinks escaping
the project. Registry rows store path, mime, kind, size, image
dimensions, SHA-256 checksum and trilingual alt text (media).
Deleting a registry row never deletes the file on disk.

## Scheduler & queue

Schedules use 5-field cron (`min hour dom month dow`, with ranges,
steps, lists and standard dom/dow OR semantics). *Run now (due)*
enqueues due schedules and processes the queue; the same two calls
(`sys_run_due_schedules()` + `sys_process_queue()`) can be wired to a
real cron hitting a small CLI script. Jobs support priority, delayed
`run_at`, max attempts with exponential backoff (30s → 1h cap),
cancel/retry, output/error and duration. Demo-safe handlers:
`noop`, `notify`, `health_snapshot`, `cleanup_rate`,
`translation_coverage`, `webhook_ping`, `fail_demo`.
Every schedule firing is logged in `mv_sys_job_runs`.

## Webhooks

Endpoints subscribe to events (`flag.changed`, `job.failed`,
`api.key_created`, `system.health_changed`, `test.ping`, … or `*`).
Delivery POSTs JSON with `X-Mechavision-Event` and
`X-Mechavision-Signature: t=<unix>,v1=<hmac-sha256>` where the HMAC
key is `SHA-256(secret)` — the secret itself is shown once at
creation/rotation and only its hash is stored, so receivers verify
by hashing the secret they were given. Loopback/link-local URLs are
rejected. Every attempt is logged in `mv_sys_webhook_deliveries`
(status, response excerpt, duration). *Send test ping* delivers
`test.ping` immediately.

## API v2

Base: `modules/system/api.php?resource=…&lang=ku|ar|en&limit=&offset=`

| Resource | Auth | Scope |
|---|---|---|
| `health` | public (IP limit 120/min) | — |
| `flags` | public (IP limit 120/min) | — |
| `projects` | `X-API-Key` | `projects.read` |
| `services` | `X-API-Key` | `services.read` |
| `stats` | `X-API-Key` | `stats.read` |
| `translations` | `X-API-Key` | `translations.read` |

Keys look like `mvk_<prefix>_<secret>`, are shown **once** at
generation, and only their SHA-256 hash is stored. Each key has
scopes, a per-minute rate limit (fixed window in `mv_sys_api_rate`,
`X-RateLimit-*` + `Retry-After` headers), optional expiry and
revoke/activate. Failed auth attempts are IP rate-limited and
audited. Projects/services are projected to public, localised fields
only and read from the existing core tables when present.
Errors: `401 api_key_required/api_key_invalid`, `403 scope_denied`,
`404 unknown_resource`, `405 method_not_allowed`, `429 rate_limited`.

## Audit, backups, health, notifications

- **Audit** (`mv_sys_audit`): actor, action, entity, level, IP,
  user-agent and JSON meta for every admin/API/system action;
  filterable, paginated, purge-older-than-N-days; the legacy core
  `activity_log` is shown alongside and also receives entries.
- **Backups registry**: creating a record stores a verification
  manifest (core + module table row counts, asset count/bytes) with
  a SHA-256 checksum. It is deliberately **not** a data dump — no row
  contents or credentials leave the DB. Use `mysqldump` for restores
  and record the dump here for tracking.
- **Health**: PHP version, extensions, DB ping, module tables,
  uploads writability, disk, memory, queue backlog/failures, webhook
  failures (24h), backup age, expiring API keys, translation
  coverage. Runs can be persisted (`mv_sys_health_runs`); the public
  page only ever shows component + status, never details.
- **Notifications centre**: info/warning/critical notices for admins
  with unread badge, mark-read / mark-all-read; job failures and
  degraded health create notifications automatically.

## Security notes

- Prepared statements everywhere; output escaped with `e()`.
- CSRF token required on every admin POST; admin session required.
- No plaintext secrets anywhere: API keys and webhook secrets are
  SHA-256 hashes, displayed exactly once, masked in lists.
- File listing cannot escape `assets/`; webhook URLs cannot target
  loopback/link-local hosts; audit purge needs `system.audit`.

## Tests

```bash
php modules/system/tests.php
```

Pure-logic assertions (permissions, flag rollout, rate windows,
cron, backoff, key/signature verification, safe paths, translation
parity, schema/file integrity). Exit code 0 means all pass.
