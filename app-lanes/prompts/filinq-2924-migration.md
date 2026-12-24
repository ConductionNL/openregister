# Lane filinq-2924-migration (Ruben, 18 Dec 2026): give filinq#2924's schema rename a migration

Read accounts/WORKER.md first. filinq#2924 renames schemas `document` -> `managedDocument` and `documentType` -> `managedDocumentType`. A laptop upgrade test (dev build 0.3.0-dev.20261218091729 -> this branch) showed existing objects stay STRANDED in the old schemas, the seed types get imported twice, and nothing errors. A repair step cannot fix it: filinq's RegistrationBootstrap::boot() imports the register when AppManager loads the app, before any repair step. A database migration runs earlier and works (tested: data renamed in place, links intact, no duplicate seeds, old slugs 404).

Ruben's decision: add that migration to #2924. Push onto its branch (merge origin/main in first, never rebase or force).
1. Add the two tested files from app-lanes/assets/filinq-2924/ on the state branch: lib/Repair/RenameCollidingSchemaSlugs.php (rename in place, only rows with application='filinq', refuses when both slugs exist or the old one is duplicated, deletes nothing, never throws) and lib/Migration/Version3000Date20261218000000.php (calls it from postSchemaChange). Review them, adapt names and SPDX headers to filinq's conventions.
2. Unit tests for the renamer: renames when only the old slug exists; no-op when only the new one exists; refuses (logs, no change) when both exist; ignores rows of other applications.
3. Version: the PR's `0.3.0-dev.1` sorts below the dev builds already installed (0.3.0-dev.2026...), so Nextcloud would see a downgrade. Use the version scheme the unstable release workflow uses so the upgrade runs.
4. Fix the misleading info.xml comment that says the register import runs strictly after every repair step: on NC35 it runs at boot, before them.
5. Local: unit tests, `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once, hydra gates 106/120/122/123 on the diff.
Keep the PR as a DRAFT and write `READY filinq#2924` only when all of this passes; the coordinator lifts its hold. Touch accounts/done/$LANE.
