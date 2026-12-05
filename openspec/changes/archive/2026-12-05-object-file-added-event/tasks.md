# Tasks: object-file-added-event

## 1. Event and dispatch (REQ-OFAE-001)

- [x] 1.1 Add `lib/Event/FileAddedEvent.php` beside the other `AbstractObjectFileEvent` classes. Verify: `tests/Unit/Event/ObjectFileEventsTest.php` data set `added`.
- [x] 1.2 Dispatch it from `FilesController` after `create` (content and `source`) and per file of `createMultipart`; a throwing listener does not fail the add. Verify: `tests/Unit/Controller/FilesControllerFileAddedEventTest.php::testCreatingAFileDispatchesFileAdded`, `::testEveryUploadedFileDispatchesFileAdded`, `::testAFailingListenerDoesNotFailTheAdd`, `::testAFailedAddDispatchesNothing` (three fail on main: `Tests: 4, Assertions: 9, Failures: 3.`); the files-actions golden regenerated with `UPDATE_GOLDEN=1`, its diff only the dispatch line on 31 cases.

## 2. Cross-app

- [x] 2.1 OpenCatalogi listens and stamps the publisher's RSIN (`opencatalogi/publications-name-their-responsible-organisation` task 2.2d), after this has merged.
  - Built in opencatalogi (`lib/Listener/PublisherStampListener.php`, registered on `FileAddedEvent` by class name; archived change `2026-11-29-publications-name-their-responsible-organisation`, task 2.2d). Verified live 2026-12-05 (or-11 overflow): Nextcloud 34 + PostgreSQL 16, OpenRegister main 2.2.0-dev.71, opencatalogi development e38a84c, files_antivirus 6.5.1 against a clamd stand-in. A publication in the configured publication register/schema names an organisation with RSIN 002220647 and a TOOI. A file added through `files#createMultipart` and one through `files#create` (plain uploads, no Woo batch) both read back with `rsin: 002220647`, `publisherName: Gemeente Voorbeeldstad` and `publisherTooi: …/gemeente/gm0363`, and the publication then holds `publisherRsin: 002220647`. A publication whose organisation has no RSIN gets `rsinStatus: missing`, `rsinReason: The organisation has no RSIN.` and no `publisherRsin`. A file added to a catalog object (same register, other schema) carries no publisher fields.

## V. Verification

- [x] V.1 The touched unit tests pass: `ObjectFileEventsTest`, `FilesControllerFileAddedEventTest` and every `FilesController*Test`.
- [x] V.2 Full unit suite and gates in CI (the suite needs a Nextcloud tree, which the cloud sandbox lacks).
  - Measured 5 Dec 2026 (or-09, overflow) on main cf4c60ec, Nextcloud 34 tree on SQLite (the tree the cloud sandbox now has): full unit suite in 4 shards `Tests: 70,373`, 26 errors, 17 failures, none in a test or file of this change (the list is in COORDINATOR-QUEUE.md, or-09 DECISION 16:08Z); `ObjectFileEventsTest` + every `FilesController*Test` OK (965 tests, 1960 assertions); psalm and phpmd clean on `lib/Event/FileAddedEvent.php`; phpmd's two findings in `FilesController` (TooManyFields, MalwareScanRefusal static call) are not this change's lines. Hydra gates (`--base origin/main~10`): 52 PASS, 31 FAIL, 15 not applicable, inherited; the one naming this change's file is route-reachability, which cannot resolve `files#create`/`files#createMultipart` to the component-namespaced `lib/Files/Controller/FilesController.php`, as for 166 routes. No CI (Ruben 2 Dec): judged on this local run, per change, as in the pipelinq DECISION of 5 Dec 15:06Z.
