# Lane interfacing-fit (openregister, then fleet gate)

Ruben van der Linde (owner of the ConductionNL GitHub organisation) wants every maintainability property of openregister at 5.0 or higher in the external scan. Decide everything yourself; never ask.

## Why

Lane estimator-fit made the estimator match the external scan on unit size (+0.10), unit complexity (+0.04) and module coupling (-0.21), but unit interfacing is still +0.60 off (`tools/sig/estimator-fit-2026-12.md` on main, section "Unit interfacing: what it is not"). With that offset 5.0 would need a raw rating of 5.6, above the scale, so the interfacing target cannot be planned until the counting is found. Unit lanes U04 and U12 to U14 already reduce wide units; this lane makes sure they steer on the right count.

## What to do

Repo ConductionNL/openregister, base `main`, own clone; harness `tools/sig/estimator_variants.py` on a worktree of snapshot `c14c238`.

1. Read the section above first: what is ruled out stays ruled out.
2. Test, each alone and combined with the fitted unit model: the scan counting parameters of every PHP unit including file-level units' promoted-property constructors; named-argument call sites; parameters of closures and arrow functions as their own units with their own lines; `match`-arm and `??`-heavy units interacting with interfacing; Vue component props and emits and JS function parameters (also destructured `{a, b, c}` as three); the interfacing band limits of the published model versions (v17, v18.1) applied to the fitted profile; volume weighting across languages with Vue as a whole component.
3. The rule must be a documented counting rule or reproduce the scan's own widest-unit list (`CredentialBrokerService.request` 7, `ObjectService.searchObjectsPaginated` 7, `RegisterService.findAllSerialized` 7, `SettingsService.__construct` 12, `AggregationRunner.__construct` 14, `SchemaMapper.findAll` 8, `ChatService.processMessage` 8). Do not tune free parameters to hit 4.5.
4. Land the rule in `check_sig_maintainability.py` (scan reader only; the unit ratchet keeps its plain reader), recompute `rating-calibration.json`, extend `estimator-fit-2026-12.md`, and port it to `ConductionNL/.github` `hydra-gates/scripts/lib/check_sig_maintainability.py` (on top of #1075 if that is still open).
5. Write `research/fitted-interfacing-<main sha>.md` on sig-pipeline/state: 300 widest units under the fitted rule, and the number of lines above 2 / 4 / 6 parameters that must go for a calibrated 5.0.

If nothing closes the gap after step 2, say so plainly in the doc and in the queue line, with the residual, and stop: the next external scan is then the calibration point.

## Rules

- Branch `cloud/interfacing-fit`; Conventional Commits, no AI or co-author trailers, never Signed-off-by, `[skip ci]` per WORKER.md. Each PR body ends with a `MERGE PLEASE` line. Never write the scanner vendor's or its platform's name in branch names, commits, PR titles or bodies.
- Only the touched Python tests and the diff check; no full suite, no Playwright.
- When done: append `- <utc> interfacing-fit: rule <short>, residual on c14c238 <x>, main <sha> calibrated interfacing <y>, lines to move <n>, PRs <n>, <n> [skip ci]` to COORDINATOR-QUEUE.md on sig-pipeline/state, then create `accounts/done/interfacing-fit`.
