# Mechavision Lab — Vision & Robotics Lab module

Public hub + admin for computer-vision and robotics learning tools. Languages: Kurdish (ku), Arabic (ar), English (en) — RTL for ku/ar. Theme: Living Eye black / red / silver, own layout (no site header include).

## Honest labels — read this first

This module mixes **real client-side tools** with **simulations**, and says so on the page wherever it matters:

| Part | Real or simulated? |
|---|---|
| Detection demo | **Simulated.** Synthetic scene, boxes/confidence from JS. No AI model runs. It shows the *shape* of detector output. |
| Model zoo metrics | **Example figures** (published/approximate, COCO val where stated). Measure on your own data before use. Editable in admin. |
| Datasets registry | Real public datasets (counts approximate, check licence at source) + one *planned* Mechavision set, labelled not collected yet. |
| Annotation tool | **Real.** Your image never leaves the browser; export COCO / YOLO / plain JSON. |
| Robot arm simulator | **Simulation.** Analytic 2–3 link IK math; controls no real robot. |
| Sensor dashboard | **Simulated data.** Sine drift + random walk in the browser; thresholds/alerts behave like a real dashboard, but no sensor is connected. |
| Checkerboard generator | **Real** board generation (download PNG / print). Calibration itself is done by you with OpenCV — sample code on the page; this module does not run `calibrateCamera`. |
| FOV / GSD / metrics calculators | **Real math** (pinhole model), mirrored in PHP (`lib.php`) and JS, asserted in `tests.php`. |

## Files

- `index.php` — public hub: demos registry + simulated detection canvas, model zoo (search / task filter / sort), datasets registry, annotation canvas (load image or sample scene, drag boxes, label, undo/clear, COCO/YOLO/plain JSON export + live JSON preview), robot-arm IK canvas (2–3 links, drag target, angle/length sliders, elbow up/down, trail, pick-path animation), simulated sensor dashboard (charts, threshold lines, warn/critical alerts, stats), checkerboard generator (cols/rows/square-mm, PNG download, print view, OpenCV snippet, saved calibration profiles), calculators (FOV/focal/coverage/GSD/ pixels-on-target with sensor presets + diagram; precision/recall/F1; IoU). FOV + metrics forms also work server-side without JS.
- `admin.php` — site-admin session required (redirects to `../../admin/login.php`), CSRF on every POST, prepared statements, column whitelist config. CRUD: models, datasets, demos, sensors (incl. warn/critical thresholds + simulation base/amp/period), calibration profiles. Annotations: import JSON exported from the public tool (plain or COCO, validated + normalised), review status (new/reviewed/rejected), delete.
- `lib.php` — pure math + DB readers. IK/FK (2-link analytic, 3-link with tool orientation, reach clamping, joint limits, manipulability), FOV/focal/coverage/GSD/resolution, precision/recall/F1, IoU, AP-lite (all-point interpolated PR area), mAP-lite, greedy detection matching, threshold status, deterministic sensor simulator, stats, annotation-box validation + COCO/YOLO conversion, checkerboard geometry, reprojection RMS. DB readers degrade gracefully: missing `mv_lab_*` tables → built-in sample rows flagged `_sample`, and the page shows a "sample data / import schema.sql" notice.
- `schema.sql` — `mv_lab_models`, `mv_lab_datasets`, `mv_lab_demos` (FK to models, `ON DELETE SET NULL`), `mv_lab_sensors`, `mv_lab_annotations`, `mv_lab_calibrations`; InnoDB, `utf8mb4_unicode_ci`, `IF NOT EXISTS`, seed rows with ku/ar/en text (`INSERT IGNORE` on slug, safe to re-run).
- `lang.php` — 141 keys × ku/ar/en (identical key sets, tested).
- `module.css` / `module.js` — theme + all interactive tools.
- `tests.php` — CLI assertions for the pure math (IK round-trips both elbows, clamping, FOV known values + inverses, IoU/AP/mAP known values, thresholds, box conversion round-trips, i18n key parity).

## Install

1. Import the schema into the site database: `mysql -u USER -p DBNAME < modules/lab/schema.sql` (Until then the hub still renders with clearly-labelled sample data.)
2. Open `modules/lab/index.php` (add `?lang=ku|ar|en`).
3. Manage content at `modules/lab/admin.php` after logging in to the site admin.

No passwords or secrets live in this module; auth reuses the site's `$_SESSION['admin_id']`.

## Tests

```bash
php modules/lab/tests.php for f in modules/lab/*.php; do php -l "$f"; done
```

## Notes for extending

- Real detector: run a model server-side/on-device and feed `{label, confidence, box}` into the detection canvas drawing code — keep the SIMULATED badge until then.
- Real sensors: replace the JS generator in the sensor section with a polling fetch to your telemetry endpoint; thresholds already come from `mv_lab_sensors`.
- Real arm: the IK output (relative joint angles, degrees in the UI) is the same shape most servo/ROS controllers accept — add a transport layer deliberately, with joint limits enforced (`lab_joint_violations()` in PHP, slider ranges in JS).
