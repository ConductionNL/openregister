## ADDED Requirements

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

- **GIVEN** `of-intake` saved a submission with two attachments
- **WHEN** the home of `of-intake` is listed over WebDAV
- **THEN** it contains no `Open Registers` folder and no copy of either attachment
- **AND** no share of the object folder names `of-intake`
- @e2e exclude {WebDAV listing of another account's home; covered by an integration test on the Nextcloud test image}

#### Scenario: A folder bound outside the managed tree keeps its owner

- **GIVEN** user `alice` binds an object to folder `42` in her own home with `@self.folder`
- **WHEN** a file is added to that object
- **THEN** the file is created in folder `42`, owned by `alice`
- **AND** the `self-folder-access-control` rules still apply to the bind
- @e2e exclude {bind path covered by the self-folder-access-control PHPUnit suite}

### Requirement: Reading an object's files follows the object's read rule (REQ-OFOA-002)

Every file read of an object SHALL require read on that object, decided by the same rule that decides reading the object. File reads are: list, show, download, download by file id, preview, versions, ZIP export, extracted text and file search hits. A caller who may not read the object SHALL get HTTP 404 and SHALL receive no file content, no file metadata and no file count. After the check, the system SHALL read the file as the `openregister` account, so the caller needs no Nextcloud access to the file itself.

#### Scenario: A handler group member reads the intake's attachments

- **GIVEN** a submission saved by `of-intake` with two attachments
- **AND** user `behandelaar` is a member of `openformulieren-behandelaars`, which the schema grants `read`
- **WHEN** `behandelaar` lists the files of the submission
- **THEN** the response lists both attachments
- **AND** `behandelaar` can download each of them with its original bytes
- @e2e exclude {needs two signed-in accounts and a configured intake schema; covered by an API test on the Nextcloud test image}

#### Scenario: A user outside the authorized groups is refused

- **GIVEN** the same submission
- **AND** user `gewoon` is in no group the schema grants `read`, and is not the object's owner
- **WHEN** `gewoon` lists the files of the submission
- **THEN** the response is HTTP 404, as reading the object is
- **AND** the response carries no file name, no file id and no file count
- @e2e exclude {needs two signed-in accounts; covered by an API test on the Nextcloud test image}

#### Scenario: A user outside the authorized groups cannot fetch a file by id

- **GIVEN** the same submission and user `gewoon`
- **AND** `gewoon` knows the file id of one attachment
- **WHEN** `gewoon` downloads that file id through the download-by-id endpoint
- **THEN** the response is HTTP 404
- **AND** no file content is returned
- @e2e exclude {id-guessing path; covered by an API test on the Nextcloud test image}

#### Scenario: An admin reads the attachments

- **GIVEN** the same submission
- **AND** user `admin` is a member of the `admin` group
- **WHEN** `admin` lists and downloads the files of the submission
- **THEN** both attachments are listed and downloaded
- @e2e exclude {admin read through the API; covered by an API test on the Nextcloud test image}

#### Scenario: The saving account reads through the object rule

- **GIVEN** the same submission, owned by `of-intake`
- **WHEN** `of-intake` lists the files of the submission
- **THEN** both attachments are listed, because the owner rule lets `of-intake` read its own object
- **AND** the files are read from the `openregister` account's home, not from the home of `of-intake`
- @e2e exclude {owner-rule read through the API; covered by an API test on the Nextcloud test image}

#### Scenario: File search shows hits only on readable objects

- **GIVEN** text extracted from an attachment of the submission
- **WHEN** `behandelaar` and `gewoon` each search for a word in that text
- **THEN** `behandelaar` gets the hit
- **AND** `gewoon` does not
- @e2e exclude {search scope filter; covered by PHPUnit on FileReadScope with real PermissionHandler decisions}

### Requirement: Changing an object's files follows the object's update rule (REQ-OFOA-003)

Every change to an object's files SHALL require update on that object, decided by the same rule that decides updating the object. Changes are: create, save, multipart upload, update, rename, labels, metadata, lock, unlock, restore a version, batch and delete. A caller who may read the object but not update it SHALL get HTTP 403. Copying a file SHALL require read on the source object and update on the target object. Moving a file SHALL require update on both. After the check, the system SHALL write the file as the `openregister` account.

#### Scenario: A handler copies the intake's attachments to the case

- **GIVEN** a submission saved by `of-intake` with two attachments
- **AND** a case object that `behandelaar` may update
- **WHEN** the handoff copies both attachments from the submission to the case, acting as `behandelaar`
- **THEN** both copies exist in the case's folder in the `openregister` account's home
- **AND** each attachment is marked `copiedToCase: true`
- @e2e exclude {integriq handoff path; covered by an integration test on the Nextcloud test image with integriq installed}

#### Scenario: A reader who may not update cannot add a file

- **GIVEN** an object that user `lezer` may read but not update
- **WHEN** `lezer` uploads a file to it
- **THEN** the response is HTTP 403
- **AND** no file is created
- @e2e exclude {needs a read-only account; covered by an API test on the Nextcloud test image}

### Requirement: Existing files move into OpenRegister's own account (REQ-OFOA-004)

On upgrade the system SHALL move every managed register and object folder that sits in a person's home into the `openregister` account's home. The move SHALL keep every file id and folder id. Tags, OpenRegister file records, extracted text and published links SHALL keep working on the moved files. A folder the step cannot move SHALL stay where it is, SHALL be logged and SHALL be counted. The step SHALL NOT delete any file. Running the step again SHALL move only what is left. The step SHALL move files on local storage only. On any other storage backend, or with server-side encryption on, it SHALL move nothing there, SHALL leave the files where they are and SHALL tell the admin why. The step SHALL set the `openregister` account's quota to unlimited unless an admin already set one. Until a run of the step leaves no folder behind, the system SHALL treat an `Open Registers` tree in any home as managed; once a run leaves nothing behind and is not refused, the system SHALL treat only the `openregister` account's home as managed, until a later run leaves a folder behind again.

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
- **AND** the share's owner is the `openregister` account
- @e2e exclude {public share after migration; covered by a repair-step integration test}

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

#### Scenario: Migration on object storage refuses and explains

- **GIVEN** an instance whose primary storage is S3
- **AND** managed folders sit in people's homes
- **WHEN** the migration step runs
- **THEN** no folder is moved and no file is changed
- **AND** the step reports, in `occ` output and in the admin warnings, that only local storage is supported and the files stay where they are
- @e2e exclude {storage backend detection; covered by PHPUnit on the repair step with a non-local storage double}

### Requirement: The acting person is the actor of a file action (REQ-OFOA-005)

OpenRegister's audit trail SHALL record the acting person as the actor of every file action on an object, not the `openregister` account. The acting person is the session user, or the identity of an explicit run-as scope.

#### Scenario: A handler's download is attributed to the handler

- **GIVEN** `behandelaar` downloads an attachment of a submission
- **WHEN** the audit trail of the submission is read
- **THEN** the download entry names `behandelaar` as the actor
- @e2e exclude {audit attribution; covered by PHPUnit on FileAuditHandler through the controller}

### Requirement: Nextcloud Office opens an object's document by the object rule (REQ-OFOA-006)

When Nextcloud Office (richdocuments) is enabled, the system SHALL let a person open an object's document in Office by the object's rule. A person with `update` on the object SHALL open it for editing, and a save SHALL write a new version of the same file, attributed to that person. A person with only `read` SHALL open it read-only, and a save SHALL be refused. A person without `read` SHALL get HTTP 404 and SHALL NOT receive a token. The Office admin settings for who may use and edit with Office SHALL still apply. When Office is not available, the open request SHALL get HTTP 409 with a message saying so.

#### Scenario: An update holder edits the document and it is saved as a new version

- **GIVEN** a case with `report.odt`, saved by `of-intake`
- **AND** `behandelaar` may update the case
- **WHEN** `behandelaar` opens `report.odt` in Office, changes the text and saves
- **THEN** `report.odt` keeps its file id and holds the new text
- **AND** the file has one more version than before
- **AND** the change is attributed to `behandelaar`
- @e2e exclude {needs a Collabora server; covered by a live proof against Collabora CODE on the Nextcloud test image}

#### Scenario: A read-only holder opens the document read-only

- **GIVEN** the same case
- **AND** `lezer` may read the case but not update it
- **WHEN** `lezer` opens `report.odt` in Office
- **THEN** the document opens with write access off
- **AND** a save attempt with that token is refused and the file does not change
- @e2e exclude {needs a Collabora server; covered by an API test that drives the WOPI PutFile call with the issued token}

#### Scenario: A person without access cannot open the document

- **GIVEN** the same case
- **AND** `gewoon` may not read the case
- **WHEN** `gewoon` asks to open `report.odt` in Office
- **THEN** the response is HTTP 404
- **AND** no WOPI token is created
- @e2e exclude {token issuance refusal; covered by an API test on the Nextcloud test image}

#### Scenario: Office is not installed

- **GIVEN** an instance without richdocuments enabled
- **WHEN** a person who may read the case asks to open `report.odt` in Office
- **THEN** the response is HTTP 409 with a message that Nextcloud Office is not available
- @e2e exclude {integration absence; covered by PHPUnit on the Office service}

## MODIFIED Requirements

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
- **GIVEN** a resolvable file under an object
- **WHEN** `publishFile(object, fileId)` runs
- **THEN** the share MUST be created through `FileMapper::publishFile()` and the `File` returned

#### Scenario: Unpublish with no existing shares is not an error
- **GIVEN** a file with no public shares
- **WHEN** `unpublishFile(object, fileId)` runs
- **THEN** `FileMapper::depublishFile()` MUST be called and a zero deleted-shares result MUST NOT raise

#### Scenario: ZIP export skips non-file nodes
- **GIVEN** an object folder containing a sub-folder and two files
- **WHEN** `createObjectFilesZip(object)` runs
- **THEN** the two files MUST be added and the folder skipped, returning a `application/zip` descriptor

#### Scenario: Folder share to a missing user returns null
- **GIVEN** `shareFolderWithUser(folder, "ghost")` where `ghost` does not exist
- **WHEN** the method runs
- **THEN** it MUST return `null` without throwing

#### Scenario: Batch rejects oversized requests
- **GIVEN** `executeBatch(object, "delete", fileIds)` with 101 IDs
- **WHEN** the method runs
- **THEN** it MUST throw before performing any deletion

#### Scenario: Batch continues past per-file failures
- **GIVEN** a 3-file `delete` batch where the middle file fails
- **WHEN** `executeBatch()` runs
- **THEN** the result MUST report `succeeded: 2, failed: 1` with a per-file error entry for the failure

#### Scenario: Owned file the user can write is not re-owned
- **GIVEN** a node the current session user owns and can write (`isUpdateable()` is true)
- **WHEN** `transferFileOwnershipIfNeeded(file)` runs
- **THEN** it MUST return without changing ownership and MUST NOT create a share-back

#### Scenario: A save into a managed folder shares nothing back
- **GIVEN** a signed-in person with `update` on an object
- **WHEN** they add a file to the object's folder
- **THEN** the folder and the file MUST stay owned by the `openregister` account
- **AND** no share of the folder or the file with that person MUST be created
