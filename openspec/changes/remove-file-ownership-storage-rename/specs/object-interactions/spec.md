# object-interactions (delta)

## REMOVED Requirements

### Requirement: File Attachments on Objects

**Reason**: the listing repaired the ownership record with `FileMapper::setFileOwnership()`, which renamed the file's whole storage; that repair and the method are gone. The requirement returns below as "Object file attachments", whose listing only reads.

**Migration**: none for callers. The endpoints, the response shape and every other scenario are unchanged.

## ADDED Requirements

### Requirement: Object file attachments

The system SHALL provide file attachment operations as sub-resource endpoints under objects. Files MUST be stored in Nextcloud's filesystem via `OCP\Files\IRootFolder` and linked to OpenRegister objects. The system MUST support upload, download, listing, deletion, and publish/depublish operations. The listing operation MUST honour any positive user-supplied `_limit` parameter without imposing an upper cap (default 30, floor 1), MUST NOT fail when individual files are held under a Nextcloud file lock, and MUST include `locked` and optional `lock` metadata on every entry when the caller is authenticated. For unauthenticated callers the listing MUST NOT include `locked` or `lock` in any file entry.

(Previously: a listing that met a readable file not recorded as the user's own repaired the
ownership record with a direct write via `FileMapper::setFileOwnership()`, which renamed the
file's whole storage; that repair and the method are gone, and the listing only reads.)

#### Scenario: Upload a file to an object
- **GIVEN** an OpenRegister object with UUID `abc-123`
- **WHEN** a POST request is sent to `/api/objects/{register}/{schema}/abc-123/files` with a file payload
- **THEN** the file MUST be stored in the Nextcloud filesystem
- **AND** the file MUST be linked to the object
- **AND** the response MUST return HTTP 201 with the file metadata
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-file-transfer (a default run-all.sh domain; Newman API Test Suite green on main 51701139), requests 'upload: a text file on the object' (stored; title, type and size answered) and 'list: the object's files hold it' (linked to the object)}

#### Scenario: List files for an object (authenticated caller)
- **GIVEN** an authenticated user and object `abc-123` with 3 attached files
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the response MUST return all 3 files with metadata including `fileId`, `name`, `mimeType`, `size`, and `locked`
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: List files for an object (anonymous caller)
- **GIVEN** no authenticated session (`IUserSession::getUser()` returns `null`) and a publicly accessible object `abc-123` with 3 attached files
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the response MUST return all 3 files with metadata including `fileId`, `name`, `mimeType`, `size`
- **AND** NO file entry MUST include a `locked` field
- **AND** NO file entry MUST include a `lock` sub-object
- **AND** no call to `ILockManager::getLocks()` MUST be attempted for this request
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: List files honours user-supplied `_limit` without a ceiling
- **GIVEN** object `abc-123` has 500 attached files
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files?_limit=500&_page=1`
- **THEN** the response MUST return 500 file entries (not silently clamped to 100)
- **AND** the pagination envelope MUST report `limit: 500`
- @e2e exclude {the listing's pagination envelope, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testLimitHonoursLargeValueWithoutCeiling (_limit=500 is reported as limit 500, not clamped)}

#### Scenario: Large `_limit` values are honoured as-is
- **GIVEN** object `abc-123` has 2500 attached files
- **WHEN** a GET request is sent with `?_limit=5000`
- **THEN** the response MUST return all 2500 entries
- **AND** the pagination envelope MUST report `limit: 5000`
- **AND** the system MUST NOT apply any upper ceiling to the `_limit` value
- @e2e exclude {the listing's pagination envelope, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testLimitHonoursLargeValueWithoutCeiling (_limit=5000 is reported as limit 5000; no upper ceiling)}

#### Scenario: `_limit=0` or negative is clamped to 1
- **WHEN** a GET request is sent with `?_limit=0` or `?_limit=-10`
- **THEN** the response MUST return at least 1 entry (or 0 if no files exist) and the pagination envelope MUST report `limit: 1`
- @e2e exclude {the listing's pagination envelope, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testLimitZeroAndNegativeValuesClampToFloorOfOne (_limit=0 and _limit=-1 are reported as limit 1)}

#### Scenario: Missing `_limit` uses the default
- **WHEN** a GET request is sent with no `_limit` query parameter
- **THEN** the pagination envelope MUST report `limit: 30`
- @e2e exclude {the listing's pagination envelope, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testLimitDefaultsToThirtyWhenMissing (no _limit reports limit 30)}

#### Scenario: Listing is resilient to Nextcloud-locked files (authenticated caller)
- **GIVEN** an authenticated user and object `abc-123` with 5 attached files, one of which is held under a Nextcloud file lock by another user
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the response MUST return HTTP 200 with all 5 file entries
- **AND** the locked file's entry MUST have `locked: true` and a `lock` sub-object with `type`, `scope`, `owner`, `createdAt`, and optional `expiresAt`
- **AND** each unlocked file entry MUST have `locked: false` and no `lock` sub-object
- **AND** one structured log line at `info` level MUST be emitted per locked file, including `fileId`, `name`, and lock owner
- @e2e exclude {listing JSON for a server-set Nextcloud lock, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFilesResilientToLockedExceptionAuthenticated (a LockedException on one file keeps every entry, marks it locked: true and logs at info) and testFormatFileAuthenticatedWithUserLockReturnsLockEnvelope / testFormatFileAuthenticatedNoLocksReturnsLockedFalse (the lock sub-object, and locked: false without one)}

#### Scenario: Listing is resilient to Nextcloud-locked files (anonymous caller)
- **GIVEN** no authenticated session and a publicly accessible object `abc-123` with 5 attached files, one of which is held under a Nextcloud file lock
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the response MUST return HTTP 200 with all 5 file entries
- **AND** NO file entry MUST include `locked` or `lock`
- **AND** the locked file's entry MUST still be present in the result set (not silently elided)
- **AND** one structured log line at `info` level MUST still be emitted server-side per locked file, so operators retain traceability even when the field is hidden from the caller
- @e2e exclude {listing JSON for a server-set Nextcloud lock, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFilesResilientToLockedExceptionAnonymousOmitsLockFields (the locked file stays in the result without locked or lock fields, and an info line is still logged)}

#### Scenario: `lock.type` maps Nextcloud lock constants to string aliases
- **GIVEN** a file is locked with `ILock::TYPE_USER`
- **WHEN** the file is formatted in a listing response
- **THEN** `lock.type` MUST equal `"user"`
- **AND** `TYPE_APP` maps to `"app"`, `TYPE_TOKEN` maps to `"token"`
- **AND** `lock.scope` MUST be `"exclusive"` for `ILock::LOCK_EXCLUSIVE` and `"shared"` for `ILock::LOCK_SHARED`
- @e2e exclude {lock sub-object fields of the listing JSON, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFileAuthenticatedWithUserLockReturnsLockEnvelope (user, exclusive), testFormatFileAuthenticatedAppLockWithTimeoutComputesExpiresAt (app, shared) and testAFileLockedByATokenReportsTheTokenType (token)}

#### Scenario: `lock.expiresAt` is null when the lock has no timeout
- **GIVEN** a lock with `getTimeout()` returning `0` (no timeout)
- **WHEN** the file is formatted in a listing response
- **THEN** `lock.expiresAt` MUST be `null`
- **AND** `lock.createdAt` MUST still be an ISO 8601 string
- @e2e exclude {lock sub-object fields of the listing JSON, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFileAuthenticatedWithUserLockReturnsLockEnvelope (timeout 0 gives expiresAt null and createdAt as an ISO 8601 string)}

#### Scenario: Lock provider is not available
- **GIVEN** the `files_lock` app is disabled, `ILockManager::isLockProviderAvailable()` returns `false`, and the caller is authenticated
- **WHEN** any file is formatted in a listing response
- **THEN** each file entry MUST have `locked: false`
- **AND** no file entry MUST include a `lock` sub-object
- **AND** no call to `ILockManager::getLocks()` MUST be attempted
- @e2e exclude {listing JSON with files_lock disabled, no screen of its own; asserted by phpunit:Service\File\FileFormattingHandlerTest::testFormatFileAuthenticatedLockProviderUnavailableReturnsLockedFalse (locked: false, no lock sub-object, getLocks() never called)}

#### Scenario: Listing does not read file contents to probe ownership
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job (same exclusion as the main spec's copy of this scenario)
- **GIVEN** object `abc-123` has attached files of varying sizes (including a 2 GB file)
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files`
- **THEN** the access probe MUST use `$file->isReadable()` (a pure permission-bitmask check)
- **AND** the listing MUST NOT call `$file->getContent()` or otherwise read file bytes during formatting
- **AND** the listing MUST NOT acquire a shared lock on any file during formatting

#### Scenario: Listing never repairs ownership
- **GIVEN** the current user can read file 42 (bitmask allows `PERMISSION_READ`) but is not its owner (the file belongs to the `openregister` system user)
- **WHEN** the file is encountered during listing
- **THEN** the file MUST be listed as-is
- **AND** no write to `oc_storages` or `oc_mounts` MUST be made
- @e2e exclude {listing behaviour with no screen of its own; asserted by phpunit:Service\File\FileValidationHandlerTest::testCheckOwnershipReadableFileIsNoOp (a readable file owned by another user passes, the owner is never consulted, nothing is logged) and ::testOwnershipRepairMechanicsAreGone (no ownFile or setFileOwnership path exists, and nothing in lib/ writes the storages or mounts tables)}

#### Scenario: Download all files as archive
- **GIVEN** object `abc-123` has multiple attached files
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files/download`
- **THEN** all files MUST be returned as a downloadable archive
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-file-transfer (a default run-all.sh domain; Newman API Test Suite green on main 51701139), request 'download: the object's files as one archive' (200, application/zip, PK signature)}

#### Scenario: Publish a file for public access
- **GIVEN** a file with ID 42 is attached to object `abc-123`
- **WHEN** a POST request is sent to `/api/objects/{register}/{schema}/abc-123/files/42/publish`
- **THEN** the file MUST be made publicly accessible via a share link
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: Delete a file from an object
- **GIVEN** a file with ID 42 is attached to object `abc-123`
- **WHEN** a DELETE request is sent to `/api/objects/{register}/{schema}/abc-123/files/42`
- **THEN** the file MUST be removed from the object and the filesystem
- @e2e exclude {an HTTP contract with no screen of its own; asserted by newman:openregister-file-transfer (a default run-all.sh domain; Newman API Test Suite green on main 51701139), requests 'delete: the file', 'list: the object holds no files any more' (gone from the object) and 'download: a deleted file is 404' (gone from storage)}
