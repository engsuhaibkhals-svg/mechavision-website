# Mechavision — Content module

Blog (extended), categories, tags, comment moderation, SEO analyzer,
landing-page builder (JSON blocks), popups, banners, A/B tests with
conversion + significance, social links hub, redirects manager and a
content calendar. Kurdish Sorani / Arabic / English, RTL-first,
Living Eye black/red/silver, own layout (no platform header needed).

## Files

| File | Purpose |
|---|---|
| `index.php` | Public: blog list/post + comments, landing render by slug, social hub, A/B variant view, counter beacons |
| `admin.php` | Admin (platform session): CRUD for every entity, moderation, SEO tool, calendar |
| `lib.php` | Pure helpers (slugify ku/ar/en, reading time, SEO score, A/B maths, safe HTML, blocks, calendar) + prepared DB helpers |
| `schema.sql` | `mv_cnt_*` tables (utf8mb4_unicode_ci, IF NOT EXISTS) + ku/ar/en seeds |
| `lang.php` | 188 translation keys × ku/ar/en |
| `module.css` / `module.js` | Living Eye styles; editor counters, popup triggers, A/B cookie |
| `tests.php` | CLI assertions for `lib.php` (`php tests.php`) |

## Install

1. Import the schema once (safe to re-run):
   `mysql -u root mechavision < modules/content/schema.sql`
   or paste it into phpMyAdmin.
2. Open `modules/content/index.php?view=blog` (public) and
   `modules/content/admin.php` (needs the normal admin login).
3. Before import the pages still load — lists are simply empty and
   the admin shows a setup notice.

## Public URLs

- `index.php?view=blog` — filters: `category=`, `tag=`, `q=`, `page=`
- `index.php?view=post&slug=...` — article, tags, share, comments
- `index.php?view=landing&slug=welcome` — JSON-block landing page
- `index.php?view=social` — social links hub
- `index.php?view=ab&test=hero-cta` — running A/B test variant
- `index.php?go=/old-blog` — module redirect lookup (hits counted)
- Add `&lang=ku|ar|en` anywhere.

## How things work

- **Posts**: draft / published / scheduled / archived. Scheduled
  posts go live automatically at `scheduled_at`. Bodies may contain
  basic HTML (`p, strong, em, ul, a, h2–h4, blockquote, code…`);
  scripts, handlers and `javascript:` URLs are stripped at render.
- **Comments**: CSRF + honeypot + spam score. New comments start
  `pending` (or `spam` at score ≥ 60); approve in Admin → Moderation.
  IPs are stored only as SHA-256 hashes.
- **SEO analyzer**: scores title/meta length, keyword placement,
  density (stuffing flagged), body length, headings, links, image
  and readability out of 100 with a grade. Also shown under the
  post editor.
- **Landing builder**: blocks JSON — `hero, heading, text, image,
  features, cta, quote, faq, video, stats, gallery, divider` — each
  with `title_ku/ar/en`, `text_ku/ar/en` and type-specific fields.
  Invalid JSON is rejected; unknown block types are dropped.
- **Popups/banners**: trigger delay/scroll/exit/immediate, frequency
  cap in days, page-match substring, active window, priority.
  Views/clicks counted via same-origin beacons.
- **A/B tests**: weighted sticky assignment (visitor cookie + hash),
  view/conversion counters, two-proportion z-test significance
  (95%), uplift and sample-size estimate in the admin.
- **Redirects**: local `from_path` → local/https `to_path`,
  301/302/307/308, loop and `javascript:` rejected. Serve them via
  `index.php?go=...` or wire `cnt_redirect_for()` into your router.
- **Calendar**: month grid (Monday-first) merging scheduled/
  published posts with manual calendar events.

## Security notes

- All writes are POST + platform CSRF token + prepared statements.
- Output is escaped (`e()`); rich text goes through
  `cnt_sanitize_html()` (allow-list, safe URLs only).
- No passwords or secrets in this module; admin auth is the
  platform's `$_SESSION['admin_id']` check.
