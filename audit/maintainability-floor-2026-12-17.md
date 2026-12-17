# Why the maintainability floor fails on main (floor-investigation, pool ag-8, 2026-12-17T05:28:08Z)

Question: is the floor red because ConductionNL/.github#1075 (merged 16 Dec 19:08Z) changed the counting, or because the code got worse?

Method: `hydra-gates/scripts/lib/floor_check.py measure` on each app's current main commit with the package at f057c90^1 (before #1075) and at f057c90 (#1075). Same app commit, only the package differs. Lizard 1.24.3 and jscpd as pinned by the package.

## Cause in the code
#1075 changed the default reader of `build_report` to the scan-fitted one (PHP unit lines from signature to closing brace, file-level code as a unit, `??` as a branch) and made PHP module coupling count call sites. `floor_check.py` (the `[maintainability-floor]` step) and gate 123 (its own floor script in hydra-gates) both call that same `build_report`, so both switched counting. Every committed floor was recorded with the old counting. Gate 123 keeps the plain unit reader, but its PHP module coupling switched to call-site fan-in too.

## Results (overall; changed properties)

| app (main) | floor | old count on main | new count on main | old count on earlier main | verdict |
|---|---|---|---|---|---|
| opencatalogi a0b90b14 | 4.89 | 4.89 | 4.34 (unit_size 4.69 -> 3.77, complexity 4.89 -> 3.99, coupling 5.45 -> 4.97) | not needed: old count on main meets the floor | (a) |
| planninq 318e084 | 4.20 | 4.22 | 3.70 (unit_size 4.80 -> 3.98, complexity 4.87 -> 4.05, coupling 3.09 -> 2.59) | not needed | (a) |
| humaniq 0396731 | 4.01 | 4.42 | 3.91 (unit_size 4.31 -> 3.41, complexity 3.39 -> 1.60, coupling 4.62 -> 4.04) | not needed | (a) |
| keepiq 4b0f447 | 4.17 | 4.41 | 4.09 (unit_size 4.18 -> 3.64, interfacing 3.29 -> 2.99, coupling 4.63 -> 3.48) | not needed | (a) |
| buildiq 4745e1a5 | 3.85 | 4.31 | 4.04 (unit_size 3.73 -> 3.24, complexity 3.22 -> 2.53) | not needed | (c): (a) plus one real drop, component_independence 5.50 -> 5.47 in both countings |
| thematiq 8d349c9 | 5.11 | 4.69 | 3.27 (unit_size 4.64 -> 2.79, coupling 4.71 -> 1.94) | 10 Dec acfa256: 4.84; 15 Dec 41b2fe4: 4.78 (1 Dec b2fe241: 2.29) | (c): (a) plus real drift below a floor recorded 12 Nov; components measure as none in both countings |

thematiq, files that grew most in lines of units above 15 lines between 15 Dec (41b2fe4) and main: js/files-details-slot.js (0 -> 125), lib/Service/DarkPaletteService.php (255 -> 338), lib/Service/FilesDetailsSlotService.php (0 -> 56), lib/Service/TokenSetLayers.php (0 -> 41), src/loginHexWave.js (0 -> 34), js/login-copy.js (385 -> 417), lib/Service/LoginHexWave.php (0 -> 27), js/app-menu.js (1912 -> 1935, already the largest).

## Conclusion
(a) for opencatalogi, planninq, humaniq, keepiq: the drop is only #1075's counting leaking into the floor check. With the fix (ConductionNL/.github#1091: `build_report(counting="plain")`, `report --counting plain`, used by floor_check.py and gate 123) all four PASS on main. buildiq and thematiq stay red on real changes, so they get refactoring lanes (priority 40): refactor-floor-buildiq, refactor-floor-thematiq.
Other apps not measured in this run.
