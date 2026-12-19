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
