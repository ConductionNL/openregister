# Tasks: remove-file-ownership-storage-rename

- [x] Remove `FileValidationHandler::ownFile()` and `::getUser()`; drop the `FileMapperInterface` and `IUserSession` constructor dependencies.
- [x] Remove `FileMapper::setFileOwnership()` and the `FileMapperInterface` signature.
- [x] Reword `FileService::checkOwnership()` so the docblock no longer calls it a repair hack.
- [x] Replace the seven `ownFile()` unit tests with a guard that the methods no longer exist; drop the `setFileOwnership` expectations from the `checkOwnership()` tests.
- [x] Delta specs: `file-actions` (renamed; the `ownFile()` bullet replaced by a no-repair bullet) and `object-interactions` (the listing-repair scenario replaced by "Listing never repairs ownership").
- [x] Rig check on Nextcloud 35: a sync with attachments run by `admin` logs no `ownFile` / `checkOwnership` lines and leaves `oc_storages` unchanged.
- [x] Delta specs carry the full requirement text with a "(Previously: …)" note; the file-actions requirement is renamed, its old title named a repair it now forbids.
- [ ] After the 2.x release on a WOO environment: a sync with attachments leaves the log reader empty on `ownFile`.

> 5 Dec (or-04): the object-interactions delta archives now. A MODIFIED block may not drop a scenario, and "Ownership repair still runs when the current user can read the file" is the behaviour this change removes, so the requirement is REMOVED (with reason and migration) and ADDED back as "Object file attachments" with the same text and scenarios. No `@spec` anchor pointed at the old title. `openspec archive` dry run on a copy: + 1, ~ 1, - 1, -> 1, applied; the archived object-interactions spec validates. The last task (WOO environment after the 2.x release) stays open.
