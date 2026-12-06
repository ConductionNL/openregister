# dossiq-5 log
- 2026-12-06T15:59:56Z run start (app-dossiq-5-20261206T155945). LANE dossiq-5, no scope file: every open dossiq change. PHASE 1 BUILD
PHASE 1 BUILD
- 2026-12-06T16:00:29Z START advice-onto-task (4.7 FOUND: advice asked with a past deadline answers 500 'No transition allows moving status from expired to requested') branch app-lane/dossiq-5/advice-onto-task; every other dossiq change re-checked: blocked on drains, releases, external systems or other lanes
- 2026-12-06T16:01:04Z advice-onto-task: the 4.7 FOUND (past deadline 500) is already fixed by dossiq#8506 (AdviceRequestFiling::storeDecisionRef patches only decisionRef); nothing to build, lease released, branch unused. Rest of advice-onto-task waits on the drain (5.x) and integriq eHerkenning (4.5b). dossiq has nothing startable -> OVERFLOW
