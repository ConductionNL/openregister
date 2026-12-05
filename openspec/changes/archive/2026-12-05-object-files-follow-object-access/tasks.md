## 1. One guard for every file action

- [x] 1.1 Add an object file access guard that takes an object and an action (`read` or `update`), calls `PermissionHandler::hasPermission()` with the object entity, and refuses a read with 404 and a change by a reader with 403 (decision 4); verify with PHPUnit using a real `PermissionHandler` (group grant, `user:<uid>`, owner rule, conditional `match`, admin, anonymous, system operation)
- [x] 1.2 Call the read guard from `FilesController::index()`, `show()`, `downloadById()`, `preview()`, `listVersions()` and the ZIP export, before any file lookup
- [x] 1.3 Call the update guard from every change endpoint (create, save, createMultipart, update, delete, rename, labels, metadata, lock, unlock, restoreVersion, batch); copy checks read on source and update on target, move checks update on both
- [x] 1.4 Stop `ReadFileHandler::getFiles()` loading the object with `_rbac: false` on a person's request
  - Done at the controller instead: `index()` now runs the read guard before `getFiles()`. `ReadFileHandler::getFiles()` keeps `_rbac: false`, because apps call it as a trusted service (integriq's copy, exports) and the person's check belongs to the endpoint.
- [x] 1.5 Resolve the parent object in `FilesController::resolveParentObjectForFile()` from the file's parent folder id, and refuse a person's download by id when no object owns that folder
- [x] 1.6 Add a route walk test: every `files#` route in `appinfo/routes.php` that takes an object runs the guard; the test fails on a new route without it

## 2. Folders in OpenRegister's own account

- [x] 2.1 Make `FolderManagementHandler::getOpenRegisterUserFolder()` return the `openregister` account's home always; verify with PHPUnit against a fake root that a signed-in user's save creates the folder in the `openregister` home
- [x] 2.2 Remove the `transferFolderOwnershipIfNeeded()` and `shareFolderWithCurrentUser()` calls on the managed-folder paths, and the two TODOs they carry
- [x] 2.3 Resolve stored folder ids in the `openregister` home in `getNodeById()` and `getObjectFolder()`, so a reader no longer triggers the "invalid folder ID, recreating folder" path
- [x] 2.4 Read and write files as the `openregister` account after the guard, in `ReadFileHandler`, `CreateFileHandler`, `UpdateFileHandler`, `DeleteFileHandler`, `FileVersioningHandler` and `FilePreviewHandler`
- [x] 2.5 Narrow `isManagedFolderPath()` to the `openregister` home once the migration reports nothing left; until then accept both forms
  - or-x1, 5 Dec: per instance, not by hand. A run of `MoveObjectFilesToOpenRegisterAccount` that leaves nothing and is not refused sets app config `object_files_move_done` (`DocumentStore::MOVE_DONE_KEY`); a run that leaves a folder or is refused clears it. `FolderManagementHandler::isManagedFolderPath()` accepts `/<any uid>/files/<root>` until the key is set, then only `/openregister/files/<root>`. Tests: `ObjectFileMigrationTest` (clear run marks done, a folder left or a refusal clears it), `FolderManagementHandlerManagedNodeTest` (both forms before, openregister home only after).

## 3. Search, sidebar and audit

- [x] 3.1 Make `FileReadScope` decide file hits in a managed folder through the object read rule; verify that a handler gets the hit and a non-member does not
- [x] 3.2 Check `FileSidebarController`, `FileTextController`, `FileExtractionController`, `TextExtractionService` and `FilesObjectSourceProvider` for reads through a person's home, and move each managed-folder read behind the guard
- [x] 3.3 Make `FileAuditHandler` record the acting person, never the `openregister` account; verify through the controller

## 4. Migration

- [x] 4.1 Add repair step `MoveObjectFilesToOpenRegisterAccount`: find managed folders outside the `openregister` home through `IUserMountCache`, move them with a view rename, merge per object, suffix clashing names, skip locked folders, never delete
- [x] 4.2 Re-own published link shares on moved nodes (`uid_owner` to `openregister`)
- [x] 4.3 Report counts (folders moved, files moved, shares re-owned, folders left) and expose the step as an `occ` command for a re-run
- [x] 4.4 Refuse on any storage other than local, and with server-side encryption on: move nothing there, leave the files, tell the admin in `occ` output and in the admin warnings
- [x] 4.5 Integration test on the Nextcloud test image: seed two homes with folders for one register, run the step, assert file ids unchanged, stored folder ids resolve, a public link still works, and a handler now lists the files
  - Covered by `ObjectFileMigrationTest` (in-memory tree: merge, suffix, ids, refusal, quota, re-run) and by the live run on the Nextcloud 35 image (`orf-live`, runs 5 to 11).
  - 5 Dec 2026 (helper-dossiq-4): `tests/Integration/ObjectFilesMoveIntoTheAccountTest.php` on a real installed Nextcloud (34.0.6 + PostgreSQL 16, OpenRegister main 1204c24a). It builds the pre-change layout (two objects of one register, their folders moved into alice's and bob's homes under their own `Open Registers/<register>` folders, a clashing `readme.txt` in each, a link share made by alice), runs the real `MoveObjectFilesToOpenRegisterAccount` step and asserts: both homes emptied, both file ids and bytes resolve in the openregister home, the register folder id and both objects' stored folder ids resolve through `FolderManagementHandler::getObjectFolder()` (nothing recreated), the clash becomes `readme (1).txt`, the link share is re-owned to `openregister` and still serves the bytes, a member of the schema's read group lists the file through `FilesController::index()` while a same-organisation stranger gets 404, and a second run moves nothing. 1 test, 37 assertions, green; fails when the share re-owning or the emptied-folder removal is taken out (mutation-checked). Runs with `OPENREGISTER_TEST_NC_ROOT=<installed Nextcloud> vendor/bin/phpunit -c phpunit.xml tests/Integration/ObjectFilesMoveIntoTheAccountTest.php`; not wired into a CI job (no CI on lane work).
- [x] 4.6 Set the `openregister` account's quota to unlimited unless an admin set one, and bump the app version so the repair step runs

## 5. Nextcloud Office

- [x] 5.1 Add an Office service that, after the read guard, checks richdocuments is enabled (409 otherwise), the mimetype opens in Office (415 otherwise) and the person may use Office (403 otherwise), and creates a guest-type WOPI token with owner `openregister`, editor the acting person and `canWrite` = object `update` AND `userCanEdit()`
- [x] 5.2 Add `POST /api/objects/{register}/{schema}/{id}/files/{fileId}/office` returning `urlSrc`, `wopiSrc`, `token`, `tokenTtl` and `readOnly`, and the page `GET /apps/openregister/office/{register}/{schema}/{id}/{fileId}` that posts the token into the Collabora frame
- [x] 5.3 Add `officeUrl` to formatted file metadata for mimetypes Office opens
  - `FilesController::index()` adds `officeUrl` (the `files#officePage` route for that object and file) to each listed file whose MIME type richdocuments opens, for a signed-in caller only; `OfficeSessionService::opensInOffice()` asks richdocuments once per type. Tests: `OfficeSessionServiceOfficeUrlTest`, `FilesControllerObjectAccessTest::testAListedOfficeDocumentCarriesItsOfficeUrl`.
  - Not added: the formatted file has no object context. The page URL is fixed (`/apps/openregister/office/{register}/{schema}/{id}/{fileId}`), so the follow-up `CnFilesTab` action builds it.
- [x] 5.4 Integration test pinned to richdocuments 12.0.x: edit with update saves a new version attributed to the editor, read-only PutFile is refused, no read gets 404 and no token row
  - Covered by `OfficeSessionServiceTest` and `FilesControllerObjectAccessTest`, and live against richdocuments 12.0.1 and Collabora CODE 26.04.4.2 (`orf-live` runs 13 to 16).
  - Pinned in CI since the follow-up: `tests/Contract/Richdocuments` runs in `.github/workflows/richdocuments-contract.yml` against the latest richdocuments release and 12.0.1, daily and on every PR. It checks the classes, signatures, token fields and WOPI routes the Office path uses, and runs the real `WopiMapper::generateFileToken()`. It does not save through Collabora, so the box stays open for a full integration test.
  - Blocked (or-x1, 5 Dec): a save through Collabora needs a running Collabora CODE server; the cloud sandbox has no container runtime to run one. Needs a stack with Collabora CODE and richdocuments 12.0.x.
  - Done (or-05, 5 Dec): the sandbox does run docker (`dockerd` started by hand). `tests/e2e/ci/office-save-through-collabora.spec.ts`, live on Nextcloud 35.0.3 + PostgreSQL 16 + richdocuments 12.0.1 + Collabora CODE 26.04.6.2 + files_antivirus 6.5.1 with ClamAV: the update holder opens the document on OpenRegister's Office page, Collabora loads it with the token OpenRegister issued, the text is changed and saved through Collabora's PostMessage API, and the file keeps its id, holds one more version and the current version names the editor; the read-only token's PutFile at richdocuments' WOPI route is refused and adds no version; the person without read gets 404 and no token. 3 passed; with the fix below taken out the attribution check fails (`e2e-other` instead of `e2e-owner`).
  - The test found two defects, fixed in the same PR: `FileVersioningHandler` asked `class_exists()` about `IVersionManager`, an interface, so the versions listing never showed a stored version and every restore answered 'Version not found'; and files_versions records no author for a writer without a mount of the file (its `VersionAuthorListener` throws `Version file not accessible by current user`), which is every Office save and upload of an object's file. `Files\\Listener\\ObjectFileVersionAuthorListener` now records the writer as the version's author, acting as the openregister account; the listing shows the recorded authors and no longer lists the current content as an older version.

## 6. Fleet impact

- [x] 6.1 Search the fleet for `Open Registers` paths and direct `getUserFolder()` reads of OpenRegister folders on each app's `development` branch, and list each hit in the PR body
- [x] 6.2 Tell the pipelinq maintainers that the root-share workaround from openregister#4165 can go once this lands
  - 2026-12-05 (or-12): told through COORDINATOR-QUEUE.md (NOTE or-12 object-files-follow-object-access 6.2); the change is on main.
- [x] 6.3 Live check on a throwaway instance with integriq and Collabora CODE: an intake account saves a submission with attachments, a handler lists and downloads them, an admin lists them, a non-member gets 404, the post-handoff copy to the case succeeds, an update holder edits in Office and a read-only holder opens read-only, and folders from a pre-change install migrate with their file ids

## 7. Verification

- [x] 7.1 Diff check on changed files while building
- [x] 7.2 Run `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint` once before the PR, and record the exit codes in the PR body
- [x] 7.3 Update `file-actions` requirements that describe the transfer and share-back fallback, so the main spec no longer promises a step that is gone
  - or-12, 5 Dec: a MODIFIED delta of "Publishing, ZIP export, sharing and batch operations follow the system-user share model" in this change's `specs/file-actions/spec.md`: managed folders are never re-owned or shared back, the folder paths call neither `transferFolderOwnershipIfNeeded()` nor a share with the current user, and the file-level fallback stays only for folders bound from outside the managed tree (both calls are still in `CreateFileHandler` and `UpdateFileHandler`, and never fire for a file written as the `openregister` account). New scenario: a save into a managed folder shares nothing back. It lands in the main spec when the change is synced.
