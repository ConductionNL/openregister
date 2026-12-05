# decidiq app lane (account C)
- 2026-12-05T08:49:31Z scope: 4 open changes on development bfa00f5e: approval-routes-on-flow-user-tasks (1), configurable-types-domain-model (2), decision-types-as-configuration (1), platform-accessibility-audit-report (6)
PHASE 1 BUILD
- 2026-12-05T08:50:43Z BUILD: no buildable code task in scope. .github task 5 patch refreshed (parked/dotgithub-wcag-audit-command.patch, APPLY PLEASE queued); task 6 waits on it (an unknown input to the reusable workflow would fail decidiq's CI). Old-engine delete, 3.4, 4.1 blocked (NOTEs in COORDINATOR-QUEUE.md).
PHASE 2 BOARD COMPARISON
- 2026-12-05T08:50:43Z BOARD COMPARISON: no screen changed by this lane; 1.24 (coloured widget icons, from nextcloud-vue 2.312.0-dev.7 titleIconVariant default primary) checked live in TESTING
PHASE 3 TESTING
- 2026-12-05T09:06:05Z TESTING: live stack up (NC 34.0.6, PostgreSQL 16.16, OpenRegister main 7140c244, decidiq development bfa00f5e, municipality example set). a11y scan: 10 pass, 3 red (dashboard, meetings-calendar, flow).
- 2026-12-05T09:06:05Z MERGED nextcloud-vue#2844 (f43c2b5e) date chip accessible name includes its range (WCAG 2.5.3, dashboard scan red)
- 2026-12-05T09:06:05Z START platform-accessibility-audit-report branch app-lane/decidiq/platform-accessibility-audit-report
- 2026-12-05T09:10:09Z MERGED nextcloud-vue#2846 (33a281f0) data widget relation skeleton role=img (aria-prohibited-attr on meeting detail)
- 2026-12-05T09:16:23Z MERGED decidiq#2643 (08016012) a11y: calendar grid rows + contrast, dashboard list items, scan report survives worker restarts. Live scan with nc-vue development: 12 pass, 2 skipped, 0 fail. decidiq needs npm i @conduction/nextcloud-vue@dev once a -dev after f43c2b5e/33a281f0 is out (now dev.13).
- 2026-12-05T09:18:08Z MERGED decidiq#2644 (2db30925) configurable-types-domain-model 1.24 ticked (board DcDashboard has no icons; library colours header icons by default)
- 2026-12-05T09:25:47Z MERGED decidiq#2645 (a9e5ce71) psalm MissingOverrideAttribute x2. Strict on development: lint OK, phpcs warnings only, phpstan OK, PHPUnit 5956 OK, psalm now clean, phpmd 48 inherited findings left (not this lane's debt). npm run lint 0 errors.
- 2026-12-05T09:28:53Z MERGED decidiq#2646 (77a9f872) platform-accessibility-audit-report task 7: manual checklist 46/46 (35 pass, 7 n/a, 4 fail), report regenerated 0 not tested, autocomplete on personal email/phone
- 2026-12-05T09:28:53Z TESTING done: strict (after #2645) lint/phpcs/phpstan/psalm/PHPUnit green, phpmd inherited only; npm run lint 0 errors; a11y e2e 12 pass 2 skip 0 fail with nc-vue development; live tasks: 1.24 and task 7 ticked.
PHASE 4 ARCHIVE
- 2026-12-05T09:28:53Z ARCHIVE: nothing archivable yet. approval-routes-on-flow-user-tasks (old-engine delete: reference instances), configurable-types-domain-model (3.4: schedule export), decision-types-as-configuration (4.1: ADR-037 rewrite), platform-accessibility-audit-report (tasks 5/6: .github patch APPLY PLEASE queued). WAITING, not DONE: next run checks .github quality.yml for wcag-audit-command; if present, do task 6 (code-quality.yml passes wcag-audit-command: npm run a11y:audit) and bump @conduction/nextcloud-vue@dev past f43c2b5e/33a281f0, then archive platform-accessibility-audit-report.
- 2026-12-05T09:58:41Z resume: .github quality.yml still has no wcag-audit-command (task 6 waits); npm dev is 2.312.0-dev.14 (gitHead 1de9deb7, older than f43c2b5e/33a281f0), so no nc-vue bump yet. assignedPerson decision (FINISH-ORDER 09:12Z) already on development via decidiq#2641.
- 2026-12-05T09:58:41Z MERGED decidiq#2647 (ff61fb04) dashboard Upcoming meetings shows the body name, not its uuid (ADR-062). eslint + build green.
- 2026-12-05T09:58:41Z WAITING, not DONE: platform-accessibility-audit-report tasks 5/6 (.github APPLY PLEASE), nc-vue -dev after 33a281f0; approval-routes old-engine delete, 3.4, 4.1 blocked as before.
- 2026-12-05T13:53:47Z resume: nextcloud-vue @dev is 2.312.0-dev.16 (gitHead e61baf9d, contains f43c2b5e and 33a281f0).
- 2026-12-05T13:53:47Z MERGED decidiq#2651 (46d35708) @conduction/nextcloud-vue@dev 2.312.0-dev.16; wcagAudit.spec unfilled-entry test fixed (red on development since #2646 filled 1.4.10). build green, eslint 0 errors, vitest 264 files / 3402 pass.
- 2026-12-05T13:53:47Z WAITING, not DONE: .github quality.yml still has no wcag-audit-command (APPLY PLEASE parked/dotgithub-wcag-audit-command.patch open since 08:50Z; not applied by this lane: the org-wide reusable workflows are outside the repos this routine is authorised to merge into), so platform-accessibility-audit-report task 6 waits. approval-routes old-engine delete, configurable-types 3.4, decision-types 4.1 blocked as before.
