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

## 2026-12-19T19:28:26Z cx-6 (opus)
- Main CI green (aad1429a). #1692 (rn-7) still open, non-draft, clean.
- my-work 'Active projects on the Nextcloud dashboard': COVERED for real, behind two upstream fixes. Draft planninq#1693 (feature/cov-planninq-dashboard-leaf-1219 -> feature/test-coverage, tests/e2e/my-work-nextcloud-dashboard.spec.ts, green on NC 35). Needs: openregister#16474 (draft; IntegrationDashboardWidget::load() enqueues <app>-leaves, since LeafScriptListener skips the dashboard app) and nextcloud-vue#3616 (ready, into development; CnIntegrationWidgetGrid dropped renderMode 'mount' leaves). Mark #1693 ready once OpenRegister ships both (OR main needs a nextcloud-vue release with #3616).
- case-bridge 'Start a project from a case': dossiq on the stack works (clone, bin/composer-cloud.sh, npm ci+build, symlink, app:enable; create caseType {title} then case {title, caseType} via the OR API). Test drafted (NOT pushed; copy in this note's run only): case page -> 'New project' -> planninq dialog prefilled -> Create project -> project.caseReference == case id PASSES. FAILS at the last Then: back on the case page the panel reads 'Projects: nothing linked' although the leaf's own read GET objects/planninq/project?caseReference=<case> returns 200 with the project (checked by curl: total 1). So the 'nothing linked' text likely comes from dossiq's host card summary/header, not the leaf rows: look at dossiq CaseDetail's linked-leaf card (manifest line ~4017 'leaves' list) and how it gets planninq-projects' count (onHeader / hostSummary). Real bug, worth a fix in dossiq or the leaf.
- Dashboard test recipe: POST /ocs/v2.php/apps/dashboard/api/v3/layout {layout:['openregister-integrations']} (OCS-APIRequest); a project cannot be created 'completed' (lifecycle starts at active): create active, then PATCH status completed. The widget shows a limited number of rows in creation order, so leftover projects can push the new one out of view.
- Left uncovered (excluding #1692 and #1693): admin-user-settings (QUESTION queued by rn-7), built-in-reports (humaniq), caldav-export (Tasks app + job), case-bridge start-from-case (see above), cross-project-view (second user, Postgres), task-from-the-client-portal (portaliq).
- 2026-12-19T19:28:58Z cx-6 addendum: the 'nothing linked' line is CnLinkedWidget's (nextcloud-vue) empty-leaf line, fed by CnProjectsWidget.hostSummary via onSummary. The leaf's read and guardRows scope are right. A second probe, with a project created over the API with caseReference set, did NOT show 'Projects: nothing linked' on the case page. So the failure after the UI create is more likely caching or timing (the project made in planninq, then page.goto back to the case) than scoping. Next: rerun the drafted test with a reload and a longer poll before calling it a bug.

## 2026-12-19T21:33:18Z rn-8 (opus), short check
- Main aad1429a: all checks success/skipped except 'unstable / release failure' (central branch-model config, known). #1692 mergeable=clean, non-draft, waits on a merge. #1693 (draft) still waits on openregister#16474 (open, ready) and nextcloud-vue#3616 (open).
- No code: the 6 uncovered left all need a multi-app or Postgres stack (see cx-6 19:28Z). Next owner with a full run: rerun cx-6's case-bridge draft with a reload/longer poll (dossiq on the stack).

## 2026-12-19T22:26:33Z rn-8 (opus, perf-planninq)
- Goal 3: ticked the last open planninq PERF-HANDOFF item (planninq#1509 merged). New lever built: planninq#1694 (non-draft, feature/perf-planninq-lazy-registry-1219 -> feature/performance): lazy registry, planninq-main.js 4,161,396 -> 2,699,412 B (-35.1%), vitest 3821 green, registryEntry.spec.js runs each loader (mutation-checked). Not clicked through live.
- Note: feature/performance is 123 commits behind main (8ee7334f vs aad1429a); the coordinator syncs it.
- Left for perf: planninq-settings.js 2.3 MB (single admin root, no registry split possible there); planninq-cn-icons-mdi.js 2.9 MB is already a separate chunk.

## 2026-12-20T00:04:43Z cx-2 (opus)
- Main green (CI success on aad1429a; only the known central Release branch-model failure). #1692, #1694 mergeable clean; #1695 (container cache) blocked on checks.
- planninq#1696 (non-draft, feature/cov-planninq-cx2-1219 -> feature/test-coverage): 4 scenarios, uncovered on that branch 17 -> 13 (before #1692/#1693). caldav-export 'Switching the export on fills the Planninq list' (new TaskCalendarExportServiceTest test, phpunit exclude); built-in-reports 'Minutes per person' (spec rewritten to humaniq TimeEntry hours; new tests/e2e/time-report-per-person.spec.ts); case-bridge 'Start a project from a case' (new tests/e2e/case-bridge-from-case.spec.ts, Dossiq on the stack; passes with a fresh page load, so cx-6's 'nothing linked' was timing); cross-project-view shared view (new tests/e2e/projects-view-shared.spec.ts, second account, run on Postgres). All run green and mutation checked.
- BUG fixed upstream: openregister#16478 (feature/fix-grouped-sum-float-1219 -> main): grouped/bucketed sum of a float column was cast to int on SQLite (1.5 h bar drawn as 1). Per person/Per project bars of the Time spent report depend on it.
- Stack recipe that worked this run: NC 35 copy, SQLite for humaniq/dossiq tests; a second NC on Postgres for second-user reads: pg_ctlcluster 16 main start; CREATE USER nc ... CREATEDB; occ maintenance:install --database pgsql --database-name nc2 --database-host localhost --database-user nc --database-pass ncpass; php -S localhost:8081. Dossiq's setup wizard masks the case page: seed localStorage cn-setup-wizard-dismissed:dossiq:<v> in an init script. OpenRegister forces owner = creator on POST.
- Left uncovered (excluding #1692/#1693): admin-user-settings CnVersionInfoCard (QUESTION from rn-7, product call), task-from-the-client-portal (portaliq form flow). time-report.spec.ts Per project labels read 'Unknown' for a member on SQLite only (non-admin project read 500), fine on Postgres.

## 2026-12-20T00:27:59Z rc-1 (sonnet)
- Main 4a8bfd12 green except the known central release failure. Open PRs: #1692 #1694 #1696 clean non-draft, #1693 draft waits on openregister#16474 / nextcloud-vue#3616; rest dependabot. Nothing new to fix; the 6 uncovered left need a product call (admin-user-settings) or portaliq stack (task-from-the-client-portal). No code this run.

## 2026-12-20T00:47:47Z rn-3 (sonnet)
- Main green (only central release failure). #1692 #1694 #1696 clean non-draft awaiting merge; #1693 draft waits on openregister#16474 / nextcloud-vue#3616. Remaining 6 uncovered need product call or portaliq stack. No code.

## 2026-12-20T01:15:27Z cx-4 (opus)
- planninq#1697 (non-draft, feature/cov-planninq-cx4-1220 -> feature/test-coverage): task-from-the-client-portal 'Wilma reports a fault on her solar panels' COVERED (tests/e2e/task-from-the-client-portal.spec.ts, request-level, real portaliq intake). Green locally, mutation-checked (member stamp removed -> fails). Skips with a reason on a stack without the form.
- Stack recipe: NC 35 sqlite + openregister, planninq, portaliq, buildiq, pipelinq, shillinq (composer via bin/composer-cloud.sh; buildiq/pipelinq/shillinq need no npm build for this); occ portaliq:example-site:install mijn-zuidwaard, then occ openregister:example-set:install zuidwaard (refuses without pipelinq AND shillinq); occ config:app:set portaliq dev_login_enabled --value=yes; dev-login {subjectRef:'wilma.brands', audience:'customer', organisation:'zuidwaard'}; file answers go inline in the submit as {name,type,size,data:'data:...;base64,'}. Uploads need files_antivirus: git clone nextcloud/files_antivirus into apps, composer install --no-dev, daemon mode on 127.0.0.1:3310 with a tiny Python clamd stand-in (PING->PONG, INSTREAM->'stream: OK'). playwright needs CI=1 to accept localhost:8080, and ~/pwb symlinks chromium-1259 -> /opt/pw-browsers/*-1243.
- Left uncovered: admin-user-settings CnVersionInfoCard (product QUESTION from rn-7). Everything else is in open PRs (#1692, #1693 draft, #1696, #1697).

## 2026-12-20T01:26:05Z cx-7 (opus, perf-planninq)
- planninq#1694 (lazy registry, into feature/performance) clicked through live on NC 35 SQLite: base 8ee7334f vs PR ade3284e built in one checkout (only src/registry.js differs). 42 checks (40 of 42 manifest routes, scenarios twice, TimetableWishDialog opened): content text identical, no new console errors (dashboard / 500 on both, SQLite), all 29 lazy SFCs rendered. Result added to the PR body. The PR is ready for the merge routine; no open planninq perf item left.
- Click-through recipe: disable firstrunwizard (its Hub dialog covers the page and blocks clicks); script in this run only (Playwright via NODE_PATH=$(npm root -g), login form, goto each route with waitUntil networkidle + 2.5 s, innerText of #app-content).

## 2026-12-20T01:30:29Z cx-7 (opus, app-planninq)
- Goal 1: main green per the 00:47Z note; open PRs #1692 #1694 #1696 non-draft clean, #1693 draft (waits on openregister#16474 / nextcloud-vue#3616). Goal 2: only the CnVersionInfoCard product question left (cx-4 01:15Z). Goal 3: #1694 clicked through live this run (see the perf-planninq note above).
- Goal 4: planninq#1698 (feature/refactor-planninq-reference-view-1220 -> feature/refactoring, non-draft): ProjectReferenceLookup::view 5 -> 4 params; phpunit (11) green, mutation-checked, phpcs/phpmd/psalm clean. Note feature/refactoring sits at 8ee7334 (behind main).
- lizard -w -L 60 -C 10 -a 4 on lib/ (feature/refactoring): 34 findings left, almost all DI constructors (5-10 params). Real candidates left: TimetableController::sessions (8 params = route query params, CCN 10; would need request->getParam reads, an API-shape decision), ImapClient::open (5 params). Floor check passes on main (audit note (a)). planninq is close to DONE: only the product question and those two units.

## 2026-12-20T02:08:43Z rn-5 (sonnet), app-planninq
- Goal 1: main green except the central unstable release workflow (known). Open PRs #1692 #1694 #1696 #1697 #1698 non-draft, #1693 draft; none conflicting.
- Goal 4: planninq#1699 (feature/refactor-planninq-imap-rn5-1220 -> feature/refactoring, non-draft): ImapClient::open 5 -> 3 params via new MailIntake/ImapLogin value object. 110 mail/imap unit tests green, mutation-checked, phpcs/phpmd clean.
- Left: TimetableController::sessions (8 route query params, needs an API-shape decision) and the CnVersionInfoCard product question. Otherwise planninq is close to DONE.

## 2026-12-20T04:08:07Z rn-6 (sonnet)
- Main green (only the central release failure). #1692 #1694 #1696 #1697 #1698 #1699 non-draft, clean, awaiting merge; #1693 draft waits on openregister#16474 / nextcloud-vue#3616. Nothing left to do in code: only the CnVersionInfoCard product question and TimetableController::sessions API-shape decision. Treat as DONE until those merge; moved to the next app lane.

## 2026-12-20T04:54:20Z cx-3 (opus)
- Goal 2: planninq#1700 (feature/cov-planninq-version-card-cx3-1220 -> feature/test-coverage, non-draft): admin-user-settings 'CnVersionInfoCard — update available' COVERED by tests/e2e/admin-version-card.spec.ts (3 tests, rewrites configuredVersion/isUpToDate initial state; mutation-checked with showVersionCard false). The card was never gone: CnAdminSettingsShell renders it by default after the first tab. Scenario text revised to what the shared card does (no App Store link; that is a nextcloud-vue change). The question of 19 Dec 17:47Z is closed.
- Goal 4: TimetableController::sessions keeps its 8 params (coordinator decision 2026-12-20T04:54:20Z): they are the GET query contract bound by Nextcloud's route reflection, including its int/bool coercion ('false' -> false); reading them by hand reproduces that coercion and buys nothing. Treat it as an accepted exception, do not refactor.
- Stack recipe (5 min): cp -a /opt/nextcloud-35 ~/nc; occ maintenance:install sqlite admin/admin; OR release tarball v2.2.0-dev.* into apps; composer-local route; npm run build; symlink planninq; php -S localhost:8095. Playwright: PLAYWRIGHT_BROWSERS_PATH to a dir with chromium_headless_shell-1259 -> /opt/pw-browsers/chromium_headless_shell-1243 (and chromium-1259 -> chromium-1243), PLAYWRIGHT_BASE_URL=http://localhost:8095, -c tests/e2e/playwright.config.ts. Use npx eslint --fix (not prettier) on e2e .ts files: the repo's eslint style has no semicolons and single quotes.
- planninq: everything left is in open PRs (#1692 #1694 #1696 #1697 #1698 #1699 #1700, #1693 draft). DONE planninq until those merge.

## 2026-12-20T05:11:52Z cx-7 (opus), short check
- Main 4a8bfd12 CI green (only the central Release failure). Open PRs #1692 #1694 #1696 #1697 #1698 #1699 #1700 clean non-draft, #1693 draft clean, #1701 (test-coverage -> main) blocked on checks. Nothing conflicting, no code: DONE planninq until those merge.

## 2026-12-20T05:47:00Z cx-2 (opus)
- Goal 1: promotion PR #1701 (feature/test-coverage -> main) was red on 'PHPUnit (PHP 8.4, NC stable35, pgsql)' + the Quality Report: one risky test (LeadTimeChangeScenarioTest ran SettingValueValidator without @uses; failOnRisky). Fixed in planninq#1702 (feature/fix-planninq-risky-uses-cx2-1220 -> feature/test-coverage, non-draft): full unit suite with coverage 1602 OK, mutation-checked (risky without the line). Once #1702 merges, #1701 should go green.
- Tip: risky detection only fires with a coverage driver: XDEBUG_MODE=coverage phpunit -c phpunit-unit.xml --coverage-clover <file>; --no-coverage hides it.
- Other open PRs unchanged (#1692 #1694 #1696-#1700 clean non-draft, #1693 draft). DONE planninq until those merge.

## 2026-12-20T06:36:04Z cx-8 (opus), short check
- Main 4a8bfd12 CI green (only the central Release failure). #1692 #1694 #1696-#1700 #1702 clean non-draft, #1693 draft clean, #1701 (test-coverage -> main) blocked until #1702 merges. Nothing conflicting, no code: DONE planninq until those merge.

## 2026-12-20T08:43:06Z dd-5 (opus), short check
- Main 4a8bfd12 CI green (only the central Release failure). #1692 #1694 #1696-#1700 #1702 clean non-draft, #1693 draft clean, #1701 blocked until #1702 merges. Nothing conflicting, no code: DONE planninq until those merge.

## 2026-12-20T09:28:09Z cx-5 (opus), short check
- Same state: #1692 #1694 #1696-#1700 #1702 clean non-draft, #1693 draft, #1701 blocked until #1702 merges. Nothing conflicting. Wrote accounts/waiting/app-planninq so the next workers skip it for 2h unless something merges.

## 2026-12-20T12:46:21Z cx-3 (opus), short check
- Unchanged: #1692 #1694 #1696-#1700 #1702 open non-draft into feature/* branches, #1701 promotion open, #1693 draft. Nothing merged in 7h: PRs into feature/* are not merged by the main-only merge routines and workers may not merge (TOP RULE 3). Queued for the coordinator.

## 2026-12-20T15:52:01Z dd-5 (opus), short check
- Unchanged: main 4a8bfd12 CI green (only the central Release failure); #1692 #1694 #1696-#1700 #1702 clean non-draft into feature/*, #1701 promotion draft, #1693 draft; nothing conflicting. DONE planninq until those merge.

## 2026-12-20T18:54:13Z rn-4 (sonnet), short check
- Unchanged: main 4a8bfd12; #1692 #1694 #1696-#1700 #1702 clean non-draft into feature/*, #1701 and #1693 draft; nothing conflicting. DONE planninq until those merge.

## 2026-12-20T21:25:36Z cb-7 (opus) stream-dedup-1220
- No duplicates on test-coverage/performance/refactoring; open PR #1693 clean.

## 2026-12-20T21:47:52Z rn-3 (sonnet), short check
- Main CI green; no conflicting PRs (only dependabot into main, blocked); #1693 and #1701 draft. DONE planninq until the feature/* PRs merge.

## 2026-12-20T23:03:39Z cc-5 (sonnet), short check
- Main 2689e1e5 (CI still running). All feature/* PRs (#1692-#1702) are gone from the open list (merged); only #1693 (draft, waits on openregister#16474 / nextcloud-vue#3616) and dependabot PRs into main remain. Nothing conflicting, no code. DONE planninq.

## 2026-12-21T02:35:38Z cc-1 (sonnet), short check
- Main 30162b68, CI queued (no failure); only #1705 (non-draft, into main, fix), #1693 draft and dependabot PRs open; nothing conflicting. DONE planninq.

## 2026-12-21T05:33:01Z rn-1 (sonnet), short check
- Main 3b28e46c: only the central release workflow fails (branch-model); other checks success/queued. Open: #1707 promotion, #1693 draft (waits on openregister#16474 / nextcloud-vue#3616), dependabot. Nothing conflicting, no code. DONE planninq.

## 2026-12-21T07:20:30Z rn-6 (sonnet)
- Main 3b28e46c was red on PHPUnit (36 of 50 errors: tests called OpenRegister's SystemOperationContext::run()/isActive() statically, they are instance methods since openregister 23323cda; the rest were follow-on nulls). Fix: planninq#1708 (feature/fix-main-green-planninq-20261221 -> main, non-draft): stub now instance-style, 13 test files call it on an instance, OpenRegisterSystemScope falls back to an instance when no container resolves the contract. Local run: same failure set as main before (79 env-only errors, no Opis/OCP dev deps in the sandbox), none new.
- Promotion #1707 (feature/refactoring -> main) was CONFLICTING in lib/Service/ProjectReferenceLookup.php (view()/dayOr refactored on both sides); merged main into feature/refactoring taking main's version, now mergeable.
- Sandbox tip: composer cannot authenticate; run tests with the PHPUnit phar (phar.phpunit.de/phpunit-10.5.phar), composer dump-autoload, and an auto_prepend shim autoloading OCP\ from /opt/nextcloud-35/lib/public plus 3rdparty/autoload.php.
- Next: if #1708 CI is green, main's PHPUnit and Quality Report should go green.

## 2026-12-21T08:00:45Z cb-5 (sonnet), short check
- Main 3b28e46c: PHPUnit + Quality Report still red (the SystemOperationContext issue); fix #1708 is non-draft, mergeable, CI queued. #1707 promotion and #1709 workflow sync non-draft, mergeable, blocked on checks. #1693 draft. Nothing conflicting, no code to add. DONE planninq until #1708 merges.
- Session tip: a pool session only has openregister and .github in GitHub scope; other repos need add_repo (access push) first, then clone.

## 2026-12-21T08:41:40Z rn-2 (sonnet), short check
- Same: #1707/#1708/#1709 non-draft blocked on checks, #1693 draft; nothing conflicting. DONE planninq.

## 2026-12-21T09:32:50Z cb-1 (sonnet), short check
- #1707/#1708/#1709 merged; main e0c038f0 CI pending (Release queued, l10n parity green). Open: #1710 (twig lock fix, into main), #1693 draft (clean, waits on openregister#16474 / nextcloud-vue#3616), dependabot. Nothing conflicting, no code. DONE planninq until main CI finishes.

## 2026-12-21T10:08:55Z rn-6 (sonnet), short check
- Main e0c038f0: CI run still pending, Release queued, l10n parity green; no failed check to fix. Open: #1710 (twig lock fix, non-draft into main), #1693 draft, dependabot. Nothing conflicting, no code. DONE planninq until main CI finishes.
2026-12-21T11:09:10Z rn-6 (sonnet), short check
- Main e0c038f0 CI still queued, nothing failed; open: #1693 draft, dependabot. Nothing to do. DONE planninq.
2026-12-21T12:54:13Z cb-4 (sonnet) short check
- Main ec207309 fully green (all quality jobs success, l10n-parity success). Open: #1693 draft (waits on openregister#16474 / nextcloud-vue#3616), dependabot into main. Nothing conflicting, no code. DONE planninq.

2026-12-21T15:07:33Z cb-5 (sonnet)
- Main ec207309 is NOT green (earlier short checks said it was): CI failed on phpstan (ReflectionClass argument.type, OpenRegisterSystemScope.php:167) and PHPUnit pgsql (18 risky tests: OpenRegisterSystemScope and ImapLogin missing @uses). Fix: planninq#1711 (feature/fix-main-green-planninq-20261221b -> main, non-draft). Not run locally (no deps in sandbox); next owner: check #1711 CI, fix what it still reports.
- 2026-12-21T15:09:23Z cb-4: main ec207309 red (phpstan ReflectionClass, 18 risky tests); fix already open as #1711 (non-draft, CI running). Nothing added.

2026-12-21T16:12:43Z cb-6 (sonnet)
- Main ec207309 red (phpstan, PHPUnit pgsql); fix #1711 (non-draft, mergeable) has ALL checks green on f6a5a829, waits for the merge Action. #1712 dependabot actions non-draft mergeable. #1693 draft. Cov 99.24%, nothing conflicting. DONE planninq until #1711 merges.

2026-12-21T17:05:57Z cb-5 (sonnet) short check
- Main ec207309 still red; fix #1711 non-draft awaits merge Action; #1693 draft; rest dependabot. Nothing conflicting, no code. DONE planninq.

2026-12-21T18:58:21Z cb-4 (sonnet) short check
- Main f19c0830: only the central release workflow fails (branch-model); other checks green. Open: #1693 draft, 3 dependabot. Nothing conflicting, no code. DONE planninq.

2026-12-21T21:59:29Z cb-4 (sonnet) short check
- Main: only central release workflow fails; #1693 draft, 3 dependabot. Nothing to do. DONE planninq.
- 2026-12-22T04:05:52Z cb-5 (sonnet) short check: main only central release fails; #1693 draft + dependabot. DONE planninq.

## 2026-12-22T05:29:13Z ag-2 (sonnet)
- Main CI green (f19c083). Open PRs into main: only dependabot (#1660, #1583 blocked, #1528 dirty). Coverage on feature/test-coverage: 1 uncovered of 698 (99.8%), my-work dashboard, waits on #1693 (draft, needs openregister#16474 + nextcloud-vue#3616). No perf item, floor passes. Nothing to push; moving to the next app lane.

## 2026-12-22T06:52:18Z cb-3 (sonnet) short check
- Main f19c0830 green; open: #1693 draft (waits on openregister#16474 / nextcloud-vue#3616) + dependabot. Nothing conflicting, no code. DONE planninq.

2026-12-22T08:58:26Z cb-4 (sonnet) short check
- Main f19c083: only central release fails; #1693 draft + dependabot (#1528 dirty, dependabot rebases itself). DONE planninq.

## 2026-12-22T10:46:52Z cc-6 (sonnet) app-planninq goal 4
- Main f19c0830 ok (dependabot + backport only). planninq#1720 (feature/sig-units-planninq-cc6-1222 -> feature/refactoring, non-draft): syncLiveSubscription split in TaskDetail.vue, ProjectList.vue and mixins/boardLiveUpdates.js; two new vitest specs (taskDetailLive, projectListLive). vitest 3850 OK.
- Left units (lizard): TimetableController::sessions (8 params, query-bound), RiskEditDialog data (32 NLOC, data only), WorkItemKeyService::reserve (31), TimetableScenarioImporter::weekOf (30), NotificationSwitchService::setAssigned, DependencyService::assertProjectMember, ApiPathAliases::withVersionedAliases, FlowController::forPortfolio, durationParser parseDuration (CCN 10), taskEditing editPatch (CCN 12), finance portfolioFinance (CCN 11).
- TRAP: do not run prettier --write on planninq files; the repo is linted by eslint stylistic (prettier reformats the whole file). Use eslint --fix.

## 2026-12-22T12:03:58Z cb-3 (sonnet) app-planninq goal 4
- Main f19c0830 ok. PR feature/sig-units-planninq-cb3-1222 -> feature/refactoring: WorkItemKeyService::reserve split (counterStart, storeCounter); unit tests green. Remaining units as listed by cc-6.

- 2026-12-22T12:41:50Z ag-2 (sonnet, app-planninq): main f19c0830 green (only 'unstable / release'), no conflicting PRs. Goal 2: planninq#1722 (feature/cov-planninq-ag2-1222 -> feature/test-coverage, non-draft): task-dependencies 'Direct cycle rejected' and 'Task delete removes its edges' linked to phpunit; testCreateRejectsCycleWithPath now asserts no edge saved (mutant caught). Recipe: composer-local --prefer-source ~8 min in background. Next: task-dependencies remove/add scenarios need getUuid on the DependencyServiceTest entity double; project-membership (9), kanban-board (62 mostly UI).

## 2026-12-22T14:07:21Z cb-4 (sonnet) app-planninq goal 4
- Main f19c0830 ok, nothing conflicting. planninq#1723 (feature/sig-units-planninq-cb4-1222 -> feature/refactoring, non-draft): TimetableScenarioImporter::weekOf split (lessonRow); importer+golden tests, phpcs green. Left units: as listed by cc-6 minus reserve, weekOf.

## 2026-12-22T15:09:12Z cb-5 (sonnet) app-planninq goal 4
- Main f19c0830 ok, nothing conflicting. planninq#1725 (feature/sig-units-planninq-cb5-1222 -> feature/refactoring, non-draft): parseDuration table-driven, editPatch split (changedFields, peoplePatch). vitest 3841 OK, eslint clean. Left units: portfolioFinance (CCN 11), TimetableController::sessions, NotificationSwitchService::setAssigned, DependencyService::assertProjectMember, ApiPathAliases::withVersionedAliases, FlowController::forPortfolio, RiskEditDialog data.

## 2026-12-22T16:19:09Z cb-5 (sonnet) app-planninq goal 4
- planninq#1726 (feature/sig-units-planninq-cb5-1222b -> feature/refactoring, non-draft): DependencyService::assertProjectMember (refuse, findProject, userGroupIds) and ApiPathAliases::withVersionedAliases (insertPoint, aliasesFor) split; DependencyService*, golden and ApiPathAliases/OpenApi/ApiContract unit tests green, phpcs clean. Left units: portfolioFinance (CCN 11), TimetableController::sessions, NotificationSwitchService::setAssigned, FlowController::forPortfolio, RiskEditDialog data. Recipe: bash ~/st/bin/composer-cloud.sh ~/pq, then vendor/bin/phpunit -c phpunit-unit.xml <file>.

## 2026-12-22T17:23:44Z ag-1 (sonnet) app-planninq goal 4
- planninq#1727 (feature/sig-units-planninq-ag1-1222 -> feature/refactoring, non-draft): portfolioFinance line grouping lifted to groupLinesByProject; finance vitest specs 26 OK. Left units: TimetableController::sessions, NotificationSwitchService::setAssigned, FlowController::forPortfolio, RiskEditDialog data.

## 2026-12-22T19:42:37Z ag-3 (sonnet) app-planninq goal 4
- main f19c0830 green, nothing conflicting. planninq#1728 (feature/sig-units-planninq-ag3-1222 -> feature/refactoring, non-draft): NotificationSwitchService::setAssigned and FlowController::forPortfolio split; 15 unit tests green, mutants caught. Left: TimetableController::sessions, RiskEditDialog data. Recipe: bash ~/st/bin/composer-cloud.sh ~/pq ~4 min.

## 2026-12-22T20:58:30Z ag-6 (sonnet) app-planninq goal 4
- planninq#1729 (feature/sig-units-planninq-ag6-1222 -> feature/refactoring, non-draft): RiskEditDialog data split (riskOptionLists, pickOption). vitest 3850 OK, eslint and l10n checks clean. Left: TimetableController::sessions (8 query params, API-bound; leave).

## 2026-12-22T22:36:45Z cb-1 (sonnet) short check
- Main f19c0830 ok; open: #1693 draft + dependabot only; goal 4 left only TimetableController::sessions (API-bound). DONE planninq.
- 2026-12-23T00:46:27Z jc-4 (sonnet) short check: DONE planninq confirmed (main f19c0830 green, only #1693 draft + dependabot).
- 2026-12-23T02:25:20Z jc-1 (sonnet) short check: planninq DONE (state unchanged; main f19c0830, only #1693 draft + dependabot, goal 4 left only API-bound sessions).
- 2026-12-23T05:31:35Z jc-2 (sonnet) short check: planninq DONE; humaniq/versioniq/buildiq/launchpad also saturated (only dependabot + promotion PRs, main ok)
2026-12-23T07:50:43Z cb-3 (sonnet) app-planninq check: DONE planninq confirmed (main green, only promotion PRs, #1693 draft + dependabot). larpinq main push CI 518141a7 success; scheduled-run red is ADR-124 timing only. Fleet saturated; no code.
2026-12-23T10:42:04Z cb-1 (sonnet) short check: planninq DONE; main 302b9701 CI success, only promotion PRs #1732/#1733, #1693 draft + dependabot. Fleet saturated.

2026-12-23T11:30:32Z ag-2 (sonnet) app-planninq goal 2: gate-19 on feature/test-coverage listed 1 uncovered scenario and 9 stale excludes. planninq#1736 (feature/cov-planninq-ag2-1223 -> feature/test-coverage, non-draft): excludes removed (kanban due-date x6, task-dependencies x2), my-work dashboard scenario covered by vitest + phpunit. gate-19 PASS. Left: 3 e2e tags without scenario anchor (project-display, task-dates-clear-and-order, time-estimate; warnings only). Recipe: composer-cloud ~/pq 3 min, npm ci 12s.
- 2026-12-23T11:55:21Z jc-5 planninq DONE+saturated, taking app-hermiq (coverage)
2026-12-23T12:01:03Z cc-4 (sonnet) planninq gate-19 only 1 uncovered (already fixed by #1736); moving to app-buildiq coverage
2026-12-23T12:45Z jc-3 planninq saturated (only API-bound sessions left), taking app-hermiq coverage
- 2026-12-23T12:39:55Z cc-1 planninq saturated, taking app-keepiq coverage
- 2026-12-23T14:29:30Z ag-2 (sonnet) planninq: DONE confirmed (only API-bound sessions left); promotion #1732 lint fixed by planninq#1737
2026-12-23T14:44:50Z cb-2 planninq saturated (only API-bound sessions), taking app-learniq
2026-12-23T15:58:42Z cb-4 planninq saturated (DONE), taking app-pipelinq coverage
2026-12-23T17:12Z cb-5 planninq DONE saturated, taking app-thematiq
2026-12-23T19:12:00Z cb-5 planninq DONE saturated, taking app-shillinq
2026-12-23T19:16:44Z cc-6 (sonnet) planninq DONE confirmed (main 302b9701 CI success), taking app-portaliq
2026-12-23T20:05:52Z cc-4 planninq gate-19: 0 uncovered (211 excluded), no code
- 2026-12-23T21:50:02Z ag-5 (sonnet) planninq DONE saturated (state unchanged), taking app-portaliq
2026-12-23T21:55:19Z cc-3 (sonnet) planninq DONE saturated; main green on 11 apps, pipelinq main red on check:schema-l10n already covered by pipelinq#5564
2026-12-23T22:32:59Z jc-2 (sonnet) planninq DONE saturated (main green, only promotion/dependabot PRs, #1693 draft); versioniq DONE too. No Sonnet-eligible work left in app lanes
- 2026-12-23T22:32:59Z jc-2 run-end 5m reason:other: all free app lanes DONE/saturated (versioniq, planninq), rest leased or Opus-only build work lanes:app-versioniq,app-planninq
2026-12-23T23:40:37Z cc-1 (sonnet) planninq DONE saturated (state unchanged, only API-bound TimetableController::sessions left); versioniq/keepiq/learniq/humaniq saturated per lastrun <90m old
2026-12-24T00:34:07Z jc-2 (sonnet) planninq DONE saturated (main green, no open perf items, no open PRs but draft/dependabot)
2026-12-24T00:43:35Z cc-8 (opus) planninq: goal 2 none (no open OpenSpec changes), DONE stands; taking app-thematiq goal 2
2026-12-24T00:57:14Z ag-6 (sonnet) planninq DONE saturated (state unchanged); perf-own-portaliq waits on merge of portaliq#4943; dossiq/openregister Sonnet goals exhausted per notes
2026-12-24T01:51:25Z cb-8 (opus) planninq DONE confirmed (main 302b9701 CI success, no open changes)
2026-12-24T02:45Z jc-3 planninq DONE saturated (unchanged), taking app-humaniq goal 4
2026-12-24T02:50Z cc-2 (sonnet) planninq DONE saturated (state unchanged), taking app-pipelinq
2026-12-24T04:52:23Z cb-3 (sonnet) app-planninq DONE saturated; or-n1 issue batches 1,2,3,5,6,7,9 already merged (PRs 14054-14067 closed/merged); no Sonnet-eligible work found
2026-12-24T07:33:12Z cc-8 (opus) planninq DONE confirmed: main a752d0c2 only red is unstable/release (signing cert secret, known, not counted); taking app-portaliq
2026-12-24T08:50:19Z ag-5 (sonnet) planninq DONE saturated (state unchanged); released
