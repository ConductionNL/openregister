# proto/base on ConductionNL/tables

Written by lane tables-proto-base. The tables-proto-w* lanes start when this file has a line `STATUS: ready`.

STATUS: in progress (not ready)

Branch `proto/base` on the fork, cut from nextcloud/tables main 135d1aa69 (#3516). Last push: 2026-12-17T15:43:33Z, jc-8, head 89dff983. php -l clean on every PHP file that differs from upstream main. Step 5 checks not run yet.

## Upstream PRs (step 3a)
| What | PR head | Result | Notes |
|---|---|---|---|
| #3138 | ca14a0425 | merged 7e71ecb9d | clean |
| #3200 | 10dcb8b55 | merged 3ab8a98f1 | clean |
| #3201 | f7de3cc39 | merged 89dff983 (jc-8) | ContextService: only the docblock hunk conflicted; kept pageSkipReason() and #3200's importContext doc (its body already calls importablePages()), added the `use ...\Db\Table` that #3201's findNodeByUuid() needs. ContextController::importScheme: #3415's attribute (type: 'context') with #3201's `$pages` argument and areSchemePages() check. Tests: ContextServiceTest and MenuServiceTest kept both sides' new tests; ContextPagesRoundTripTest took #3201's setup (MenuService with table/view mappers). openapi.json and openapi.ts auto-merged: regenerate in step 5. php -l only, unit tests not run |
| #3202 | 9c4d405d7 | conflict, not merged | Re-tried on 89dff983 (jc-8): 5 hunks in ContextService, 5 in cypress ImportContextSchemePreview.cy.js, 2 in ContextServiceTest. Real semantic merge, not both-adds: #3202 replaces importScheme's node lookup with resolveSchemeNodes() and keys `$nodeIds` as `['table'|'view'][uuid] => id`, while HEAD keys it `"<type>:<uuid>" => id` and passes it to resolveSchemePages() and the menu import (nodeRelIdsByUuid + addedPagePosition). The preview (previewSchemeNodes/resolveSchemePages vs resolveSchemeNodes 'unresolved') conflicts the same way. Resolve by moving resolveSchemePages()/menu import onto #3202's keyed `$nodeIds`, keep MAX_SCHEME_PAGES and MAX_SCHEME_NODES both |
| #3203 | fb6249f49 | conflict, not merged | Re-tried on 89dff983 (jc-8): ContextService only, 3 hunks; #3203 hardens the OLD per-table import (owner-type check, atomic insertImportedContext(), node-type check per node). Port those three checks into #3200's importContext/insert path instead of merging its body |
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
