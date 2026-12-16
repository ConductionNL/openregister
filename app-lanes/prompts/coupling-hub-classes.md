# Lane coupling-hub-classes (openregister)

Ruben van der Linde (owner of the ConductionNL GitHub organisation) wants every maintainability property of openregister at 5.0 or higher in the external scan, openregister first. Decide everything yourself; never ask.

## Why

Module coupling is fan-in per file, counted per call site, weighted by the file's lines (fitted counting, `tools/sig/estimator-fit-2026-12.md`). On main `6f1d9349` it rates 4.54 calibrated; 5.0 needs about 14,700 fewer module lines with fan-in above 10 (now 44,895), and proportionally fewer above 20 and 50. Five large classes hold more than that on their own (`research/fitted-units-bddaa8f9ec1.md` on sig-pipeline/state, section Module coupling):

| module | fan-in | lines |
|---|---|---|
| `lib/Db/MagicMapper.php` | 20 | 6706 |
| `lib/Service/ObjectService.php` | 18 | 3318 |
| `lib/Db/MagicMapper/MagicSearchHandler.php` | 17 | 3219 |
| `lib/Db/MagicMapper/MagicRbacHandler.php` | 22 | 1424 |
| `lib/Files/Service/TextExtraction/EntityRecognitionHandler.php` | 48 | 1149 |

Next in line: `lib/Db/Schema.php` (fan-in 96, 762 lines), `lib/Db/ObjectEntity.php` (72, 698), `CredentialBrokerService.php` (35, 904), `TaskMapper.php` (31, 583).

## What to do

Repo ConductionNL/openregister, base `main`, own clone. One class at a time, largest volume first.

1. For the class, list its public methods with their call sites (the fitted fan-in harness `tools/sig/estimator_fanin.py` gives them per call site). Group methods by the callers that use them together.
2. Move each group into its own class of a few hundred lines at most, so that no new class keeps more than 10 incoming call sites unless it is small (a thin interface or value object of under 50 lines may have a high fan-in; its weight is its size). Callers move to the new class or to a thin interface it implements (`lib/Kernel/Contracts/<Area>/`, mapped to Kernel, see ComponentDefinitionTest).
3. **Never change a public method another fleet app calls** (WORKER.md PUBLISHED CONTRACTS; `ObjectService` is used across the fleet: grep with `tools/sig/fleet_surface.py` first). Keep such a method on the old class as a one-line delegate to the new one, and move openregister's own callers off it.
4. One PR per moved group (several per class). Each PR: `tools/sig/check_sig_maintainability.py report` coupling profile before and after in the body, `tools/sig/modularity_check.py --check` with no new references against the order, new units within the five-star bounds (WORKER.md, 14 Dec).

## Rules

- Branches `cloud/coupling-<class>-<n>`; Conventional Commits, no AI or co-author trailers, never Signed-off-by, `[skip ci]` per WORKER.md. Each PR body ends with a `MERGE PLEASE` line. Never write the scanner vendor's or its platform's name in branch names, commits, PR titles or bodies.
- Check for a parallel fix first (`git log origin/main -5 -- <file>`); merge main in, never force-push.
- Per PR: diff check, the architecture tests (ComponentDefinitionTest, ComponentDependencyRulesTest), the unit tests of moved and calling classes; no full suite, no Playwright.
- After each class: append `- <utc> coupling-hub-classes: <class> done, module lines above fan-in 10: <before> -> <after>, PRs <list> [skip ci]` to COORDINATOR-QUEUE.md on sig-pipeline/state. When the calibrated coupling on main reaches 5.0 (`tools/sig/calibrate_rating.py`), create `accounts/done/coupling-hub-classes`; until then keep going down the list, writing `accounts/waiting/coupling-hub-classes` with the next class if you stop.
