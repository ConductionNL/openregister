# Lane estimator-fit (openregister)

Ruben van der Linde (owner of the ConductionNL GitHub organisation) wants every maintainability property of openregister at 5.0 or higher in the external scan. Our estimator cannot steer there yet: it is 0.4 to 0.65 too optimistic and the gap is not constant. This lane makes the estimator reproduce the external scan. Decide everything yourself; never ask.

Repo ConductionNL/openregister, base `main`, own clone. Work in openregister's copy `tools/sig/check_sig_maintainability.py` (a vendored copy of hydra-gates gate 122, `ConductionNL/.github` `hydra-gates/scripts/lib/check_sig_maintainability.py`).

## The target

The external scan of snapshot `c14c238` (12 Nov 2026) rated, and our raw estimate of the same snapshot gives (`tools/sig/rating-calibration.json`):

| property | scan | our raw |
|---|---|---|
| duplication | 5.4 | 4.98 |
| unit size | 4.4 | 5.05 |
| unit complexity | 4.9 | 5.27 |
| unit interfacing | 4.5 | 4.98 |
| module coupling | 4.4 | 5.03 |
| maintainability | 4.2 | 4.50 to 4.58 |

On main `2aedb5954ed` (14 Dec) our tool rates 43 of 44 five-star checks met (PHP units over 60 lines: 68 lines in total; over 30 lines: 0.6%), yet the calibrated indication is unit size 4.56, interfacing 4.30, coupling 4.46. With constant offsets, 5.0 would need raw 5.65 for unit size and 5.63 for coupling, above the 5.5 cap: the counting differs, not just the scale.

## What the external scan's own unit lists show (start here)

The scan's lists of longest units for `c14c238` name these as units:
- **File-level code counts as one unit.** `appinfo/routes.php` was one unit of 1290 lines; `ObjectServiceInterface.php` (115) and `ObjectOperationsInterface.php` (69) were units with McCabe 1 and 0 parameters; template files such as `integrations-admin.php` (60) too.
- **Vue:** a whole component counts as a unit (`FileConfiguration.vue` 261, `LlmConfiguration.vue` 125, McCabe 1), next to its methods (`MdmConflictResolutionModal.vue.save()` 55).
- **JavaScript:** module-level code counts as a unit (`src/modals/settings/llmOptions.js` 230, `src/main.js` 102).
- **Parameters** include constructor-promoted ones (`AggregationRunner.__construct` 14).
- **Module coupling** is fan-in per file weighted by the file's lines; the top modules were `ObjectEntity.php` (630 lines, fan-in 60), `AbstractTool.php` (186, 59), `CasePlanTree.php` (149, 23), and small value objects with very high fan-in (`ObjectRef.php` 13 lines, fan-in 179).
- **Scope:** besides tests and generated code, these were excluded: `.php-cs-fixer.dist.php`, `phpstan-bootstrap.php`, `phpmetrics-deps/`, `composer-setup.php`, `l10n/*.js`, `scripts/`, `docker/`, `/tools/`. Production volume was 450,885 lines (PHP 416,391, Vue 19,447, JS 12,461, TS 1,335, CSS 1,251); match that volume first, it is the cheapest check that the scope is right.

Our estimator (lizard) only sees functions and methods, so all file-level code above is invisible to it. Model file-level code as a unit first; it is the most likely cause of the gap.

## What to do

1. Check out `c14c238` in a worktree and reproduce the raw numbers above first (control: if you cannot reproduce them, stop and report why).
2. Test counting variants, each alone and then the plausible combinations, and record per variant the five ratings and the PHP risk profile:
   - closures, arrow functions and anonymous classes counted inside their enclosing method instead of as separate units (lizard splits them out);
   - unit lines: code lines only versus every line from signature to closing brace, attributes and multi-line signatures included;
   - parameters: constructor-promoted parameters, variadics, and lizard's known PHP undercount (count the unique `$names` in `long_name`);
   - scope: the scanner's default scoping on that snapshot (read `sigrid.yaml` at `c14c238`; it then said `component_base_dirs: [""]`), tests, `vendor-bin/`, generated or built JS, `exapps/`, `lib/Migration/`;
   - Vue and JS unit definition (methods versus the whole script block) and the language weighting of each property (rating per language, averaged by volume);
   - module coupling: module = file, which references count as fan-in (use, new, static call, type hint, docblock), weighted by the module's lines;
   - the rating mapping itself: the interpolation between band limits in the Guidance for Producers v18.1 2026 model.
3. Keep only variants that follow a documented rule of the scanner's quality model, or that explain the gap on several properties at once. Do not tune free parameters to hit five numbers. Report the residual per property.
4. Land the fitted counting as the default in openregister's copy, recompute `tools/sig/rating-calibration.json` (the offsets should shrink towards 0; keep the note honest about the one-point basis), and add unit tests for each counting rule you changed (`tools/sig/test_*.py`). Write the evidence to `tools/sig/estimator-fit-2026-12.md`: variants, ratings per variant, chosen model, residuals.
5. Run the fitted model on current main and write the 300 worst units per property (file:line, unit, measure, lines) to `research/fitted-units-<main short sha>.md` on the `sig-pipeline/state` branch. Unit lanes and the interfacing and coupling lanes will steer on that list.
6. Open a second PR on `ConductionNL/.github` (base main) porting the same counting changes to `hydra-gates/scripts/lib/check_sig_maintainability.py` with its tests, so the fleet gate counts the same way.

## Rules

- Branch `cloud/estimator-fit`; Conventional Commits, trailer `Assisted-by: ClaudeCode:claude-opus-5-5`, never Co-Authored-By or Signed-off-by, `[skip ci]` per WORKER.md. Each PR body ends with a `MERGE PLEASE` line.
- Never write the scanner vendor's or its platform's name in branch names, commits, PR titles or bodies; say "the external maintainability scan". The path `tools/sig/` is fine.
- Run only the touched Python tests and the diff check; no full suite, no Playwright.
- When both PRs are open and the list is written: append `- <utc> estimator-fit: fitted ratings on c14c238 <d/s/c/i/m>, residuals <...>, main <sha> calibrated <...>, PRs <n>, <n> [skip ci]` to COORDINATOR-QUEUE.md on sig-pipeline/state, then create `accounts/done/estimator-fit`.
