# openregister (app-openregister)

## 2026-12-19 rc-8
Goal 1 (main green), state on main 67e4b044a (CI run 50475103993):
- Red: E2E Tests (Playwright) 13 failed, 3 flaky, 1136 did not run (job ran 38 min); PHPUnit shards (pgsql shard 1 cancelled); Quality Report follows.
- Cancelled (timeouts?): phpmd, Newman, Hydra Gates, pgsql shard 1. phpmd ExcessiveClassLength is being worked in PR #16444 (feature/fix-main-green-openregister-1219-10, 6 classes left after it).
- E2E failures (tests/e2e/ci): activity-leaf:171, anonymisation-disclosure:456, anonymiser-backend-settings:179, app-chrome:119 and :160, calendar-recompute:180, computed-fields-create:135, computed-fields-operators-ui:153, computed-fields-schedules-ui:152, connection-report:130, credential-sharing-ui:130, dashboard:177, data-quality-page:352, duplicate-candidates-page:328, encrypted-instance-export:133, export-runs-area-downloads:158.
- app-chrome: `cn-nav-settings` is attached but `cn-nav-personal-settings` and `cn-nav-entry-Reports` inside it are not. NcAppNavigationSettings (@nextcloud/vue 9) renders its slot with v-show, so closedness is not the cause; the entries themselves are not rendered. Suspect the CnAppNav settings list in nextcloud-vue 2.312.0-dev.132 (includePersonalSettings / settingsItems) — needs a live stack to confirm.
- Not started: needs the e2e stack (NC35 + OR + npm build + Playwright).

Goal 2 (coverage), branch per run from feature/test-coverage:
- Merged: #16451 (12 zoeken-filteren scenarios), #16453 (6 avg-verwerkingsregister annotation-check scenarios). Gate-19 uncovered 3083 -> 3065.
- PHPUnit runs locally WITHOUT an NC tree with `vendor/bin/phpunit -c phpunit.xml` (bootstrap falls back to composer autoload). phpunit-unit.xml needs NC.
- Spec drift found: zoeken-filteren "Delete is access-controlled" says owned-or-public is deletable; ViewService::delete is owner-or-admin.
- Next: avg-verwerkingsregister (erasure/find-for-subject scenarios: findObjectsForSubject/eraseObjectsForSubject have no unit test yet), data-import-export (103), register-i18n (77).
Goal 3/4: not started.
