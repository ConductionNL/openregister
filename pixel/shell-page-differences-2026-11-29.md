# Shell differences per page, local audit (29 Nov 2026)

Instance: Ruben's local http://localhost:8076 (container `livepass-launchpad-nextcloud-1`), Nextcloud 34, thematiq 1.2.54-unstable.20261128123104, launchpad 1.1.28-unstable.20261128184646, dossiq 0.4.67, Deck 1.18.6, house style Zuiddrecht, light layout with the workplace header. Code read at thematiq development 2f5b5ffcd and launchpad development f61537360.

Rule checked: Ruben's decision of 28 Nov (thematiq same-shell-every-page, archived thematiq#2298): no page differs from another in the shell; the top bar (brand start, search field, '+', bell, contacts, user menu) is identical on every page.

How: Playwright at 1440 x 900, logged in as admin, computed styles and boxes of every top bar part and of the app navigation on each page, plus header screenshots.

Pages visited: /apps/launchpad/start, /apps/launchpad/demo-drill-down-50000-meldingen, /apps/deck/, /apps/deck/upcoming, /apps/mail/, /apps/calendar/, /apps/files/, /apps/dashboard/, /apps/photos/, /apps/activity/, /apps/office/, /apps/openregister/, /apps/integriq, /apps/dossiq/, /apps/buildiq/, /settings/user, /settings/admin, /settings/admin/launchpad, /settings/admin/theming, /settings/apps.

## What is the same on every page

- Bar 1440 x 68. Brand start (emblem, "Municipality of Zuiddrecht" over the app or settings name) at 14,10 237 x 48. Apps menu button 276,14 40 x 40, two named pins (Gantt charts, Meetings), bell 1172, contacts 1222, user menu 1291.
- Search area `.unified-search-menu` 541,0 352 x 67 on every page.
- App navigation (every page that has one): 264 px, white, 34 px rows, selected entry #A30000 on #FCEDEC, name 600, radius 8 px. Settings pages included.
- '+' (Quick add) absent on every page: `menu.showCreateButton` is false on this instance (app-menu initial state), so js/header-create.js draws nothing. Configuration, not a page difference (same as the 28 Nov report).

## Differences

| Page | Difference | Cause (file: rule) | Who fixes |
|---|---|---|---|
| Every launchpad dashboard page (/apps/launchpad/start, /apps/launchpad/<slug>) | No search pill. Everywhere else the field is core's `.unified-search-input__button` styled by thematiq: 352 x 44, radius 22 px, 1 px border #828A95, fill #F5F6F8, 18 px magnify icon, 15 px label in maxcontrast. On launchpad that button is `display: none` and a bare `<input class="lp-header-search-field">` stands in its place: 352 x 34, radius 8 px, no border, white fill, no icon, so the bar has no visible search field shape (the placeholder floats in the bar and the "Meetings" pin runs into it). | launchpad `src/utils/headerSearchField.js` `resolveSearchField()` (creates the input and inserts it before the core button, adds `.lp-header-search-host`), called from `src/main.js` `mountHeaderSearch()` (REQ-SRCH-013); launchpad `src/components/HeaderSearchDropdown.vue` unscoped `<style>`: `.lp-header-search-host .unified-search-input__button { display: none !important }` and `.lp-header-search-host input.lp-header-search-field { height: calc(var(--default-clickable-area) - 8px); border: none; border-radius: var(--border-radius-element); background-color: rgba(0,0,0,.15); ... }` (look of Nextcloud's old dark header). thematiq `css/header-workplace.css` styles only `.unified-search-input__button`, `__icon`, `__label`, so nothing gives the launchpad field the pill. | launchpad (main), thematiq (pill rules also cover the field) |
| /settings/admin/launchpad | Same as every other page (core button visible): the launchpad field is mounted only by the app's own entry `src/main.js`, not by the settings page. Listed so nobody "fixes" it. | n/a | none |
| Placeholder words | Deck "Search tasks, people or #work package", Mail "Search mail, ...", Calendar "Search events, ...", launchpad "Search dashboards, widgets and apps", dossiq "Search cases, documents or contacts"; every other page Nextcloud's "Search apps, files, tags, messages ...". | Designed: thematiq `lib/Service/SearchPlaceholderService.php` `placeholderFor()` (theme map `search_placeholders` on this instance holds launchpad, mail, calendar, deck; dossiq declares its own `search_placeholder`; no `*` entry, so other apps keep Nextcloud's words). Per-app words are spec (DqKop), not a shell difference. If Ruben wants one sentence everywhere, that is a `*` entry or a decision, not a code fix. | none (question for Ruben only) |
| Every page (not a page difference, still open from 28 Nov) | With named pins (`menu.topBarTitles` on) the "Meetings" pin (467 to 577 px) runs 36 px under the search field (starts at 541 px) at 1440 px. | thematiq `css/header-workplace.css`: `#header:has(.thematiq-app-pins__pin[data-thematiq-titled]) .unified-search-menu { inset-inline-start: calc(50% - 179px); width: 352px }` centres the field absolutely and does not count the 237 px brand block, the divider, the menu button and two named pins (the start ends at 577 px). | thematiq |

Other things seen that are page content, not shell: launchpad shows its maintenance announcement banner directly under the bar (`#content.app-launchpad`, launchpad's announcements); dossiq opens its 6-step setup dialog on first visit, which dims the bar like any modal.

Screenshots (local, not committed): `apps-extra/.playwright-mcp/shell-*.png`, `hdr-deck-upcoming.png`, `full-launchpad-start.png`.
