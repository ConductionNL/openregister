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
| unit lines = signature to closing brace, PHP | 4.59 | 5.25 | 5.02 | 4.43 to 4.49 | 34.6% / 7.6% / 1.1% |
| same, all languages | 4.55 | 5.25 | 5.02 | 4.42 to 4.48 | 34.6% / 7.6% / 1.1% |
| signature-to-brace + file-level unit, PHP | 4.50 | 5.29 | 5.10 | 4.43 to 4.48 | 36.6% / 10.8% / 3.3% |
| + each `??` / `??=` one more branch, PHP | 4.50 | **4.94** | 5.10 | 4.36 to 4.42 | 36.6% / 10.8% / 3.3% |
| + PHP parameters counted from the signature source | 4.50 | 4.94 | 5.10 | 4.36 to 4.42 | 36.6% / 10.8% / 3.3% |

File-level unit = the file's code lines minus the code lines of its lizard
units, McCabe 1, no parameters (as the scan lists `routes.php`,
`ObjectServiceInterface.php`).

Findings so far:
- **Unit lines are the biggest single lever found so far.** Counting every
  line of a unit from its signature to its closing brace (docblock excluded,
  blank and comment lines inside the body included) instead of lizard's code
  lines moves unit size from 5.05 to 4.55 (scan 4.4) with almost no effect on
  the other properties. Together with file-level units: 4.50, residual 0.1.
  The scan's own unit list (`appinfo/routes.php` 1290 lines,
  `FileConfiguration.vue` 261) is consistent with counting physical lines.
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

- **lizard does not count `??` as a decision point** (probe: `$a ?? 1` gives
  McCabe 1; `?:` and `catch` count, a whole `match` counts once whatever its
  arms). `c14c238` has 12,068 `??` inside PHP units against a lizard McCabe
  total of 87,611. Counting each `??`/`??=` as a branch, as McCabe's
  definition does for a short-circuit operator, moves unit complexity from
  5.29 to 4.94 (scan 4.9), residual 0.04. `match` arms (212 `match`
  expressions) are not counted per arm yet.
- lizard drops some PHP parameters (probe: an attributed, nullable promoted
  constructor parameter is lost even from `long_name`). Counting the
  `$names` of the signature from source changes nothing on `c14c238`, so it is
  not the interfacing gap.

Best combination so far (signature-to-brace lines, file-level units, `??`
as a branch, PHP only): unit size 4.50 (scan 4.4, residual +0.10), unit
complexity 4.94 (4.9, +0.04), unit interfacing 5.10 (4.5, +0.60, open),
overall 4.36 to 4.42 (4.2). Each change follows a documented counting rule
(physical unit lines, McCabe decision points, file-level code as a unit);
nothing is tuned.

Still unexplained: unit interfacing (+0.6). The risk profile share is
already relative to unit lines; a total-volume denominator would only raise
the ratings. Next suspects: the interfacing bands themselves (parameters
above 2 / 4 / 6 with the scan's v18.1 limits), Vue/JS parameter counting
(Vue 5.47), and the volume weighting across languages.

### Unit interfacing: what it is not (15 Dec, second run)

With the best combination above, the PHP parameter profile (share of unit
lines in units with more than 2 / 4 / 6 parameters) is 5.3% / 0.35% / 0.13%.
The scan's 4.5 would need about 12.5% / 2.5% / 0.6% under our caps, so roughly
2.4x the volume above 2 parameters. Tested on `c14c238`, none closes it:

| variant (on top of the best combination) | >2 / >4 / >6 |
|---|---|
| as is | 5.29% / 0.35% / 0.13% |
| without file-level units | 6.44% / 0.43% / 0.15% |
| weighted by unit count, not lines | 8.47% / 0.32% / 0.08% |
| docblock and attribute lines added to each unit | 7.07% / 0.47% / 0.17% |
| closure parameters and `use` variables folded into the method | 7.09% / 0.58% / 0.18% |
| closure `use` variables only | 5.53% / 0.43% / 0.16% |
| widest closure as the unit's width | 5.43% / 0.39% / 0.13% |
| `lib/Migration/` out of scope | unchanged (no units there) |

Also checked: lizard finds 37,429 of the 37,598 named PHP functions (the 169
it misses are interface declarations, which the scan also treats as
file-level code); `AggregationRunner::__construct` has 14 parameters in both.
No language reaches 4.5 on its own (JavaScript >2 is 3.6%, Vue 0.4%), so no
volume weighting across languages explains it either. Left: the interfacing
star caps themselves (only the 4-star limits are published; 5 to 2 stars are
derived) or a parameter count the scan applies that we have not found. Not
tuned, open.

### Unit interfacing: lane interfacing-fit closed without a rule (17 Dec)

Everything in the lane's step 2 is tested on `c14c238`, each on top of the
fitted unit model; none closes the +0.60 residual, so no rule is landed in
`check_sig_maintainability.py` and `rating-calibration.json` is unchanged.

| tested | result |
|---|---|
| Vue props (and emits) as the parameters of the whole component | ruled out: `PublishToGithub.vue` (16) and `ConfirmDialogFrame.vue` (15) would top the scan's widest list, whose widest unit is 14; the profile shape is wrong too (>6 overshoots while >2 stays at half) |
| destructured JS parameters `{a, b, c}` counted per key | ruled out: adds about 400 unit lines above 2 parameters, about 34,000 are missing |
| PHP closures and arrow functions as their own units | ruled out: 6 of 1,847 take more than 2 parameters (32 lines); splitting them out can only lower the >2 share |
| named-argument call sites | not a declared-width rule; the profile is over declared units |
| other band bounds (1/3/5, 1/2/4, 2/3/5 instead of 2/4/6) | ruled out by shape: >1 is 40.2%, >2 is 5.3%, so no integer bound lands near 12.5% / 2.5% / 0.6% |
| `match` arms and `??` | no effect: they add decision points, not parameters, and do not move a unit's start or end |

The per-unit count is right. All seven units the scan names have the same
width under our reader (`CredentialBrokerService::request` 7,
`ObjectService::searchObjectsPaginated` 7, `RegisterService::findAllSerialized`
7, `SettingsService::__construct` 12, `AggregationRunner::__construct` 14,
`SchemaMapper::findAll` 8, `ChatService::processMessage` 8), and its first five
are exactly our five largest units above 6 parameters, by size (72, 49, 30, 29
and 24 lines). So the scan's list is very-high-risk units ordered by lines, and
the gap is in the weighting or the caps, not in how parameters are counted.
The caps remain the open candidate: only the 4-star limits are published; the
5-star cap that decides a rating between 4.5 and 5.5 is derived. With our
profile, a 4.5 would need a 5-star >2 cap near 5.3%, a ratio to the 4-star
limit of about 0.34 where unit size and complexity use about 0.75.

Main `7720cf0` (17 Dec), PHP: 7.41% / 0.61% / 0.04%, raw interfacing 4.91,
calibrated (offset -0.60) about 4.3. A calibrated 5.0 needs a raw 5.6, above
the scale, so the interfacing target cannot be planned until the next external
scan gives a second calibration point. Steer the unit lanes on our own >2 share
in the meantime; it is the band that binds.

### Module coupling: the scan's fan-in is call-level (15 Dec, second run)

Our tool counts a module's fan-in as the number of other files that import or
name it. The scan's own top list contradicts that on every module it names:

| module | scan fan-in | files naming it (ours) | call-level, `props --const` |
|---|---|---|---|
| `ObjectRef.php` | 179 | 115 | **179** (179 `new ObjectRef(` sites in 69 files) |
| `ObjectEntity.php` | 60 | 724 | **60** (19 `new`, 17 constants, 1 static call, 23 calls through typed properties) |
| `AbstractTool.php` | 59 | 5 | 57 (the `$this->` and `parent::` calls of its 5 subclasses; 59 when calls to methods the subclass overrides are counted too) |
| `CasePlanTree.php` | 23 | 10 | 4 (16 with typed parameters and `$x = new` locals) |

So fan-in counts incoming invocations, and the scan resolves a call's target
from declared types only as far as a property type or a `new` tells it.
`ObjectEntity` shows that calls through typed parameters and calls to magic
(`__call`) accessors are not counted: counting them gives 1,375 and 1,773.
`CasePlanTree` is the one miss (it is mostly reached through parameters and
`(new CasePlanTree(...))->settings()`).

Harness `tools/sig/estimator_fanin.py` (tests in `test_estimator_fanin.py`),
PHP under `lib/` only, coupling profile (module lines with fan-in above
10 / 20 / 50) and rating, scan 4.4, ours 5.05 (file importers):

| fan-in counting | >10 / >20 / >50 | coupling |
|---|---|---|
| files that name the module (current) | 2.90% / 0.99% / 0.54% | 5.05 |
| call sites: `new`, static, inherited, typed properties | 5.70% / 1.00% / 0.17% | 4.73 |
| same, plus class constant references | 7.80% / 1.86% / 0.58% | **4.33** |
| call sites incl. typed parameters and locals | 6.78% / 1.38% / 0.52% | 4.58 |
| same, plus constants | 9.08% / 2.26% / 0.65% | 3.77 |
| same, plus magic accessor calls | 8.07% / 2.42% / 1.07% | 4.21 |

The variant that reproduces two of the four named fan-ins exactly
(`props --const`) gives 4.33 against the scan's 4.4: residual -0.07, from
+0.65. Not yet in `check_sig_maintainability.py`. Scope caveat: the scan rates
coupling over every module (also `appinfo/`, templates, JS, Vue); we rate PHP
under `lib/` only. Adding the other modules (mostly fan-in 0) would raise the
rating a little, so the residual is a lower bound.

**Landed (15 Dec, cc-8):** `check_sig_maintainability.py` now counts PHP
module fan-in per call site by default (`php_call_fan_in`, mode `props`, class
constants counted; `structure(..., fan_in=...)`, the report marks
`"fan_in": "call sites"`). Full `report` on `c14c238` (lizard 1.24.3, jscpd
4.0.5): module coupling 4.19 (scan 4.4, was 5.03), profile 8.12% / 1.94% /
0.61%. The harness's 4.33 differs only in scope (it walks every file under
`lib/`, the report only the measured ones). Residual -0.21, from +0.63.
`rating-calibration.json` is not recomputed yet: that waits until the unit
counting changes are landed too, so the offsets move once.
Top fan-in now: `ObjectOperationsInterface.php` 325 (calls through typed
properties resolve to the interface that declares the method),
`SchemaMapperInterface.php` 235, `ListQuery.php` 180, `ObjectRef.php` 179.

**Landed (15 Dec, cc-8): unit counting.** `ScanUnitReader` (PHP only:
signature-to-brace unit lines, file-level code as one unit, `??` / `??=` as a
decision point) is the reader of `build_report`; the unit ratchet keeps the
plain `UnitReader`, so `unit-baseline.json` stays comparable. Tests:
`test_scan_unit_reader.py`. `rating-calibration.json` recomputed.

Fitted model on `c14c238` (`report`, lizard 1.24.3, jscpd 4.0.5):

| property | scan | before the fit | fitted | residual |
|---|---|---|---|---|
| duplication | 5.4 | 4.98 | 4.98 | -0.42 (open: Vue scope) |
| unit size | 4.4 | 5.05 | 4.50 | +0.10 |
| unit complexity | 4.9 | 5.27 | 4.94 | +0.04 |
| unit interfacing | 4.5 | 4.98 | 5.10 | +0.60 (open) |
| module coupling | 4.4 | 5.03 | 4.19 | -0.21 |
| maintainability (p = 1 / -1) | 4.2 | 4.58 / 4.50 | 4.31 / 4.24 | +0.11 / +0.04 |

### Duplication: variants tried (15 Dec, cc-8)

Our duplication is 1.84% of code lines over all languages (PHP 1.74%, Vue
2.51% of whole-file lines, JS 1.06%); the scan's 5.4 implies about 0.35%.
Restricting Vue to `<script>` cannot close a 5x gap on its own (Vue is 15% of
our volume). PHP variants on `c14c238`:

| PHP duplication variant | redundant / share |
|---|---|
| as is (6-line windows, N-1 copies redundant) | 7,389 / 1.74% |
| `use` and `namespace` lines not code | 5,380 / 1.37% |
| same, plus `declare(` and `<?php` | 5,367 / 1.41% |
| only duplicates across files | 6,219 / 1.47% |
| windows of at least 100 non-blank characters | 5,954 / 1.41% |
| windows of at least 150 non-blank characters | 3,242 / 0.77% |

None reaches 0.35%, and none is a documented rule, so nothing is landed.
The most repeated windows are file headers (`<?php` / `declare` /
`namespace`, 50 times) and logger context arrays. Open; the gap is on the
pessimistic side, so steering on our number is safe.

Next: interfacing (caps, or a parameter count not yet found); Vue duplication
scope (script only) for the duplication residual; `match` arms; whole Vue
component and JS module-level code as units; then steps 5 (worst units on
current main) and 6 (port to the fleet gate).
