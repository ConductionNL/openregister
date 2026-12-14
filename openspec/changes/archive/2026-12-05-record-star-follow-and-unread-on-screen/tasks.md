# Tasks: record-star-follow-and-unread-on-screen

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 11. -->

## 1. Cross-repo prerequisite

- [x] 1.1 nextcloud-vue ships `CnFollowToggle` with the notifications switch (`merge-follow-and-favourites`), `CnUnreadMarker`, the tab badge on `CnDetailPage`, and the `CnIndexPage` options for the follow column and the quick filters `watching`, `recent`, `unread` (design D-1). Bump `@conduction/nextcloud-vue` to that release.
  - Checked (or-12, 5 Dec): the pinned `^2.312.0-dev.12` exports `CnFollowToggle` (with the notifications switch) and `CnUnreadMarker`, and `CnIndexPage` takes `showFollowColumn`, `personalLenses` and `showUnreadRows`. The record page draws its tab badges itself (`ObjectDetails.vue`, task 2.3), since it is not a `CnDetailPage`.

## 1b. Backend: `manage` in `@self.can`

- [x] 1.2 `lib/Service/Object/RenderObject.php` `applyUpdateRightMarker`: add `manage` from `ObjectScopeResolver::admitsUnconditionally` with the caller's uid and groups, the object's owner and authorization, the same call `WatcherService::requireManage` makes (design D-6); `false` when the decision throws. Verify: `tests/Unit/Service/Object/RenderObjectCanMarkerTest.php` covers owner (true), admin (true), RBAC editor who is not owner (false, and `WatcherService::addWatcher` refuses the same caller), no extend (no `can`).
  - Built: `RenderObject::mayManage()` beside `update` in `setRightsMarker()`. The cases are in `tests/Unit/Service/Object/RenderObjectUpdateRightTest.php`, which already renders `@self.can` (owner, admin, owning group true; non-owning editor false and refused by `WatcherService::addWatcher`; a decision that cannot be taken reads false; no extend, no `can`).
- [x] 1.3 Newman: `GET .../objects/{register}/{schema}/{id}?_extend=@self.can` as owner and as a non-owning editor; assert `manage` true and false, and that `PUT .../watchers/{userId}` agrees for both.
  - 2026-11-25: `tests/integration/openregister-object-manage-marker.postman_collection.json`, 21 requests and 26 assertions green on a sandbox Nextcloud 34 on MariaDB: the owner reads `can: {update: true, manage: true}` and sets a watcher (200); an editor in the schema's update group reads `{update: true, manage: false}` and is refused the same PUT (403); without the extend `@self` carries no `can`.

## 2. Record page (`src/views/object/ObjectDetails.vue`)

- [x] 2.1 The detail read asks for `_extend=@self.can`. `CnFollowToggle` in the header beside the title, optimistic with revert (D-2); the no-notification tooltip of D-4 from the schema's notification rules. Verify: `ObjectDetails.spec.js` toggles follow and notifications and reverts on a failing request.
  - Partly built (second pass): `CnFollowToggle` (already in `@conduction/nextcloud-vue` 2.180.0, which `package.json` allows) sits in the header with `@self.watching`, `watchNotify`, `watcherCount` and `can.manage`; a failure shows the server's message, a 404 reloads the page; the deep-link detail read asks `_extend=@self.can`. The optimistic flip and revert live in the library component. Open: the D-4 tooltip (`notifies` from the schema's notification rules) and `_extend=@self.can` on reads that reach the page from the list.
  - Finished (fourth pass): the D-4 tooltip. `schemaNotifiesWatchers()` reads the schema's `x-openregister-notifications` (true when a rule lists `{"watchers": true}`), from the schema store when it holds that schema, else `GET /api/schemas/{id}`; an unreadable schema keeps the toggle's default. A record reached from a list row without `@self.can` is read once with `_extend=@self.can` (`fetchRecordCan()`), so the picker shows for those who may manage. Tests in `recordFollow.spec.js` and `ObjectDetails.follow.spec.js`.
- [x] 2.2 `PUT .../read-state` after the record renders, never on a failed load; "Mark as unread" in `NcActions` sends `DELETE .../read-state` (D-3). Verify: unit test on the load handler for the rendered and the failed case.
  - Built: `markReadAfterRender()` sends the PUT once per record after `$nextTick`, from `mounted`/`updated` only when the store holds a record (a failed load sets none); "Mark as unread" sends DELETE and clears the shown record, and stays on it when the server refuses. Helpers in `src/views/object/recordFollow.js`; tests in `ObjectDetails.follow.spec.js` and `recordFollow.spec.js`.
- [x] 2.3 Tab badges from `@self.unreadCounts` on Files and the tabs it names. Verify: unit test with a fixture carrying counts.
  - Built (third pass): `unreadBadges()` in `src/views/object/recordFollow.js` maps `@self.unreadCounts` onto the Files, Syncs, Emails (`emails` + `messages`), Events, Contacts and Deck tabs; a tab with no positive whole count shows no badge. `ObjectDetails.vue` puts an `NcCounterBubble` in each tab's title slot. Tests in `recordFollow.spec.js` and `ObjectDetails.follow.spec.js`.

## 3. Tables page (`src/views/search/SearchIndex.vue`)

- [x] 3.1 Turn on the `CnIndexPage` follow column, unread marker and the three quick filters; Recent disables the column sort (D-5). `tests/e2e/ci/record-star-follow-and-unread.spec.ts`: follow from the record page and find it under Following, switch its notifications off and still find it there, a colleague's change shows the record bold under Unread, opening it clears it, Mark as unread brings it back.
  - Partly built (fourth pass): `SearchIndex.vue` passes `personalLenses` (Following, Recent, Unread) and `showUnreadRows`; a lens tab maps to `_watching` / `_recent` / `_unread` on the search query from page 1 (`src/views/search/personalLensQuery.js`), and Recent clears the column sort (CnIndexPage disables sorting while it is on). Open: the follow column. CnIndexPage builds each row's follow call from its `register` prop as a string, and this page passes the register object there, so the column would call an address without a register; switching that prop to a string turns on other register-keyed behaviour of the page, which is its own change. The e2e spec needs a live instance.
  - Turned off again (or-12, 5 Dec, live check): with the follow column as the only declared column, `CnDataTable` stops deriving the schema's columns, so the table showed no data columns. Fixed in nextcloud-vue; the column goes back on once OpenRegister takes that release.
  - e2e (or-12, 5 Dec): `record-star-follow-and-unread.spec.ts` 4 passed on the sandbox. The box stays open for the follow column (nextcloud-vue#2847, waiting on its @dev release).
  - Follow column on (or-12, 5 Dec): the page now passes the register as its id string (`searchRegisterId`), so `SearchIndex.vue` sets `showFollowColumn`; `SearchIndex.followColumn.spec.js`. `tests/e2e/ci/record-star-follow-and-unread.spec.ts` written; it runs in the lane's testing pass.
  - Done (launchpad lane, overflow, 5 Dec): `SearchIndex.vue` sets `showFollowColumn` again, now that nextcloud-vue keeps the schema's columns beside a synthetic one (nextcloud-vue#2847). The e2e spec gained a table check (the followed record's row shows its own column and a follow toggle reading as followed) and marks the support note seen for its new reader, which otherwise covers the record page. Live on NC 34 + PostgreSQL 16 (php -S), on nextcloud-vue development 64d785d4: 5 passed. `SearchIndex.followColumn.spec.js` now asserts the column is on (jest 3 passed).
- [x] 3.2 Newman: the list with each lens and a page size returns correct totals (guards the screen's counts against a post-page filter).
  - or-12, 5 Dec: `tests/integration/openregister-personal-lens-totals.postman_collection.json`, registered as `personal-lens-totals` in `tests/newman/run-all.sh`; 36 requests, 47 assertions, 0 failed on a Nextcloud 34 + PostgreSQL 16 sandbox. Following with `_limit=2` answers total 3 and a full page, and every lens's paged total equals what its whole list holds; Recent lists a record after an audited read, Unread after a colleague's change.

## 4. Close

- [x] 4.1 `docs/`: "Follow and catch up on records".
  - Built: `docs/features/follow-and-catch-up.md`, listed in `docs/features/README.md`.
- [x] 4.2 `@spec` tags on every touched method; `openspec validate record-star-follow-and-unread-on-screen --strict`.
  - or-12, 5 Dec: valid under `--strict` after the two long requirement texts were shortened and the D-4 sentence became its own scenario.
- [x] 4.3 Set rows `rec-favourites`, `rec-follow` and `rec-unread` to built once 3.1 passes.
  - launchpad lane, 5 Dec: `openspec/parity/capabilities.json` rows `rec-favourites`, `rec-follow` and `rec-unread` read `openregister: yes`, `built.state: built`, with the screens and the e2e as evidence.
