# proto/base on ConductionNL/tables

Written by lane tables-proto-base. The tables-proto-w* lanes start when this file has a line `STATUS: ready`.

STATUS: in progress (not ready)

Branch `proto/base` on the fork, cut from nextcloud/tables main 135d1aa69 (#3516). Last push: 2026-12-17T11:41:25Z, ag-8, head 3ab8a98f.

| What | Sha | Result | Notes |
|---|---|---|---|
| nextcloud/tables#3138 | ca14a0425 | merged (7e71ecb9d) | clean |
| nextcloud/tables#3200 | 10dcb8b55 | merged (3ab8a98f1) | clean |
| nextcloud/tables#3201 | f7de3cc39 | not yet: conflict | lib/Service/ContextService.php, tests/unit/Service/ContextPagesRoundTripTest.php, ContextServiceTest.php, MenuServiceTest.php. #3200 rewrote the application import (importContext($context, $ownerId, $tableIds, $viewIds, $uuids), moved-user import) while #3201 still edits the older per-table import (importContext(Table $table, ...), new pageSkipReason()). Resolve by keeping #3200's signature and porting #3201's page rules (pageSkipReason: start or grid page, one start page) into it |
| nextcloud/tables#3202 | 9c4d405d7 | not yet: conflict | tests/unit/Service/ContextServiceTest.php (constructor mocks: #3200 builds TableMapper/ViewMapper inline, #3202 adds tableMapper/viewMapper/permissionsService properties and replaced services; viewMapper declared twice after a naive merge). Same root as #3201 |
| nextcloud/tables#3203 | fb6249f49 | not yet: conflict | lib/Service/ContextService.php, same root as #3201 |
| #3213-#3217, #3482, #3509, #3412, #3415, #3416, #3178, #3196, fork branches (step 3b) | | not started | |

Next run: `git fetch upstream pull/3201/head`, merge into proto/base and resolve as described, then 3202, 3203 and the rest of step 3. Checks (step 5) not run yet.
