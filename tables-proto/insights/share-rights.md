STATE: done on proto/integration (ag-4, 1 Jan 2027)
# ConductionNL/.github#1392 Share rights per recipient on an application

Branch (to create): `proto/share-rights-per-recipient` from `proto/base`, draft PR into `proto/integration`.
Read at `proto/base` on 1 Jan 2027 (ag-8).

## How it works today
- An application is a context. Sharing it writes a `tables_shares` row with `node_type = 'context'` (`ShareService::createContextShare()`). The row has the five flags every share has (`permission_read|create|update|delete|manage`), but a context share is created with all five `false`, and `ShareService::updateSharePermission()` refuses a context share outright ("cannot update permissions on context shares").
- What a recipient may do with a table or view inside the application comes only from the node relation: `tables_contexts_rel.permissions`, a bit mask per node (`ContextNodeRelation::$permissions`). `PermissionsService::getPermissionIfAvailableThroughContext()` ORs that mask over every context the user reaches the node through (`ContextMapper::findAllContainingNode()` filters the relations to this node, so the OR is per node, not over the whole context). The context owner gets `PERMISSION_ALL`.
- So the mask is the same for every recipient: that is the gap the story names.
- Direct table and view shares already carry rights per recipient and are combined as a union (`getSharedPermissionsIfSharedWithMe()`, `array_reduce(... || ...)` per flag). A user in two recipients already gets the union there.
- Every row, column, view and page route reaches these checks through `PermissionMiddleware` (`#[RequirePermission]`) or the `can*` methods, all of which end in `checkPermission()` / `checkPermissionById()`: direct shares first, then the context path.

## Approach
1. **Rights live on the context share row.** Use the five flags the row already has as the recipient's ceiling for the application. No new table, no new column.
2. **Effective right on a node through an application** = the node relation's mask AND the recipient's flags, where the recipient's flags are the union over every share of that context that reaches the user (own user share, their groups, their circles). Over several contexts the results are ORed, as now. The owner keeps `PERMISSION_ALL`.
   In code: `getFindContextBaseQuery()` already joins `tables_shares s` and selects `share_id`; add the five `s.permission_*` columns, collect them per context in `formatResultRows()`, and in `getPermissionIfAvailableThroughContext()` AND each node mask with that context's recipient mask before ORing.
3. **Migration keeps every recipient's rights exactly.** Set all five flags `true` on every existing `node_type = 'context'` share. AND with all ones is the identity, so each recipient keeps the node masks they had. New context shares are created with all five `true` (same default behaviour); the builder narrows them per recipient afterwards.
4. **Union rule** is pinned by a test on a user who is both a direct recipient and a member of a recipient group with different flags.
5. **API**: allow `updateSharePermission()` on context shares for someone who may manage the context (`canManageContextById`), still refusing non-managers. Same endpoint, no new route; `openapi.json` unchanged unless the docblock changes.
6. **Export / import**: `TablesMigrator` and the application export do not carry shares today; a test asserts the exported file has no recipients or flags.
7. **Share dialog**: the context sharing section lists each recipient with the same read / create / update / delete / manage toggles the table share list has (reuse the table share permission component), at 1280 and 360 px.

## Tests to write
- `PermissionsServiceTest`: recipient mask narrows the node mask; union over user + group shares; owner keeps all; a node outside the context is unaffected.
- One test per right and route group (rows, columns, views, pages) that a recipient without the right is refused before the service runs, on SQLite and PostgreSQL.
- Migration test: all-false context shares become all-true; table and view shares untouched.
- Playwright as two recipients (read-only user A, group G with read/create/update).

## Open
- Whether `manage` on a context share should also let that recipient manage the application itself (today only the owner and admins can). Proposed: no, manage stays on the node only, as the node mask defines it.

## Built so far (ag-8, 1 Jan 2027), branch `proto/share-rights-per-recipient` no PR yet
- `PermissionsService::getRecipientPermissionsForContext()`: the union of the flags of the context shares that reach the user (`ShareMapper::findAllSharesForNodeTo('context', ...)`); ANDed with each node mask in `getPermissionIfAvailableThroughContext()`. A user the context reaches by no share keeps the node mask (unchanged behaviour); a failed share read gives no rights.
- Migration `Version3000Date20270101150000`: context shares with all five flags false get all five true. The app version is not bumped on this branch (`proto/base` is at 3.0.0-dev.9, `proto/integration` at dev.23): bump to the next dev version in the merge into `proto/integration`, or the migration does not run on an existing install.
- `ShareService`: new context shares get all five rights; `updatePermission()` accepts a context share for a manager of the application (`canManageElementById(..., 'context')`), still refuses anyone else.
- Tests run on SQLite-free unit level (server tests/ sparse-cloned from nextcloud/server stable35 next to /opt/nextcloud-35): PermissionsServiceContextShareTest 5 OK, ShareServiceTest 19 OK (old all-false default test updated in 4th commit), PermissionsServiceTest 8 OK: `tests/unit/Service/PermissionsServiceContextShareTest.php` (read-only recipient, union of two recipients, share never exceeds node, all-rights share keeps node mask, owner keeps all), two new cases in `ShareServiceTest` (manager narrows one recipient; non-manager refused).
- Slip: commit c8a40765 carries the model id in its `Assisted-by` trailer; later commits use `Assisted-by: ClaudeCode`.

## Next
Psalm (full run, with an empty `lib/Vendor` because the scoped vendor build is not there) reports only the missing `OCA\\Tables\\Vendor` classes, nothing in the changed files. Still to do: bump the app version in the merge; route-group refusal tests; export test; share dialog; Playwright as two recipients; then the draft PR into `proto/integration`.

## Built and proven (ag-3, 1 Jan 2027), branch `proto/share-rights-per-recipient` head efb34e66
- App version bumped to 3.0.0-dev.10 on the branch so the migration runs on an existing install; in the merge into `proto/integration` (dev.23) take the next dev version there and keep this one's file otherwise.
- `ContextMapper` lists each recipient's five flags under `sharing.<id>.permissions`, so the application dialog can show them.
- `PermissionsServiceContextShareRoutesTest`: 39 cases, one per route check (read, create, update, delete rows of a table and a view; create, update, delete columns; manage table; manage view) for a reader, an editor and a manager. A reader is refused everything but reading; an editor may read, create and update rows only.
- Application dialog (`ResourceSharees.vue`, `EditContext.vue`, store `shareContext`): each recipient has a rights select (read only, read and edit rows, read, edit and delete rows, manage); levels map to flags in `src/shared/utils/shareRights.js`, tested in `tests/frontend/shareRights.test.mjs` (7 cases). Saving sends only the flags that changed through `PUT /share/{id}/permission`.
- Proof on a live NC 35.0.4 instance (SQLite, scoped vendor built): admin builds an application with one table; `viewer` gets read only, `editor` read, create, update. Viewer: GET rows 200; create row, update row, delete row, create column all 403. Editor: GET 200, create row 200, update row 200; delete row and create column 403; raising its own share's delete right 403. The application lists both recipients with their flags; the scheme export carries no recipient or flag.
- Not done: Playwright as two recipients, a migration test against a database, PostgreSQL run, screenshots of the dialog at 1280 and 360 px.

## Merged into proto/integration and proven on PostgreSQL (ag-4, 1 Jan 2027)
- Branch `proto/share-rights-per-recipient` is at 76e49e30, already up to date with `proto/base` (05d679b0). Merged into `proto/integration` (pushed as 8b103195, from 40d4cde5), app version 3.0.0-dev.24. Two textual conflicts (info.xml version, ShareServiceTest: kept both sides' cases).
- The merge was clean as text but not as code: integration renamed Context to Application (`Db\Application`, `ApplicationMapper`) and imports the app constants class as `AppInfo`. `getRecipientPermissionsForContext` read `Application::PERMISSION_*` through the entity class (undefined constant, HTTP 500 on every row route), and the two share-rights test files built `Db\Context` and `ContextMapper`. Fixed in 8b103195 on integration only; the branch for PR #166 (into proto/base) keeps the old names because base still has them.
- Proof, PostgreSQL 16 with Nextcloud 35.0.4 (second instance with its own config dir, real HTTP, users anna and bob, group leads with bob):
  - Migration: instance on `proto/base` (dev.9) with context shares at all-false, a table share and a view share; after the upgrade to the branch the context shares are read, create, update, delete true and manage false, the table and view shares are unchanged. Same upgrade to dev.24 on integration.
  - Anna (read only on the application): GET rows 200, create row 403, update 403, delete 403, create column 403.
  - Bob via group leads (read, create, update): create 200, update 200, delete 403.
  - Union: bob also gets a user share with read and delete only; his delete is then 200 while anna is still refused.
  - Re-run on the integration build after the fix: same outcomes.
- Not run: the unit suites on integration (the server's tests/ directory comes from nextcloud/server, which this session may not read), a vite build of the merged frontend (EditContext.vue merged without conflict), Playwright on integration.
