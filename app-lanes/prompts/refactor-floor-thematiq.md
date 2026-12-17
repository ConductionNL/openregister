# Lane refactor-floor-thematiq (from floor-investigation, 17 Dec 2026)

Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first. Refactoring work: cut feature/refactor-floor-thematiq-<UTC> from ConductionNL/thematiq origin/feature/refactoring (create feature/refactoring from main if it does not exist), PR into feature/refactoring, merge it yourself with a merge commit after your checks.

Goal: thematiq main measures below its committed .maintainability-floor.json on real code changes, not only on the counting change of ConductionNL/.github#1075 (audit/maintainability-floor-2026-12-17.md). Bring it back to the floor without lowering the floor file.

Measure with the ConductionNL/.github hydra-gates package: `python3 hydra-gates/scripts/lib/floor_check.py against-floor <app clone>`. Until ConductionNL/.github#1091 is merged, use the package at commit f057c90^1 (the counting the floor was recorded with); after it, main.

Targets (lines in units above 15 lines that grew most since 15 Dec): js/files-details-slot.js, lib/Service/DarkPaletteService.php, lib/Service/FilesDetailsSlotService.php, lib/Service/TokenSetLayers.php, src/loginHexWave.js, js/login-copy.js, lib/Service/LoginHexWave.php, js/app-menu.js (the largest). Floor 5.11 overall; main measures 4.69 (duplication 5.01 vs 5.22, unit_size 4.64 vs 5.05, unit_complexity 4.61 vs 5.23, module_coupling 4.71 vs 4.75). component_independence and component_entanglement measure as none where the floor has 5.50: check whether the component scope (the analysis scope file's component settings) still matches the tree; a scope fix is allowed, lowering the floor is not.
Split long functions into named helpers, behaviour unchanged; run the vitest specs and PHPUnit tests of every touched file. Work in steps, one PR per run. Finished when against-floor passes on main after promotion.
