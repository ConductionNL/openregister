# Tasks: processing-catalogue-seeded-on-import

- [x] 1.1 `lib/Service/Gdpr/ProcessingCatalogueSeeder.php`: entries from `activities` lists and code-carrying blocks on registers and schemas, written once as `concept`, existing codes kept (REQ-PCS-001). Verify: `tests/Unit/Service/Gdpr/ProcessingCatalogueSeederTest.php`.
- [x] 1.2 `ImportHandler::setProcessingCatalogueSeeder()` and `seedProcessingCatalogue()` after the schema and register pass; `processingActivities` in the result; wired in `ConfigurationServiceRegistrar::OPTIONAL_IMPORT_SERVICES`. Verify: `tests/Unit/Service/Configuration/ImportHandlerProcessingCatalogueTest.php`, `ConfigurationServiceRegistrarWiringTest`.
- [x] 1.3 Live: learniq's register imported on a sandbox (Nextcloud 34, MariaDB): 23 created as `concept`, the record 9 -> 32 activities, the accountability export lists all 23; a re-import reports 23 kept and leaves an activity the officer renamed and published unchanged.
