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
- [x] 2.2 Playwright run of 2.1 on a live instance, axe on `#access` (live lane).
  - done (5 Dec, or-04): `tests/e2e/ci/admin-settings-tabs.spec.ts` on a live Nextcloud 34 + PostgreSQL 16: 4 passed. The first run failed 'an older section link opens the tab that holds the section': the tab opened, but `#section-llm` was scrolled to before the Text extraction card above it finished loading and was pushed out of view; `scrollToWhenDrawn()` now keeps the section in place for a settle window until the reader scrolls, types or clicks (`adminTabFragment.spec.js` +1). axe-core 4.10 (WCAG 2.0/2.1 A and AA) on `#access`, scoped to the page's `#settings`: 0 violations.

## 3. Board and speed

- [x] 3.1 Boards OrBeheerinstellingen and OrAiInstellingen amended with the strip (design-system); pixel pass against them.
  - done (5 Dec, or-04): design-system#1383 draws the underline strip on OrAdminSettings (Toegang open) and OrAiSettings (Zoeken en tekst open) with the tabs as shipped, the breadcrumb on the open tab and no buildiq square. Pixel pass at 1440 against them: the live strip drew as filled buttons with no open tab, because the admin template did not link the library stylesheet (`css/nextcloud-vue.css`, which only the app page linked); `templates/settings/admin.php` now links it and the strip draws as on the board (plain labels on the rule, the open tab bold with a 3px primary underline; probe: open tab `border-bottom: 3px solid` primary, others transparent). Left as it is, outside this change: the shell's heading 'Open Register Settings' with a description where the board has 'Open Register' with a breadcrumb.
- [x] 3.2 The settings-floor speed check on the reference stack.
  - re-measured (or-04, 5 Dec) after #12104 linked the library stylesheet on the admin page: sandbox reference stack (nginx, php-fpm 8.4 static + opcache, MariaDB, APCu, Redis), `survey.js` 5 warm loads each: `/settings/admin/openregister` median 770 ms (first content 564 ms) against the core floor `/settings/admin/sharing` median 844 ms (first content 696 ms); still inside the rule.
  - done (5 Dec, or-x6): sandbox reference stack (nginx, php-fpm 8.4 static + opcache, MariaDB, APCu, Redis), Nextcloud 34, OpenRegister main. The admin page `/index.php/settings/admin/openregister` against the core floor `/index.php/settings/admin/sharing`, four rounds with the order alternated, 5 warm loads each (nc-vue measureLoad). Pooled medians over 20 loads: total 743.5 ms against the floor's 740.5 ms (+3 ms; the rule allows +150), first content 614 ms against 644 ms (allowed: floor + 150). Round medians 614/765/723/858 against 594/817/704/811. Within the settings floor.
