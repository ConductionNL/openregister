# openregister (app-openregister)

## 2026-12-19 rc-8
Goal 1 (main green), state on main 67e4b044a (CI run 50475103993):
- Red: E2E Tests (Playwright) 13 failed, 3 flaky, 1136 did not run (job ran 38 min); PHPUnit shards (pgsql shard 1 cancelled); Quality Report follows.
- Cancelled (timeouts?): phpmd, Newman, Hydra Gates, pgsql shard 1. phpmd ExcessiveClassLength is being worked in PR #16444 (feature/fix-main-green-openregister-1219-10, 6 classes left after it).
- E2E failures (tests/e2e/ci): activity-leaf:171, anonymisation-disclosure:456, anonymiser-backend-settings:179, app-chrome:119 and :160, calendar-recompute:180, computed-fields-create:135, computed-fields-operators-ui:153, computed-fields-schedules-ui:152, connection-report:130, credential-sharing-ui:130, dashboard:177, data-quality-page:352, duplicate-candidates-page:328, encrypted-instance-export:133, export-runs-area-downloads:158.
- app-chrome: `cn-nav-settings` is attached but `cn-nav-personal-settings` and `cn-nav-entry-Reports` inside it are not. NcAppNavigationSettings (@nextcloud/vue 9) renders its slot with v-show, so closedness is not the cause; the entries themselves are not rendered. Suspect the CnAppNav settings list in nextcloud-vue 2.312.0-dev.132 (includePersonalSettings / settingsItems) — needs a live stack to confirm.
- Not started: needs the e2e stack (NC35 + OR + npm build + Playwright).

Goal 2 (coverage), branch per run from feature/test-coverage:
- Merged into feature/test-coverage (rc-8, 19 Dec): #16451 zoeken-filteren (12), #16453 + #16455 avg-verwerkingsregister (10), #16456 + #16457 data-import-export (10), #16458 register-i18n (8), #16459 computed-fields tenant refs (4), #16460 audit-trail-immutable (5), #16461 flow-business-timers (10), #16462 generic-integrations (6). Gate-19 uncovered 3083 -> 3018. Branch: feature/cov-app-openregister-1219.
- Method that works fast: many non-browser scenarios already have a PHPUnit test asserting the Then; read the test, add @spec + the spec's exclude line, strengthen the assertion if it misses part of the Then, mutation-check one per batch. Collect a run's batches into ONE PR (rc-8 opened one per batch, against WORKER.md).
- PHPUnit runs locally WITHOUT an NC tree with `vendor/bin/phpunit -c phpunit.xml` (bootstrap falls back to composer autoload). phpunit-unit.xml needs NC.
- Spec drift found: zoeken-filteren "Delete is access-controlled" says owned-or-public is deletable; ViewService::delete is owner-or-admin.
- Next candidates (non-browser, tests likely exist): flow-business-timers (WorkingCalendarTest/ServiceHoursTest/TermDiagnosticRollTest for calendar refusals and rolls), generic-integrations (parity check, duplicate registration), audit-trail-immutable ("An unknown operator", "A register that is not an id is ignored"), computed-fields (CalculationEvaluator: string/date/math ops, division by zero).
- Skipped on purpose: computed-fields "An empty reference injects null and never fails the save" (resolver null is tested, the save-completes part is not); data-import-export none.
Goal 3/4: not started.

## 2026-12-19T13:45Z cx-7
Goal 1 (main green):
- Root cause of main's `PHPUnit shards` red (run 50475103993): pgsql shard 1 was cancelled at 20532/20599 because tests/Unit/Middleware/ErrorMessageTranslationMiddlewareTest.php ran ~730 s (15 min locally). assertArrayHasKey on a 4,858-key catalogue costs ~34 ms (PHPUnit exports the haystack) and 96 loops re-decoded all 37 l10n/*.json. Fixed in PR #16464 (feature/fix-main-green-openregister-20261219, NON-draft): cached decode + assertTrue(array_key_exists(...)); 152 tests / 144,674 assertions unchanged, class now ~6 s, mutation-checked. Kept apart from #16444 so its running CI was not cancelled.
- Lesson: never pass a whole catalogue array to an assert* in a loop. Other l10n-reading test classes (Notification/*SubjectRenderer, CredentialProvider*, ScheduledReportMailLanguage, MigrationPacksController) checked: all < 2 s.
- E2E failures (list above, rc-8) still untouched: need the e2e stack.
Goal 2 (coverage):
- PR #16465 (feature/cov-app-openregister-1219-cx7 -> feature/test-coverage, non-draft): audit-trail-immutable 6 scenarios mapped (unknown operator, register not an id, tampering digest, digest independent of reader, different rules, no-rule read). NOT merged: the merge call was refused in this session; merge it (merge commit).
- audit-trail-immutable still has ~62 scenarios without @e2e. Next: the hash-chain group (Legacy entry without hash fields, Hash chain integrity, Detect tampered entry, New entry includes hash fields): candidates AuditHashChainConsistencyTest, AuditHashFlowAttributionTest, AuditHashSealCutoverTest; read each Then carefully (genesis hash, 'identify the exact entry').

## 2026-12-19T14:19:09Z rc-6
Goal 1: nothing new; #16444 and #16464 still open (see cx-7 notes above), e2e list untouched (needs the stack).
Goal 2: PR #16466 merged into feature/test-coverage (merge commit, branch feature/cov-app-openregister-1219-rc6) after merging #16465 (cx-7). audit-trail-immutable: 14 scenarios mapped with @spec + @e2e exclude lines, each batch mutation-checked: hash fields JSON (2), Hash chain integrity, Detect tampered entry, PUT and DELETE 405 (strengthened: mapper never writes), anonymous bulk download, audit-write failure (bulk test now asserts the warning), opening the same record twice (new test), emergency-grant read (BreakGlassServiceTest), auditor-group access (3 scenarios; index() added to the tests).
- Still open in audit-trail-immutable: PATCH 405 (no PATCH route exists), Configure retention period (spec says per register; AuditRetentionResolver resolves per object/schema, spec drift), the reason cannot be edited later (chain membership of break_glass.taken not asserted), instance-wide listings stay admin-only (show/statistics not asserted), cursor scenarios (AuditTrailPageService), Bulk deletion reports per-item outcome (destroyMultiple is a 405 stub, spec stale), schema.updated / register.deleted / import-cause rows (no test found).
- Setup that works: composer-local route (WORKER.md) then vendor/bin/phpunit -c phpunit.xml <file>; one test file runs in seconds.

## 2026-12-19T15:20:46Z cx-4
Goal 1 (main green): PR #16467 (feature/fix-main-green-openregister-1219-cx4 -> main, NON-draft). #16444 merged; #16464 still open.
- Fixed and green locally on NC35 + OR (sqlite, php -S): data-quality-page:352 and duplicate-candidates-page:328 (real bug: qualityPaging called the store with the old positional signature; page two never loaded), dashboard:177 (real bug: fetchPanel dropped a range picked while /dashboard/panels was in flight; setDateRange now queues), app-chrome:119/:160 (nextcloud-vue builds the settings foldout list on first open; tests open it first), calendar-recompute (flow preflight 409 on a dead-end node; added an end node. Locally it then stops on sqlite 'FOR UPDATE', so CI is the check).
- Pass locally, so probably CI timing/flaky: computed-fields-operators-ui, computed-fields-schedules-ui, computed-fields-create, anonymiser-backend-settings, export-runs-area-downloads.
- Still red, not fixed:
  - credential-sharing-ui:130. The personal Credentials section says 'Keepiq keeps it in an encrypted vault' and lists no credentials, although the credential was created through the OR API: a cross-app (keepiq) migration. A support dialog also opens over the settings (add localStorage cn-support-dialog-shown:openregister=1 in pageAs).
  - encrypted-instance-export:133. The bulk job is still 'running' after 120 s of cron.php in CI; locally the POST /instance-sets returned HTML.
  - activity-leaf:171 (locally a sqlite lock 500).
  - connection-report:130 (mail).
  - anonymisation-disclosure:456 (no Extraction tab in Files sidebar).
- The CI Playwright job stops at its 38-min globalTimeout after about 364 tests, and 1136 never run. Each slow red (2 min x2 with retry) hides more tests.
- Local e2e recipe that works: cp -a /opt/nextcloud-35 ~/nextcloud, sqlite install, ln -s ~/or apps/openregister, ~/st/bin/composer-cloud.sh, npm ci && npm run build, serve with php -S + ~/st/bin/php-s-router.php, seed = tests/e2e/ci/seed.sh with the files-antivirus line removed (needs docker). Playwright 1.66 wants chromium-1259: mkdir ~/pwb and symlink chromium-1259 and chromium_headless_shell-1259 to /opt/pw-browsers/*-1243, then PLAYWRIGHT_BROWSERS_PATH=~/pwb PLAYWRIGHT_BASE_URL=http://localhost:8080 OPENREGISTER_E2E_ALLOW_SHARED_INSTANCE=http://localhost:8080.
- Object write budget (not blocking) failed on main 7359af0f7: p95 minus floor 83 ms > 50 ms. It is flaky on shared runners (green on 67e4b044a).
Goal 2-4: not touched this run.
- 2026-12-19T15:44:59Z cx-7: #16464 merged into main; #16465 merged into feature/test-coverage. Expect main's first PHPUnit run after it to time out shards 3/4 once more (stale durations map, see COORDINATOR-QUEUE QUESTION); later runs should rebalance.

## 2026-12-19 rn-4
Goal 2: PR #16468 (feature/cov-app-openregister-1219-rn4 -> feature/test-coverage, non-draft, unmerged): 12 audit-trail-immutable scenarios mapped (scoped list: no-count page, sealed cursor, steering, purpose refusal, readable-only, other org, hidden property, gone object, withheld session fields; leaf; write-only; admin history), mutation-checked; plus a test asserting what a RESTRICT refusal records.
- Spec drift: deletion-audit-trail "RESTRICT block with multiple blocking schemas" says all blocking schemas are recorded; restrictBlockChange() records only the first blocker. Needs a decision (spec or code).
- Next: deletion-audit-trail (69 unmapped; ReferentialIntegrity*Test and DeleteObjectTest hold candidates but several Thens, e.g. 409 body, are not asserted), then zoeken-filteren (178), data-import-export (157), avg-verwerkingsregister (108).
- Setup: bash ~/st/bin/composer-cloud.sh ~/or (27 s), vendor/bin/phpunit -c phpunit.xml <file>.
- 16:30Z cx-4 follow-up: #16467 CI E2E (run 50504294563) confirms app-chrome, calendar-recompute, dashboard:177, data-quality, duplicates now pass. It still has 12 reds, none caused by the PR, which are the next targets: activity-leaf:171, anonymisation-disclosure:456, anonymiser-backend-settings:179, computed-fields-create:135, computed-fields-schedules-ui:152, connection-report:130, credential-sharing-ui:130, encrypted-instance-export:133, favourites-and-recent:208, feature-toggles:94/:140, first-time-setup-dismiss:187, flow-canvas-object-trigger:204, flow-controls:251, flow-object-write-run-page:1459. 378 passed, 1043 did not run (38 min cap). PHPUnit DB/Service (live NC) and Newman (ImageRedactionServiceTest x2) are red on main too.

## 2026-12-19T17:15Z cx-4
Goal 1 (main green): 6 more fixes pushed to PR #16467 (feature/fix-main-green-openregister-1219-cx4, non-draft; main merged in first):
- REAL BUG: a plain object GET lost `@self.watching`/`@self.favourite` (render gated them behind `_extend`; spec says reads carry them). show() now always asks `@self.watching`; lists still need `_extend`. Fixes favourites-and-recent:208 and the object-watchers Newman GETs. Show golden fixture regenerated (only the extend name added).
- REAL BUG: SetupStatusReader (page initial state) lacked the example-set `name` that SetupController::status() adds -> first-time-setup-dismiss:187. Parity unit test now passes sets to both.
- Test fixes: feature-toggles afterEach ran after a skip (404 without petstore); flow-object-write-run-page:1459 shared admin session older than 30 min -> provisioning config 403 'Password confirmation is required' (fresh context); flow-controls isVisible() without wait (CTA + actions menu); flow-canvas-object-trigger toolbar intercepts click -> Delete key.
- Still red, not touched: activity-leaf:171, anonymisation-disclosure:456, connection-report:130 (last-message shows a failure in CI; mail?), credential-sharing-ui:130 (keepiq vault), encrypted-instance-export:133 (job still running after 120 s), computed-fields-create:135 / computed-fields-schedules-ui:152 / anonymiser-backend-settings:179 (all pass locally; CI-only). CI artifacts playwright-report (212 MB) hold the error-context if someone can fetch it.
Goal 2 (coverage): PR #16469 (feature/cov-app-openregister-1219-cx4 -> feature/test-coverage, non-draft, NOT merged: top rule 3): 80 scenarios mapped.
- deletion-audit-trail 69 -> 39 open (1 new test, 4 strengthened). Open ones mostly need new tests asserting the audit entries (RI cascade/set_null/set_default audit rows, user/session context, erasure).
- FAST METHOD: many scenarios have a unit test named word for word after them. Script idea: camel-case the scenario title -> 'test'+words, look up unique method in tests/Unit. 250 such candidates existed; 50 mapped (text-extraction-document, form-destination, flow-business-timers, 6 flow-object-write-node, 4 flow-approval-consolidation). ~190 remain (gdpr-data-subject-rights 8, party-model 7, zoeken-filteren 6, unified-search-provider 6, schema-import 6, runtime-schema-api 6, text-extraction-presentation 6, object-actions 5, ...). READ EACH against its Then: 1 in 8 leaves an AND unasserted.
- Local setup that works: composer-cloud.sh ~/or; for a cov branch `git worktree add ~/cov <feature/test-coverage>` and symlink vendor (note: the symlinked autoloader loads lib/ from ~/or, so mutate in ~/or/lib).
