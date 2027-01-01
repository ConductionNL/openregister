# file-actions Specification

## Purpose

The file actions on an object: creating, replacing, renaming, moving and deleting the files attached to it, through one pipeline that validates, writes, sets ownership and tags.

## Requirements

### Requirement: File creation and upsert run a fixed validate-write-own-tag pipeline

`CreateFileHandler::addFile()` MUST create a Nextcloud file under the object's
folder following a fixed ordered pipeline, and `CreateFileHandler::saveFile()`
MUST provide an upsert wrapper over it. The pipeline MUST:

- resolve the object folder via `FolderManagementHandler::getObjectFolder()`,
  tolerating an as-yet-uncreated object (a `DoesNotExistException` on a string
  UUID is swallowed so files can be staged ahead of object creation, e.g. during
  synchronisation);
- decode `data:` URI / base64 content heuristically — a `data:<mime>;base64,`
  prefix is stripped, then a strict `base64_decode` round-trip is applied and the
  decoded bytes used only when re-encoding reproduces the input exactly;
- reject an empty `$fileName` by throwing;
- call `FileValidationHandler::blockExecutableFile()` BEFORE the node is created
  (see REQ-010);
- create the node (owned by the folder's mount owner — the `openregister` system
  user for the OpenRegister folder, or the original owner for a folder linked
  from outside it), assert read access via `FileValidationHandler::checkOwnership()`,
  write content, then call `FileOwnershipHandler::transferFileOwnershipIfNeeded()`,
  which re-owns the node to the system user ONLY as a fallback when the current
  user lacks write rights (see the system-user share model requirement);
- optionally create a public share link when `$share === true`;
- ALWAYS attach an automatic `object:<uuid-or-id>` tag merged with caller tags
  via `FileService::generateObjectTag()` + `attachTagsToFile()`.

`saveFile()` MUST first look up an existing file of the same name for the object
via `FileService::getFile()`; when found it MUST delegate to
`FileService::updateFile()` (preserving the existing node), otherwise it MUST
delegate to `addFile()`. Both methods MUST wrap failures and rethrow as
`NotPermittedException` (permission errors) or `Exception` with a
`"Failed to create file <name>"` / `"Cannot save file <name>"` prefix.

#### Scenario: Add a new file to an object
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an `ObjectEntity` with a resolvable object folder and a non-empty filename
- **WHEN** `CreateFileHandler::addFile(object, "report.pdf", content)` is called
- **THEN** the handler MUST block executable content, create the node, write content, leave ownership following the folder (re-owning to the system user only as a fallback), and attach an `object:<uuid>` tag
- **AND** the created `File` MUST be returned

#### Scenario: Base64 data-URI content is decoded
- **GIVEN** content of the form `data:application/pdf;base64,<b64>`
- **WHEN** `addFile()` processes the content
- **THEN** the handler MUST strip the data-URI prefix and write the decoded bytes when the base64 round-trip is exact
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\File\CreateFileHandlerAccessGoldenTest::testContentIsDecodedFromADataUriAndBase64

#### Scenario: Empty filename is rejected
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an empty string filename
- **WHEN** `addFile()` is called
- **THEN** the handler MUST throw an `Exception` naming the object id and MUST NOT create a node

#### Scenario: Upsert updates an existing file
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an object that already has a file named `data.json`
- **WHEN** `saveFile(object, "data.json", newContent)` is called
- **THEN** the handler MUST delegate to `FileService::updateFile()` for the existing node rather than creating a duplicate

#### Scenario: Upsert creates a missing file
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with no file named `data.json`
- **WHEN** `saveFile(object, "data.json", content)` is called
- **THEN** the handler MUST delegate to `addFile()`

### Requirement: File retrieval resolves by id or name and projects nodes to metadata

`ReadFileHandler` MUST expose three retrieval paths and `FileFormattingHandler`
MUST project Nextcloud nodes into the public metadata shape.

- `ReadFileHandler::getFile(object, file)` MUST treat `$file` as a Nextcloud file
  ID when it is an integer OR an all-digit string (the `$object` parameter is then
  effectively ignored for resolution); otherwise it MUST resolve `$file` as a
  name/path within the object folder, trying the bare filename first and the full
  cleaned path second. It MUST call `FileValidationHandler::checkOwnership()` on
  the resolved node and MUST return `null` (not throw) when the file is absent.
- `ReadFileHandler::getFileById(fileId)` MUST resolve via `IRootFolder::getById()`,
  return `null` for a missing node or a non-`File` node, call `checkOwnership()`,
  and swallow lookup errors as `null`.
- `ReadFileHandler::getFiles(object, sharedFilesOnly, category)` MUST list the
  object's files via `FileService::getFilesForEntity()` and, when a `$category`
  is given AND a `FileMapper` is wired, MUST filter to nodes whose OR-side row
  carries exactly that category (nodes without an OR-side row MUST be excluded —
  left-join `WHERE category = :cat` semantics).
- `FileFormattingHandler::formatFile(node)` MUST return a metadata array carrying
  at least `id`, `path`, `title`, `accessUrl`, `downloadUrl`, `type`, `extension`,
  `size`, `hash`, `published`, `modified`, and `labels`; labels containing `:`
  MUST be split into `key`/`value` metadata entries; NC lock state and OR-side
  enrichment (`description`/`category`/`downloadCount`/`orLock`) MUST be appended
  ONLY for authenticated callers.
- `FileFormattingHandler::formatFiles(files, requestParams)` MUST format each node
  (emitting a minimal `{id, title, error: "locked"}` stub on per-file
  `LockedException` rather than failing the whole listing), apply label/extension/
  size/title/search filters, and paginate with a floor-of-1 page and limit and no
  upper limit ceiling.

#### Scenario: Resolve a file by numeric id
@e2e exclude internal handler lookup by file id; no screen calls getFile directly
- **GIVEN** `getFile(object, 42)` or `getFile(object, "42")`
- **WHEN** the handler resolves the file
- **THEN** it MUST treat the value as a Nextcloud file ID, check ownership, and return the `File` or `null`

#### Scenario: Resolve a file by name within the object folder
@e2e exclude internal by-name fallback inside the file handler; nothing on a screen shows the retry
- **GIVEN** `getFile(object, "report.pdf")`
- **WHEN** the bare filename is not found
- **THEN** the handler MUST retry with the full cleaned path before returning `null`

#### Scenario: Listing filters by OR-side category
@e2e exclude the category filter is an API query parameter; the Files tab has no category filter
- **GIVEN** `getFiles(object, false, "invoice")` with a wired `FileMapper`
- **WHEN** the object has files with and without an `invoice` OR-side category
- **THEN** only nodes whose OR-side row category equals `"invoice"` MUST be returned

#### Scenario: Locked file in a listing does not break the page
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a listing where one node raises `LockedException` during formatting
- **WHEN** `formatFiles()` runs
- **THEN** that entry MUST be replaced by a minimal stub `{id, title, error: "locked"}` and the remaining files MUST still be returned

#### Scenario: Lock and OR-side fields are gated on authentication
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an anonymous caller formatting a file
- **WHEN** `formatFile()` builds the metadata
- **THEN** the `locked`/`lock`/`downloadCount`/`orLock` fields MUST be omitted

### Requirement: File update guards locks, preserves object tags, and persists OR-side metadata separately

`UpdateFileHandler::updateFile()` MUST update content and/or tags of an existing
file resolved by ID or name/path, and `UpdateFileHandler::updateFileMetadata()`
MUST persist OR-side metadata independently of the Nextcloud node.

`updateFile()` MUST:
- resolve the file by ID (object folder first, then OR user folder) or by
  name/path, throwing `"File <path> does not exist"` when unresolved;
- write content ONLY when content is provided AND its md5 differs from the
  current node hash, decoding base64 content, calling
  `FileValidationHandler::blockExecutableFile()` and `checkOwnership()` before the
  write, then `FileOwnershipHandler::transferFileOwnershipIfNeeded()`;
- on a tag update, PRESERVE existing tags whose name starts with `object:` and
  replace all other tags, de-duplicating the merged set.

`updateFileMetadata(fileId, description, category, labels)` MUST throw when no
`FileMapper` is wired, MUST lazy-create the OR-side row, and MUST treat each of
`description`/`category`/`labels` as independently optional — a `null` argument
leaves the field unchanged while an explicit value (including `""` or `[]`)
overwrites it. Document content rewrites (`DocumentProcessingHandler::replaceWords`
for `.docx`, by editing the text of the body, header, footer, note and comment
parts in place across the runs of each paragraph, and for text files; and
`::anonymizeDocument` which
builds `[ENTITY_TYPE: key]` replacements) MUST write the result as a new
`<name>_replaced` / `<name>_anonymized` sibling node rather than mutating the
source. Write-path lock guarding MUST go through
`FileLockHandler::assertCanModify()`, which throws when the file is locked by
another user, and lock-state reads MUST go through `FileLockHandler::getLockInfo()`,
which defensively clears malformed or expired entries and returns `null`.

#### Scenario: Content is written only when it changed
@e2e exclude a skipped unchanged write leaves no trace on any screen
- **GIVEN** an `updateFile()` call whose new content md5 equals the node's current hash
- **WHEN** the handler evaluates the content branch
- **THEN** it MUST skip the write

#### Scenario: Object tags survive a tag update
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a file carrying `object:abc` plus user tags `["draft"]`
- **WHEN** `updateFile(..., tags: ["final"])` is called
- **THEN** the resulting tag set MUST retain `object:abc` and replace `draft` with `final`

#### Scenario: Metadata update requires a wired FileMapper
@e2e exclude a missing FileMapper is a wiring fault that cannot be staged from a browser
- **GIVEN** `updateFileMetadata()` on a handler with no `FileMapper`
- **WHEN** it is called
- **THEN** it MUST throw `"FileMapper is not wired; cannot update OR-side metadata"`

#### Scenario: Partial metadata update leaves unset fields untouched
@e2e exclude description-only metadata updates are an API call; the Files tab edits labels only
- **GIVEN** `updateFileMetadata(fileId, description: "x", category: null, labels: null)`
- **WHEN** the handler runs
- **THEN** only the description MUST be written; category and labels MUST be unchanged

#### Scenario: Document anonymisation produces a new node
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a `.docx` node and a list of detected entities
- **WHEN** `anonymizeDocument()` runs
- **THEN** a new `<base>_anonymized.docx` sibling MUST be created with `[TYPE: key]` replacements, leaving the source intact

#### Scenario: Write to a file locked by another user is blocked
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a file locked by user `bob`
- **WHEN** the current user `alice` triggers a write and `assertCanModify(fileId)` is reached
- **THEN** the guard MUST throw an `Exception` naming `bob`

### Requirement: Publishing, ZIP export, sharing and batch operations follow the system-user share model

The system MUST expose file publishing, object-files ZIP export, user/folder
sharing, and a bounded multi-file batch dispatcher, all anchored on the
OpenRegister system user.

- `FilePublishingHandler::publishFile(object, file)` MUST resolve the file by ID
  (via `FileService::getFile()`) or by name/path within the object folder, verify
  it is a `File`, call `checkOwnership()`, and create the public share by writing
  directly through `FileMapper::publishFile()` (NOT `IManager`), returning the
  `File`.
- `FilePublishingHandler::unpublishFile(object, filePath)` MUST resolve the file
  the same way and remove all public shares via `FileMapper::depublishFile()`,
  treating zero deleted shares as a non-error.
- `FilePublishingHandler::createObjectFilesZip(object, zipName)` MUST collect the
  object's files via `FileService::getFiles()`, require the `ZipArchive`
  extension, skip non-`File` nodes and per-file errors (incrementing a skipped
  count), and return `{path, filename, size, mimeType: "application/zip"}`.
- `FileSharingHandler::findShares(node, shareType)` MUST query shares as the
  system user (`FileOwnershipHandler::getUser()`), defaulting `shareType` to
  public-link (3).
- `FileSharingHandler::createShare(shareData)` MUST build an `IShare` from the
  supplied node/nodeId, share type, permissions and `sharedWith`, attribute it to
  the file owner when available (else the system user), and rethrow a wrapped
  `Exception` on failure.
- `FileSharingHandler::shareFileWithUser(file, userId, permissions)` MUST be
  idempotent (skip when a user share already exists) and MUST rethrow on failure.
- `FileSharingHandler::shareFolderWithUser(folder, userId, permissions)` MUST
  return `null` when the target user does not exist AND MUST return `null` (after
  logging) rather than throwing on a share failure — a deliberately softer
  contract than `shareFileWithUser`.
- `FileBatchHandler::executeBatch(object, action, fileIds, params)` MUST accept
  only `publish`/`depublish`/`delete`/`label`, reject more than 100 file IDs and
  an empty list, and return per-file `{fileId, success[, error]}` results plus a
  `{total, succeeded, failed}` summary, continuing past individual failures.
- `FileOwnershipHandler::getUser()` MUST get-or-create the `openregister` system
  user and group. Managed register and object folders live in that account's
  home and are read and written as that account after the object rule decided
  (REQ-OFOA-001, REQ-OFOA-002, REQ-OFOA-003): no folder is re-owned on a save
  and no managed folder is shared back with the person who saved. The folder
  paths MUST NOT call `transferFolderOwnershipIfNeeded()` or share a folder with
  the current user. `transferFileOwnershipIfNeeded()` MUST NOT re-own a node when
  the current user already has write rights on it (`Node::isUpdateable()`), which
  always holds for a file written as the `openregister` account; it remains only
  for a node in a folder bound from outside the managed tree, where, when the
  current user owns the node but cannot write it, it transfers ownership to the
  system user and re-shares with the current user, swallowing failures so the
  underlying file operation still succeeds.

#### Scenario: Publish writes the share via FileMapper
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a resolvable file under an object
- **WHEN** `publishFile(object, fileId)` runs
- **THEN** the share MUST be created through `FileMapper::publishFile()` and the `File` returned

#### Scenario: Unpublish with no existing shares is not an error
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a file with no public shares
- **WHEN** `unpublishFile(object, fileId)` runs
- **THEN** `FileMapper::depublishFile()` MUST be called and a zero deleted-shares result MUST NOT raise

#### Scenario: ZIP export skips non-file nodes
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an object folder containing a sub-folder and two files
- **WHEN** `createObjectFilesZip(object)` runs
- **THEN** the two files MUST be added and the folder skipped, returning a `application/zip` descriptor

#### Scenario: Folder share to a missing user returns null
@e2e exclude the return value of an internal share method; no screen reaches it
- **GIVEN** `shareFolderWithUser(folder, "ghost")` where `ghost` does not exist
- **WHEN** the method runs
- **THEN** it MUST return `null` without throwing

#### Scenario: Batch rejects oversized requests
@e2e exclude the 100-id cap is an API guard; the Files tab cannot practically select 101 files
- **GIVEN** `executeBatch(object, "delete", fileIds)` with 101 IDs
- **WHEN** the method runs
- **THEN** it MUST throw before performing any deletion

#### Scenario: Batch continues past per-file failures
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a 3-file `delete` batch where the middle file fails
- **WHEN** `executeBatch()` runs
- **THEN** the result MUST report `succeeded: 2, failed: 1` with a per-file error entry for the failure

#### Scenario: Owned file the user can write is not re-owned
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a node the current session user owns and can write (`isUpdateable()` is true)
- **WHEN** `transferFileOwnershipIfNeeded(file)` runs
- **THEN** it MUST return without changing ownership and MUST NOT create a share-back

#### Scenario: A save into a managed folder shares nothing back
@e2e exclude file ownership and absent shares are storage facts no OpenRegister screen shows
- **GIVEN** a signed-in person with `update` on an object
- **WHEN** they add a file to the object's folder
- **THEN** the folder and the file MUST stay owned by the `openregister` account
- **AND** no share of the folder or the file with that person MUST be created

### Requirement: Uploaded files screened for executable content and ownership repaired safely

`FileValidationHandler` MUST screen uploaded content for executables and MUST
gate file access on readability without forcing content reads.

- `blockExecutableFile(fileName, fileContent)` MUST reject the file when its
  extension is in the dangerous-extension list (Windows/Unix executables,
  scripts including `php`/`js`/`py`/`sh`, packages, mobile/macOS installers) and,
  when content is non-empty, MUST delegate to `detectExecutableMagicBytes()`.
- `detectExecutableMagicBytes(content, fileName)` MUST reject content beginning
  with known executable signatures (`MZ`, `\x7FELF`, shell/bash/env shebangs,
  `<?php`, Java `\xCA\xFE\xBA\xBE`), MUST scan the first 1 KiB for a
  script shebang (`#!.../sh|bash|...|node`), and MUST reject embedded
  `<?php`/`<?=`/`<script language="php">` markers — throwing a descriptive
  `Exception` on any match.
- `checkOwnership(node)` MUST gate access on `Node::isReadable()` alone (a pure
  permission-bitmask check that does NOT read content and does NOT acquire an NC
  lock, so it is safe in a hot listing loop). Access is **ownership-agnostic**:
  a node the session can read MUST be allowed regardless of its owner — including
  a node owned by another user and reached through a Nextcloud file share, or
  owned by the `openregister` system user. It MUST throw `NotPermittedException`
  only when the node is not readable. It MUST NOT deny on owner mismatch and MUST
  NOT invoke `ownFile()` repair on the access path.
- `ownFile(node)` MUST set the OR-side ownership record to the system user via
  `FileMapper::setFileOwnership()`, returning the mapper's boolean result and
  rethrowing a wrapped `Exception` on error. It is invoked only by explicit
  ownership-management flows, never as a side effect of an access check.

#### Scenario: Executable extension is rejected
- **GIVEN** a file named `payload.exe`
- **WHEN** `blockExecutableFile("payload.exe", content)` runs
- **THEN** it MUST throw an `Exception` identifying the executable extension before any node is created
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/FilePropertyHandlerTest.php::testBlockExecutableFilesBlocksExeExtension (phpunit; virus.exe is refused as an executable file)

#### Scenario: Renamed executable is caught by magic bytes
- **GIVEN** a file named `notes.txt` whose content begins with `MZ`
- **WHEN** `blockExecutableFile()` runs
- **THEN** `detectExecutableMagicBytes()` MUST throw because the content signature is a Windows executable
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/FilePropertyHandlerTest.php::testDetectExecutableMagicBytesWindowsExe (phpunit; content starting with MZ is refused as a Windows executable)

#### Scenario: PHP content is rejected regardless of name
- **GIVEN** content beginning with `<?php`
- **WHEN** `detectExecutableMagicBytes()` runs
- **THEN** it MUST throw, blocking the upload
- @e2e exclude covered by tests/Unit/Service/File/FileValidationHandlerTest.php::testDetectExecutableMagicBytesPhpScript (phpunit; '<?php' content named data.txt is refused as a PHP script)

#### Scenario: Unreadable node is refused
- **GIVEN** a node where `isReadable()` returns false
- **WHEN** `checkOwnership()` runs
- **THEN** it MUST throw `NotPermittedException` and MUST NOT attempt ownership repair
- @e2e exclude covered by tests/Unit/Service/File/FileValidationHandlerTest.php::testCheckOwnershipUnreadableFileThrowsNotPermitted (phpunit; NotPermittedException 'is not readable') and tests/Unit/Service/File/CreateFileHandlerAccessGoldenTest.php::testAnUnreadableNodeIsRefusedBeforeContentIsWritten (phpunit; no content written and no ownership transfer attempted)

#### Scenario: Readable node owned by another user is allowed
- **GIVEN** a readable node whose owner is a different user (e.g. reached via a file share) or `null`
- **WHEN** `checkOwnership()` runs
- **THEN** it MUST return without error and MUST NOT call `ownFile()` / `setFileOwnership()`
- @e2e exclude covered by tests/Unit/Service/File/FileValidationHandlerTest.php::testCheckOwnershipReadableFileIsNoOp and tests/Unit/Service/File/FileValidationHandlerTest.php::testCheckOwnershipReadableFileWithNullOwnerIsAllowed (phpunit; a readable node passes without consulting or repairing its owner)

### Requirement: File Rename

The system SHALL support renaming files attached to objects without re-uploading content. The rename operation MUST update the file name in Nextcloud's filesystem via `OCP\Files\File::move()` (moving within the same folder with a new name) and update any cached references. The operation MUST preserve the file's ID, share links, tags, and version history.

#### Scenario: Rename a file successfully
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** object `abc-123` has a file with ID 42 named `scan_001.pdf`
- **WHEN** a PUT request is sent to `/api/objects/{register}/{schema}/abc-123/files/42/rename` with body `{"name": "Inkomende_brief_2026-03-15.pdf"}`
- **THEN** the file MUST be renamed in the Nextcloud filesystem
- **AND** the response MUST return HTTP 200 with the updated file metadata including the new name
- **AND** the file ID MUST remain unchanged
- **AND** existing share links MUST continue to work

#### Scenario: Rename with duplicate name
@e2e exclude file rename has no OpenRegister screen; only the REST API renames
- **GIVEN** object `abc-123` has files `rapport.pdf` (ID 42) and `rapport.pdf` (ID 43) would create a conflict
- **WHEN** a rename to `rapport.pdf` is attempted for file ID 42 when that name already exists in the folder
- **THEN** the system MUST return HTTP 409 with `{"error": "A file with name 'rapport.pdf' already exists for this object"}`

#### Scenario: Rename with empty name
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a valid file attached to an object
- **WHEN** a rename request is sent with `{"name": ""}`
- **THEN** the system MUST return HTTP 400 with `{"error": "File name is required"}`

#### Scenario: Rename with invalid characters
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a valid file attached to an object
- **WHEN** a rename request includes characters forbidden by Nextcloud (`/`, `\`, `:`, `*`, `?`, `"`, `<`, `>`, `|`)
- **THEN** the system MUST return HTTP 400 with `{"error": "File name contains invalid characters"}`

#### Scenario: Rename preserves file extension
@e2e exclude file rename has no OpenRegister screen; the MIME type is only in the API answer
- **GIVEN** a file `document.pdf` attached to an object
- **WHEN** renamed to `document.docx`
- **THEN** the rename MUST succeed (extension changes are allowed)
- **AND** the MIME type in the formatted response MUST reflect the actual file content, not the new extension

#### Scenario: Rename generates audit trail entry
@e2e exclude file rename has no OpenRegister screen to trigger the audit entry
- **GIVEN** user `behandelaar-1` renames file `scan.pdf` to `besluit.pdf`
- **WHEN** the rename succeeds
- **THEN** an audit trail entry MUST be created with `action: "file.renamed"` and data containing `{"oldName": "scan.pdf", "newName": "besluit.pdf", "fileId": 42}`

### Requirement: File Copy Between Objects

The system SHALL support copying a file from one object to another within the same register or across registers. The copy operation MUST create an independent copy of the file content in the target object's folder. The source file MUST remain unchanged.

#### Scenario: Copy a file to another object in the same register
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** object `abc-123` has file `contract.pdf` (ID 42) in register `zaak-register`, schema `zaken`
- **AND** object `def-456` exists in the same register and schema
- **WHEN** a POST request is sent to `/api/objects/{register}/{schema}/abc-123/files/42/copy` with body `{"targetObjectId": "def-456"}`
- **THEN** a new copy of `contract.pdf` MUST be created in the target object's file folder
- **AND** the response MUST return HTTP 201 with the new file's metadata (new file ID, same name and content)
- **AND** the source file MUST remain untouched on object `abc-123`

#### Scenario: Copy a file to an object in a different register
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file `bijlage.pdf` on object `abc-123` in register `intake`, schema `aanvragen`
- **AND** object `xyz-789` exists in register `archief`, schema `dossiers`
- **WHEN** a copy request is sent with `{"targetObjectId": "xyz-789", "targetRegister": "archief", "targetSchema": "dossiers"}`
- **THEN** the file MUST be copied to the target object's folder
- **AND** the response MUST return HTTP 201 with the new file metadata

#### Scenario: Copy with name conflict resolution
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** target object `def-456` already has a file named `contract.pdf`
- **WHEN** a copy of `contract.pdf` from another object is requested
- **THEN** the system MUST auto-rename the copy to `contract (1).pdf`
- **AND** the response MUST include the resolved name

#### Scenario: Copy file to non-existent object
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a valid source file
- **WHEN** a copy request targets `targetObjectId: "nonexistent"`
- **THEN** the system MUST return HTTP 404 with `{"error": "Target object not found"}`

#### Scenario: Copy generates audit trail entries on both objects
@e2e exclude copying a file between objects has no screen; only the REST API copies
- **GIVEN** a file copy from object A to object B
- **WHEN** the copy succeeds
- **THEN** object A MUST get an audit entry `action: "file.copied_from"` with target details
- **AND** object B MUST get an audit entry `action: "file.copied_to"` with source details

### Requirement: File Move Between Objects

The system SHALL support moving a file from one object to another. Unlike copy, the move operation MUST remove the file from the source object and place it in the target object's folder. This is equivalent to a copy followed by a delete, but MUST be atomic (both operations succeed or neither does).

#### Scenario: Move a file to another object
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** object `abc-123` has file `rapport.pdf` (ID 42)
- **AND** object `def-456` exists in the same register
- **WHEN** a POST request is sent to `/api/objects/{register}/{schema}/abc-123/files/42/move` with body `{"targetObjectId": "def-456"}`
- **THEN** the file MUST be moved to the target object's folder via `File::move()`
- **AND** the file MUST no longer appear in the source object's file listing
- **AND** the response MUST return HTTP 200 with the file's new metadata (new path, same file ID if Nextcloud preserves it, or new ID if a copy+delete is needed)

#### Scenario: Move with name conflict
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** target object already has a file with the same name
- **WHEN** a move is requested
- **THEN** the system MUST auto-rename with a numeric suffix, same as copy

#### Scenario: Move to non-existent object
@e2e exclude moving a file between objects has no screen; only the REST API moves
- **WHEN** a move targets a non-existent object
- **THEN** the system MUST return HTTP 404 and the source file MUST remain unchanged

#### Scenario: Move generates audit trail entries
@e2e exclude moving a file between objects has no screen to trigger the audit entries
- **GIVEN** file `rapport.pdf` is moved from object A to object B
- **WHEN** the move succeeds
- **THEN** object A MUST get audit entry `action: "file.moved_from"` with target details
- **AND** object B MUST get audit entry `action: "file.moved_to"` with source details

### Requirement: File Version Listing and Restore

The system SHALL expose Nextcloud's file versioning capabilities through a JSON API. Users MUST be able to list all versions of a file and restore a specific version. Version listing requires the `files_versions` app to be enabled.

#### Scenario: List file versions
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file `rapport.pdf` (ID 42) on object `abc-123` has been updated 3 times
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files/42/versions`
- **THEN** the response MUST return a JSON array of version objects, each containing: `versionId`, `timestamp` (ISO 8601), `size` (bytes), `author` (user ID), `authorDisplayName`, `label` (if set)
- **AND** versions MUST be ordered newest-first
- **AND** the current version MUST be included as the first entry with `isCurrent: true`

#### Scenario: Restore a previous version
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file `rapport.pdf` has version `v-1710892800` from 2 days ago
- **WHEN** a POST request is sent to `/api/objects/{register}/{schema}/abc-123/files/42/versions/v-1710892800/restore`
- **THEN** the file content MUST be replaced with the content from that version
- **AND** a new version entry MUST be created for the pre-restore state
- **AND** the response MUST return HTTP 200 with the restored file metadata
- **AND** an audit trail entry MUST be created with `action: "file.version_restored"` and `data: {"versionId": "v-1710892800", "fileId": 42}`

#### Scenario: List versions when files_versions is disabled
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** the `files_versions` Nextcloud app is not enabled
- **WHEN** a version listing is requested
- **THEN** the system MUST return HTTP 200 with an empty array and a `warning` field: `"File versioning is not enabled on this instance"`

#### Scenario: Restore non-existent version
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a valid file
- **WHEN** a restore request specifies a version ID that does not exist
- **THEN** the system MUST return HTTP 404 with `{"error": "Version not found"}`

### Requirement: File Locking

The system SHALL provide file-level locking to prevent concurrent modifications. Locks are advisory -- they signal to other users that a file is being worked on. Locks MUST have a configurable TTL (default: 30 minutes) and support force-release by admins.

#### Scenario: Lock a file
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file `contract.pdf` (ID 42) on object `abc-123` is unlocked
- **WHEN** user `behandelaar-1` sends POST to `/api/objects/{register}/{schema}/abc-123/files/42/lock`
- **THEN** the file MUST be marked as locked
- **AND** the response MUST return HTTP 200 with `{"locked": true, "lockedBy": "behandelaar-1", "lockedByDisplayName": "Jan de Vries", "lockedAt": "2026-03-24T10:00:00Z", "expiresAt": "2026-03-24T10:30:00Z"}`
- **AND** the file metadata in list/show responses MUST include the lock information

#### Scenario: Attempt to lock an already-locked file
@e2e exclude file locking has no screen; only the REST API locks files
- **GIVEN** file 42 is locked by `behandelaar-1`
- **WHEN** user `behandelaar-2` attempts to lock the same file
- **THEN** the system MUST return HTTP 423 (Locked) with `{"error": "File is locked by Jan de Vries", "lockedBy": "behandelaar-1", "lockedAt": "...", "expiresAt": "..."}`

#### Scenario: Unlock a file
@e2e exclude file locking has no screen; only the REST API unlocks files
- **GIVEN** file 42 is locked by `behandelaar-1`
- **WHEN** user `behandelaar-1` sends POST to `.../files/42/unlock`
- **THEN** the lock MUST be released
- **AND** the response MUST return HTTP 200 with `{"locked": false}`

#### Scenario: Unlock by a different user (denied)
@e2e exclude file locking has no screen; only the REST API unlocks files
- **GIVEN** file 42 is locked by `behandelaar-1`
- **WHEN** user `behandelaar-2` (non-admin) attempts to unlock
- **THEN** the system MUST return HTTP 403 with `{"error": "Only the lock owner or an admin can unlock this file"}`

#### Scenario: Admin force-unlock
@e2e exclude file locking has no screen; only the REST API force-unlocks files
- **GIVEN** file 42 is locked by `behandelaar-1`
- **WHEN** an admin user sends POST to `.../files/42/unlock` with `{"force": true}`
- **THEN** the lock MUST be released regardless of lock owner
- **AND** an audit trail entry MUST be created with `action: "file.force_unlocked"`

#### Scenario: Lock expires automatically
@e2e exclude file locking has no screen, and the 30-minute expiry is a timing property
- **GIVEN** file 42 was locked 31 minutes ago with default TTL of 30 minutes
- **WHEN** any user attempts to modify or lock the file
- **THEN** the expired lock MUST be automatically cleared
- **AND** the operation MUST proceed as if the file were unlocked

#### Scenario: Modify locked file (blocked)
@e2e exclude file locks are set only through the REST API; no screen locks a file
- **GIVEN** file 42 is locked by `behandelaar-1`
- **WHEN** user `behandelaar-2` attempts to update, rename, move, or delete the file
- **THEN** the system MUST return HTTP 423 (Locked) with `{"error": "File is locked by Jan de Vries"}`

#### Scenario: Lock owner can modify locked file
@e2e exclude file locks are set only through the REST API; no screen locks a file
- **GIVEN** file 42 is locked by `behandelaar-1`
- **WHEN** user `behandelaar-1` updates the file content
- **THEN** the operation MUST succeed
- **AND** the lock MUST remain active (not auto-released on modification)

### Requirement: Batch File Operations

The system SHALL provide a single batch endpoint for performing publish, depublish, delete, and label operations on multiple files at once. This replaces the current frontend pattern of N sequential HTTP requests.

#### Scenario: Batch publish files
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** object `abc-123` has files with IDs [42, 43, 44], none published
- **WHEN** a POST request is sent to `/api/objects/{register}/{schema}/abc-123/files/batch` with body `{"action": "publish", "fileIds": [42, 43, 44]}`
- **THEN** all 3 files MUST be published via `FilePublishingHandler`
- **AND** the response MUST return HTTP 200 with per-file results: `{"results": [{"fileId": 42, "success": true}, {"fileId": 43, "success": true}, {"fileId": 44, "success": true}], "summary": {"total": 3, "succeeded": 3, "failed": 0}}`

#### Scenario: Batch depublish files
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** 3 published files
- **WHEN** a batch depublish request is sent
- **THEN** all share links MUST be removed for those files
- **AND** the response MUST follow the same per-file result format

#### Scenario: Batch delete files
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** 3 files attached to an object
- **WHEN** a batch delete request is sent with `{"action": "delete", "fileIds": [42, 43, 44]}`
- **THEN** all 3 files MUST be deleted from the filesystem and their metadata removed
- **AND** the response MUST include per-file success/failure

#### Scenario: Batch label (tag) files
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** 3 files attached to an object
- **WHEN** a batch request is sent with `{"action": "label", "fileIds": [42, 43, 44], "labels": ["vertrouwelijk", "definitief"]}`
- **THEN** the specified labels MUST be applied to all 3 files
- **AND** existing labels on those files MUST be replaced (not merged) with the specified labels

#### Scenario: Batch with partial failure
@e2e exclude needs a file lock, which only the API sets, and a 207 per-file body no screen shows
- **GIVEN** a batch delete of files [42, 43, 44] where file 43 is locked by another user
- **WHEN** the batch processes each file
- **THEN** files 42 and 44 MUST be deleted successfully
- **AND** file 43 MUST fail with error "File is locked"
- **AND** the response MUST be HTTP 207 (Multi-Status) with per-file results and summary `{"succeeded": 2, "failed": 1}`

#### Scenario: Batch size limit
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a batch request with more than 100 file IDs
- **WHEN** the request is validated
- **THEN** the system MUST return HTTP 400 with `{"error": "Batch operations are limited to 100 files per request"}`

#### Scenario: Batch with invalid action
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a batch request with `{"action": "archive"}`
- **WHEN** the request is validated
- **THEN** the system MUST return HTTP 400 with `{"error": "Invalid batch action. Allowed: publish, depublish, delete, label"}`

### Requirement: File Preview and Thumbnail

The system SHALL provide preview/thumbnail generation for files via Nextcloud's `OCP\IPreview` interface. Previews MUST be served with appropriate cache headers and support configurable dimensions.

#### Scenario: Get file preview
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file `foto.jpg` (ID 42) on object `abc-123`
- **WHEN** a GET request is sent to `/api/objects/{register}/{schema}/abc-123/files/42/preview`
- **THEN** the response MUST be a StreamResponse with the preview image
- **AND** Content-Type MUST be `image/png` or `image/jpeg`
- **AND** Cache-Control MUST include `max-age=3600` for client caching

#### Scenario: Preview with custom dimensions
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a valid file
- **WHEN** a preview request includes query parameters `?width=256&height=256`
- **THEN** the preview MUST be generated at the requested dimensions (or the closest supported size)

#### Scenario: Default preview dimensions
@e2e exclude the default preview size is an API parameter default no screen displays
- **GIVEN** a preview request without dimension parameters
- **WHEN** the preview is generated
- **THEN** default dimensions of 256x256 pixels MUST be used

#### Scenario: Preview for unsupported file type
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file `data.csv` (ID 42) for which `IPreview` cannot generate a preview
- **WHEN** a preview request is made
- **THEN** the system MUST return HTTP 404 with `{"error": "Preview not available for this file type"}`
- **AND** the response SHOULD include a `fallbackIcon` field with the MIME-type-specific icon URL

#### Scenario: Preview for public (anonymous) access
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file 42 is published (has a public share)
- **WHEN** a preview is requested without authentication via the public endpoint
- **THEN** the preview MUST be served if the file is published
- **AND** the preview MUST be denied with HTTP 401 if the file is not published

### Requirement: File Metadata Enrichment (Labels, Description, Category)

The system SHALL support rich metadata on files beyond the basic tags. Files MUST support labels (tags), a description field, and a category field. The label editing functionality in the UI MUST be fully implemented.

#### Scenario: Update file labels
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file `contract.pdf` (ID 42) on object `abc-123` currently has no labels
- **WHEN** a PUT request is sent to `/api/objects/{register}/{schema}/abc-123/files/42/labels` with body `{"labels": ["definitief", "ondertekend"]}`
- **THEN** the file MUST be tagged with the specified labels via `TaggingHandler`
- **AND** the response MUST return HTTP 200 with the updated file metadata including labels
- **AND** previously existing labels MUST be replaced (set semantics, not merge)

#### Scenario: Clear all labels from a file
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file 42 has labels `["concept", "vertrouwelijk"]`
- **WHEN** a PUT request is sent with `{"labels": []}`
- **THEN** all labels MUST be removed from the file
- **AND** the response MUST return the file with an empty labels array

#### Scenario: Update file description
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file `contract.pdf` (ID 42) on object `abc-123`
- **WHEN** a PUT request is sent to `/api/objects/{register}/{schema}/abc-123/files/42` (existing update endpoint) with body `{"description": "Getekend contract met leverancier XYZ d.d. 2026-03-15"}`
- **THEN** the file description MUST be stored in the OpenRegister file metadata (via `oc_openregister_files` table)
- **AND** the description MUST be returned in all file listing and detail responses

#### Scenario: Update file category
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file `contract.pdf` (ID 42)
- **WHEN** a PUT request includes `{"category": "overeenkomst"}`
- **THEN** the category MUST be stored in the file metadata
- **AND** files MUST be filterable by category in the file listing endpoint

#### Scenario: Labels displayed in UI file table
- **GIVEN** the ViewObject component shows the files table with a Labels column
- **WHEN** a user clicks the "Labels" action button on a file row
- **THEN** an inline tag editor MUST appear using `NcSelect` in creatable mode
- **AND** selecting/deselecting tags MUST immediately call the labels API
- **AND** the labels column MUST update in real-time after the API responds

#### Scenario: Label autocomplete from existing labels
- **GIVEN** other files in the same register have labels `["concept", "definitief", "vertrouwelijk"]`
- **WHEN** the user opens the label editor and starts typing
- **THEN** existing labels MUST be suggested as autocomplete options
- **AND** the user MUST also be able to create new labels

### Requirement: Download with Access Logging

The system SHALL log all file download events to the audit trail for compliance and analytics. Every download of a file (via the show, downloadById, or new download endpoint) MUST create an audit trail entry.

#### Scenario: Authenticated download logged
- **GIVEN** user `behandelaar-1` downloads file `rapport.pdf` (ID 42) from object `abc-123`
- **WHEN** the file is streamed to the client
- **THEN** an audit trail entry MUST be created with:
  - `action: "file.downloaded"`
  - `userId: "behandelaar-1"`
  - `objectUuid: "abc-123"`
  - `data: {"fileId": 42, "fileName": "rapport.pdf", "fileSize": 245760, "mimeType": "application/pdf"}`
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:Controller\FilesDownloadAuditNamesTheFileTest::testTheDownloadRowNamesTheFile

#### Scenario: Anonymous download logged
- **GIVEN** file 42 is published and accessed via a public endpoint
- **WHEN** the file is downloaded without authentication
- **THEN** an audit trail entry MUST be created with `userId: "anonymous"` and `data` including the remote IP address and user-agent
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:Files\Service\File\FileAuditHandlerTest::testAnAnonymousDownloadNamesTheCallersAddressAndBrowser

#### Scenario: A background job run by AJAX or webcron is recorded as System
- **GIVEN** Nextcloud runs background jobs in AJAX or webcron mode
- **WHEN** a job writes a file action (for example a lock expiry) inside that web request without a session
- **THEN** the audit row's user MUST be `System`, not `anonymous`, and the row MUST carry no caller address
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:Service\File\FileAuditHandlerFileActionGoldenTest::testABackgroundJobInAWebRequestIsSystemWithoutACallerAddress

#### Scenario: An anonymous bulk download reads like a single one
- **GIVEN** a caller without a session downloads several files of an object as one ZIP
- **WHEN** the bulk row is written
- **THEN** its user MUST be `anonymous` and its data MUST hold the remote address and user-agent, as for a single download
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:Service\File\FileAuditHandlerBulkDownloadGoldenTest::testAnAnonymousDownloadIsAttributedToTheRemoteAddress

#### Scenario: Download count in file metadata
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file 42 has been downloaded 15 times
- **WHEN** the file metadata is returned in any listing or detail endpoint
- **THEN** the response SHOULD include `downloadCount: 15` computed from audit trail entries
- **AND** the count SHOULD be cached and refreshed periodically (not computed per request)

#### Scenario: Bulk download (ZIP archive) logged
@e2e exclude no screen offers the ZIP download; only the API streams the archive
- **GIVEN** a download of all files for object `abc-123` as a ZIP archive
- **WHEN** the archive is generated and streamed
- **THEN** ONE audit trail entry MUST be created with `action: "file.bulk_downloaded"` and `data` listing all included file IDs and names

### Requirement: File Action Events

All new file actions (rename, copy, move, lock, unlock, version restore) MUST dispatch Nextcloud events via `OCP\EventDispatcher\IEventDispatcher` following the existing event-driven architecture patterns. Events enable external workflows (n8n) and webhook integrations.

#### Scenario: Rename dispatches event
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a file is renamed
- **WHEN** the rename succeeds
- **THEN** an event `nl.openregister.object.file.renamed` MUST be dispatched with payload including object UUID, file ID, old name, new name

#### Scenario: Copy dispatches event
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a file is copied to another object
- **WHEN** the copy succeeds
- **THEN** an event `nl.openregister.object.file.copied` MUST be dispatched with source and target details

#### Scenario: Move dispatches event
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a file move succeeds
- **THEN** an event `nl.openregister.object.file.moved` MUST be dispatched

#### Scenario: Lock/unlock dispatches events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a file is locked or unlocked
- **THEN** events `nl.openregister.object.file.locked` and `nl.openregister.object.file.unlocked` MUST be dispatched respectively

#### Scenario: Version restore dispatches event
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a file version is restored
- **THEN** an event `nl.openregister.object.file.version_restored` MUST be dispatched with the version ID and file ID

### Requirement: File update and delete enforce per-action node permissions

File mutation MUST be gated on the matching Nextcloud node permission for the
action, in addition to Nextcloud's native enforcement, so the caller fails fast
with a clear `NotPermittedException` rather than an opaque storage error.

- `UpdateFileHandler` MUST assert `Node::isUpdateable()` before calling
  `File::putContent()`, throwing `NotPermittedException` naming the file when the
  session lacks write permission.
- `DeleteFileHandler` MUST assert `Node::isDeletable()` before calling
  `File::delete()`, throwing `NotPermittedException` naming the file when the
  session lacks delete permission.

#### Scenario: Update without write permission is refused
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a readable file the session may NOT write (`isUpdateable()` is false)
- **WHEN** `UpdateFileHandler` updates its content
- **THEN** it MUST throw `NotPermittedException` and MUST NOT call `putContent()`

#### Scenario: Delete without delete permission is refused
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a readable file the session may NOT delete (`isDeletable()` is false)
- **WHEN** `DeleteFileHandler` deletes it
- **THEN** it MUST throw `NotPermittedException` and MUST NOT call `delete()`

#### Scenario: Writable file is updated
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a file the session may write (`isUpdateable()` is true)
- **WHEN** `UpdateFileHandler` updates its content
- **THEN** `File::putContent()` MUST be called with the new content

### Requirement: Object and register folder provisioning

`FileService` MUST expose the folder-provisioning entry points that the file
pipeline and the object save path depend on, because files are always stored
under a folder belonging to a `Register` or an `ObjectEntity`. Each entry point
is a facade over `FolderManagementHandler`.

- `FileService::createEntityFolder(Register|ObjectEntity $entity)` MUST be the
  unified entry point: a `Register` MUST be dispatched to
  `createRegisterFolderById()` and an `ObjectEntity` to `createObjectFolderById()`,
  both with the current user resolved by `FileService::getCurrentUser()`. It MUST
  re-throw `FolderAccessDeniedException` unchanged so the controller can map it to
  HTTP 403 with a structured body (see the `self-folder-access-control` spec), and
  it MUST log and return `null` for any other exception rather than propagating it.
- `FileService::createFolder(string $folderPath)` MUST be an idempotent
  get-or-create for a folder at `$folderPath`: the path MUST be trimmed of leading
  and trailing `/`, the OpenRegister root folder MUST be created when absent —
  creating the `openregister` group when that too is absent — and an existing
  folder at the path MUST be returned as-is rather than replaced.
- `FileService::createObjectFolderWithoutUpdate(ObjectEntity $objectEntity, ?IUser $currentUser = null)`
  MUST provision the object's folder beneath its register/schema folders and
  return the folder ID **without** writing that ID back onto the entity, so a
  caller can set the folder ID and persist the object in a single save.

#### Scenario: Register and object dispatch to their own provisioning paths
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a `Register` and an `ObjectEntity`
- **WHEN** `createEntityFolder()` is called with each in turn
- **THEN** the `Register` MUST be routed to `createRegisterFolderById()` and the `ObjectEntity` to `createObjectFolderById()`

#### Scenario: A folder access denial is not swallowed
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** `createObjectFolderById()` throws `FolderAccessDeniedException`
- **WHEN** `createEntityFolder()` handles it
- **THEN** the exception MUST propagate unchanged
- **AND** the method MUST NOT return `null`

#### Scenario: Any other provisioning failure degrades to null
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the underlying provisioning throws a generic `Exception`
- **WHEN** `createEntityFolder()` handles it
- **THEN** the failure MUST be logged and `null` MUST be returned

#### Scenario: Creating an existing folder returns the existing node
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a folder already exists at `$folderPath`
- **WHEN** `createFolder($folderPath)` is called
- **THEN** the existing folder node MUST be returned and MUST NOT be replaced

#### Scenario: Folder ID is returned without mutating the entity
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an `ObjectEntity` with no folder yet
- **WHEN** `createObjectFolderWithoutUpdate()` provisions its folder
- **THEN** the new folder ID MUST be returned
- **AND** the entity's own folder property MUST NOT have been written

### Requirement: Recording an object's folder id is bookkeeping (REQ-OFIB-001)

When the system makes the files folder of an object outside a save, it SHALL record the folder id by changing only the object's folder field, on that one object. It SHALL NOT change any other field and SHALL NOT change the object's version. It SHALL NOT dispatch an object updating or updated event. It SHALL NOT write an audit trail entry, as for a register's folder id (REQ-RFFU-002). It SHALL only take effect while the stored folder field is still empty or holds the value read before the folder was made.

#### Scenario: Only the folder field is written, and no lifecycle event fires

- **GIVEN** an object with no files folder
- **WHEN** its folder id is recorded
- **THEN** only the folder field of that object changes
- **AND** no object updating or updated event is dispatched
- @e2e exclude {write shape and event absence, covered by PHPUnit in MagicMapperRecordFolderTest}

#### Scenario: A folder id recorded by another request is left alone

- **GIVEN** a request that read the object while it had no folder
- **AND** another request recorded a folder id since
- **WHEN** this request records its folder id
- **THEN** the stored folder id stays the one the other request recorded
- **AND** this request still gets the object's folder
- @e2e exclude {compare-and-set write, covered by PHPUnit in MagicMapperRecordFolderTest and FolderManagementHandlerObjectFolderBookkeepingTest}

### Requirement: Reading an object's files never saves the object (REQ-OFIB-002)

Listing or reading the files of an object SHALL NOT run save-time logic on that object. This holds when the read is the first one and the object's files folder has to be made. Save-time logic includes calculations, quality scoring, retention and any listener for object updating or updated events.

#### Scenario: The first file listing on an object without a folder

- **GIVEN** an object with no files folder
- **AND** a request with no Nextcloud session, such as a portal listing a case's documents
- **WHEN** the object's files are listed
- **THEN** the folder is made and its id is recorded on the object
- **AND** the object is not saved, so no save-time listener runs
- @e2e exclude {backend read path with no OpenRegister UI; PHPUnit drives the real handler with a fake root in FolderManagementHandlerObjectFolderBookkeepingTest}

#### Scenario: A legacy folder path is replaced without a save
@e2e exclude a legacy folder path exists only in pre-migration data; the rewrite is invisible

- **GIVEN** an object whose folder field holds a legacy path instead of a node id
- **WHEN** the object's files are listed
- **THEN** the path is replaced by the new folder id, only while it is still the stored value
- **AND** the object is not saved

### Requirement: An app-imported register has its Files folder when the import returns (REQ-RFAI-001)

When an app configuration import (`ConfigurationService::importFromApp()`) creates, updates or leaves unchanged a register, the system SHALL ensure that register has a Files folder before the import returns, the way a register created through the API gets one at creation. The folder id SHALL be recorded as bookkeeping (REQ-RFFU-002): no register-updated event, no version change, no organisation check. Provisioning SHALL be idempotent, SHALL only touch the registers the import returned, and SHALL NOT fail the import: a folder that cannot be made is logged and left for the first upload.

#### Scenario: A register created by an app import gets its folder

- **GIVEN** an app configuration that ships a register the instance does not have yet
- **WHEN** the app imports it through `importFromApp()`
- **THEN** the register has a recorded folder id when the import returns
- **AND** no register-updated event is dispatched for the folder
- @e2e exclude {backend provisioning during app install with no OpenRegister UI; covered by PHPUnit on ImportHandler::importFromApp and RegisterFolderProvisioner}

#### Scenario: Re-importing leaves an existing folder alone
@e2e exclude app import runs at install, not from a page, and the folder id is internal

- **GIVEN** a register whose recorded folder still resolves
- **WHEN** the app import runs again
- **THEN** no new folder is created and the recorded folder id is unchanged

#### Scenario: A folder that cannot be made does not fail the import
@e2e exclude provisioning failure during app import is only logged; no page shows it

- **GIVEN** an app import whose folder provisioning fails for a register
- **WHEN** the import runs
- **THEN** the import still returns its result
- **AND** the failure is logged with the register id

### Requirement: A repair step provisions folders for registers imported earlier (REQ-RFAI-002)

A post-migration repair step SHALL ensure a Files folder for every register on the instance, across organisations, using the same bookkeeping write. It SHALL report how many folders it provisioned, found present and could not make, and SHALL NOT throw.

#### Scenario: An upgrade provisions a missing folder

- **GIVEN** a register imported before this change, with no folder
- **WHEN** the post-migration repair steps run
- **THEN** the register has a recorded folder id
- **AND** the step reports one provisioned folder
- @e2e exclude {runs from occ upgrade; covered by PHPUnit on CreateMissingRegisterFolders}

#### Scenario: The repair step skips when its services are unavailable
@e2e exclude the repair step runs from occ upgrade; no browser takes part

- **GIVEN** a container that cannot build the register mapper or the provisioner
- **WHEN** the repair step runs
- **THEN** it reports that it skipped and does not throw

### Requirement: A register's folder is created on its first upload, by whoever uploads (REQ-RFFU-001)

When a file is added to an object whose register has no folder yet, the system SHALL create the register's folder and record its id on the register as part of that upload. Recording the folder id SHALL NOT require permission to update registers and SHALL NOT depend on the caller's active organisation, so an upload without a Nextcloud session (a portal request) succeeds on a fresh instance. The folder id SHALL come from the folder the system created or found at the register's conventional path, never from request data. Whether the caller may upload to the object at all is unchanged.

#### Scenario: The first upload without a session creates and records the register folder

- **GIVEN** a register with no folder and a request with no Nextcloud user
- **AND** the caller is not allowed to update registers
- **WHEN** a file is added to one of the register's objects
- **THEN** the folder `Open Registers/<title> Register` is created in the OpenRegister system user's files
- **AND** its id is recorded on the register
- **AND** the upload does not fail on a register permission or organisation check
- @e2e exclude {backend folder provisioning with no OpenRegister UI; PHPUnit drives it with a fake root, and portaliq's portal-document-download e2e runs it live once its exclusion is lifted}

#### Scenario: A second upload reuses the recorded folder
@e2e exclude the recorded register-folder id is internal bookkeeping no screen shows

- **GIVEN** a register whose folder was created and recorded by an earlier upload
- **WHEN** a file is added to another object in that register
- **THEN** no new register folder is created
- **AND** the recorded folder id is not written again

#### Scenario: Two first uploads racing share one folder

- **GIVEN** two first uploads into the same register
- **AND** the other upload creates the register folder after this one found none
- **WHEN** this upload's folder creation is refused because the folder now exists
- **THEN** this upload uses the existing folder and succeeds
- @e2e exclude {a race cannot be staged in a browser; covered by PHPUnit with a fake root}

### Requirement: Recording a register's folder id is bookkeeping (REQ-RFFU-002)

Recording the folder id SHALL change only the register's folder field, on the register the upload resolved. It SHALL NOT change any other field, SHALL NOT change the register's version, and SHALL NOT dispatch a register-updated event, so no activity entry, webhook or notification says the register was edited. It SHALL only take effect while the stored folder field is still empty or holds the value read before the folder was made, so it never overwrites a folder id another request recorded first.

#### Scenario: Only the folder field is written, and no update event fires
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a register with no folder
- **WHEN** its folder id is recorded
- **THEN** only the folder field of that register changes
- **AND** no register-updated event is dispatched

#### Scenario: A register folder id recorded by another request is left alone
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a request that read the register while it had no folder
- **AND** another request recorded a folder id since
- **WHEN** this request records its folder id
- **THEN** the stored folder id stays the one the other request recorded
- **AND** this request's upload still succeeds

### Requirement: A file link points at the host the visitor used

Every absolute file address Open Register hands out (the public share link,
its `/download` form, and the authenticated preview and download addresses)
SHALL be built for the host of the current request, through Nextcloud's URL
generator, so `overwritehost`, `overwriteprotocol` and trusted proxies apply.
When there is no request (cron, occ) the address SHALL be built from
`overwrite.cli.url`, and only when that is empty from the URL generator's own
base. The address SHALL NOT take its host from an entry of `trusted_domains`,
and the order of that list SHALL NOT change any address.

#### Scenario: a visitor on localhost gets a localhost link

- **GIVEN** an instance whose `trusted_domains` are `localhost` and `nextcloud`
- **WHEN** a visitor on `http://localhost:8080` asks for the share link of token `abc123`
- **THEN** the link is `http://localhost:8080/index.php/s/abc123`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Files\Service\File\ShareUrlBuilderTest::testRequestOnLocalhostGivesALocalhostLink

#### Scenario: a visitor on the public host gets that host
@e2e exclude needs the instance reachable under two hostnames; the CI browser has one

- **GIVEN** an instance that answers on `zuiddrecht.nl` and `cloud.zuiddrecht.nl`, with `overwrite.cli.url` set to `https://cloud.zuiddrecht.nl`
- **WHEN** a visitor on `https://zuiddrecht.nl` asks for the share link of token `abc123`
- **THEN** the link is `https://zuiddrecht.nl/index.php/s/abc123`

#### Scenario: without a request the link uses the CLI URL

- **GIVEN** `overwrite.cli.url` is `https://cloud.zuiddrecht.nl/`
- **WHEN** a cron job or occ command builds the share link, preview address or download address of a file
- **THEN** each address starts with `https://cloud.zuiddrecht.nl/`
- @e2e exclude {no browser takes part in a cron run; unit-tested in tests/Unit/Service/File/ShareUrlBuilderTest.php}

#### Scenario: the order of trusted domains is irrelevant
@e2e exclude needs trusted_domains rewritten between runs; a config matter, not a page

- **GIVEN** any order of `trusted_domains`, including an empty list or a single entry
- **WHEN** a visitor on `http://localhost:8080` asks for the share link of token `abc123`
- **THEN** the link is `http://localhost:8080/index.php/s/abc123` every time

### Requirement: A schema can grant file rights apart from object rights

The permission catalogue SHALL publish `readFiles`, `addFiles` and `deleteFiles`, and the matrix SHALL accept them. When an effective authorization block names any of them, file actions on an object SHALL require `read` on the object and the file verb of the action (design D-4). When a block names none of them, file actions SHALL follow the object rule as before.

#### Scenario: a reader of files cannot add one

- **GIVEN** schema `case` whose authorization grants group `inspectors` `read` and `readFiles`
- **WHEN** a member of `inspectors` lists a case's files and then uploads one
- **THEN** the list answers 200 with the files
- **AND** the upload answers 403
- @e2e exclude a file-rights decision with no screen of its own (FilesController answers the denial's status); asserted by phpunit:Files\Service\File\ObjectFileAccessFailClosedTest::testAReaderOfFilesListsButCannotAdd

#### Scenario: adding is not deleting

- **GIVEN** group `intakers` with `read`, `readFiles` and `addFiles`
- **WHEN** a member uploads a file and then deletes it
- **THEN** the upload succeeds and the delete answers 403
- @e2e exclude a file-rights decision with no screen of its own (FilesController answers the denial's status); asserted by phpunit:Files\Service\File\ObjectFileAccessFailClosedTest::testAddingIsAllowedAndDeletingIsRefused

#### Scenario: a schema without file verbs keeps today's rule

- **GIVEN** a schema granting `read` and `update` and no file verb
- **WHEN** a member with `update` uploads a file
- **THEN** the upload succeeds as it does today
- @e2e exclude a file-rights decision with no screen of its own (FilesController answers the denial's status); asserted by phpunit:Files\Service\File\ObjectFileAccessFailClosedTest::testWithoutFileVerbsTheUpdateRightAddsAFile

### Requirement: A file in an object's folder can carry a read restriction (REQ-PFRR-001)

An app SHALL be able to restrict one file of an object to named users and groups through
`FileRestrictionService::restrict(fileId, users, groups, reason)`, change it by calling it again, and lift it with
`FileRestrictionService::lift(fileId)`. A restriction SHALL name at least one user or group and SHALL carry a
non-empty reason; the service SHALL record who set it and when. `restrictionOf(fileId)` SHALL answer the stored
restriction or null.

#### Scenario: A restriction is stored with who and when
@e2e exclude restrictions are set through a PHP service for other apps; OpenRegister has no screen or route for it
- **GIVEN** user `pieter` is signed in
- **WHEN** an app restricts file 42 to user `pieter` and group `woo-team` with reason "Commercially sensitive prices"
- **THEN** `restrictionOf(42)` answers users `[pieter]`, groups `[woo-team]`, that reason, `setBy` `pieter` and the time

#### Scenario: A restriction without principals or reason is refused
@e2e exclude restrictions are set through a PHP service for other apps; the refusal is an exception, not a page
- **WHEN** an app restricts a file with no users and no groups, or with an empty reason
- **THEN** the service throws `InvalidArgumentException` and stores nothing

#### Scenario: Lifting answers what was there
@e2e exclude restrictions are lifted through a PHP service for other apps; no screen or route
- **WHEN** an app lifts the restriction of file 42
- **THEN** the stored restriction is removed and the previous one is returned

### Requirement: A restricted file is readable only by its listed principals, administrators and admitted callers (REQ-PFRR-002)

`FileRestrictionGuard::mayRead(fileId)` SHALL answer true for a file without a restriction. For a restricted file it
SHALL answer true only when the caller is listed, is a member of a listed group, is an administrator, or is admitted
by a listener of `FileRestrictionAdmitEvent`. It SHALL answer false for an anonymous caller and when the restriction
cannot be read.

#### Scenario: A caller not listed is refused
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **GIVEN** file 42 is restricted to user `pieter` and group `woo-team`
- **WHEN** user `anna`, in neither, asks
- **THEN** the guard answers false

#### Scenario: A listed user, a group member and an admin are admitted
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **GIVEN** file 42 is restricted to user `pieter` and group `woo-team`
- **WHEN** `pieter`, a member of `woo-team`, or a member of `admin` asks
- **THEN** the guard answers true

#### Scenario: An app admits a caller through the event
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** file 42 is restricted and `anna` is not listed
- **WHEN** a listener of `FileRestrictionAdmitEvent` admits `anna` for file 42
- **THEN** the guard answers true for `anna`

#### Scenario: A lookup failure refuses
@e2e exclude a failing restriction lookup cannot be staged from a browser
- **WHEN** reading the restriction throws
- **THEN** the guard answers false

### Requirement: Every OpenRegister file path honours the restriction (REQ-PFRR-003)

Every OpenRegister path that lists or returns an object's file SHALL ask `FileRestrictionGuard` before it lists or
returns the file. A refused file SHALL be absent from a listing and SHALL answer 404 on a per-file endpoint, so the
caller cannot tell a restricted file from a missing one.

#### Scenario: The object folder listing leaves the file out
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **GIVEN** a case folder holding `Offerte.pdf` (restricted) and `Brief.pdf`
- **WHEN** a reader of the case who is not admitted lists the folder
- **THEN** the listing holds `Brief.pdf` only

#### Scenario: A rename or delete through the folder browser answers 404
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **WHEN** that reader renames or deletes `Offerte.pdf` by node id
- **THEN** the browser throws NotFoundException (404)

#### Scenario: The files list leaves the file out
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** that reader asks `GET /api/objects/{r}/{s}/{id}/files`
- **THEN** the restricted file is not in the result

#### Scenario: A per-file endpoint answers 404
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** that reader asks show, preview, versions, Office or any other per-file endpoint for the restricted file
- **THEN** the answer is 404

#### Scenario: Download by file id answers 404
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** that reader asks `GET /api/files/{fileId}/download` for the restricted file
- **THEN** the answer is 404

#### Scenario: The ZIP download leaves the file out
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **WHEN** that reader downloads the object's files as a ZIP
- **THEN** the restricted file is not in the archive

#### Scenario: Search leaves the file out
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **WHEN** a file search hit points at the restricted file
- **THEN** `FileReadScope` drops it for that reader

#### Scenario: The integration files leaf leaves the file out
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **WHEN** the files integration provider lists the object's files for that reader
- **THEN** the restricted file is not in the rows

#### Scenario: The rendered object leaves the file out
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **WHEN** that reader reads the object with its files, or a file-typed property names the restricted file
- **THEN** `@self.files` does not hold it and the property does not hydrate it

#### Scenario: An access link never describes it
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **WHEN** an access link to the object names the restricted file
- **THEN** no file descriptor is returned

#### Scenario: An admitted reader sees and opens the file on every path
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **WHEN** a listed user does any of the above
- **THEN** the file is listed and returned as it is today

### Requirement: A restricted file has no public link (REQ-PFRR-004)

Restricting a file SHALL remove its public link shares (share type 3). Publishing a restricted file SHALL be refused
while the restriction exists. Native Nextcloud paths (Files, WebDAV, `/f/<id>`, core preview) are outside this
guarantee; an object folder whose files may be restricted SHALL NOT be shared natively.

#### Scenario: Restricting revokes the public link
@e2e exclude a restriction can only be staged through the PHP service other apps call; an e2e run cannot set one
- **GIVEN** file 42 has a public link
- **WHEN** it is restricted
- **THEN** the public link share is deleted

#### Scenario: Publishing a restricted file is refused
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a caller publishes file 42 while it is restricted
- **THEN** the publish throws and no share is created

### Requirement: A download audit row names the file

The `file.downloaded` audit row SHALL carry the file's name in its data (`fileName`) beside its id.

#### Scenario: A medical report is opened

- **WHEN** a reader opens "Medisch verslag.pdf" on a case
- **THEN** the case's audit trail has a `file.downloaded` row whose `changed.data.fileName` is "Medisch verslag.pdf"
- @e2e exclude covered by tests/Unit/Controller/FilesDownloadAuditNamesTheFileTest.php::testTheDownloadRowNamesTheFile (phpunit)

### Requirement: Adding files rate limits anonymous callers and not signed-in users (REQ-FARL-001)

The endpoints that add files to an object (`FilesController::create`, `save` and `createMultipart`) SHALL limit an
anonymous caller to 30 requests a minute. A signed-in user SHALL have a user limit of their own that a batch upload
cannot reach, so only their rights on the object and the upload size bound them. Without a user limit Nextcloud
applies the anonymous limit to signed-in users as well, per IP (BUG-RATE-1).

#### Scenario: An anonymous caller is limited to 30 a minute
- **GIVEN** a caller without a Nextcloud session
- **WHEN** it sends more than 30 requests to add files within a minute
- **THEN** each request the object does not allow is refused (403)
- **AND** every request after the 30th gets 429 Too Many Requests
- @e2e exclude {rate-limit attributes, covered by PHPUnit in FileAddingPostureTest}

#### Scenario: A signed-in user adds a large batch
- **GIVEN** a signed-in user who may add files to an object
- **WHEN** they add 91 documents within a minute, as an editor adding a publication's documents in OpenCatalogi
- **THEN** every document is added and none gets 429
- @e2e exclude {rate-limit attributes, covered by PHPUnit in FileAddingPostureTest}

### Requirement: A stored file keeps a checksum from the moment it is uploaded

The system SHALL compute a SHA-256 checksum of every file when it is uploaded or
replaced, and store it with the file metadata. A later read of the file metadata MUST
return that checksum, and a fixity check MUST report a mismatch when the content no
longer matches it.

#### Scenario: an uploaded file can be proven unchanged

- **WHEN** a user uploads a file to a record and later asks for a fixity check on it
- **THEN** the file metadata carries the SHA-256 computed at upload, and the check reports the file as unchanged
- @e2e exclude covered by tests/Unit/Service/File/FileChecksumTest.php::testAnUploadedFileCarriesItsSha256 and tests/Unit/Service/File/FileChecksumTest.php::testAnUnchangedFileChecksAsUnchanged (phpunit)

### Requirement: A file property refuses a file outside its declared types or size

A file property MAY declare the file types it accepts and a largest size. The system MUST refuse an upload to that property whose type is not on the list or whose size is above the limit, before the file is stored, with a message that names the property and the types it accepts or the limit. A property without a list or a limit accepts any type and size the instance allows, apart from executables.

#### Scenario: A file of the wrong type is refused
- **GIVEN** a schema whose property `bijlage` accepts only `application/pdf`
- **WHEN** a user saves an object with a PNG image in `bijlage`
- **THEN** the save is refused with a message that names `bijlage`, the type `image/png` and the accepted type `application/pdf`
- **AND** no file is stored

#### Scenario: A file above the size limit is refused
- **GIVEN** the same property with a largest size of 5 MB
- **WHEN** a user saves an object with a 12 MB PDF in `bijlage`
- **THEN** the save is refused with a message that names the limit and the file's size

#### Scenario: A property without a list accepts any safe file
- **GIVEN** a file property that declares no types and no size
- **WHEN** a user saves an object with a spreadsheet in it
- **THEN** the file is stored
- @e2e exclude the save path decides it, the same for every client; asserted by phpunit:Service\Object\SaveObject\FilePropertyHandlerTest::testAPropertyWithoutAListStoresASpreadsheet

### Requirement: A Files action attaches a file to a register object

OpenRegister SHALL register a Files action, "Add to object", on files and
folders, that offers a picker over the register objects the current user may
write to, optionally narrowed by a consuming app's `fileActions.attachTargets`
declaration, and SHALL attach the chosen node through the existing file
upsert pipeline so the attachment is validated, owned, tagged and audited as
an uploaded file would be.

#### Scenario: a file in Files is attached to a case

- **GIVEN** a user who may write objects of schema `case` and a file in their Files
- **WHEN** they run "Add to object" on the file and pick a case by its title
- **THEN** the file appears on the case's files leaf and an audit entry names the user and the file

#### Scenario: the picker offers only writable objects

- **GIVEN** a user with read scope on register `archive` and write scope on register `cases`
- **WHEN** they open the picker
- **THEN** objects of `archive` are absent from the results

### Requirement: A Talk action saves a conversation to a register object

OpenRegister SHALL register a Talk conversation action, "Save chat to
object", that exports the conversation's messages as a text file and attaches
that file to the chosen object through the same pipeline as the Files action.

#### Scenario: a chat becomes a file on the object

- **GIVEN** a Talk conversation with three messages and a user who may write to schema `case`
- **WHEN** they run "Save chat to object" and pick a case
- **THEN** a text file holding the three messages with their authors and times appears on the case's files leaf
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Files\Service\Integration\TalkChatExporterTest::testThreeMessagesBecomeThreeLinesOldestFirst and phpunit:OCA\OpenRegister\Tests\Unit\Files\Service\Integration\TalkChatExporterTest::testTheRouteAttachesTheTranscript

### Requirement: A reader can browse an object's folder without a share that outlives the read rule

A person who may read an object SHALL be able to browse the object's folder in the
shared files browser, and a person who may update it SHALL be able to add files
there. Access SHALL follow the object's access rules on every request.
OpenRegister SHALL NOT create a Nextcloud share to give a reader the folder,
because a share on an object folder is an object grant and would keep admitting
the reader after the rule that admitted them stops doing so.

#### Scenario: a reader browses the case folder

- **GIVEN** a schema that grants `read` to group `vergunningen`, user `bea` in that group, and a case with two files in its folder
- **WHEN** `bea` opens the case's files tab
- **THEN** the files browser lists the case folder with the two files, read through the object's folder endpoint
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

#### Scenario: access ends on the next request

- **GIVEN** `bea` could browse the case folder
- **WHEN** the rule that admitted her no longer does
- **THEN** her next request for the folder answers 404 and lists nothing
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

#### Scenario: no mirror share

- **GIVEN** any reader listing any object's folder
- **WHEN** the listing answers
- **THEN** no new Nextcloud share exists on the object folder
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

### Requirement: Listing an object's folder and its subfolders follows the object's read rule

`GET /api/objects/{register}/{schema}/{id}/folder` SHALL list the files and
folders directly inside the object folder, or inside the subfolder named by
`path` relative to it, only for a caller who may read the object. Each entry
SHALL carry its id, name, type (`file` or `folder`), mime type, size, modified
time and path relative to the object folder. The answer SHALL say whether the
caller may change the folder (`canChange`), which is true exactly when the caller
may update the object. A caller who may not read the object SHALL get 404, the
answer an object read gives. A `path` with an empty, `.` or `..` segment, a
backslash or a NUL SHALL be refused with 400 before any lookup, and a `path` that
is not a folder of the object SHALL answer 404.

#### Scenario: a reader lists a subfolder

- **GIVEN** a case whose folder holds a file and a subfolder `Bijlagen` with one file, and `bea` may read but not update the case
- **WHEN** `bea` lists the folder, then lists `path=Bijlagen`
- **THEN** the first listing holds the file and the folder `Bijlagen`, the second holds the subfolder's file with path `Bijlagen/<name>`, and both say `canChange: false`
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

#### Scenario: a person who may not read the case gets 404

- **GIVEN** a user who may not read the case
- **WHEN** they list its folder or any subfolder
- **THEN** the answer is 404 and names no file
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

#### Scenario: a path cannot leave the object folder

- **GIVEN** a reader of the case
- **WHEN** they list `path=../<another object>` or `path=Bijlagen/../..`
- **THEN** the answer is 400 and nothing outside the case folder is read
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

### Requirement: Changing an object's folder and its subfolders follows the object's update rule

Creating a subfolder, uploading files into the object folder or a subfolder,
renaming a file or folder, and deleting a file or folder inside the object folder
SHALL each require update on the object: 404 for a caller who may not read it,
403 for a reader who may not update it. A new name SHALL be one path segment. A
name already taken in the target folder SHALL answer 409 and change nothing. A
node id that is not inside the object folder, or that is the object folder
itself, SHALL answer 404. An upload SHALL go through the same pipeline as every
other object file upload. Renaming or deleting a folder that holds a file locked
by someone else SHALL answer 409.

#### Scenario: a person who may update the case adds a subfolder and a file in it

- **GIVEN** a user who may update the case
- **WHEN** they create folder `Bijlagen` and upload `brief.txt` into `path=Bijlagen`
- **THEN** listing `path=Bijlagen` shows `brief.txt`, and downloading it through the case's `files/{fileId}` endpoint returns its content
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

#### Scenario: a reader may not change the folder

- **GIVEN** `bea` may read but not update the case
- **WHEN** she creates a folder, uploads a file, renames or deletes a node
- **THEN** each answers 403 and the folder is unchanged
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

#### Scenario: a taken name is refused

- **GIVEN** the case folder holds `Bijlagen`
- **WHEN** an updater creates another folder `Bijlagen` or renames a file to `Bijlagen`
- **THEN** the answer is 409 and nothing changes
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

#### Scenario: a node of another object is not reachable

- **GIVEN** an updater of case A and the id of a file in case B's folder
- **WHEN** they rename or delete that id through case A
- **THEN** the answer is 404 and case B's file is unchanged
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

#### Scenario: an updater renames and deletes a subfolder

- **GIVEN** an updater and a subfolder `Bijlagen` holding a file
- **WHEN** they rename it to `Stukken`, then delete `Stukken`
- **THEN** the listing shows `Stukken` after the rename and neither folder after the delete
- @e2e tests/e2e/ci/object-folder-browser.spec.ts

### Requirement: An anonymous write creates only allow-listed tags, as the file account (REQ-FAAT-001)

When a write has no Nextcloud user (a token-authorised anonymous caller), openregister SHALL create a tag that does not exist yet only when its name starts with a prefix on the allow-list in code (`object:` and app-named prefixes such as `portaliq-form-field:`) and has something after the prefix. It SHALL create such a tag as its own file account and SHALL restore the caller's empty subject and incognito state afterwards, also when the create fails. Any other label SHALL be handed to Nextcloud as before, which refuses it for a caller without a user. A caller with a user SHALL be unchanged.

#### Scenario: An anonymous upload gets its object link and field tag
- **GIVEN** a caller without a Nextcloud user writing a file with tags `object:<uuid>` and `portaliq-form-field:photo`, neither existing yet
- **WHEN** openregister attaches the tags
- **THEN** both tags are created as openregister's file account and assigned to the file
- **AND** afterwards the caller still has no user and incognito mode is as it was
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\File\TaggingHandlerAnonymousCreateTest::testAnAnonymousWriteCreatesTheObjectAndFieldTagsAsTheFileAccount

#### Scenario: An anonymous caller cannot mint another tag
- **GIVEN** a caller without a Nextcloud user
- **WHEN** a write asks for the new tag `confidential`, or for the bare prefix `portaliq-form-field:`
- **THEN** openregister does not create it as the file account
- @e2e exclude covered by tests/Unit/Service/File/TaggingHandlerAnonymousCreateTest.php::testAnAnonymousCallerCannotMintAnotherTag (phpunit)

#### Scenario: A signed-in caller is unchanged
- **GIVEN** a signed-in user
- **WHEN** a write asks for a new `portaliq-form-field:photo` tag
- **THEN** Nextcloud decides with that user's own rights
- @e2e exclude covered by tests/Unit/Service/File/TaggingHandlerAnonymousCreateTest.php::testASignedInCallerIsUnchanged (phpunit)

### Requirement: Adding a file to an object dispatches an event (REQ-OFAE-001)

When a file is added to an object through the files API (`files#create` with content or with a `source` URL, and `files#createMultipart`), OpenRegister MUST dispatch `OCA\OpenRegister\Event\FileAddedEvent` after the file is stored, once per stored file, carrying the object uuid, the file id and the data `fileName`, `register` and `schema`. A listener that throws MUST NOT fail the add or change its answer. A failed add MUST NOT dispatch.

#### Scenario: Posting a file dispatches the event
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** an object `obj-1` in register 5, schema 9
- **WHEN** `besluit.pdf` is posted to its files
- **THEN** one `FileAddedEvent` is dispatched after the add, with object `obj-1`, the new file id and data `{fileName: besluit.pdf, register: 5, schema: 9}`

#### Scenario: A multipart upload dispatches per file
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **WHEN** two files are uploaded in one multipart request
- **THEN** two `FileAddedEvent`s are dispatched, each after its own add

#### Scenario: A failing listener does not fail the add
<!-- @e2e exclude Listener isolation; proven by FilesControllerFileAddedEventTest::testAFailingListenerDoesNotFailTheAdd. -->

- **GIVEN** a listener of `FileAddedEvent` that throws
- **WHEN** a file is posted
- **THEN** the answer is 200 with the file

### Requirement: Text extraction has a stated ceiling and a file above it stays findable (REQ-LFH-001)

The setting `textExtraction.maxBytes` (default 104857600, the 100 MB of today's unread `maxFileSizeMB`) SHALL be returned by `GET /api/settings/files` and shown on the file configuration page. `TextExtractionService::extractFile()` SHALL compare the file size to it before reading content. A file above it SHALL NOT be read; it SHALL get the metadata chunk only, an extraction status `skipped-too-large` with the ceiling that applied, and SHALL remain findable through file search by name and by its object's metadata. Every search hit and every `GET /api/files/{fileId}/extraction-status` response for such a file SHALL carry `textSearched: false`.

#### Scenario: a large scan is findable by its name, and says it was not text-searched
@e2e exclude needs a 300 MB upload and a background extraction run, too heavy for the browser job
- **GIVEN** `textExtraction.maxBytes` of 50 MB and a 300 MB PDF `raadsdossier-2024.pdf` attached to an object
- **WHEN** extraction runs and an officer searches files for `raadsdossier`
- **THEN** the file is in the results with `textSearched: false`
- **AND** its extraction status reads `skipped-too-large` with the 50 MB ceiling

#### Scenario: the ceiling is stated
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an instance upgraded with `maxFileSizeMB` 100
- **WHEN** a caller reads `GET /api/settings/files`
- **THEN** the body holds `textExtraction.maxBytes` 104857600, and `maxFileSize` and `maxFileSizeMB` are gone

#### Scenario: content of a file over the ceiling is never read
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a file one byte over the ceiling
- **WHEN** `extractFile()` runs
- **THEN** the file's content is not opened and no text chunk is written

### Requirement: A large file uploads in parts with stated boundaries (REQ-LFH-002)

`POST /api/objects/{register}/{schema}/{id}/uploads` with `{name, size, sha256}` SHALL open an upload session after the same object access check as a file upload, and SHALL answer `{uploadId, partSize, partCount, parts: [{n, start, end}], expiresAt}`, with `partSize` from `upload.partSizeBytes` (default 10485760). `PUT .../uploads/{uploadId}/parts/{n}` SHALL store part n and SHALL refuse with 400 a part whose byte length differs from its stated range. A session SHALL be usable only by the user who opened it. Parts SHALL be stored in the app's data store, not in the object's folder.

#### Scenario: an integrator uploads a 95 MB mail export in parts
@e2e exclude parted upload is an integrator API; the upload dialog sends whole files
- **GIVEN** an object the integrator may update and `upload.partSizeBytes` 10 MiB
- **WHEN** it opens a session for a 95 MB file
- **THEN** the answer states ten parts with their byte ranges, the last one shorter
- **AND** ten `PUT` requests with those ranges are each accepted

#### Scenario: a wrongly sized part is refused
@e2e exclude parted upload is an integrator API; the upload dialog sends whole files

- **GIVEN** an open session whose part 3 spans 10485760 bytes
- **WHEN** a part 3 of 9000000 bytes is sent
- **THEN** the response is 400 naming the expected length and nothing is stored

#### Scenario: another user cannot write into the session
@e2e exclude parted upload is an integrator API; the upload dialog sends whole files

- **GIVEN** a session opened by user A
- **WHEN** user B sends a part for it
- **THEN** the response is 404 and nothing is stored

### Requirement: An interrupted upload resumes and states its completeness (REQ-LFH-003)

`GET .../uploads/{uploadId}` SHALL return `received`, `missing` and `complete`. `POST .../uploads/{uploadId}/complete` SHALL refuse with 409, naming the missing parts or the mismatch, when any part is missing, the assembled size differs from the declared size or the SHA-256 differs; it SHALL then create no file. On success it SHALL run the shared upload checks on the assembled bytes, create the file through the same path as `files#create`, delete the parts and return the file. An unfinished session SHALL be removed after `upload.sessionTtl` (default `PT24H`) by a background job.

#### Scenario: a broken connection resumes from the last received part
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a ten part upload whose connection broke after part 6
- **WHEN** the client reads the session
- **THEN** it reads parts 1 to 6 received, 7 to 10 missing and `complete: false`
- **AND** after sending 7 to 10 and completing, the file is on the object with the declared SHA-256

#### Scenario: a mismatched checksum creates nothing
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** all parts received but one part's bytes altered in transit
- **WHEN** the client completes
- **THEN** the response is 409 naming the checksum mismatch, and the object has no new file

#### Scenario: an abandoned session is cleaned up
<!-- @e2e exclude Background job; covered by PHPUnit UploadSessionCleanupJobTest::testAnExpiredSessionIsRemoved. -->

- **GIVEN** a session last touched 25 hours ago
- **WHEN** the cleanup job runs
- **THEN** its parts and the session are gone

### Requirement: One configurable root holds every managed file (REQ-RDS-001)

A `DocumentStore` service SHALL own the root of OpenRegister's managed tree: the folder named by app config
`document_store_root` in the `openregister` account's home, `Open Registers` when unset. Every class that creates,
finds or recognises managed folders (`FileService`, `FolderManagementHandler` including its path patterns, and
`ObjectFileMigration`) SHALL read the root from `DocumentStore`, and no other literal `Open Registers` SHALL remain
in `lib/`. A root that does not exist SHALL be created on first use exactly as `Open Registers` is today. Setting a
root that already holds managed folders of another installation SHALL be refused.

#### Scenario: A fresh installation on a separate store
<!-- @e2e exclude Integration level: DocumentStoreSwapTest mounts a store with files_external, which a browser test cannot set up. -->
- **GIVEN** an External storage mount `Documents` for the `openregister` account and `document_store_root` set to `Documents`
- **WHEN** an officer uploads the first file to an object
- **THEN** the register and object folders SHALL be created under `Documents` and the file's bytes SHALL be on the mount's storage

#### Scenario: Unset means today's behaviour
@e2e exclude where the bytes land in storage is not shown on any OpenRegister screen
- **GIVEN** no `document_store_root` set
- **WHEN** a file is uploaded
- **THEN** it SHALL land under `Open Registers` as it does today

### Requirement: The product names the store that holds the documents (REQ-RDS-002)

`GET /api/settings/files` SHALL return `documentStore` `{root, storageId, backend, mountPoint, separate, freeBytes}`,
where `backend` is `local`, `object-storage` (with the class name) or `external` (with the External storage backend
name), `separate` is true when the root's storage is not the instance's primary storage, and `freeBytes` is null
when the storage does not report it. The file configuration admin page SHALL show it, and
`occ openregister:document-store:status` SHALL print it and exit 0.

#### Scenario: The administrator reads where documents live
- **GIVEN** the default root on the instance's primary storage
- **WHEN** an administrator opens the file configuration settings page
- **THEN** it SHALL show the root `Open Registers`, the backend of the primary storage and that the store is not separate

#### Scenario: A separate store is named as separate
<!-- @e2e exclude Integration level: DocumentStoreSwapTest reads status after mounting a store with files_external, which the Playwright job cannot create. -->
- **GIVEN** the root on an External storage mount with the `local` backend
- **WHEN** `occ openregister:document-store:status` runs
- **THEN** it SHALL print the root, the backend `external (local)` and that the store is separate from the instance's primary storage

### Requirement: Document bytes are read and written only through the Files API (REQ-RDS-003)

No code in `lib/` that reads or writes a managed file SHALL use a local filesystem path: `getLocalFile()`,
`getLocalFolder()`, the `datadirectory` system value or a PHP file function on a path derived from them. The
configuration cache's `appdata_openregister` path is the one named exception, because it holds no documents.

#### Scenario: A local path shortcut is caught
@e2e exclude a static check in the unit suite, not runtime behaviour
- **GIVEN** a change that reads a managed file with `getLocalFile()`
- **WHEN** the unit suite runs
- **THEN** `DocumentBytePathTest` SHALL fail naming the file and line

### Requirement: An existing corpus moves to another store without losing anything (REQ-RDS-004)

`occ openregister:document-store:move --to <path>` SHALL move the managed tree, register by register, into a root on a
different storage in the `openregister` account's home, and SHALL refuse a target on the same storage. Per register
it SHALL: refuse uploads into that register with 503 `{error: "document-store-move"}` while it runs; copy every file
and its earlier versions oldest first; verify each copy by SHA-256 against its source; rewrite every OpenRegister
reference to a moved file or folder (each column and object property listed in one `DocumentReferenceMap`) from the
old id to the new id, recording one audit trail entry per object changed; recreate user, group and link shares with
the same token, permissions, expiry and label; copy the system tags; and only when all of that succeeded mark the
register switched. A register with a failed verification, a link share it cannot recreate, or a password-protected
link share SHALL NOT be switched, SHALL keep its old references, and SHALL be named in the report with the files.
When the target keeps no versions and a register's files have earlier versions, that register SHALL be refused
unless `--without-earlier-versions` is passed, which SHALL be recorded per file in the report and the audit trail.
When every register is switched, `document_store_root` SHALL be set to the target and the old root renamed to
`<root> (moved <date>)`. `--dry-run` SHALL report counts and refusals and change nothing. A rerun SHALL continue
from the registers not yet switched, using the recorded mapping. `--purge-source` SHALL delete the renamed old tree
only when every file in it maps to a verified copy, and SHALL otherwise delete nothing and name the files.

#### Scenario: A failed copy switches nothing
<!-- @e2e exclude Unit level: DocumentStoreMoveTest injects a corrupted copy; a browser cannot corrupt a byte in transit. -->
- **GIVEN** a register with three files, where the copy of one does not match its source's SHA-256
- **WHEN** the move runs
- **THEN** the register SHALL NOT be switched, every reference SHALL still point at the old ids, the old tree SHALL be untouched, and the report SHALL name that file

#### Scenario: A password-protected publication stops its register
@e2e exclude the store move runs from occ and reports on the console
- **GIVEN** a register with a file published through a password-protected link share
- **WHEN** the move runs
- **THEN** that register SHALL NOT be switched and the report SHALL name the file and the reason

#### Scenario: Uploads wait while a register moves
@e2e exclude needs a store move in progress, which runs from occ; the 503 window cannot be held for a browser
- **GIVEN** a register being moved
- **WHEN** an integrator posts a file to one of its objects
- **THEN** the response SHALL be 503 with error `document-store-move` and nothing SHALL be written, and a read of an existing file SHALL still return its bytes

### Requirement: Swapping the store is proven end to end (REQ-RDS-005)

An integration test SHALL run in CI against a real Nextcloud with the External storage app enabled, and SHALL fail,
never skip, when it cannot. It SHALL create an object with a file in a register on the default store, publish the
file through a link share and tag it, mount a second store with the `local` backend for the `openregister` account,
run the move, and then assert: the object's file property and the register and object folders point at nodes on the
new storage; the bytes read through OpenRegister's file API equal the original; the public link with the same token
serves the same bytes; the tag and the earlier version are present; and a new upload lands on the new storage.

#### Scenario: The store is swapped and nothing a reader holds breaks
<!-- @e2e exclude Integration level: DocumentStoreSwapTest is the end-to-end proof; it needs occ and a files_external mount, which the Playwright job cannot create. -->
- **GIVEN** a published file with an earlier version and a tag in a register on the default store
- **WHEN** a second store is mounted, `occ openregister:document-store:move --to <mount>` runs, and `status` is read
- **THEN** status SHALL name the new store as separate, the same OpenRegister reference and the same public link SHALL return identical bytes, the tag and the earlier version SHALL be present, and the next upload SHALL land on the new store

### Requirement: OpenRegister's own account holds every managed folder (REQ-OFOA-001)

The system SHALL create every register folder and every object folder it manages in the home of the `openregister` account, whoever is signed in when the folder is made. The account that saves an object SHALL NOT receive a folder, a copy of a file, or a share of a managed folder. A folder a caller bound with `@self.folder` to a node outside `Open Registers/` SHALL keep its owner.

#### Scenario: An intake account saves a submission with attachments

- **GIVEN** a schema whose authorization grants `create` to group `openformulieren-intake` and `read` and `update` to group `openformulieren-behandelaars`
- **AND** account `of-intake` is a member of `openformulieren-intake`
- **WHEN** `of-intake` saves a submission and adds two attachment files to it
- **THEN** the object folder is `/openregister/files/Open Registers/<register>/<object>`
- **AND** both files are owned by the `openregister` account
- @e2e exclude {backend storage placement with no UI of its own; covered by PHPUnit against a real FolderManagementHandler with a fake root}

#### Scenario: The saving account holds no private copy
@e2e exclude a WebDAV listing of a service account's home; no screen shows it

- **GIVEN** `of-intake` saved a submission with two attachments
- **WHEN** the home of `of-intake` is listed over WebDAV
- **THEN** it contains no `Open Registers` folder and no copy of either attachment
- **AND** no share of the object folder names `of-intake`

#### Scenario: A folder bound outside the managed tree keeps its owner
@e2e exclude file ownership in another user's home is not shown on any OpenRegister screen

- **GIVEN** user `alice` binds an object to folder `42` in her own home with `@self.folder`
- **WHEN** a file is added to that object
- **THEN** the file is created in folder `42`, owned by `alice`
- **AND** the `self-folder-access-control` rules still apply to the bind

### Requirement: Reading an object's files follows the object's read rule (REQ-OFOA-002)

Every file read of an object SHALL require read on that object, decided by the same rule that decides reading the object. File reads are: list, show, download, download by file id, preview, versions, ZIP export, extracted text and file search hits. A caller who may not read the object SHALL get HTTP 404 and SHALL receive no file content, no file metadata and no file count. After the check, the system SHALL read the file as the `openregister` account, so the caller needs no Nextcloud access to the file itself.

#### Scenario: A handler group member reads the intake's attachments

- **GIVEN** a submission saved by `of-intake` with two attachments
- **AND** user `behandelaar` is a member of `openformulieren-behandelaars`, which the schema grants `read`
- **WHEN** `behandelaar` lists the files of the submission
- **THEN** the response lists both attachments
- **AND** `behandelaar` can download each of them with its original bytes
- @e2e exclude {a files API read with no screen of its own; asserted by phpunit:Controller\FilesControllerObjectAccessTest::testAHandlerGroupMemberListsTheIntakesAttachments (a member of the granted group lists both attachments, total 2)}

#### Scenario: A user outside the authorized groups is refused

- **GIVEN** the same submission
- **AND** user `gewoon` is in no group the schema grants `read`, and is not the object's owner
- **WHEN** `gewoon` lists the files of the submission
- **THEN** the response is HTTP 404, as reading the object is
- **AND** the response carries no file name, no file id and no file count
- @e2e exclude {a files API refusal with no screen of its own; asserted by phpunit:Controller\FilesControllerObjectAccessTest::testANonMemberGets404AndNoFileList (a user in no read group gets 404 with no results and no total, and the files are never listed)}

#### Scenario: A user outside the authorized groups cannot fetch a file by id
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** the same submission and user `gewoon`
- **AND** `gewoon` knows the file id of one attachment
- **WHEN** `gewoon` downloads that file id through the download-by-id endpoint
- **THEN** the response is HTTP 404
- **AND** no file content is returned

#### Scenario: An admin reads the attachments
@e2e exclude covered by tests/Unit/Controller/FilesControllerObjectAccessTest.php::testAnAdminListsAndDownloadsBothAttachments (phpunit)

- **GIVEN** the same submission
- **AND** user `admin` is a member of the `admin` group
- **WHEN** `admin` lists and downloads the files of the submission
- **THEN** both attachments are listed and downloaded

#### Scenario: The saving account reads through the object rule
@e2e exclude the saving account is a service login, and where the bytes are read from is internal

- **GIVEN** the same submission, owned by `of-intake`
- **WHEN** `of-intake` lists the files of the submission
- **THEN** both attachments are listed, because the owner rule lets `of-intake` read its own object
- **AND** the files are read from the `openregister` account's home, not from the home of `of-intake`

#### Scenario: File search shows hits only on readable objects

- **GIVEN** text extracted from an attachment of the submission
- **WHEN** `behandelaar` and `gewoon` each search for a word in that text
- **THEN** `behandelaar` gets the hit
- **AND** `gewoon` does not

### Requirement: Changing an object's files follows the object's update rule (REQ-OFOA-003)

Every change to an object's files SHALL require update on that object, decided by the same rule that decides updating the object. Changes are: create, save, multipart upload, update, rename, labels, metadata, lock, unlock, restore a version, batch and delete. A caller who may read the object but not update it SHALL get HTTP 403. Copying a file SHALL require read on the source object and update on the target object. Moving a file SHALL require update on both. After the check, the system SHALL write the file as the `openregister` account.

#### Scenario: A handler copies the intake's attachments to the case
@e2e exclude the handoff copy is run by the intake integration, not from a page

- **GIVEN** a submission saved by `of-intake` with two attachments
- **AND** a case object that `behandelaar` may update
- **WHEN** the handoff copies both attachments from the submission to the case, acting as `behandelaar`
- **THEN** both copies exist in the case's folder in the `openregister` account's home
- **AND** each attachment is marked `copiedToCase: true`

#### Scenario: A reader who may not update cannot add a file

- **GIVEN** an object that user `lezer` may read but not update
- **WHEN** `lezer` uploads a file to it
- **THEN** the response is HTTP 403
- **AND** no file is created
- @e2e exclude an HTTP contract (403) decided by the access check every upload route passes; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Files\Service\File\ObjectFileAccessFailClosedTest::testAReaderWhoMayNotUpdateCannotAddAFile

### Requirement: Existing files move into OpenRegister's own account (REQ-OFOA-004)

On upgrade the system SHALL move every managed register and object folder that sits in a person's home into the `openregister` account's home. The move SHALL keep every file id and folder id. Tags, OpenRegister file records, extracted text, published links and shares with people SHALL keep working on the moved files: every share of a moved file SHALL name the `openregister` account as its owner and initiator, except a share made with that account itself. A folder the step cannot move SHALL stay where it is, SHALL be logged and SHALL be counted. The step SHALL NOT delete any file. Running the step again SHALL move only what is left. The step SHALL move files on any storage backend, including S3 primary storage and with server-side encryption on, through the Files API so the file id survives. Only when it cannot read the storage that holds a tree SHALL it move nothing there, leave the files where they are and tell the admin why. A file that a move still gives a new id SHALL be counted and logged with its old and new id. `occ openregister:files:move-to-account --dry-run` SHALL report what a run would move, and on which storage, without moving anything. The step SHALL set the `openregister` account's quota to unlimited unless an admin already set one. Until a run of the step leaves no folder behind, the system SHALL treat an `Open Registers` tree in any home as managed; once a run leaves nothing behind and is not refused, the system SHALL treat only the `openregister` account's home as managed, until a later run leaves a folder behind again.

#### Scenario: An intake's attachments migrate

- **GIVEN** an instance upgraded from a version that stored submission `a184fccf`'s attachments in `/of-intake/files/Open Registers/OpenConnector Register/a184fccf/`
- **WHEN** the upgrade runs the migration step
- **THEN** both attachments are in `/openregister/files/Open Registers/OpenConnector Register/a184fccf/`
- **AND** their file ids are unchanged, and the object's stored folder id still resolves
- **AND** `behandelaar` now lists both attachments
- @e2e exclude {upgrade migration; covered by a repair-step integration test on the Nextcloud test image with seeded homes}

#### Scenario: A published link keeps working after the move

- **GIVEN** a published attachment with a public link token
- **WHEN** the migration step moves its folder
- **THEN** the public link returns the same file
- **AND** the share's owner and initiator are the `openregister` account
- @e2e exclude {public share after migration; covered by a repair-step integration test}

#### Scenario: A colleague's share keeps working after the move

- **GIVEN** `dave` shared a file in his `Open Registers` tree with `admin`
- **WHEN** the migration step moves the file
- **THEN** `admin` still opens the file through the share
- **AND** the share's owner and initiator are the `openregister` account
- @e2e exclude {share after migration; proven live on NC34 + PostgreSQL 16 (S3 primary and server-side encryption), unit-tested on the re-owner}

#### Scenario: Two homes hold folders for the same register

- **GIVEN** `alice` and `bob` each hold a folder for register `zaken` with different object folders inside
- **WHEN** the migration step runs
- **THEN** every object folder of both ends up under the one `zaken` folder in the `openregister` home
- **AND** a file name that clashes inside one object folder gets a numeric suffix rather than replacing the other file
- @e2e exclude {merge rules; covered by PHPUnit on the repair step with a fake root}

#### Scenario: A folder that cannot be moved is left and reported

- **GIVEN** an object folder whose move fails, for example because it is locked
- **WHEN** the migration step runs
- **THEN** that folder stays where it was with all its files
- **AND** the step reports it in its count of folders left
- **AND** a later run moves it once it can
- @e2e exclude {failure and retry path; covered by PHPUnit on the repair step}

#### Scenario: A clear run narrows the managed tree to the openregister home

- **GIVEN** a run of the migration step that left no folder behind and was not refused
- **WHEN** a node under `/alice/files/Open Registers/` is checked
- **THEN** it is not treated as a managed folder
- **AND** a node under `/openregister/files/Open Registers/` still is
- **AND** while any run leaves a folder behind, or is refused, both forms stay managed
- @e2e exclude {internal path rule; covered by PHPUnit on FolderManagementHandler and the repair step}

#### Scenario: Migration on S3 primary storage moves the files and keeps their ids
@e2e exclude needs S3 primary storage and an upgrade migration; the CI instance has neither

- **GIVEN** an instance whose primary storage is S3
- **AND** managed folders sit in people's homes
- **WHEN** the migration step runs
- **THEN** every managed folder moves into the `openregister` account's home
- **AND** every moved file keeps its file id

#### Scenario: Migration with server-side encryption on moves the files
@e2e exclude needs server-side encryption and an upgrade migration; the CI instance has neither

- **GIVEN** an instance with server-side encryption on
- **AND** managed folders sit in people's homes
- **WHEN** the migration step runs
- **THEN** the files move into the `openregister` account's home, re-encrypted for that account, and keep their file ids

#### Scenario: A storage that cannot be read refuses and explains

- **GIVEN** a home whose storage cannot be read
- **WHEN** the migration step runs
- **THEN** nothing under that home is moved
- **AND** the step reports, in `occ` output and in the admin warnings, that it could not read the storage and the files stay where they are
- @e2e exclude {storage failure; covered by PHPUnit on ObjectFileMigration}

#### Scenario: The dry run shows what would move

- **GIVEN** managed folders sit in people's homes
- **WHEN** the admin runs `occ openregister:files:move-to-account --dry-run`
- **THEN** the command prints the homes, folders and files a run would move, the storage kind of each home, the homes it cannot read and whether encryption is on
- **AND** nothing is moved and no setting is written
- @e2e exclude {occ surface with no page; covered by PHPUnit on the command}

### Requirement: The acting person is the actor of a file action (REQ-OFOA-005)

OpenRegister's audit trail SHALL record the acting person as the actor of every file action on an object, not the `openregister` account. The acting person is the session user, or the identity of an explicit run-as scope.

#### Scenario: A handler's download is attributed to the handler
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** `behandelaar` downloads an attachment of a submission
- **WHEN** the audit trail of the submission is read
- **THEN** the download entry names `behandelaar` as the actor

### Requirement: Nextcloud Office opens an object's document by the object rule (REQ-OFOA-006)

When Nextcloud Office (richdocuments) is enabled, the system SHALL let a person open an object's document in Office by the object's rule. A person with `update` on the object SHALL open it for editing, and a save SHALL write a new version of the same file, attributed to that person. A person with only `read` SHALL open it read-only, and a save SHALL be refused. A person without `read` SHALL get HTTP 404 and SHALL NOT receive a token. The Office admin settings for who may use and edit with Office SHALL still apply. When Office is not available, the open request SHALL get HTTP 409 with a message saying so.

#### Scenario: An update holder edits the document and it is saved as a new version

- **GIVEN** a case with `report.odt`, saved by `of-intake`
- **AND** `behandelaar` may update the case
- **WHEN** `behandelaar` opens `report.odt` in Office, changes the text and saves
- **THEN** `report.odt` keeps its file id and holds the new text
- **AND** the file has one more version than before
- **AND** the change is attributed to `behandelaar`

#### Scenario: A read-only holder opens the document read-only

- **GIVEN** the same case
- **AND** `lezer` may read the case but not update it
- **WHEN** `lezer` opens `report.odt` in Office
- **THEN** the document opens with write access off
- **AND** a save attempt with that token is refused and the file does not change

#### Scenario: A person without access cannot open the document

- **GIVEN** the same case
- **AND** `gewoon` may not read the case
- **WHEN** `gewoon` asks to open `report.odt` in Office
- **THEN** the response is HTTP 404
- **AND** no WOPI token is created

#### Scenario: Office is not installed
@e2e exclude needs an instance without richdocuments; the e2e instance runs Collabora

- **GIVEN** an instance without richdocuments enabled
- **WHEN** a person who may read the case asks to open `report.odt` in Office
- **THEN** the response is HTTP 409 with a message that Nextcloud Office is not available

### Requirement: Every upload is scanned by files_antivirus, and without it nothing is accepted (REQ-UMS-001)

Every OpenRegister upload path SHALL call `MalwareScanGate` on the bytes before writing a file. When `files_antivirus` is not installed and enabled, or its scanner cannot be obtained, the upload SHALL be refused with 503 `{error: "malware-scan-unavailable", app: "files_antivirus"}` and nothing SHALL be written. A file whose scan reports infected SHALL be refused with 422 `{error: "malware-found", file, finding}` and nothing SHALL be written. A scan that errors or returns an unchecked status SHALL be refused like an unavailable scanner. A clean file SHALL carry `malwareScan` `{verdict: "clean", engine, scannedAt, members}` in its metadata. The scan state SHALL be returned by `GET /api/settings/files` and shown on the file configuration page.

#### Scenario: an infected upload is refused
- **GIVEN** `files_antivirus` installed with a working scanner
- **WHEN** an officer uploads the EICAR test file to a publication
- **THEN** the upload is refused naming the file and the finding, and the publication has no new file
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Sharing\AccessLinkActsTest::testAnInfectedUploadIsRefusedAndNotStored

#### Scenario: no scanner, no upload
- **GIVEN** `files_antivirus` is not installed
- **WHEN** an integrator posts a file to an object
- **THEN** the response is 503 naming `files_antivirus`, nothing is written, and the file configuration page says uploads are refused until it is installed
- @e2e exclude covered by tests/Unit/Service/File/MalwareScanGateTest.php::testAnAbsentAppRefusesTheUpload (phpunit); nothing written: tests/Unit/Service/File/ObjectFileCarrierTest.php::testWithoutAScannerNothingIsWritten; page notice: src/views/settings/sections/MalwareScanStatus.spec.js

#### Scenario: a clean file says it was scanned
@e2e exclude the scan verdict lives in file metadata the API returns; no screen shows it

- **GIVEN** a clean PDF
- **WHEN** it is uploaded
- **THEN** its metadata carries `malwareScan.verdict` `clean`, the engine and the moment

#### Scenario: a scanner error is not a pass
@e2e exclude needs a scanner stub that returns an unchecked status; cannot be staged from a browser

- **GIVEN** a scanner that returns an unchecked status
- **WHEN** a file is uploaded
- **THEN** it is refused as if no scanner were available

### Requirement: Each archive member is scanned on its own (REQ-UMS-002)

For an archive, `MalwareScanGate` SHALL enumerate members with `ArchiveMemberEnumerator` and scan each member's bytes. An infected member SHALL refuse the archive naming the member path. A member the enumerator lists as refused, encrypted or over a bound SHALL refuse the archive naming the member and the reason. The recorded verdict SHALL list the number of members scanned.

#### Scenario: malware hidden in a zip is found
- **GIVEN** a zip holding a clean PDF and, one level down, a nested zip holding the EICAR file
- **WHEN** it is uploaded to an object
- **THEN** the upload is refused naming the nested member's path
- @e2e exclude the refusal is the upload API's answer, and a browser suite cannot carry a live test signature; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\File\MalwareScanArchiveTest::testANestedInfectedMemberIsNamed and phpunit:OCA\OpenRegister\Tests\Unit\Service\File\MalwareScanArchiveTest::testAnEngineThatFlagsTheArchiveItselfStillNamesTheNestedMember

#### Scenario: an encrypted member cannot pass unscanned

- **GIVEN** a zip with one password-protected member
- **WHEN** it is uploaded
- **THEN** the upload is refused naming the encrypted member
- @e2e exclude the refusal is the upload API's answer; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\File\MalwareScanArchiveTest::testAnEncryptedMemberRefusesTheArchive

### Requirement: A file can be created from a URL the product fetches itself (REQ-FCU-001)

`POST /api/objects/{register}/{schema}/{id}/files` SHALL accept either `content` or `source: {url}`, and SHALL refuse a request with both or neither with 400. For `source.url` the server SHALL fetch the bytes through the shared fetcher behind `SecurityService::assertSafeFetchUrl()`, with redirects disabled, a 30 second timeout and the file size ceiling enforced while reading. The created file SHALL carry `sourceUrl`, `fetchedAt` and `sha256` in its metadata, and the object's audit trail SHALL record the fetch. The same object-level access check as a content upload SHALL apply.

#### Scenario: an integrator hands over a decision by URL
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an object the caller may update and a public PDF at `https://example.org/besluit.pdf`
- **WHEN** the caller posts `{name: "besluit.pdf", source: {url: "https://example.org/besluit.pdf"}}`
- **THEN** the file is created with the fetched bytes, and its metadata carries the URL, the moment and the SHA-256

#### Scenario: an internal address is refused
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** `source.url` `http://169.254.169.254/latest/meta-data`
- **WHEN** the caller posts it
- **THEN** the response is 422 naming the refused address and no file is created

#### Scenario: a redirect is not followed
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a URL that answers 302 to an internal address
- **WHEN** the caller posts it
- **THEN** the response is 422 and no second request is made

#### Scenario: content and source together are ambiguous
@e2e exclude the URL-source body is an API contract; the upload dialog sends no source

- **GIVEN** a body with both `content` and `source`
- **WHEN** it is posted
- **THEN** the response is 400 and no fetch happens

### Requirement: A failed fetch creates nothing and says why (REQ-FCU-002)

A fetch that times out, answers outside 2xx, exceeds the size ceiling or returns an empty body SHALL create no file and SHALL return 422 with `reason` (`timeout`, `status`, `too-large`, `empty`, `refused-address`). Fetched bytes SHALL pass the same upload checks as uploaded content before the file is written.

#### Scenario: an oversized file is stopped while streaming
@e2e exclude creating a file from a URL is an API contract; no screen fetches one

- **GIVEN** a URL serving more bytes than the file size ceiling
- **WHEN** it is fetched
- **THEN** reading stops at the ceiling, no file is written, and the response says `too-large`

### Requirement: A file's digest is recorded and sealed when it becomes public (REQ-PFD-001)

When a file becomes public, through `FilePublishingHandler::publishFile()` or the opening of its publication window, OpenRegister SHALL compute its SHA-256 by streaming, SHALL store `file_id`, `sha256`, `size`, `etag` and `published_at` in `openregister_file_digests` and `published.sha256` in the file's metadata, and SHALL write an audit row with action `file.published` carrying the file id, the object uuid, the digest and the size through the sealing insert path. If the digest or the audit row cannot be written, the file SHALL NOT be made public. Unpublishing SHALL close the record; publishing again SHALL create a new one.

#### Scenario: publishing seals the file's digest
- **GIVEN** a decision PDF attached to a publication
- **WHEN** an officer publishes it
- **THEN** the file API returns `published.sha256` equal to the SHA-256 of the bytes, and the audit trail holds a `file.published` row with that digest
- **AND** `GET /api/audit-trails/verify` reports the chain valid
- @e2e exclude the digest and its audit row are written inside the publish transaction and checked byte for byte, which a browser cannot see; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\File\PublishedDigestTest::testPublishingRecordsTheDigest (the record and the file's metadata hold the SHA-256 of the bytes, before the share is created) and ::testTheAuditRowCarriesTheDigest (one `file.published` row with the digest and size, inserted unhashed so the seal sweep chains it like every other row)

#### Scenario: no seal, no publication
@e2e exclude needs a failing audit insert, which cannot be staged from a browser

- **GIVEN** an audit insert that fails
- **WHEN** the file is published
- **THEN** no public share exists for it and the publish call fails naming the reason

### Requirement: A published file is checked against its digest when it is read (REQ-PFD-002)

A public download SHALL send `Repr-Digest` with the recorded digest. When the file's etag or size differs from the record the digest SHALL be recomputed; a mismatch SHALL refuse the public download with 409, SHALL write an audit row `file.digest-mismatch`, and SHALL raise an operations alert. A nightly job SHALL recompute every public file's digest and report mismatches on the operations console. `GET /api/files/{fileId}/digest/verify`, for any caller who may read the file, SHALL return `{recorded, current, verdict: "identical"|"changed", auditRow: {uuid, hash, previousHash}}`.

#### Scenario: a citizen proves the file is unchanged
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a file published a year ago
- **WHEN** someone who downloaded it calls its verify endpoint
- **THEN** the answer is `identical` with the recorded digest and the sealed audit row

#### Scenario: a file changed behind the publication is not served

- **GIVEN** a published file whose bytes were replaced in Nextcloud Files
- **WHEN** a visitor downloads it through the public share
- **THEN** the download is refused, a `file.digest-mismatch` audit row is written and the operations console shows the alert
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\File\PublishedDigestReadTest::testAChangedFileIsRefusedAndAlerted

#### Scenario: the public listing shows the digest
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a published file
- **WHEN** a client lists the object's files or reads a public file listing
- **THEN** each published file carries `published.sha256` and `published.sealedBy`

### Requirement: A register's files can be shared into Files without widening access

A register MAY declare `configuration.filesShare` as
`{ "group": "<gid>", "permission": "read" | "edit" }`. When it does, and the
share widens nothing, OpenRegister SHALL keep exactly one group share of the
register folder (owned by the `openregister` account) with that group, read
only for `read`, with edit for `edit`. When the setting is absent, or names
another group, OpenRegister SHALL remove the share it made and SHALL NOT touch
shares it did not make.

The share SHALL exist only while every object in the register is already
readable by every member of the group through OpenRegister's own rules: each
schema of the register grants `read` (and, for `edit`, `update`) to the group
without a condition: `public: true`, or an entry for the verb that is the
group, `authenticated` or `public`, as a plain string or as `{"group": ...}`
with no other key. A rule with a `match` condition, a grant only to other
groups, a schema with no rule for the verb (its default depends on instance
settings), a register without schemas, or multitenancy on the instance SHALL
refuse the share, and SHALL remove an existing one
at the next reconcile, with the reason logged (#4473).

#### Scenario: an open register is shared read only

- **GIVEN** a register whose schemas grant `read` to `authenticated`, and multitenancy off
- **WHEN** an admin sets `filesShare` to `{ "group": "team", "permission": "read" }`
- **THEN** the members of `team` see the register folder in their Files app, read only
- @e2e exclude the share is made by the register's own reconcile with no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\File\RegisterFilesShareReadOnlyTest::testAnOpenRegisterIsSharedWithTheGroupReadOnly (one group share for `team` carrying the read permission only; seen red with the update bit added)

#### Scenario: a conditional rule refuses the share
@e2e exclude the refusal is logged by the share listener and job; the register dialog does not show it

- **GIVEN** a schema of the register whose `read` rule for `team` carries a `match` condition
- **WHEN** the share is switched on or reconciled
- **THEN** no share exists and the refusal names the schema and the rule

#### Scenario: switching off removes only OpenRegister's share

- **GIVEN** a register shared with `team` and a user share an admin made by hand on the same folder
- **WHEN** the setting is removed
- **THEN** the group share is gone and the hand-made share remains
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\File\RegisterFilesShareTest::testSwitchingOffRemovesOurShare
