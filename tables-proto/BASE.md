# proto/base on ConductionNL/tables

Written by lane tables-proto-base. The tables-proto-w* lanes start when this file has a line `STATUS: ready`.

STATUS: in progress (not ready)

Branch `proto/base` on the fork, cut from nextcloud/tables main 135d1aa69 (#3516). Last push: 2026-12-17T11:43:07Z, ag-8, head 81b835ec2. php -l clean on every PHP file that differs from upstream main. Step 5 checks not run yet.

## Upstream PRs (step 3a)
| What | PR head | Result | Notes |
|---|---|---|---|
| #3138 | ca14a0425 | merged 7e71ecb9d | clean |
| #3200 | 10dcb8b55 | merged 3ab8a98f1 | clean |
| #3201 | f7de3cc39 | conflict, not merged | ContextService.php, ContextPagesRoundTripTest, ContextServiceTest, MenuServiceTest. #3200 rewrote the application import (importContext($context, $ownerId, $tableIds, $viewIds, $uuids), moved-user import); #3201 still edits the older per-table import (importContext(Table $table, ...)) and adds pageSkipReason(). Resolve: keep #3200's signature, port #3201's page rules (start or grid page, one start page) into it |
| #3202 | 9c4d405d7 | conflict, not merged | ContextServiceTest.php constructor mocks (#3200 inline TableMapper/ViewMapper vs #3202 tableMapper/viewMapper/permissionsService properties; viewMapper would be declared twice). Same root as #3201 |
| #3203 | fb6249f49 | conflict, not merged | ContextService.php, same root as #3201 |
| #3213-#3216 | | in via #3217 | ancestors of #3217 |
| #3217 | | merged a8d09663e | package.json: dompurify ^3.5.1 (main) + gridstack ^13.3.0 (PR); package-lock regenerated with npm install --package-lock-only |
| #3482 | | conflict, not merged | ContextService.php, ContextServiceTest.php (context import area again) |
| #3509 | | merged faf692263 | clean |
| #3412 | | merged cff4e08e5 | clean |
| #3415 | | merged 81b835ec2 | ContextController::importScheme: PR's attribute fix (type: 'context' instead of typeParam) with main's signature (takes $menu) |
| #3416 | | merged 3fd1215c7 | clean |
| #3178 | | merged 91f544451 | clean |
| #3196 | | merged a6ac04bd9 | clean |

## Fork branches (step 3b)
| Branch | Result | Conflicting files |
|---|---|---|
| feat/3092/cell-value-indices | already an ancestor | |
| feat/3093/row-uuid | conflict | BackfillRowUuids, RowOCSController, Row2, RowSleeve, RowSleeveMapper, ResponseDefinitions, RowService + 4 tests (upstream #3229/#3249 landed a version of this) |
| feat/3094/1-technical-names | conflict | ContextMapper, ContextScheme, ContextService, ContextControllerTest |
| feat/3094/2-row-routes-by-name | conflict | as above + FeatureContext |
| feat/aggregation/3-timeseries | conflict | as above + package.json/lock, TablesMigratorTest |
| feat/3351/nested-schema-import | conflict | ContextController, ContextMapper, UserDeletedListener, ContextScheme, ContextService, RowService, openapi.json, openapi.ts, package.json/lock + 6 tests |
| feat/3350/1-relation-delete-behaviour | conflict | UserDeletedListener, RowService, package.json/lock, 2 tests |
| feat/3347/2-relation-extend | merged 9cc15bf7f | clean |
| feat/3207/search-index | conflict | Application, RowOCSController, Row2Mapper, RowQueryResolver, TablesMigrator + 2 tests |
| feat/3206/2-tag-column-ui | conflict | Application, Row2Mapper, TablesMigrator |

Most conflicts share one root: the ContextService/ContextScheme import code that #3200 rewrote. Next run: resolve #3201 first (the pattern then carries to #3202, #3203, #3482 and the 3094/3351 branches), then the row-layer branches (3093, 3207, 3206, 3350), regenerating openapi.json/openapi.ts rather than hand-merging them.
