# Mechavision Tools module

24 engineering / developer tools for the Mechavision PHP platform.
Black / red / silver "Living Eye" theme, Kurdish (Sorani) / Arabic / English,
full RTL support. **All calculation runs in the browser** — the server is only
touched when a visitor explicitly presses *Save to history*.

## Tools

| Category | Tools |
|---|---|
| Electrical | Ohm's law & power · voltage divider (incl. solving R2) · LED resistor (E12) · resistor colour codes 4/5/6-band with visual · wire gauge / ampacity + voltage drop + AWG table · battery life |
| Mechanical | torque·power·rpm · gear ratio & speed · belt & pulley (length, wrap) · beam deflection (5 cases, stress) · spring rate/stress · unit converter (length, mass, force, pressure, temperature, energy, power, speed, torque) |
| Control | PID tuner simulator — canvas step response of a PID loop on a first-order plant, overshoot / settling / steady-state error |
| Developer | QR generator · password generator + entropy meter · Markdown editor (XSS-safe preview) · JSON formatter/validator · regex tester · Base64/URL encode · timestamp converter · UUID v4 + SHA-1/256/384/512 (SubtleCrypto) |
| Design | colour palette harmonies + WCAG contrast checker · aspect ratio |
| Network | IPv4 subnet calculator (CIDR) |

### QR generator

Written from scratch in `module.js` (no library): byte mode, error-correction
level **M**, versions **1–10** auto-selected (up to ~213 bytes), GF(256)
Reed–Solomon, block interleaving, all 8 masks scored with the ISO penalty
rules, format + version BCH information. Verified by independently decoding
generated matrices (unmask → de-interleave → RS syndrome = 0 → payload
round-trip) for versions 1, 3, 4, 6 and 10, including Kurdish UTF-8 text.

## Files

| File | Purpose |
|---|---|
| `index.php` | Public tools hub: search, category filter, one section per tool, save-to-history JSON endpoint (CSRF) |
| `admin.php` | Admin only (`$_SESSION['admin_id']`, else redirect to `../../admin/login.php`): usage stats, enable/disable tools, history management |
| `lib.php` | Pure PHP mirrors of the calculators (ohm, divider, LED, resistor, wire, battery, torque, gear, belt, beam, spring, units, PID sim, subnet, aspect, contrast, entropy) + prepared-statement history/registry DB helpers |
| `schema.sql` | `mv_tool_registry` + `mv_tool_history` (`utf8mb4_unicode_ci`, `IF NOT EXISTS`) and seed rows for all 24 tools with ku/ar/en names (`INSERT IGNORE`, safe to re-run) |
| `lang.php` | 169 translation keys × ku/ar/en (parity enforced by tests) |
| `module.css` | Living Eye theme, logical properties for RTL |
| `module.js` | All client calculators, QR encoder, PID canvas, editors |
| `tests.php` | CLI assertions for `lib.php` (114 checks) |

## Install

1. Copy this folder to `modules/tools/` (already there).
2. Optional but recommended — import the schema so history, stats and the
   enable/disable switches work:

   ```bash
   mysql -u USER -p DBNAME < modules/tools/schema.sql
   ```

3. Link to `modules/tools/index.php` from the site navigation.
4. Admin: `modules/tools/admin.php` (log in through the normal admin first).

**Graceful degradation:** without the schema — or even with MySQL down —
every tool still works. `lib.php` probes the DB connection with a short
timeout before calling the platform `db()` helper (which `die()`s on failure),
so history/registry features simply stay off and saving reports a friendly
message instead of breaking the page.

## Privacy / security notes

- Inputs never leave the page unless *Save to history* is pressed, and then
  only a short summary (≤ 500 chars) is stored.
- Generated passwords are **never** saved: the JS sends a redacted summary
  ("Password generated (20 chars, … bits)") and `index.php` re-checks this
  server-side. QR text, Markdown/JSON/regex content are likewise reduced to
  counts. No plaintext passwords anywhere in this module.
- History stores a SHA-256 hash of the IP, never the raw address.
- All DB access uses prepared statements; all output is escaped with `e()`;
  the Markdown preview escapes HTML *before* applying formatting, so raw
  HTML/scripts in the source cannot execute.
- Password generation uses `crypto.getRandomValues` with rejection sampling
  (no modulo bias) and guarantees one character from each selected set.
- Ampacity figures are conservative chassis-wiring values for a single
  copper conductor — for building wiring, follow the local electrical code.

## Tests

```bash
php modules/tools/tests.php        # 114 assertions, exit 0 = pass
node --check modules/tools/module.js
for f in modules/tools/*.php; do php -l "$f"; done
```

`lib.php` has no platform dependencies for its calculators, so `tests.php`
runs anywhere PHP 8.1+ CLI is available. The JS also exposes
`window.MV_TOOLS_API = { qrEncode, pidSimulate, markdownToHtml }`
(and `module.exports` under Node) for reuse/headless verification.
