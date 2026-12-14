# Shared causes of the red main baseline (14 Dec 2026)

Every fleet app's full code-quality run on main (dispatched 14 Dec ~11:25Z) is red. These four causes are shared across apps and each has its own lane (priority 4). main-green-<app> lanes: skip failures that match one of these and fix only what is specific to your app.

| Cause | Jobs | Lane | Status |
|---|---|---|---|
| composer audit fails on guzzle 7.17.0 advisories (not an install failure) | Security (composer), Hydra gate-4 composer-audit | ci-common-composer | fixed: Security (composer) and gate-4 green on keepiq and dossiq main |
| hydra-gates package does not check out at the pinned ref ("hydra-gates-ref ... does not contain"); cb-7 14:48Z: this text is only the echoed step script, the gates ran (see the hydra-gates note below) | Hydra Gates | ci-common-hydra-gates | no separate shared cause: package checks out and runs; only shared red gate is gate-4 = composer row (cb-8, see ## hydra-gates) |
| Newman: [budget]-only failures because the Newman job runs Nextcloud without a memory cache (first read as "an additional app fails to enable": that text is the step script echoed, the apps enable fine) | Integration Tests (Newman) | ci-common-additional-apps | fix in review: .github#1061 |
| frontend-checks input names npm scripts that package.json lacks; cb-7 14:48Z: this text is only the echoed step script, `format` ran and found unformatted files (see the frontend-checks note below) | Frontend Check (<script>) | ci-common-frontend-checks | open |

Each lane: append its root cause, fix (PR) and the re-run result under its own heading below, then set Status to fixed.
# Shared causes of the red full code-quality runs on main (lane ci-baseline-common)

Source: the workflow_dispatch code-quality.yml run on main of 14 Dec (~10:53Z). Read so far (cb-7, 14 Dec 14:40Z): dossiq 49269715696, larpinq 49269829793, pipelinq 49269722661, keepiq 49269787286, portaliq 49269750873, decidiq 49269779865, integriq 49269737006. Not read yet: openregister, opencatalogi, hermiq, launchpad, filinq, shillinq, buildiq, humaniq, stackiq, learniq, thematiq, planninq, versioniq.

Jobs red in all 7 read apps: Security (composer), Hydra Gates, Frontend Check (format), Integration Tests (Newman), every PHPUnit leg, Quality Report (which only aggregates the others).

## 1. Security (composer) and Hydra gate-4 composer-audit: guzzle advisories (SHARED, fix in each app's lock)
- Evidence: `composer failed (exit 1)` after `composer audit` lists `Package: guzzlehttp/guzzle`, PKSA advisories published 2026-12-01 (affected >=7.3.0,<7.17.1) and 2026-12-07 (<7.17.4). Every app locks guzzle 7.17.0. portaliq and decidiq also lock pdepend/pdepend 3.0.0 (low advisory on =3.0.0).
- Root cause: new upstream advisories; nothing in the apps changed.
- Fix: lock-only `composer update guzzlehttp/guzzle --with-all-dependencies` -> guzzle 7.18.0, psr7 2.13.7 (+ pdepend 3.1.0 where 3.0.0 was locked); `composer audit --locked` clean unless noted. Branch feature/fix-guzzle-advisories in each app, MERGE PLEASE, no [skip ci] (cb-7, 14 Dec 14:38-14:43Z):
  dossiq#9959 larpinq#1327 pipelinq#5223 keepiq#2238 portaliq#4556 (+pdepend) decidiq#3028 (+pdepend) openregister#15917 hermiq#2385 launchpad#4365 thematiq#3407 learniq#3412 shillinq#3924 (+pdepend) opencatalogi#3736 (was 7.15.2) filinq#2871 buildiq#2436 planninq#1629.
- Not affected: humaniq (already on 7.18.0), stackiq and versioniq (no guzzle in the lock).
- Advisories left after the bump. These are per-app; each needs its own upgrade decision and goes to main-green-<app>:
  - openregister: openai-php/client 0.19.2 (advisory up to 0.21.0; 0.22.0 exists).
  - hermiq: openai-php/client 0.19.2; smalot/pdfparser (advisories up to 2.14.0).
  - integriq (guzzle 8.6.5, not affected): azjezz/psl (<6.4.0), masterminds/html5 (<=2.11.0), pdepend/pdepend 3.0.0.
- After these merge: dispatch code-quality.yml on main once per app and record Security (composer) here.

## 2. Frontend Check (format): unformatted code under the format check (SHARED trigger, per-app fix)
- Evidence: `Code style issues found in N files`: dossiq 1673, pipelinq 1297, portaliq 335, larpinq 147, integriq 134, decidiq 95.
- Root cause: `format` (`prettier --check`) is in every caller's frontend-checks list, but the repos were never formatted with @nextcloud/prettier-config. Counts differ, so this is a per-app formatting commit, not a workflow bug.
- Fix: per app, `npx prettier --write` over the same glob as its `format` script, one commit, no rule changes. Not done yet.

## 3. Integration Tests (Newman): request budget on a dispatch run (SHARED mechanism, decision needed)
- Evidence (dossiq, keepiq): `Only [budget] assertions failed ... No functional failure. newman-budget-blocking is on, so this fails the job.`
- Mechanism: ConductionNL/.github quality.yml sets PERF_API_BUDGET_MS to the real ADR-124 target on `schedule` and `workflow_dispatch` runs, and to three times that on PR and push runs (quality.yml lines ~6342 and ~7796, on purpose: "the real target on the nightly sweep"). The 14 Dec baseline was a workflow_dispatch, so it measured against the strict target. PR and push runs on main use the CI multiple. So this is not a workflow bug; the dispatch baseline is the strictest possible run.
- Shared part: `check_perf_budget.py inject` budgets EVERY request in a collection, including Nextcloud core setup calls the collections make before testing the app: `POST /ocs/v2.php/cloud/users`, `POST /ocs/v2.php/cloud/groups`, `POST /ocs/v2.php/cloud/users/<u>/groups`, `POST /index.php/apps/settings/settings/authorizedgroups/saveSettings`, `GET /ocs/v2.php/core/getapppassword`. Apps work around this with dated per-app exceptions (dossiq, keepiq), and some setup calls still fail. These are not the app's requests.
- Proposed fix (QUESTION to the coordinator, 14 Dec): budget only the app's own requests, i.e. paths under `/apps/<app-name>/` and `/apps/openregister/api/objects/<register>/`, and list core setup calls in the time table as "setup, not budgeted". This is a change to the gate's scope, so it is not done without a decision. The app routes over budget (dossiq goals/case writes, keepiq admin reads) stay real perf findings for perf/main-green lanes.

## 4. PHPUnit (all legs): exit 2 (cause still to be read)
- dossiq: `Tests: 1500, Errors: 5, Failures: 1`, with TypeErrors such as `OCP\AppFramework\App::getContainer(): Return value must be of type OCP\AppFramework\IAppContainer, DIContainer returned`. That one comes from server code, so it may be shared across apps on newer NC refs; the rest are dossiq's own null-userId cases.
- Next: compare the first error of each app's PHPUnit leg.

## 5. Hydra Gates: mostly app-specific
- keepiq: 8 gates, of which gate-4 composer-audit is cause 1; the rest are app findings (public-endpoint-throttling, form-label-association, visual-coverage, contract-coverage, spec-coverage, modal-isolation, code-metrics). dossiq has 25. These go to main-green-<app>.

## Per app, not shared (so far)
- dossiq: phpcs, eslint, psalm, phpmd, phpstan, check:debt-ratchet, check:schema-l10n, Playwright shards.
- keepiq: Frontend Tests (unit), Security (npm), SBOM, phpcs/psalm/phpmd/phpstan.
- portaliq: stylelint, check:specs (bundle portaliq#4555), check:schema-l10n, PHP quality.
- pipelinq, decidiq, integriq: eslint and PHP quality; decidiq check:schema-l10n.

## additional-apps
- 2026-12-14T14:46:57Z cb-8. Read the Newman jobs of the 14 Dec dispatched main runs: dossiq 49269715696 (job 151617228581), keepiq 49269787286 (151615150559), pipelinq 49269722661 (151616177192). In all three, every additional app enables. The "Failed to enable required additional app" lines are the step's `run:` source, which GitHub echoes. Each job fails with `Only [budget] assertions failed ... newman-budget-blocking is on`, so this is the same failure as cause 3 above.
- Root cause: the Newman job's Setup PHP loads no `apcu` and nothing sets `memcache.local`, so `php -S` serves Nextcloud with no memory cache. Routes, app info and config are rebuilt on every request. pipelinq: 876 of 1491 requests over 100 ms, and core `GET /ocs/v2.php/cloud/user` took 321 ms. The Playwright job already has apcu, the OPcache sizes and a "Configure the Nextcloud cache backend" step; Newman never got them.
- Fix: ConductionNL/.github#1061 (feature/fix-newman-cache-backend). Newman Setup PHP gets apcu and the Playwright OPcache ini values, plus a "Configure the Nextcloud cache backend" step (fails without APCu; memcache.local = APCu). Budgets and newman-budget-blocking are unchanged. The workflow self-checks (run-steps-resolvable, sibling read-only token, quality-report gates every leg, seed fails loudly) pass.
- Next, after Ruben merges .github#1061: dispatch code-quality.yml on main for pipelinq and keepiq, compare the "perf-budget: N request(s) ... M over budget" line, record the result here and set Status to fixed. Requests still over budget with a cache are per-app findings that belong to main-green-<app>.
- Cause 3 above ("Newman budget assertions block") is this same cause.
- Relation to cause 3's dispatch-multiplier finding: both hold. Dispatch runs use the strict 100 ms target, and a core GET at 321 ms fails even PR runs' 3x target. A memory cache is a precondition for any budget to mean something, so .github#1061 is needed whichever way the cause-3 scope question is decided.

## composer
Status: fixed. Verified on main in keepiq and dossiq after the guzzle lock PRs merged.
- The 'composer install fails 3 times' reading was wrong: `composer install did not succeed in 3 attempts` and `Dependency install FAILED for sibling app` occur only inside the printed step scripts (the `[36;1m` lines of the log), never as an emitted error. In dossiq and keepiq the PHP Quality jobs ran `composer install` fine and failed on their own findings (phpcs errors, psalm TaintedTimingComparison in keepiq, psalm exit 255 in dossiq).
- Root cause of the red Security (composer) job: `composer audit` fails on guzzlehttp/guzzle 7.17.0 (and 7.15.2 in opencatalogi). Two PKSA advisories were published on 1 and 7 Dec. Fix and PRs: section 1 above (16 apps, lock-only, `composer audit --locked` clean).
- Not covered by the guzzle fix: openregister and hermiq (openai-php/client), hermiq (smalot/pdfparser), integriq (azjezz/psl, masterminds/html5, pdepend). These go to main-green-<app>.
- Result: not yet; after the PRs land, dispatch code-quality.yml on main for dossiq and keepiq and record Security (composer) here.
- cb-8 (14:48Z, same lane in parallel, same conclusion; also read pipelinq 49269722661, hermiq 49269808673, openregister 49269708579): composer install completes in all of them. pipelinq's PHPUnit (stable35) installs and then dies on a fatal in its test double `FakeRefundTransitionEngine::transition()`, which no longer matches OpenRegister's interface. That is per-app work (main-green-pipelinq). merge-b VERIFIED dossiq#9959 pipelinq#5223 keepiq#2238 portaliq#4556 at 14:44Z.
- 2026-12-14T15:22:12Z cb-8: dossiq#9959 (14:46Z), keepiq#2238 (14:49Z) and openregister#15917 (14:54Z) are merged. Each merge started a push run of code-quality.yml on main (keepiq 49313746703, dossiq 49313137324, openregister 49314749241), so no extra dispatch was sent into the busy runner queue. keepiq 49313746703: `quality / Security (composer)` = success ("No security vulnerability advisories found."), and in Hydra Gates (SCOPE-MODE full) `[gate-4] composer-audit: PASS`. keepiq stays red on its own findings (Hydra gates 13/16/25/26, psalm, phpmd), which belong to main-green-keepiq. dossiq 49313137324 and openregister 49314749241 were still queued at 2026-12-14T15:22:12Z; the next run of this lane reads dossiq's Security (composer) and gate-4 and then finishes the lane.
- 2026-12-14T15:47:39Z cb-8, result: dossiq main push run 49313137324 (after dossiq#9959): `quality / Security (composer)` = success ("No security vulnerability advisories found."); Hydra Gates SCOPE-MODE full, `[gate-4] composer-audit: PASS`, failing gates 25 -> 24. With keepiq 49313746703 (same result) that is the two-app confirmation. Shared cause fixed; the remaining red jobs in both apps are app findings for main-green-<app>. Lane finished.

## Note for ci-common-hydra-gates and ci-common-frontend-checks (cb-7, 14 Dec 14:48Z)
In the 7 runs read (dossiq, larpinq, pipelinq, keepiq, portaliq, decidiq, integriq), the texts the table names ('hydra-gates-ref ... does not contain', 'the hydra-gates checkout ... has no', 'npm script ... does not exist in package.json') appear ONLY inside the printed step scripts (the log lines that start with the `[36;1m` colour code). None of them is an emitted error. The emitted errors are:
- Hydra Gates: `N Hydra gate(s) failed` with named `[gate-N] ... FAIL` lines, so the package checked out and ran. keepiq has 8 (gate-4 composer-audit = the guzzle cause; gates 13, 16, 25, 26, 40, 82 and the code-metrics gate are keepiq's own findings); dossiq has 25. The run also warns that `hydra-gates-ref='main'` cannot apply coverage enforcement. What is shared is gate-4, fixed by the guzzle PRs; the rest is per-app work for main-green-<app>, unless a gate fails identically in every app.
- Frontend Check (format): `prettier --check` exits 1 with `Code style issues found in N files` (dossiq 1673, pipelinq 1297, portaliq 335, larpinq 147, integriq 134, decidiq 95). The script exists. The shared trigger is that the repos were never formatted with @nextcloud/prettier-config. The fix is one `prettier --write` commit per app over its `format` glob, with no config change.

## hydra-gates
- 2026-12-14T14:50:57Z cb-8. Read the Hydra Gates job of the 14 Dec dispatched main runs of dossiq, keepiq, pipelinq, hermiq, integriq and portaliq (openregister's was cancelled). In every one the package checks out at the pinned ref and runs: `[hydra-gates] SCOPE-MODE: full`, then named `[gate-N] ...: FAIL` lines. The "hydra-gates-ref ... does not contain" text is the step's echoed script (cb-7's note above).
- Why every run is red: on `workflow_dispatch` the job says `SCOPE: full-repo. workflow_dispatch has no diff base, so every gate is run against the entire tree rather than refused`. Ratchet gates (gate-122 "this change adds or makes worse", gate-16 "changed method(s) missing @spec", gate-25/26 "new ...") therefore report the app's whole existing debt, not a regression. This is by design: the dispatch run is the strictest audit, as with the Newman budget in cause 3. Changing it would weaken the check, so .github is not changed.
- Failing gates per app: dossiq 25, pipelinq 24, portaliq 14, hermiq 11, integriq 9, keepiq 8 (91 in total). The only gate red in all six is gate-4 composer-audit, which is the guzzle cause (composer row and section 1, fixed by the 16 lock PRs). Next most common: gate-46 spec-anchor-existence and gate-122 in 5 of 6; gate-7, 16, 26, 49, 51, 58, 60, 101 and 119 in 4 of 6. These are per-app findings for main-green-<app>; each app's list is in its Hydra Gates job log.
- Lane result: there is no hydra-gates-specific shared cause to fix. The shared part (gate-4) is verified by ci-common-composer's dispatch once the guzzle PRs land. Lane finished.

## frontend-checks
Status: in progress (1 of the affected apps has a PR).
- Root cause: see the note above. `format` runs `prettier --check` over repos that were never formatted with @nextcloud/prettier-config. The 'npm script ... does not exist' text is the echoed step script.
- Fix per app (cb-7, 2026-12-14T14:53:44Z): branch feature/fix-format-prettier, `npm run format:fix` with no config change, then three checks: eslint must not get worse, vitest must stay green, and source-reading tests that match exact layout must fold whitespace (they must stay red under a mutation). Also watch for antfu/top-level-function on arrows the formatter wraps.
  - decidiq#3029 4b63528a: 95 files; eslint at main's 1 pre-existing error; vitest 3462 passed; two source-reading specs fold whitespace.
  - larpinq#1328 d9c99dae (cb-8, 2026-12-14T14:58:53Z): 147 files; eslint --fix on 6 files (vue/new-line-between-multi-line-property, antfu/top-level-function); second pass for 3 files; objectTabs.golden.json EventRoster templateRenderSha256 re-recorded (whitespace inside a wrapped :aria-label binding only). eslint 0/6 as on main; vitest 933 passed as on main.
  - integriq: covered by cb-2's integriq#4841 (eslint + prettier fix), open.
  - pipelinq (cb-8, 2026-12-14T15:09:49Z, not pushed): main is eslint 1 error / 262 warnings and vitest 840 files / 6254 passed. Two format:fix passes leave 1297 files changed and format clean, but eslint rises to 190 errors (run eslint --fix on the files with errors, as in larpinq). The post-format vitest run took over 10 minutes and was stopped, so budget a full run. Start fresh from main.
  - portaliq#4559 05ed89e (cc-8, 2026-12-14T17:04Z): 340 files; eslint --fix on 6 Vue files (vue/new-line-between-multi-line-property); eslint 0 errors/204 warnings as on main. ~40 source-reading regexes in tests/*.spec.mjs folded for whitespace (line breaks, trailing commas; site-row-spacing-tokens compares CSS rules on collapsed whitespace); node --test tests/*.spec.mjs 4125 pass / 4 fail exactly as main (action-block-forms-golden fails on main too); mutations on 6 sources still go red. Note: `npm run check:specs` is sequential and stops at the first red script, so compare with `node --test tests/*.spec.mjs` against a main worktree.
  - decidiq#3029 and larpinq#1328: merged (checked cc-8 17:04Z). integriq#4841 still open, mergeable_state dirty (needs a rebase/merge from main by its owner lane).
  - pipelinq#5230 ae4d72d6 (cc-7, 2026-12-14T17:36:41Z): 1297 files; eslint --fix on 139 files (vue/new-line-between-multi-line-property, antfu/top-level-function, @stylistic/lines-between-class-members); eslint 0 errors/262 warnings (main 1/262). 19 vitest specs read exact source layout; they now fold the text with tests/vitest/support/foldSource.js (whitespace to one space, no space inside ( [, no trailing comma) or count tokens directly; 8 source mutations still go red. vitest 6254 passed as on main (about 4 min per full run on 4 cores). MERGE PLEASE written; also the missing MERGE PLEASE for portaliq#4559.
  - Confirmation runs decidiq 49342954238 and larpinq 49342961347 still queued at 2026-12-14T17:36:41Z.
- Next (2026-12-14T17:36:41Z, cc-7): dossiq (1673), then the 13 unread apps. One PR per app. Then read the Frontend Check (format) job of decidiq 49342954238 and larpinq 49342961347; if both pass, Status fixed once every app's PR is in. One PR per app. Then dispatch code-quality.yml on main for two merged apps (decidiq, larpinq) and confirm Frontend Check passes.

- 2026-12-14T15:57:57Z cb-8: .github#1061 merged 15:57Z (main 73806460). Dispatched code-quality.yml on main: pipelinq 49328432218, keepiq 49328439636 (both call quality.yml@main). Compare their 'perf-budget: N ... M over budget' line with 876/1491 (pipelinq) and set Status fixed if the Newman job passes or what remains is per-app route budgets.

## main-green-openregister (cc-2, 2026-12-14T16:53:18Z)
- Read the 14 Dec dispatch run 49269708579 (openregister). Shared causes skipped (guzzle merged as #15917). Eslint: 2 errors left on main, raw BOM in two CSV e2e specs, fixed in openregister#15925 (MERGE PLEASE). The OC.Files.Sidebar eslint errors, the two stylelint errors and the long-line phpcs errors read on that run no longer occur on current main (fixed by later commits).
- Still open for the next worker (needs the local stack; hydra-gates is not installable in the sandbox so phpcs/phpstan are best read from a fresh main run in CI): Frontend Tests (3 jest failures in FilesIndex row actions / list page files), phpstan (12 errors, e.g. ObjectOperationsInterface::breakObjectLock undefined, TaskNotificationRules PAYLOAD_PROPERTIES phpdoc), psalm exit 255, phpcs (Inline IF in CalDavVtodoObjectSourceProvider:301 and BulkJobExecutor:195, named arguments in DeepLinkRegistrationEvent:97 and ForwardedJobRunner:86, missing doc comment CalendarEventTransformer::placeholderDate, DeleteObject:811 inline doc block), Frontend Check (format 1289 files, check:schema-l10n script missing from package.json), openai-php/client advisory, PHPUnit shards. Main's push runs have been queued for hours (runner queue), so no fresh result exists yet.
- 2026-12-14T17:04:41Z cc-8: dispatched code-quality.yml on main after the format merges: decidiq 49342954238 (c53a967b), larpinq 49342961347 (aea93ad6). Next worker: read the 'Frontend Check' job of both; if green, the format fix is confirmed for those apps.

## 6. Quality job skipped on every pull request (SHARED, found by cb-5 2026-12-14T17:21:17Z)
- Evidence: keepiq, dossiq, filinq and decidiq main all carry `if: (github.event_name != 'pull_request')` on the `quality` job of code-quality.yml. keepiq history: the ADR-122 migration commit 216beb7 (12 Dec, [skip ci]) rewrote `(event_name != 'pull_request' || head_ref != 'development' || base_ref == 'beta')` to this. Result: a PR into main or stable* runs none of the quality pipeline, so changes reach main unverified and main goes red unseen. openregister is not affected (its condition is on push creation only).
- Fix, same one line in each app: `(github.event_name != 'pull_request' || github.head_ref != 'development')`. PRs: keepiq#2240 (also fixes its test code-quality-promotion.spec.js), dossiq#9963, filinq#2873, decidiq#3031. Each PR is its own check: the quality job should run on it.
- Not checked: pipelinq, thematiq, launchpad, portaliq, hermiq, integriq, learniq, shillinq, humaniq, buildiq, stackiq, planninq, versioniq, larpinq, opencatalogi.
- cc-8 17:5xZ: affected and fixed too: opencatalogi#3739, humaniq#1552, versioniq#1058, shillinq#3926, learniq#3417, planninq#1635, buildiq#2442, larpinq#1329, thematiq#3409 (thematiq also phpunit-shard). Still unchecked: pipelinq, launchpad, portaliq, hermiq, integriq, stackiq. grep `^    if:` in .github/workflows/code-quality.yml on main of each; any app migrated to ADR-122 likely has it.

## main-green-planninq (cc-1, 2026-12-14T17:39:05Z)
- Vue Quality (eslint): fixed in planninq#1634 (tests/e2e/project-delivery-terms.spec.ts; MERGE PLEASE).
- psalm + phpstan: lib/AppInfo/Application.php:311/318 pass `$accessGuard` to OCA\OpenRegister\AppHost\Controller\GenericMetricsController::__construct, which the openregister version used in CI does not accept (expects 4 args). Cross-app signature drift between openregister and planninq; needs a decision on which side moves. Other apps calling GenericMetricsController may show the same.
- phpmd exit 2: not yet read. Security (composer): guzzle fixed in #1629 (merged); re-check after dispatch.
- 2026-12-14T17:41Z cc-8: opencatalogi has the same skip (`&& (github.event_name != 'pull_request')`): fixed in opencatalogi#3739 (MERGE PLEASE).
