# Lane floor-investigation (Ruben, 17 Dec 2026): why does the maintainability floor fail in every app?

Read accounts/WORKER.md first. This lane INVESTIGATES and reports; it changes no floor and lowers nothing.

Fact: Hydra Gates is red on main in all 19 measured apps; in opencatalogi, buildiq, humaniq and planninq the only failing check is the gate step `[maintainability-floor] FAIL: below the committed floor` (e.g. opencatalogi overall 4.89 -> 4.34, unit_size 4.69 -> 3.77; planninq overall 4.20 -> 3.70). ConductionNL/.github#1075 (merged 16 Dec 19:08Z) changed gate 122's counting (unit lines incl. file-level code as a unit, `??` as decision points, module fan-in per call site). Its PR says the ratchet and the floor check keep the plain UnitReader so baselines stay comparable. Find out which is true.

For opencatalogi, buildiq, humaniq and planninq (then the other apps if time allows):
1. On the app's current main commit, run the floor check with the hydra-gates package at the commit BEFORE #1075 and AT/AFTER #1075 (same app commit). Record overall and per property for both.
2. Also run the before-#1075 package on the app's main from 15 Dec (before the big merge wave) to see whether the code itself moved.
3. Conclude per app: (a) the drop comes only from #1075's counting leaking into the floor check, (b) the code really got worse (name the merges/files that moved unit size and complexity most), or (c) both.
4. Write the results to audit/maintainability-floor-2026-12-17.md on this state branch: a table app x {floor, old count on main, new count on main, old count 15 Dec} and the conclusion, and one queue line `floor-investigation RESULT: <a|b|c> ...`.
If (a): open a PR in ConductionNL/.github that makes the floor check use the counting its baseline was recorded with (MERGE PLEASE (Ruben)). If (b): add one refactoring lane per affected app to accounts/LANES.tsv (priority 40) naming the files to bring back.
Touch accounts/done/floor-investigation when the report is pushed.
