# app-planninq state (cx-1, 2026-12-19T13:50Z)

## Goal 1 main green
Main CI green on aad1429a (19 Dec 13:14Z run: CI, l10n parity both success). The Release workflow fails on main pushes with "branch-model main: an unstable release starts from a published GitHub release, not from push" - the central release workflow's config, not planninq code; left alone. Open PRs into main are only dependabot ones.

## Goal 2 coverage
Merged into feature/test-coverage today: #1680 (rn-3), #1681, #1682, #1683, #1684 (cx-1).
Uncovered scenarios on feature/test-coverage: 75 of 708 (was 125 this morning).
Specs done by cx-1: school-timetable (14), platform-baseline (9 of 11), first-time-setup (4), task-mail-intake (4), time-hours-owner (4), i18n-locale-completeness (2 of 4), caldav-export (2 of 3), gantt-timeline-view (2 of 4), project-data-export (1), working-calendar (1), work-item-keys (1), case-bridge (2 of 4), app-shell-and-data-store (4).
Left, with notes:
- platform-baseline REQ-PLB-010 (2): needs Newman against a live stack (POST/GET objects/planninq/task as member, GET as non-member).
- portal-contribution (21): browser (Playwright on the portal); needs the stack.
- procest-integration (10): old MVP/V1 bridge scenarios (no /api/bridge controller exists; spec likely stale vs case-bridge) plus browser ones. Fix the spec text first.
- register-schemas (10): stale spec (5 schemas, version 0.2.0, SettingsService); import idempotency/version skip is OpenRegister's importFromApp. Fix the spec text first. Task title/status 400 scenarios: Newman.
- i18n-locale-completeness: 'A locale carries an English-fallback value' (vague Then) and 'A new string is used in a component without a catalogue entry' (l10nSourceCoverage.spec.js has no negative test; extract its scan into a helper and test a fake component).
- case-bridge: 'Start a project from a case' (browser in the case app) and 'The case app is not installed' (CI has no case app, so a Playwright test can show the absent state for real: no 'Hand over to case' in project settings).
- gantt-timeline-view: 'A run that breaks a link writes nothing' and 'A write run stops at the first failure' (timeline Move-all UI; look for a vitest of the run logic or write a Playwright test).
- caldav-export 'Switching the export on fills the Planninq list' (needs Tasks app + background job).
- Stale specs (fix the text before covering): tasks 'Assignment notification sent' (subject task_assigned; now OpenRegister notification rules taskAssigned/taskAssignedOnCreate, self-assign via #1679), app-metadata licence scenario (says min 31/max 34; info.xml is 32/35), projects (Procest bridge, OpenRegister absent x2 duplicated, Translation completeness names l10n/nl.json).
- task-notifications 'Admin changes the lead time': no test found asserting the live taskDueSoon rule window follows due_reminder_lead_hours; check SettingsService::updateSettings and add one.
- test-e2e-reality (4), projects-leaf-* (3), realtime-updates, kanban-board, my-work, portfolio-finance, task-project-move, code-forge-links, cross-project-view, built-in-reports, task-from-the-client-portal, project-import, admin-user-settings: browser (Playwright, needs the stack).
Setup note: ~/pq with the composer-local route; vendor/bin/phpunit -c phpunit-unit.xml; npm ci --ignore-scripts then npx vitest run. Scenario count: python3 vendor/conduction/hydra-gates/hydra-gates/scripts/lib/check_e2e_coverage.py . --mode report. Repo has no prettier config; eslint is the formatter.

## Goals 3, 4
Not started.

## 2026-12-19T14:10:25Z rn-1
- planninq#1685 merged into feature/test-coverage: app-metadata licence scenario linked to a new InfoXmlLicenceTest (licence in info.xml, composer.json, publiccode.yml and LICENSE agree on EUPL-1.2, no AGPL, NC range accepts the EUPL value); the spec text now says min-version 31 or higher (32 today) and max-version 35, matching info.xml. Uncovered 75 -> 74. Mutation-checked. Remove 'app-metadata' from the stale-specs list above.
- phpcs scans lib/ only here, so test files are not held to the named-argument rule.

## 2026-12-19T14:56:19Z cx-3
- planninq#1686 merged into feature/test-coverage: task-notifications 'Admin changes the lead time' (LeadTimeChangeScenarioTest via updateSettings + fake SchemaMapper), i18n 'A new string is used in a component without a catalogue entry' (missingEntries() extracted in l10nSourceCoverage.spec.js), register-schemas spec rewritten to the real register (plannedTimeEntry not timeEntry, six-value project status, version comparison is OR importFromApp; RegisterImportService hands info.version unforced on load, forced on reload) with RegisterImportVersionTest + 2 new RegisterRequiredFieldsTest methods.
- planninq#1687 merged: gantt-timeline-view 'A run that breaks a link' and 'A write run stops at the first failure' linked to the existing ProjectActionServiceTest / scheduling.spec.js tests.
- Uncovered 74 -> 65. All mutation-checked. Main CI still green (aad1429a).
- Remove from the 'Left' list above: task-notifications lead time, i18n new-string scenario, gantt-timeline-view (both), register-schemas stale text (5 left there are Newman: 2x task 400, label colour default, 2x re-import dedupe).
- tasks 'Assignment notification sent': the self-assign part (excludeActor, #1679) is on main but NOT yet on feature/test-coverage; cover it after the next main -> feature/test-coverage sync (PlanninqRegisterSchemaTest on main already pins excludeActor), and fix the stale subject task_assigned / notify_assigned text then.
- projects 'OpenRegister absent' text differs from App.vue's description ('This app needs OpenRegister to store and manage data...'); duplicate of 'OpenRegister not installed'. Needs a browser or App.vue mount test.
- Next: Newman for register-schemas/platform-baseline (needs stack; /opt/nextcloud-35 exists in the cx env), then the Playwright browser specs.

## 2026-12-19T15:52:27Z rc-1
- planninq#1688, #1689, #1690, #1691 merged into feature/test-coverage. Uncovered 65 -> 17 (coverage 96.5%). Main CI green on aad1429a (only the Release workflow's branch-model failure, central config).
- Done: procest-integration and projects rewritten to what ships (the Procest V1 bridge API was never built, scenarios removed); portal-contribution client scenarios linked to PortalContributionProviderTest / ClientProjectDocumentsTest / PortalManifestWordsTest / ProjectReferenceLookupTest / taskInstallation.spec.js; new tests/vitest/openRegisterGate.spec.js; new Newman collection tests/integration/planninq-api-schema-validation.postman_collection.json (task without title / bad status 400, label default colour, re-import idempotence, mutation-checked); Jira import, forge link removal, portfolio finance reach, task-move time, backlog-to-column (spec text fixed: rows are not draggable) linked.
- Left (17): admin-user-settings CnVersionInfoCard update available; built-in-reports Minutes per person (spec stale: the report now reads humaniq TimeEntry hours, needs humaniq in the stack); caldav-export; case-bridge Start a project from a case + projects-leaf-library-card/summary (3, need dossiq); code-forge: none; cross-project-view shared-with view (second user, see below); i18n English-fallback (parity gate allows identical values, so the scenario text is wrong; rewrite it); my-work dashboard widget; realtime drag; task-from-the-client-portal (portaliq); test-e2e-reality (4, meta scenarios about the CI seed); tasks Assignment notification sent (stale text; after the coordinator syncs main into feature/test-coverage, #1679 excludeActor).
- Stack notes: NC 35 on SQLite works (copy /opt/nextcloud-35, enable openregister from main with composer install --no-dev, symlink ~/pq into apps/planninq, , serve with php -S and ~/st/bin/php-s-router.php, seed with PLAYWRIGHT_BASE_URL=http://localhost:8080 bash tests/e2e/ci-seed.sh from the NC root). Playwright needs PLANNINQ_E2E_ALLOW_SHARED_INSTANCE=http://localhost:8080 and . SQLite cannot run any non-admin OpenRegister read (JSON_CONTAINS, 500), so a second-user Playwright test (cross-project view shared with Ben, drafted and removed unrun-green) needs Postgres; the 6 reds of planninq.postman_collection on SQLite are the same cause (plus file attach / phase close).
- Goals 3 and 4 not started.

## 2026-12-19T16:28:17Z rc-1 (sonnet)
- Goal 3: no open planninq perf item in PERF-HANDOFF.md / perf.md (all merged or dropped with numbers). Goal 4: floor check passes on main (audit/maintainability-floor-2026-12-17.md note (a)). Goal 1 green per rc-1's earlier note. Goal 2: 17 uncovered left, all need a stack with humaniq/dossiq/portaliq/Postgres or a second user (see the 15:52Z note); not started again this run. Moving to app-hermiq.

## 2026-12-19T17:47:25Z rn-7 (opus)
- planninq#1692 (non-draft, into feature/test-coverage, branch feature/cov-planninq-rn7-1219): uncovered 17 -> 7 (98.6%). Merges main (#1679 excludeActor) into the branch. Covered: test-e2e-reality (4; new tests/vitest/e2eNoCountSkips.spec.js fails on any count-based test.skip in tests/e2e), i18n English-fallback (scenario rewritten: the gate accepts identical values; fixture test), projects-leaf-summary (2) + projects-leaf-library-card (1) excluded to the leafHeader/leafSummary vitest (cards drawn by dossiq), tasks 'Assignment notification sent' (text = OR rule pair + notify_assigned override + excludeActor), realtime-updates drag (new Playwright test in board-live-updates.spec.ts). All mutation-checked.
- Ran Playwright for real on NC 35 SQLite (cp -a /opt/nextcloud-35, occ maintenance:install sqlite, openregister main via bin/composer-cloud.sh ~/orsrc, ~/pq symlinked, php -S + bin/php-s-router.php, ci-seed.sh). Playwright pins chromium 1259; the env has 1243: make ~/pwb with symlinks chromium-1259 / chromium_headless_shell-1259 -> /opt/pw-browsers/*-1243 and set PLAYWRIGHT_BROWSERS_PATH=~/pwb. 20 tests green (board-columns, board-list, kanban-board, task-collaboration, label-management, board-live-updates).
- Found: the old count-skips hid real faults (fresh install Review column has no WIP limit: the seed only fills missing columns; counts read before render). Fixed in #1692. A failed WIP run leaves fixture cards in Review: reset via PATCH if you rerun.
- Left (7): admin-user-settings 'CnVersionInfoCard update available' is STALE: AdminRoot.vue no longer renders CnVersionInfoCard (version is in the path line, no update indicator); needs a product call (drop the scenario or restore the card), QUESTION queued. built-in-reports minutes-per-person (humaniq), caldav-export (Tasks app + job), case-bridge start-from-case (dossiq), cross-project-view shared view (second user, needs Postgres), my-work NC dashboard widget (OpenRegister frontend must be built: npm run build in orsrc), task-from-the-client-portal (portaliq).
- Goals 3/4: nothing open (see rc-1 16:28Z note).
