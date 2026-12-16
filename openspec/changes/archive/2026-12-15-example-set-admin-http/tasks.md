# Tasks: example-set-admin-http

- [x] 1. ExampleSetAdminServiceInterface and ExampleSetAdminService: sets, start, status, runQueued; one run per set; passwords shown once.
- [x] 2. ExampleSetRunJob: performs a queued run inside ExampleSetBackgroundRun, with no signed-in user.
- [x] 3. ExampleSetController and routes, admin only, 409 on a second run; unit tests for every changed method.
- [x] 4. The occ install, remove and list commands call the same service: install and remove refuse while a web run of the set is queued or running (`activeRun`), list shows that run; the installer and remover still run in the shell, where occ prints the report live.
- [x] 5a. SetupController reports `exampleSets` in the status and runs `load-example-set` (posted `set`, optional `adopt`) and `skip-example-set`.
- [x] 5b. src/manifest.json gains the example-set step once @conduction/nextcloud-vue ships the generic example-set step type (lane env-wizard-restart-ncvue); an optional step the wizard cannot render would reopen it on every page. Shipped with 2.312.0-dev.132: the step (`type: example-sets`, `loadAction: load-example-set`, `removeAction: remove-example-set`), the setup status names each set and reports the step, and `load-example-set` takes the step's `sets` list and `dryRun` (a check) next to a single `set`.
