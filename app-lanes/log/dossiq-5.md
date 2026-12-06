# dossiq-5 log
- 2026-12-06T15:59:56Z run start (app-dossiq-5-20261206T155945). LANE dossiq-5, no scope file: every open dossiq change. PHASE 1 BUILD
PHASE 1 BUILD
- 2026-12-06T16:00:29Z START advice-onto-task (4.7 FOUND: advice asked with a past deadline answers 500 'No transition allows moving status from expired to requested') branch app-lane/dossiq-5/advice-onto-task; every other dossiq change re-checked: blocked on drains, releases, external systems or other lanes
- 2026-12-06T16:01:04Z advice-onto-task: the 4.7 FOUND (past deadline 500) is already fixed by dossiq#8506 (AdviceRequestFiling::storeDecisionRef patches only decisionRef); nothing to build, lease released, branch unused. Rest of advice-onto-task waits on the drain (5.x) and integriq eHerkenning (4.5b). dossiq has nothing startable -> OVERFLOW
- 2026-12-06T16:02:40Z kvk-detail-header-card flag (1) 'Meer on the KVK case header': left on purpose, DECISION queued (the case menu holds the lifecycle, archive, export and ~40 other acts; hiding it to match the board removes working functions). Flag (2) refuse variant: already error-outline in handelsregister-inschrijving.
- 2026-12-06T16:02:40Z START OVERFLOW nextcloud-vue/dialog-shell 4.3 dossiq half (e2e: one confirm + one form dialog on the shell, live NC34+PG16) branch app-lane/dossiq-5/dialog-shell-e2e (lease overflow-nextcloud-vue-dialog-shell-dossiq-e2e)
