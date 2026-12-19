# Remaining coverage work (lane remaining-work-cov, pool cx-4, 19 Dec 2026)

Measured on a fresh depth-1 clone of main of all 20 fleet apps at about 10:50Z, with cov/tools/measure/measure.py (the same tool as the daily measure lane; its output is also saved as cov/measure-2026-12-19.json). Numbers per app are in cov.json next to this file.

## Short answer

Unit tests are essentially done: 19 of 20 apps hold a CI-enforced PHPUnit line floor of 98.1 to 99.4 percent, and the cov-unit lanes closed them at their ceiling. OpenRegister is the exception (floor 79.05), and its CI has not produced a PHPUnit coverage number since at least 18 Dec because the PHPUnit matrix is skipped behind the red phpmd job (see or-phpunit-failures, cx-7 04:24Z).

Scenarios are where the work is. Of 57543 openspec scenarios on main, 13004 are covered by a Playwright test and 20189 carry an @e2e exclude, which leaves 24350 uncovered. On 16 Dec that was 24632, so the fleet closed 282 in three days, about 94 a day.

At the measured lane rate this is about 7466 lane runs, which is not a realistic plan. At the observed pace (94 a day) the scenario backlog takes roughly 260 days. Closing it in reasonable time needs a different route than one Playwright test per scenario: most of the leftovers are API-only, backend, occ or cross-app scenarios that recent cov-pw lanes report as not drivable in a browser (14 of the last 29 cov-pw runs covered nothing). Those should be bulk-classified as Newman/PHPUnit-covered or @e2e excluded with a reason, per spec, which is mechanical and fast compared to writing tests.

## Per app (sorted by estimated runs left)

| app | PHPUnit line % (floor) | lib classes without any test reference | scenarios covered or excluded / total | uncovered (change since 16 Dec) | frontend line % | est. runs left |
|---|---|---|---|---|---|---|
| dossiq | 99.21 | 237 / 3251 | 2844 / 6596 | 3752 (-2) | 85.29 | 1128 |
| openregister | 79.05 | 379 / 10090 | 8107 / 11203 | 3096 (-9) | 95.35 | 949 |
| pipelinq | 99.19 | 267 / 1787 | 1639 / 4714 | 3075 (-20) | 75.54 | 932 |
| shillinq | 99.4 | 328 / 1944 | 1086 / 3319 | 2233 (-19) | n/a | 690 |
| portaliq | 98.48 | 288 / 1393 | 1603 / 3050 | 1447 (-3) | n/a | 455 |
| decidiq | 99.36 | 88 / 902 | 1282 / 2755 | 1473 (-24) | 87.38 | 443 |
| integriq | 99.26 | 207 / 2068 | 1730 / 3147 | 1417 (-8) | 59.4 | 438 |
| learniq | 99.26 | 211 / 1352 | 1162 / 2223 | 1061 (-14) | 89.01 | 335 |
| humaniq | 99.37 | 160 / 863 | 693 / 1681 | 988 (-8) | n/a | 307 |
| hermiq | 99.01 | 130 / 1112 | 847 / 1819 | 972 (-1) | 82.85 | 299 |
| thematiq | 99.24 | 39 / 479 | 1539 / 2391 | 852 (-45) | n/a | 255 |
| buildiq | 99.21 | 44 / 504 | 901 / 1714 | 813 (-20) | 90.02 | 245 |
| keepiq | 99.36 | 105 / 863 | 644 / 1439 | 795 (-18) | n/a | 245 |
| filinq | 99.11 | 147 / 1325 | 1779 / 2499 | 720 (+0) | n/a | 227 |
| launchpad | 99.2 | 101 / 965 | 3718 / 4241 | 523 (-26) | 94.35 | 165 |
| stackiq | 99.34 | 53 / 547 | 937 / 1356 | 419 (-3) | 88.25 | 130 |
| opencatalogi | 99.35 | 44 / 757 | 1155 / 1447 | 292 (-30) | n/a | 91 |
| larpinq | 99.29 | 32 / 201 | 564 / 719 | 155 (-5) | n/a | 50 |
| versioniq | 98.14 | 18 / 428 | 387 / 522 | 135 (-21) | n/a | 42 |
| planninq | 99.24 | 5 / 215 | 576 / 708 | 132 (-6) | n/a | 40 |

## What was measured and what was estimated

Measured today:
- Scenarios covered, excluded, uncovered and total: the gate-19 style count in measure.py (hydra-gates lib from ConductionNL/.github main), on main of each app.
- Classes without any test: lib/ PHP files whose class name appears in no file under tests/ (measure.py `lib_unreferenced_by_any_test`). Total 2883. Many of these are still covered indirectly, since line coverage is about 99 percent in those apps; this is a count of classes without their own test, not of uncovered code. The count rose from 2691 on 16 Dec, because new lib classes landed faster than tests referencing them.
- OpenRegister frontend line coverage 95.35 percent from today's CI run 'Frontend Coverage' (run 50475103424 on main).

Taken from the repo, not re-measured:
- PHPUnit line %: the committed .coverage-baseline, which CI enforces as a floor on every push to main (the ratchet only raises it). Live CI numbers for the other 19 apps could not be read from this session (only openregister's Actions API is reachable here). A local spot check of larpinq with pcov (phpunit-unit.xml on main, 1557 tests OK) gave 99.80 percent lines (6360 of 6373) against its floor of 99.29, so the floors are a slightly conservative stand-in for the real figure.
- Frontend line %: the vitest or jest suite in each app's committed coverage-summary.json. These were written 11 to 23 Nov and are stale; n/a means the app publishes no frontend suite.

Estimated:
- Runs left = uncovered scenarios / 3.4 plus untested classes / 10. 3.4 is the mean of the 15 productive cov-pw lastrun results (51 scenarios); 10 classes is the middle of the 5 to 15 range in the lane brief. Because about half of recent cov-pw runs found nothing drivable, the real number of runs for the scenario part is higher, unless the leftovers are classified instead of tested.
