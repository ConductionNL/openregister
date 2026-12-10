# Local console audit, 29 Nov 2026

Instance: http://localhost:8076 (container `livepass-launchpad-nextcloud-1`, Nextcloud 34.0.6.2), admin.
Versions: launchpad 1.1.28-unstable.20261128184646, thematiq 1.2.54-unstable.20261128123104, openregister 2.2.0-dev.65, dossiq 0.4.67-unstable.20261127073447, Mail, Calendar, Deck.
How: Playwright (browser-2) with listeners on `console` (error, warning), `pageerror`, `requestfailed` and every response >= 400, one label per page or action. Server side read from `data/nextcloud.log`, `docker logs`, and curl against the instance.

## What was covered

- **launchpad:** /start (Today) loaded 3 times; My Dashboard; Demo drill-down; newman-group; the More menu folded and expanded; edit mode; Add widget dialog with every category, scrolled; the configure form for all 56 widget types; Add (Divider), Save, Delete widget, Save; Edit, then Cancel; Edit widget, then Save; Who sees this widget?; the Dashboard settings dialog (all 11 tabs); More, then Sharing; Show on a screen (a screen link was created, then revoked again); the kiosk page `/apps/launchpad/kiosk/<token>` in an anonymous context; More, then Settings, Download, Copy link.
- **/settings/admin/launchpad:** all 13 tabs (General to Profile fields), and the Admin tour (5 steps).
- **thematiq:** apps menu open; More expand; Menu settings dialog (For everyone and Only for me, tabs Menu items, Configuration, Theming); Replay walkthrough (6 steps); /settings/admin/theming: Workplace and Login page tabs, all 22 preview panels, Show more, the More actions menu, Open token set, Apps menu walkthrough, and Set up again (setup wizard steps 1 to 5, then closed without Apply).
- **Nextcloud and third-party:** Files, Mail (inbox and thread 43), Calendar, Deck (upcoming and card 26), Dashboard, /settings/user, /settings/user/theming, /settings/user/notifications, /apps/openregister, /settings/admin/openregister, /settings/admin.

Clean, with no console error or warning and no failed request: edit mode, Save and Cancel, the configure forms, Dashboard settings, Sharing, the kiosk page, every /settings/admin/launchpad tab and the admin tour, the thematiq apps menu, Menu settings, the walkthrough, every /settings/admin/theming panel and the setup wizard, the other dashboards, and Calendar.

## Messages from our apps

| # | App | Page / action | Message | Source | Cause | Fix |
|---|-----|---------------|---------|--------|-------|-----|
| L1 | launchpad (emitted by nc-vue) | every launchpad page load | warning `CnAppRoot: customComponents prop is deprecated when using v2 manifests. Use the registry prop instead (see ADR-036).` | `custom_apps/launchpad/js/launchpad-main.js:1` (nextcloud-vue CnAppRoot) | launchpad mounts CnAppRoot with `customComponents` on a v2 manifest | launchpad `src/main.js` / the App root: pass `registry` (ADR-036) and drop `customComponents`. REVIEW-LAUNCHPAD 30 |
| L2 | launchpad (emitted by nc-vue) | edit mode, Add widget dialog, a category whose miniatures include **Statistic card** (`stats-block`) | error `[CnStatsBlockWidget] Exactly one of dataSource / entries must be provided.` | `launchpad-vendors-node_modules_conduction_nextcloud-vue_dist_esm_components_CnStatsBlockWidget_CnStatsB-*.js` | the gallery miniature renders `src/components/Widgets/Renderers/StatsBlockHost.vue` with empty content, so `dataSource` is `null` and no `entries` are passed | StatsBlockHost: when `content.dataSource` is missing, pass sample `entries` (gallery miniature) or render an empty state instead of CnStatsBlockWidget. REVIEW-LAUNCHPAD 30 |
| T1 | thematiq (with a core limitation) | launchpad /start, browser fetching the web-app manifest icon (known item from Ruben's screenshot; not reproduced headless) | error `/apps/theming/icon/launchpad` `Download error or resource isn't a valid image` | `apps/theming/manifest/launchpad` declares `/apps/theming/icon/launchpad` as `image/png 512x512` | thematiq fills core's **favicon** slot with the token set's SVG (`lib/Service/ThemingService.php` 143/343, `ScheduledCoreThemingSync` IMAGE_KEYS). Core `IconController::getTouchIcon()` then serves that uploaded favicon as is, not a PNG. curl shows the response is an SVG with `Content-Type: application/octet-stream`, while the manifest promises a 512 px PNG, so Chrome rejects it. | thematiq: when it fills `favicon` from an SVG, give core a raster favicon (rasterise to PNG with Imagick, which has SVG support here), or leave the favicon slot to core and serve the SVG only as `favicon`/`logo`. REVIEW-THEMATIQ 17 |
| O1 | OpenRegister | /apps/openregister (main page) | warning `CnAppRoot: customComponents prop is deprecated ... (ADR-036)` | `openregister-vendor-...CnAppRoot_CnAppRoot_vue_js-*.js` | same as L1 | OR app root: pass `registry` instead of `customComponents` |
| O2 | OpenRegister | /settings/admin/openregister load | error `Failed to load object settings: TypeError: this.settingsStore.getObjectSettings is not a function` | `openregister-settings.js:29` = `src/views/settings/sections/FileConfiguration.vue:1652` `loadObjectSettings()` | the settings store (`src/store/settings.js`) has no `getObjectSettings` action, though the route `GET /api/settings/objects` (`Settings\ConfigurationSettings#getObjectSettings`, routes.php:354) exists | add `getObjectSettings()` to `src/store/settings.js` (GET `/api/settings/objects`), or call the existing action that replaced it |
| O3 | OpenRegister (NcCheckboxRadioSwitch, via the nc-vue vendor chunk) | /settings/admin/openregister load (on mount, before settings arrive) | error `Error: Switches can only be used with boolean as modelValue prop.` | `openregister-vendor-...CnCardNotices_CnCardNotices_-*.js:47` (NcCheckboxRadioSwitch mounted) | a `type="switch"` in a settings section mounts with a non-boolean model. The production build hides the component name; the API values are all boolean, so it is an initial `null`/`undefined`. Candidates are the switches in `src/views/settings/sections/` (Rbac, Multitenancy, Retention, Llm, File, Flow, Organisation, PermissionMatrix) | find it in a dev build (Vue devtools), coerce with `!!` or give the field a boolean default |

Server side (not console), OpenRegister, same page: PHP warnings `Undefined array key "authStatus"` and `"message"` at `custom_apps/openregister/lib/Settings/IntegrationsAdminSettings.php#142/#144`, 4 times each per load of /settings/admin/openregister. Fix with `?? null` defaults. OR also logs `[RegisterMapper] Register not resolvable before filters` and `[IntegrationRegistry] provider "external-register" declares storage=external but no OpenConnector source` at warning level on almost every request (128 and more per day), which is log noise worth demoting to debug.

### Our fleet, outside the four apps named

| # | App | Page / action | Message | Source | Cause | Fix |
|---|-----|---------------|---------|--------|-------|-----|
| D1 | dossiq | /apps/dashboard (core Dashboard), 6 times per load | error `TypeError: Cannot read properties of undefined (reading 'id') at rerenderPanels` | `dist/dashboard-main.js:1:8548` (core) | dossiq's `js/dossiq-dashboardWidgets.js` (source `procest/src/dashboardWidgets.js:49,81`) calls `OCA.Dashboard.register` for `procest_overdue_cases_widget` and `procest_my_tasks_widget`, but no PHP widget with those ids exists any more (the server offers `dossiq_my_open_work_widget`), so core finds no panel for the callback | dossiq: drop the two registrations, or register under ids the server provides (`dossiq_my_open_work_widget`) |

## Environment (local instance only)

| # | Page / action | Message | Cause |
|---|---------------|---------|-------|
| E1 | launchpad /start (every load), Weather widget | `GET /apps/launchpad/api/weather/51677` 502, console `Failed to load resource ... 502`; body `{"status":"error","error":"weather_unavailable"}` | there is internet (open-meteo and api.met.no answer 200 from the container), but launchpad `weather_provider_url` is empty and admin has no weather_status location, so `WeatherService` falls back to weather_status, gets no forecast, and `staleOrUnavailable()` answers 502 (`WeatherController::show`). Fix locally: set a location in weather_status or `weather_provider_url`. Launchpad side note for REVIEW-LAUNCHPAD 30: "not configured" is a known state, not an upstream failure. Answering 200 with `{error:'weather_unavailable'}`, or not fetching while unconfigured, would keep the console clean on every instance without a provider. |
| E2 | launchpad /start, Calendar today (known item) | `GET /apps/launchpad/api/widgets/calendar/<id>/events` ERR_CONNECTION_RESET | not reproduced: 3 page loads and 3 curls answer 200 in 0.7 to 1.1 s. Apache did a graceful restart at 01:57:42 UTC after `occ upgrade` (livepass deploy), which resets connections that are open at that moment. Instance, not code. |
| E3 | launchpad /start, notifications bell (known item) | notifications OCS 500 | not reproduced: `/ocs/v2.php/apps/notifications/api/v2/notifications` answers 200 (and 304). No level 3 or 4 entry for it today, so it falls in the same upgrade/restart window as E2. Instance, not code. |
| E4 | Mail, thread 43 | `GET /apps/mail/api/messages/43/body` 500, `[ERROR] mail: Could not fetch message` | seeded demo mail: `DoesNotExistException: Mail body for this mail(1) could not be loaded` (no IMAP body behind the demo rows) |
| E5 | instance | `nextcloud.log` is 14.3 GB | loglevel was 0 during the 01:55 `occ upgrade` (now 2). Rotate or truncate the log; grepping it costs minutes. |

## Nextcloud core and third-party apps (not ours, noted only)

| # | Page | Message | App |
|---|------|---------|-----|
| N1 | Files, Mail, Deck, settings/user | warning `[WARN] viewer: Some mimes were ignored because they are not enabled in the server previews config` | viewer (core), preview config |
| N2 | Mail, Deck, settings/user | error `[ERROR] viewer: The following mime is already registered ... application/pdf` | viewer plus a second PDF handler (onlyoffice / files_pdfviewer) |
| N3 | Files | error `[tiptap error]: The editor view is not available. Cannot access view['dom']` in `beforeDestroy` | text (rich workspace) |
| N4 | Mail | warning `[WARN] mail: No follow-up tag available` | mail |
| N5 | Mail inbox | `POST /apps/mail/api/mailboxes/18/sync` 409 | mail (sync conflict, the client does a full resync) |
| N6 | Deck card 26 deep link | error `TypeError: Cannot read properties of undefined (reading 'id') at currentCard` | deck (card route before the board has loaded) |
| N7 | launchpad Sharing tab | verbose `[DOM] Password field is not contained in a form` (Chrome verbose, not a warning) | launchpad public-link password field. Cosmetic, listed for completeness. |

## Counts

Messages from our apps: 7. Launchpad 2 (L1, L2), thematiq 1 (T1), nc-vue 0 (L1, L2 and O3 are emitted by nc-vue and Nc components but fixed in the consuming app), OpenRegister 3 (O1 to O3), plus dossiq 1 (D1). Environment 5, core and third-party 7.
