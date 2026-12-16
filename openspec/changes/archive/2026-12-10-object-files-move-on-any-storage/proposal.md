## Why

The upgrade step that moves object files into the `openregister` account's
home refuses on S3 primary storage and with server-side encryption on (#4472).
On those instances object files stay in the saver's home, so other people who
may read the object still cannot see its files: the defect #4165 described.

The refusal is not needed. The move is a Files API rename (`Node::move`, a
`View::rename`). Across storages Nextcloud moves the bytes with
`moveFromStorage` and moves the file cache entry in place, so the file id
survives:

- S3 primary storage: both homes are on the same object store, so only the
  cache entry moves; the object (`urn:oid:<fileid>`) stays where it is.
- Server-side encryption: the encryption wrapper copies the file re-encrypted
  for the new owner and removes the source; the cache entry keeps its id.

## What Changes

- The move runs on every storage. It refuses only when it cannot read the
  storage at all, and then says so.
- A move that still comes out with a new file id is counted (`idsChanged`)
  and logged with the old and new ids; published links on such a file are
  not re-owned (they went with the old id). The report says how many.
- `occ openregister:files:move-to-account --dry-run` reports what a run would
  move: homes, folders, files, the storage kind of each home, unreadable homes
  and whether encryption is on. It writes nothing.

## Impact

- `lib/Files/Service/File/ObjectFileMigration.php`, `lib/Files/Command/MoveObjectFilesCommand.php`,
  `lib/Files/Repair/ObjectFileMoveCounts.php`.
- Spec `file-actions`: REQ "managed folders move into the openregister home"
  drops the local-only rule.
