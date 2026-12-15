# Estimator fit, December 2026 (work in progress)

Lane estimator-fit: make `tools/sig/check_sig_maintainability.py` reproduce
the external maintainability scan's ratings, by counting the way the scan
counts rather than by tuning offsets. Reference snapshot `c14c238`
(`c14c238a11384a7d56185d52193d2be5a20e8fd4`), the one `rating-calibration.json`
is based on.

Harness: `tools/sig/estimator_variants.py <tool> <snapshot checkout> <out.json>`
runs `build_report` once per counting variant with a caching unit reader
(lizard reads each file once), without jscpd, so only the unit properties
and the overall range move between variants.

## Step 1: control (done, 15 Dec 2026)

`check_sig_maintainability.py report` from main `a1c27bc4`, lizard 1.24.3,
`SIG_COMPONENTS_YAML=sigrid.components.yaml`, on a worktree of `c14c238`
reproduces every raw value in `rating-calibration.json` exactly:

| property | scan | raw (recorded) | raw (re-run) |
|---|---|---|---|
| duplication | 5.4 | 4.98 | 4.98 |
| unit size | 4.4 | 5.05 | 5.05 |
| unit complexity | 4.9 | 5.27 | 5.27 |
| unit interfacing | 4.5 | 4.98 | 4.98 |
| module coupling | 4.4 | 5.03 | 5.03 |
| maintainability | 4.2 | 4.50 to 4.58 | 4.50 to 4.58 |

Volume (lines of code the tool rates per language, duplication view):
PHP 423,453 (scan 416,391, +1.7%), JavaScript 12,216 (12,461), TypeScript
1,351 (1,335), Vue 74,975 (scan 19,447). The tool counts the whole .vue file
for duplication but only `<script>` for units (Vue unit loc 22,011); the
scan's Vue figure is close to the script-only count, so the duplication
scope for Vue is the first scope difference to test.

## Step 2: variants (in progress)

| variant | unit size | unit complexity | unit interfacing | overall | PHP size profile (>15 / >30 / >60) |
|---|---|---|---|---|---|
| baseline | 5.05 | 5.27 | 4.98 | 4.50 to 4.58 | 16.7% / 3.5% / 0.16% |
| file-level code as one unit, PHP | 4.90 | 5.31 | 5.08 | 4.50 to 4.56 | 22.6% / 8.0% / 2.9% |
| same, only files without any function | 5.03 | 5.28 | 5.00 | 4.50 to 4.58 | 17.7% / 4.3% / 0.7% |
| file-level unit, PHP + JS/TS | 4.86 | 5.31 | 5.08 | 4.49 to 4.56 | 22.6% / 8.0% / 2.9% |

File-level unit = the file's code lines minus the code lines of its lizard
units, McCabe 1, no parameters (as the scan lists `routes.php`,
`ObjectServiceInterface.php`).

Findings so far:
- File-level code moves unit size the right way (5.05 to 4.90; scan 4.4)
  but pushes complexity and interfacing the wrong way (more low-risk volume),
  so it cannot be the whole explanation. A model that adds file-level units
  must also explain why complexity and interfacing are 0.4 to 0.5 lower in
  the scan.
- lizard does not split PHP closures or arrow functions out of their method:
  no PHP unit on `c14c238` lies inside another, so the "fold closures into
  the enclosing method" variant changes nothing for PHP (it still matters for
  JS/Vue).
- lizard names some PHP units `,::register`, `=>::__construct`,
  `=>::handle` (36 units): it loses the class name around anonymous classes
  and some attribute or array syntax. Harmless for the profiles, but the
  names in worst-unit lists are wrong.

Next: Vue duplication scope (script only); unit lines from signature to
closing brace instead of code lines; whole Vue component and JS module-level
code as units; then the rating interpolation itself.
