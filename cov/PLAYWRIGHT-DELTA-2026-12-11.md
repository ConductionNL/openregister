# Playwright coverage delta, 10 Dec to 11 Dec 2026

Same method as 10 Dec: gate-19 `check_e2e_coverage.py --mode report`, full tree, fresh shallow clones of 20 fleet apps (openregister, thematiq, launchpad on main; the rest on development, including dossiq and pipelinq whose development is newer than main). Raw numbers: `cov/playwright-2026-12-11.json`, with uncovered and thinly covered scenarios per spec.

## Fleet totals

| | 10 Dec | 11 Dec | change |
|---|---|---|---|
| scenarios | 56739 | 57135 | +396 |
| covered | 7553 (13.3%) | 8056 (14.1%) | +503 |
| excluded | 32197 (56.7%) | 33742 (59.1%) | +1545 |
| uncovered | 16989 (29.9%) | 15337 (26.8%) | -1652 |
| covered thinly | 134 | 136 | +2 |

## Per app

| app | covered 10 Dec -> 11 Dec | excluded 10 Dec -> 11 Dec | uncovered 10 Dec -> 11 Dec | scenarios |
|---|---|---|---|---|
| buildiq | 162 -> 162 (+0) | 773 -> 773 (+0) | 778 -> 778 (+0) | 1713 -> 1713 |
| decidiq | 587 -> 587 (+0) | 702 -> 710 (+8) | 1431 -> 1455 (+24) | 2720 -> 2752 |
| dossiq | 829 -> 1081 (+252) | 2741 -> 2868 (+127) | 3152 -> 2790 (-362) | 6722 -> 6739 |
| filinq | 265 -> 274 (+9) | 1540 -> 1573 (+33) | 637 -> 641 (+4) | 2442 -> 2488 |
| hermiq | 132 -> 132 (+0) | 595 -> 595 (+0) | 1031 -> 1031 (+0) | 1758 -> 1758 |
| humaniq | 44 -> 44 (+0) | 833 -> 833 (+0) | 798 -> 798 (+0) | 1675 -> 1675 |
| integriq | 187 -> 191 (+4) | 2602 -> 2624 (+22) | 322 -> 322 (+0) | 3111 -> 3137 |
| keepiq | 81 -> 81 (+0) | 772 -> 772 (+0) | 553 -> 553 (+0) | 1406 -> 1406 |
| larpinq | 197 -> 197 (+0) | 347 -> 347 (+0) | 170 -> 170 (+0) | 714 -> 714 |
| launchpad | 2638 -> 2641 (+3) | 806 -> 807 (+1) | 732 -> 752 (+20) | 4176 -> 4200 |
| learniq | 112 -> 112 (+0) | 1524 -> 1530 (+6) | 580 -> 581 (+1) | 2216 -> 2223 |
| opencatalogi | 49 -> 49 (+0) | 1191 -> 1191 (+0) | 200 -> 200 (+0) | 1440 -> 1440 |
| openregister | 443 -> 656 (+213) | 8592 -> 9900 (+1308) | 2084 -> 642 (-1442) | 11119 -> 11198 |
| pipelinq | 352 -> 368 (+16) | 2951 -> 2960 (+9) | 1316 -> 1317 (+1) | 4619 -> 4645 |
| planninq | 287 -> 287 (+0) | 143 -> 143 (+0) | 277 -> 277 (+0) | 707 -> 707 |
| portaliq | 332 -> 338 (+6) | 1353 -> 1358 (+5) | 1208 -> 1282 (+74) | 2893 -> 2978 |
| shillinq | 111 -> 111 (+0) | 2517 -> 2517 (+0) | 540 -> 540 (+0) | 3168 -> 3168 |
| stackiq | 217 -> 217 (+0) | 686 -> 686 (+0) | 426 -> 446 (+20) | 1329 -> 1349 |
| thematiq | 494 -> 494 (+0) | 1376 -> 1402 (+26) | 431 -> 439 (+8) | 2301 -> 2335 |
| versioniq | 34 -> 34 (+0) | 153 -> 153 (+0) | 323 -> 323 (+0) | 510 -> 510 |

## Biggest gaps (top 15 specs by uncovered scenarios)

| # | app | spec | uncovered |
|---|---|---|---|
| 1 | portaliq | portal-contribution-contract | 209 |
| 2 | dossiq | case-management | 164 |
| 3 | portaliq | portaliq-cms | 128 |
| 4 | launchpad | demo-data-showcases | 107 |
| 5 | learniq | example-sets | 89 |
| 6 | dossiq | case-types | 87 |
| 7 | filinq | anonymization | 80 |
| 8 | pipelinq | lead-management | 79 |
| 9 | pipelinq | pipeline | 69 |
| 10 | keepiq | federated-sharing | 69 |
| 11 | launchpad | embedded-analytics | 68 |
| 12 | decidiq | p4-integration | 68 |
| 13 | decidiq | p3-citizen-participation | 66 |
| 14 | pipelinq | product-catalog-quoting | 63 |
| 15 | dossiq | dso-omgevingsloket | 61 |
