# Tasks

## 1. Storage

- [x] 1.1 Add `published` and `depublished` to `openregister_files`, both
      nullable, guarded so the step is re-runnable.
- [x] 1.2 Index `depublished`, which is what an expiry scan ranges on.

## 2. The window rule

- [x] 2.1 `File::isPublishedAt()`. Each null means something different: no
      `published` is never published, a future `published` is not yet, and no
      `depublished` is no end date rather than an end date in the past.
- [x] 2.2 `FileMapper::setPublicationWindowForFile()` sets both bounds together,
      because they are one fact.

## 3. Honouring it

- [x] 3.1 `publishFile()` writes the depublication date onto the share's
      `expiration`, so Nextcloud stops serving the link itself.
- [x] 3.2 `formatFile()` reports `published`, `depublished` and `isPublished`,
      and stops reporting the creation time as a publication date.

## 4. Repairs found on the way

- [x] 4.1 Rename `FileMapper`'s `@phpstan-type File` to `FilecacheRow`: it
      described a filecache row and shadowed the entity of the same name.
- [x] 4.2 Name the entity in the generic and drop the `@method` shadows that
      worked around the shadowing.
- [x] 4.3 Remove the 12 phpstan baseline entries those two defects required.

## 5. Tests

- [x] 5.1 Pin the window rule, including every null case and both boundaries.

## 6. Follow-on, not in this change

- [x] 6.1 Retire opencatalogi's `document` schema: attachments become files on
      the publication, classified with labels. Revert the schema widening in
      opencatalogi PR #1391 once nothing needs it.
  - Checked 5 Dec 2026 (or-05) on opencatalogi development e38a84c: retired. `lib/Settings/publication_register.json` has no `document` schema, `SettingsService` records it as retired (attachments are files on the publication), and `occ opencatalogi:documents:attach-to-publications` moves an install's legacy documents onto their publications as files. DECISION (lane): the #1391 widening stays. It only adds schemas whose slug is `document`, so it is a no-op on an install without one and still serves an install whose legacy documents have not been moved yet; removing it is the attach command's follow-up, not this change's. Recorded in COORDINATOR-QUEUE.md.
  - Blocked: OpenCatalogi repository, its own lane (queued in COORDINATOR-QUEUE.md).
- [x] 6.2 Decide whether an expired share needs a sweep, or whether Nextcloud's
      own expiration handling is sufficient on every deployment.
  - Decided 5 Dec 2026 (or-05): no sweep. Nextcloud 34's share manager deletes an expired share the moment anything reads it (`OC\Share20\Manager::checkShare()`: `isExpired()` leads to `deleteShare()` and "share does not exist anymore"), on every read path (`getShareByToken`, `getSharesBy`, `getSharedWith`), and `files_sharing` registers `ExpireSharesJob` to delete the rest daily. OpenRegister reads shares only through `IManager::getSharesBy()` (`ShareLinkService`, `SharesProvider`, `ObjectShareReader`, `SharerFolderAccess`, `DocumentStoreMove`; no query on the share table), so an expired share is never served and never counted, cron or not. A deployment without cron keeps the row until the next read, which serves nothing.
