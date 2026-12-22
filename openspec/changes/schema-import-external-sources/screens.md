# Screens

Boards for this change were drawn as self-contained HTML in `boards/` because the design-system checkout on this machine belongs to another lane and its build pipeline (`build.py`, `capabilities.py`, `i18n.py`) is not run from the openregister repo. Lane L9 in `tasks.md` folds them into `ConductionNL/design-system` `screens-src/zuiddrecht/` and replaces the lines below with the published ids.

- OrSchemaImport boards/OrSchemaImport.html (import wizard at step 3, preview with include toggles, warnings and the reference plan; below it the other four steps as states) · target id `openregister/OrSchemaImport`
- OrSchemaSource boards/OrSchemaSource.html (schema page with the Source panel; below it the update-from-source dialog with a conflict and a breaking row) · target id `openregister/OrSchemaSource`
- OrAdminSchemaProviders boards/OrAdminSchemaProviders.html (admin settings, Integrations tab, the Schema providers section; below it the add-provider dialog) · target id `openregister/OrAdminSchemaProviders`
- OrSchema https://identity.conduction.nl/screens/board?id=openregister/OrSchema (existing; its "Nieuw type uit een standaardmodel" dialog is superseded by the wizard and gets a small fix in lane L9)
- OrAdminSettings https://identity.conduction.nl/screens/board?id=openregister/OrAdminSettings (existing; the new section follows its frame)
