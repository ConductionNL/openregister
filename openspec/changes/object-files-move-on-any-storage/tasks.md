# Tasks

- [x] 1.1 Drop the local-only and encryption refusals; refuse only a storage that cannot be read (`ObjectFileMigration::storageKind`)
- [x] 1.2 Count and log a move that gives a file a new id; re-own shares only for ids that survived
- [x] 1.3 `plan()` dry run and `--dry-run` on `openregister:files:move-to-account`
- [x] 1.4 Unit tests: S3 primary (object store double), other storage, encryption on, changed ids, unreadable storage, dry run, command output
- [ ] 2.1 Live run on an S3 primary instance (MinIO) and on one with server-side encryption on: files move, ids kept, `--dry-run` matches
