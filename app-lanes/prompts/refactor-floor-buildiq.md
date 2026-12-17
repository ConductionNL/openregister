# Lane refactor-floor-buildiq (from floor-investigation, 17 Dec 2026)

Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first. Refactoring work: cut feature/refactor-floor-buildiq-<UTC> from ConductionNL/buildiq origin/feature/refactoring (create feature/refactoring from main if it does not exist), PR into feature/refactoring, merge it yourself with a merge commit after your checks.

Goal: buildiq main measures below its committed .maintainability-floor.json on real code changes, not only on the counting change of ConductionNL/.github#1075 (audit/maintainability-floor-2026-12-17.md). Bring it back to the floor without lowering the floor file.

Measure with the ConductionNL/.github hydra-gates package: `python3 hydra-gates/scripts/lib/floor_check.py against-floor <app clone>`. Until ConductionNL/.github#1091 is merged, use the package at commit f057c90^1 (the counting the floor was recorded with); after it, main.

Target: the only real drop is component_independence 5.50 -> 5.47 (both countings). Find which component gained an outward dependency since the floor (11 Nov) with the report's structure section (\`check_sig_maintainability.py report <clone> --profile five-star --components-from-scope --counting plain --json out.json\` once #1091 is merged), and remove that dependency (move the shared piece, or depend on an interface in the owning component). Behaviour unchanged; run the tests of every touched class. Finished when against-floor passes on main after promotion.
