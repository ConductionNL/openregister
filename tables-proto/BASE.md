# proto/base on ConductionNL/tables

Written by lane tables-proto-base. The tables-proto-w* lanes start when this file has a line `STATUS: ready`.

STATUS: in progress (not ready)

Branch `proto/base` on the fork, cut from nextcloud/tables main 135d1aa69 (#3516). Last push: 2026-12-17T17:35Z, ag-8, head 458d4888. php -l clean on every PHP file that differs from upstream main. Step 5 not run as a whole; ag-7 ran the context unit tests (below).

## Upstream PRs (step 3a)
| What | PR head | Result | Notes |
|---|---|---|---|
| #3138 | ca14a0425 | merged 7e71ecb9d | clean |
| #3200 | 10dcb8b55 | merged 3ab8a98f1 | clean |
| #3201 | f7de3cc39 | merged 89dff983 (jc-8) | ContextService: only the docblock hunk conflicted; kept pageSkipReason() and #3200's importContext doc (its body already calls importablePages()), added the `use ...\Db\Table` that #3201's findNodeByUuid() needs. ContextController::importScheme: #3415's attribute (type: 'context') with #3201's `$pages` argument and areSchemePages() check. Tests: ContextServiceTest and MenuServiceTest kept both sides' new tests; ContextPagesRoundTripTest took #3201's setup (MenuService with table/view mappers). openapi.json and openapi.ts auto-merged: regenerate in step 5. php -l only, unit tests not run |
| #3202 | 9c4d405d7 | merged b0bea0ea + fix 1ab1fc19 (ag-7) | ContextService: kept #3200/#3201's preview (previewSchemeNodes, pages, menu with page ids) and added #3202's `nodes.unresolved`; importScheme takes #3202's resolveSchemeNodes() (refuse before the first write) and keys its resolved node ids `<type>:<uuid>` for resolveSchemePages(); the menu resolves its targets through those ids (nodeRelId(), #3202's rule, exact when two views share a uuid). Both MAX_SCHEME_PAGES and MAX_SCHEME_NODES kept; the unused findNodeByUuid() dropped. Test: findById is now called 4 times in testImportingSchemePagesKeeps... (one more to resolve the nodes). Cypress ImportContextSchemePreview: both sides' tests, mountPreview(menu, preview = {}, pages). openapi.json/openapi.ts auto-merged, still to regenerate |
| #3203 | fb6249f49 | merged f01ccf7a (ag-7) | ContextService kept as HEAD: #3200's import already has the three checks (typed node-type match in importedNode(), owner type in TablesMigrator::importContexts(), atomic insertImportedContext()); #3203's typed entity columns came in clean. Its two old-signature tests: node-type ported to importContext(array, owner, tableIds, viewIds); owner-type dropped (the migrator's check) |
| #3213-#3216 | | in via #3217 | ancestors of #3217 |
| #3217 | | merged a8d09663e | package.json: dompurify ^3.5.1 (main) + gridstack ^13.3.0 (PR); package-lock regenerated with npm install --package-lock-only |
| #3482 | 43a9bffc | merged 8e89114c (ag-7) | Its importContext/importScheme bodies predate #3200, so its rules were ported into #3200's code: importContext() gives a node without usable permissions read permissions (importedNodePermissions(), warning), importScheme() runs ContextNodeInput::toPermissions() on node permissions before resolving, and a scheme node without permissions is passed to update() without the key. Its provider test ported to the new signature; #3200's test expecting such a node to get 0 dropped. Repair step FixApplicationNodesWithoutPermissions and info.xml 3.0.0-dev.5 came in clean |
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
| feat/3350/1-relation-delete-behaviour | conflict (re-tried on 8e89114c by ag-7, aborted) | 148 commits not on proto/base (it brings SeedCoreFormats, json-logic-js and the rest of its stack). 9 hunks: info.xml post-migration (keep both steps + its install step), package.json (keep gridstack and json-logic-js, regenerate lock), UserDeletedListener (main's deleteApplications()/deleteTables() rewrite vs its TableDeleteRelationMode::UnlinkOnly: pass UnlinkOnly inside main's deleteTables()), RowService delete (main's view/table security block vs its findViewToDeleteIn() extraction: keep main's checks, note canDeleteRowsByViewId now takes the user id), add/add UserDeletedListenerTest, TablesMigratorTest. ag-7 2nd try: listener resolves cleanly (main's helpers, UnlinkOnly passed in deleteTables()); RowService::delete does NOT: the branch splits it into findViewToDeleteIn()/assertCanDeleteDirectly() and git's auto-merged result loses main's activityManager->snapshotRowVisibility(), the delete notification and rowVisibility->forget() around the delete. Rebuild delete() from main's body and call the branch's relation-delete step from it, then check the delete activity/notification tests |
| feat/3347/2-relation-extend | merged 9cc15bf7f | clean |
| feat/3207/search-index | merged 458d4888 (ag-8) | 20 hunks: Application keeps SearchIndexListener + SystemTagDeletedListener, ManagerEvent + UserChangedEvent (BeforeUserDeletedEvent unused, dropped). RowOCSController: main's relation sort doc + its search doc. Row2Mapper: ctor viewMapper, permissionsService, searchIndexMapper; both sides added the same findByIds(), one kept. RowQueryResolver: RowListCriteria has search ?RowSearch and extendColumnIds; matchesNothing is its rule (search given, nothing searchable), extendColumnIds from main; resolveExtension() plus buildIndexSearch()/buildSearchWithoutIndex(). RowService: ctor TagService then SearchIndexService; findPage resolves search tokens, then assertTagFiltersCanBeSeen(). TablesMigrator: menuService then jobList, ReindexTableJob after import next to the tag cells. 7 tests: both mocks in ctor order. info.xml 3.0.0-dev.7 (its Version3000Date20261215011800). php -l clean on every touched PHP file; tests not run |
| feat/3206/2-tag-column-ui | merged 9f65deda (ag-8) | Application: kept its ManagerEvent import (SystemTagDeletedListener), dropped BeforeUserDeletedEvent (main's listener rewrite no longer uses it). Row2Mapper sort: tag columns sort by visible tag name (its branch), relation columns by label (main), else max(value). TablesMigrator: its exportTagCells()/importTagCells() plus main's importViews() docblock. info.xml 3.0.0-dev.6 (its Version3000Date20261215011600 migration). php -l clean; tests not run; openapi auto-merged, regenerate in step 5 |

Most conflicts share one root: the ContextService/ContextScheme import code that #3200 rewrote. Next run: resolve #3201 first (the pattern then carries to #3202, #3203, #3482 and the 3094/3351 branches), then the row-layer branches (3093, 3207, 3206, 3350), regenerating openapi.json/openapi.ts rather than hand-merging them.

## Unit tests (ag-7, 2026-12-17, on 8e89114c)
Run on a throwaway SQLite Nextcloud 35 (server tests/ from nextcloud/server stable35), TEST_MODE=local, scoped vendor built with php-scoper:
- tests/unit/Service/ContextServiceTest.php: OK (81 tests)
- tests/unit/Controller/ContextControllerTest.php: OK (5), ContextControllerNodeInputTest.php: OK (6)
- DB-backed tests (MenuServiceTest, ContextPagesRoundTripTest, EntityVirtualPropertiesTest) not conclusive here: the test bootstrap's migrations fail with 'no such table: oc_tables_shares' because the app was never installed on that instance (occ app:enable tables first, step 5).
Next: the fork branches (3093, 3094/1+2, aggregation/3, 3351, 3350/1, 3207, 3206/2); then step 5 (composer run openapi, the full suite with the app installed, psalm, npm build/lint).
