---
status: done
---
# self-folder-access-control Specification

## Purpose
Enforces a default-deny access check on every numeric `@self.folder` bind so an object is only attached to a Nextcloud folder when the acting user can actually read it. Any unreadable, non-existent, file, or trashed target — or any inability to confirm readability — aborts the save with a `FolderAccessDeniedException` mapped to HTTP 403 and an audit-trail entry, while empty or legacy non-numeric folder values preserve the existing auto-create behaviour for cron and seed paths.

## Requirements
### Requirement: Default-deny invariant for `@self.folder` binds

Every non-empty numeric `@self.folder` write SHALL be denied by default unless an explicit positive read-access check passes. There is no "unknown / fail-open" state: any condition that prevents the system from confirming readability for the acting user (lookup miss, exception during resolution, ambiguous mount state) MUST result in `FolderAccessDeniedException`. This invariant exists so that future refactors of the access-control helper have a clear north-star: anything that doesn't end in "and `isReadable()` returned `true` for this user" is a denial.

#### Scenario: Unknown failure mode in resolution path defaults to denial
- **GIVEN** a future refactor introduces a new failure mode in `assertFolderIsAccessible()` (e.g. a new exception type from `Folder::isReadable()`)
- **WHEN** the helper encounters that failure
- **THEN** the bind MUST be denied (translated to `FolderAccessDeniedException`)
- **AND** the bind MUST NOT silently auto-create or proceed
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by ObjectServiceFolderRevalidationTest::testAnErrorInsideTheFolderCheckRefusesTheSave and FolderManagementHandlerFolderBindGoldenTest::testLookupErrorIsRefusedWithTheCause

### Requirement: Definition of "self"

The implementation MUST resolve "self" — the actor whose access governs the bind — using the following precedence, in order:

1. The `IUser` explicitly passed to `FolderManagementHandler::createObjectFolderById()` via the `?IUser $currentUser` parameter, **if non-null**;
2. Otherwise, the session user retrieved via `IUserSession::getUser()`, **if non-null**;
3. Otherwise, no user is present and the bind MUST be denied (an unauthenticated context cannot pass the read-access check).

"Self" is **never** the owner of the register, the owner of the object being saved, or any other implied identity. The check governs whether the actor performing the save has read access to the requested folder — nothing else.

#### Scenario: Explicit IUser argument overrides session user
- **GIVEN** the session user is `alice` and `bob` is passed as the explicit `$currentUser`, where `bob` has read access to folder `42` and `alice` does not
- **WHEN** `createObjectFolderById($objectEntity, $bob)` runs
- **THEN** the bind succeeds because `bob`'s access is checked, not `alice`'s
- @e2e exclude service-level actor precedence with no screen; asserted by SaveObjectSelfFolderGoldenTest::testAReadableFolderIdIsBoundForTheActingUser and ObjectServiceFolderRevalidationTest::testANumericBindingIsCheckedForTheActingUser

#### Scenario: No user in context denies the bind
- **GIVEN** no `IUser` is passed and `IUserSession::getUser()` returns `null` (e.g. an unauthenticated job that nonetheless has `@self.folder` set to a numeric ID)
- **WHEN** `createObjectFolderById()` runs
- **THEN** `FolderAccessDeniedException` is thrown
- **AND** no folder is auto-created
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\File\FolderManagementHandlerAccessControlTest::testNoActingUserDenies

### Requirement: `@self.folder` writes require read access to the target folder

When an object is saved with a non-empty, numeric value for `@self.folder` (or the equivalent post-hydration `ObjectEntity::getFolder()`), the system SHALL verify that the acting user can read the Nextcloud folder identified by that node ID before the object is associated with the folder. "Can read" is defined as: the folder is reachable via the acting user's user-folder mount AND `Folder::isReadable()` returns `true`. If either check fails, the system SHALL abort the save with `FolderAccessDeniedException`; it SHALL NOT fall back to creating a new folder and SHALL NOT bind the object to the requested folder.

#### Scenario: Binding to a folder the user can read succeeds
- **GIVEN** user `alice` has read access to folder node `42` (owned by her, or shared with her with read permissions)
- **WHEN** `alice` POSTs an object with `@self.folder: "42"`
- **THEN** the save succeeds, the stored object's `folder` equals `"42"`, and `createObjectFolderById()` returns the existing folder without creating a new one
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by SaveObjectSelfFolderGoldenTest::testAReadableFolderIdIsBoundForTheActingUser and FolderManagementHandlerFolderBindGoldenTest::testReadableFolderIsAllowedWithoutAudit

#### Scenario: Binding to a folder the user cannot read fails with 403
- **GIVEN** user `alice` has no access to folder node `99` (owned by `bob`, not shared with `alice`)
- **WHEN** `alice` POSTs an object with `@self.folder: "99"`
- **THEN** the HTTP response is 403, the response body identifies the error as a folder-access denial, and no object is persisted
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by SaveObjectSelfFolderGoldenTest::testAnUnreadableFolderIsRefused and ObjectsControllerTest::testCreateReturns403WithStructuredBodyOnFolderAccessDenied

#### Scenario: Binding to a non-existent folder ID fails with 403
- **GIVEN** node ID `999999` does not exist in the Nextcloud filesystem
- **WHEN** any user POSTs an object with `@self.folder: "999999"`
- **THEN** the HTTP response is 403, no folder is created, and no object is persisted
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by FolderManagementHandlerFolderBindGoldenTest::testLookupErrorIsRefusedWithTheCause and ObjectServiceFolderRevalidationTest::testALookupErrorRefusesTheSave

#### Scenario: Binding to a file (not a folder) fails with 403
- **GIVEN** node `51` exists but is a file, not a folder
- **WHEN** any user POSTs an object with `@self.folder: "51"`
- **THEN** the HTTP response is 403 and no object is persisted
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by SaveObjectSelfFolderGoldenTest::testAFileIdIsRefused and FolderManagementHandlerFolderBindGoldenTest::testFileIsRefused

#### Scenario: Binding to a trashed / deleted folder fails with 403
- **GIVEN** folder `77` was readable yesterday but has since been moved to the user's trash
- **WHEN** the user POSTs an object with `@self.folder: "77"`
- **THEN** the save fails with `FolderAccessDeniedException` mapped to HTTP 403
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; a trashed folder is outside the user's mount; asserted by SaveObjectSelfFolderGoldenTest::testAFolderOutsideTheUsersMountIsRefusedAndNotBound and FolderManagementHandlerFolderBindGoldenTest::testFolderOutsideTheMountIsRefused

### Requirement: Empty and legacy non-numeric folder values preserve auto-create behaviour

When `ObjectEntity::getFolder()` is empty OR is a non-numeric string (legacy path-style value), the system SHALL NOT run the access check and SHALL continue through the existing auto-create path — creating a fresh folder under the register folder. This preserves compatibility with legacy installations and with the default flow where no `@self.folder` is supplied.

#### Scenario: Save without @self.folder auto-creates a folder
- **WHEN** a user POSTs an object without setting `@self.folder`
- **THEN** the system creates a new folder under the register folder, stores its node ID on the entity, and the save succeeds
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by phpunit:Service\File\FolderManagementHandlerFolderBindGoldenTest::testAutoCreateRecordsTheFolderAgainstTheValueRead with data set "no folder yet" (the folder is made under the register folder, its id 123 is recorded and set on the object, no access check or audit runs, and the folder is returned)

#### Scenario: Legacy non-numeric folder string falls through to auto-create
- **GIVEN** an entity with `folder = "legacy/path/string"` (non-numeric)
- **WHEN** the save pipeline invokes `createObjectFolderById()`
- **THEN** no access check runs, a new folder is auto-created, the legacy string is replaced with the new numeric node ID, and no exception is thrown
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by SaveObjectSelfFolderGoldenTest::testASignedOrFractionalValueIsNotTreatedAsAnId and FolderManagementHandlerFolderBindGoldenTest::testAutoCreateRecordsTheFolderAgainstTheValueRead

### Requirement: `FolderAccessDeniedException` is the canonical denial signal

The system SHALL define a new exception class `FolderAccessDeniedException` in `lib/Exception/` that extends `\Exception`. Every denial path defined in the preceding requirement — unreadable folder, non-existent node, file instead of folder, trashed folder — SHALL throw this exception and no other. Controllers and services calling the save pipeline SHALL catch `FolderAccessDeniedException` specifically (not generic `\Exception`) and map it to HTTP 403 with a minimal structured error body: `{ "error": "folder_access_denied" }`. The response body SHALL NOT include the attempted folder ID — echoing it would constitute an enumeration oracle distinguishing "exists but inaccessible" from "does not exist" purely by response shape; the caller already knows which ID they sent, and the attempted ID is recorded server-side in the audit trail.

The HTTP status code SHALL be exposed as a class constant `FolderAccessDeniedException::HTTP_STATUS = 403`. Controllers SHALL use this constant for the HTTP mapping. The exception's `code` value (`Exception::getCode()`) SHALL NOT be used to convey HTTP-status semantics — `getCode()` defaults to `0` and is reserved for application-level error codes, not HTTP statuses.

#### Scenario: Exception class exists and extends `\Exception`
- **WHEN** the codebase is analysed
- **THEN** `OCA\OpenRegister\Exception\FolderAccessDeniedException` exists, extends `\Exception`, and is the parent class (no deeper hierarchy)
- **AND** `FolderAccessDeniedException::HTTP_STATUS` is defined as the integer `403`
- @e2e exclude covered by tests/Unit/Exception/FolderAccessDeniedExceptionTest.php::testExtendsExceptionDirectly and ::testCarriesAttemptedFolderId (phpunit)

#### Scenario: Controller returns HTTP 403 with minimal structured body
- **GIVEN** any save path (`create`, `update`, or `postPatch`) throws `FolderAccessDeniedException`
- **WHEN** the HTTP controller returns its response
- **THEN** the status is 403
- **AND** the body contains `error: "folder_access_denied"`
- **AND** the body MUST NOT contain the attempted folder ID under a `folder` key or any other key
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by ObjectsControllerTest::testCreateReturns403WithStructuredBodyOnFolderAccessDenied, ::testUpdateReturns403WithStructuredBodyOnFolderAccessDenied and ::testPostPatchReturns403WithStructuredBodyOnFolderAccessDenied

### Requirement: Denial produces an audit-trail entry

On every `FolderAccessDeniedException` thrown from `createObjectFolderById()`, the system SHALL write an audit-trail entry with `action: "folder_access_denied"`, the actor user ID (or `"system"` when no session user is present), the requested folder ID, and the timestamp — BEFORE propagating the exception. If the audit-trail write itself fails, the failure SHALL be logged at warning level and the original exception SHALL still be thrown (audit is best-effort; denial is authoritative).

#### Scenario: Denial creates audit-trail entry
- **WHEN** `alice` triggers a denial by requesting cross-tenant folder `99`
- **THEN** `AuditTrailMapper::findByAction("folder_access_denied")` returns at least one entry with actor `alice`, folder `99`, and a timestamp within the last few seconds of the attempt
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by FolderAccessDenialTest::testRecordsTheDeniedFolderUnderTheActingUserAndTheObjectScope

#### Scenario: Audit-write failure does not swallow denial
- **GIVEN** the audit-trail mapper is temporarily failing
- **WHEN** a denial occurs
- **THEN** `FolderAccessDeniedException` is still thrown, a warning is logged, and no object is persisted
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\File\FolderManagementHandlerAccessControlTest::testAuditFailureDoesNotSwallowDenial

### Requirement: System/cron contexts without a session user are unaffected when they do not set `@self.folder`

The access check SHALL only execute when `ObjectEntity::getFolder()` is non-empty and numeric. Code paths that do not set `@self.folder` (including all existing cron jobs and the `RegistersLoader` seed path, which resolves placeholder slugs to freshly-created folders before calling the save pipeline) SHALL continue to execute the existing auto-create behaviour with no new exception surface.

#### Scenario: Cron job without @self.folder is unaffected
- **GIVEN** `TransferCheckJob` creates an object through the save pipeline with no `@self.folder` set
- **WHEN** the job runs
- **THEN** auto-create runs, no access check is invoked, and no `FolderAccessDeniedException` is thrown
- @e2e exclude a background job has no screen; asserted by SaveObjectSelfFolderGoldenTest::testAnEmptyOrAbsentFolderLeavesTheStoredOne and FolderManagementHandlerFolderBindGoldenTest::testAutoCreateRecordsTheFolderAgainstTheValueRead

#### Scenario: System context explicitly passing IUser can bind
- **GIVEN** a service-layer caller invokes `createObjectFolderById($objectEntity, $currentUser)` with `$currentUser` being a user who has read access to the requested folder
- **WHEN** the method runs
- **THEN** the access check uses the passed-in `$currentUser` rather than the session user, and the bind succeeds
- @e2e exclude a system context has no screen; asserted by FolderManagementHandlerSystemContextTest::testSystemContextStillChecksTheFolder and ::testSystemContextResolvesTheAppPrincipal

### Requirement: `getNodeById()` retains root-folder fallback for non-binding callers

The change SHALL NOT modify `FolderManagementHandler::getNodeById()`'s existing user-folder → root-folder fallback behaviour for callers other than `createObjectFolderById()`. Anonymous / public file-retrieval paths continue to rely on the root-fallback. The binding path gains its own restrictive lookup helper `assertFolderIsAccessible()` (or equivalent private method) that deliberately does not use the root fallback.

#### Scenario: Non-binding file read still resolves via root fallback
- **GIVEN** an anonymous public download path calls `getNodeById($fileId)` for a file owned by another user
- **WHEN** the user-folder lookup returns empty
- **THEN** the root-folder fallback resolves the node and the download continues (unchanged pre-existing behaviour)
- @e2e exclude an anonymous file download of another user's node is a file-service path with no OpenRegister screen; asserted by FolderManagementHandlerFolderLookupGoldenTest::testANodeIsLookedUpInTheUserFolderThenTheRoot

#### Scenario: Binding path does not use root fallback
- **GIVEN** `alice` POSTs with `@self.folder: "<bob's-folder-id>"` where the folder is not mounted in `alice`'s user folder
- **WHEN** `createObjectFolderById()` attempts to resolve the ID
- **THEN** the lookup fails (user-folder miss, no fallback), and `FolderAccessDeniedException` is thrown
- @e2e exclude no screen: no editor sends @self.folder, it is an API field; asserted by FolderManagementHandlerFolderBindGoldenTest::testFolderOutsideTheMountIsRefused and SaveObjectSelfFolderGoldenTest::testAFolderOutsideTheUsersMountIsRefusedAndNotBound

#### Limitations

- **Check-to-bind TOCTOU window.** Access is verified via `Folder::isReadable()` immediately before the bind, but a small time-of-check-to-time-of-use gap exists between that check and the subsequent file writes. An admin revoking a share in the milliseconds between check and bind would leave the object attached to a folder the actor can no longer read. The window is small and Nextcloud's share API does not expose programmatic mid-request revocation, so this is accepted rather than mitigated. Within a single request, the per-request revalidation cache is reset at the entry of each top-level `saveObject` / `saveObjects` call, so cascade-induced folder moves/trashes are re-checked.

