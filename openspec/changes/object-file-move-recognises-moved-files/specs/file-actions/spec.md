# file-actions

## MODIFIED Requirements

### Requirement: Existing files move into OpenRegister's own account (REQ-OFOA-004)

On upgrade the system SHALL move every managed register and object folder that sits in a person's home into the `openregister` account's home. The move SHALL keep every file id and folder id. Tags, OpenRegister file records, extracted text, published links and shares with people SHALL keep working on the moved files: every share of a moved file SHALL name the `openregister` account as its owner and initiator, except a share made with that account itself. A folder the step cannot move SHALL stay where it is, SHALL be logged and SHALL be counted. The step SHALL NOT delete any file, with one exception: when the target folder already holds a file of the same name with the same size and the same content hash, and the source file has no shares of its own, the step SHALL remove the source file after that content check and count it as already moved, instead of moving it again under a numeric suffix. A source file that has shares, or whose content cannot be compared, SHALL be moved under a free name as before and never removed. Running the step again SHALL move only what is left. The step SHALL move files on any storage backend, including S3 primary storage and with server-side encryption on, through the Files API so the file id survives. Only when it cannot read the storage that holds a tree SHALL it move nothing there, leave the files where they are and tell the admin why. A file that a move still gives a new id SHALL be counted and logged with its old and new id. `occ openregister:files:move-to-account --dry-run` SHALL report what a run would move, and on which storage, without moving anything. The step SHALL set the `openregister` account's quota to unlimited unless an admin already set one. Until a run of the step leaves no folder behind, the system SHALL treat an `Open Registers` tree in any home as managed; once a run leaves nothing behind and is not refused, the system SHALL treat only the `openregister` account's home as managed, until a later run leaves a folder behind again.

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

#### Scenario: A file an interrupted run already moved is not copied again

- **GIVEN** a user's object file `OpenWoo.png` that a previous, interrupted run already moved into the `openregister` account, so the target folder holds a file of that name with the same size and the same content hash
- **WHEN** the migration step runs again
- **THEN** no `OpenWoo (1).png` is created
- **AND** the source copy is removed only after the content check passed, and the step counts it as already moved
- @e2e exclude {upgrade migration with no page; covered by phpunit:Files\Service\File\ObjectFileMigrationTest::testAFileAnEarlierRunAlreadyMovedIsNotCopiedAgain}

#### Scenario: A different file with the same name still gets a suffix

- **GIVEN** a target file of the same name whose content differs from the source
- **WHEN** the migration step runs
- **THEN** the source moves as `OpenWoo (1).png`, as before, and nothing is removed
- @e2e exclude {upgrade migration with no page; covered by phpunit:Files\Service\File\ObjectFileMigrationTest::testADifferentFileWithTheSameNameIsMovedUnderASuffix and testASameSizedFileWithOtherContentIsMovedUnderASuffix}

#### Scenario: A shared source file is never removed

- **GIVEN** a source file with the same content as the target, whose file id has shares of its own
- **WHEN** the migration step runs
- **THEN** it moves as `OpenWoo (1).png`, so its shares move with it and are re-owned
- **AND** only a source without shares is ever removed as a duplicate
- @e2e exclude {upgrade migration with no page; covered by phpunit:Files\Service\File\ObjectFileMigrationTest::testASharedSourceIsMovedUnderASuffixSoItsSharesMoveWithIt and ObjectFileShareReownerTest}

#### Scenario: Content that cannot be compared is moved, never removed

- **GIVEN** a target file of the same name whose content cannot be read
- **WHEN** the migration step runs
- **THEN** the source moves under a free name, as before, and is never removed
- @e2e exclude {upgrade migration with no page; covered by phpunit:Files\Service\File\ObjectFileMigrationTest::testAFileWhoseContentCannotBeComparedIsMovedAndNeverRemoved}
