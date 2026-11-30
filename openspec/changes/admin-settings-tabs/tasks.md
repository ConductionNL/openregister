# Tasks: admin-settings-tabs

Adoption of hydra `admin-settings-tabs` (hydra#797), row 8 (openregister): split into tabs.

## 1. Build

- [x] 1.1 Raise `@conduction/nextcloud-vue` to a release with `CnAdminSettingsShell` `tabInFragment` (first in 2.259.0).
- [x] 1.2 `Settings.vue` is one shell with `look="board"`, `tabsVariant="underline"`, `tabInFragment`, `lazyTabs` and the eight tabs; every section under one tab; the dialogs outside the shell (jest `Settings.spec.js`).
- [x] 1.3 The five new tab labels (`Access`, `Flows and calendars`, `Retention and logs`, `Search and text`, `Cache and load`) in all 37 locales.
- [x] 1.4 An older `#<section id>` address opens the tab that holds the section and scrolls to it (`src/views/settings/adminTabFragment.js`, wired in `src/settings.js`; jest `adminTabFragment.spec.js`, `settings.spec.js`).
- [x] 1.5 The four sections with a bare `<h3>` (Flows, Who sees who read a record, Action rights, Load shedding) wrapped in the section card (jest: one card test in each section spec).
- [x] 1.6 The PHP-only Integrations panel folded into the Integrations tab; `appinfo/info.xml` registers one admin form. The rows move to `lib/Settings/IntegrationRegistryRows.php`, served admin-only by `IntegrationRegistryController` (`GET /api/settings/integrations`) and drawn by `src/views/settings/sections/IntegrationRegistry.vue` (PHPUnit `IntegrationRegistryRowsTest`, `IntegrationRegistryRowsGoldenTest`, `IntegrationRegistryControllerTest`; jest `IntegrationRegistry.spec.js`).

## 2. Verify

- [x] 2.1 e2e `tests/e2e/ci/admin-settings-tabs.spec.ts`: `#access` opens Access; picking a tab writes the fragment; `#section-llm` lands on `#search` with the section in view; the existing specs that open the admin page go to the tab of their section (archival-retention, service-hours-admin, working-calendar-admin, flow-node-rights, permission-matrix, redaction-review-gate, document-store-status; connections-page follows each section link on a fresh load). Written; the live run is 2.2.
- [ ] 2.2 Playwright run of 2.1 on a live instance, axe on `#access` (live lane).

## 3. Board and speed

- [ ] 3.1 Boards OrBeheerinstellingen and OrAiInstellingen amended with the strip (design-system); pixel pass against them.
- [ ] 3.2 The settings-floor speed check on the reference stack.
