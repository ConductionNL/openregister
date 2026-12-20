# Lane launchpad-live-errors-1220 (coordinator, 20 Dec 2026): errors and slowness on the live launchpad home page

Read accounts/WORKER.md first. REPO: ConductionNL/launchpad (and ConductionNL/nextcloud-vue if the failing call lives in a shared widget adapter). One PR per repo, feature/* branch to main (nextcloud-vue: to development).

## What Ruben saw (20 Dec, cloud.conduction.nl/apps/launchpad/, signed in as an admin)
The page took 22.6 s to finish (232 requests, 20.7 MB transferred; DOMContentLoaded 2.99 s, load 4.20 s). Failing requests in the network tab:
- About 15 calls to `events?from=2026-12-19T23:00:00...` answer **403**, initiator `widgetDataAdapters.js:117`; one more `events?from=...` from `attentionFeed.js:1037` also 403. The "Vandaag" widget shows "Afspraken laden mislukt".
- `reactions` **403** (initiator `tiles.js:63`).
- `view-event` **403** (initiator `dashboards.js:430`).
- `personal-layer` **404** (initiator `personalLayer.js:44`).
- Several `*?_limit=1` probes from `sourceAvailability.js:204` take 300-500 ms each.

## Goals, in order
1. Find why each 403/404 happens: wrong route, missing `#[NoAdminRequired]`, missing CSRF token header on the XHR, an endpoint the app no longer ships, or an OpenRegister RBAC rule. Reproduce on a local stack (or with unit tests against the controller) and fix the cause, not the symptom. Never widen a permission to make a 403 go away: if the caller should not see the data, the widget must not ask.
2. Stop the duplicate calls: the same `events?from=` request must be made once per page load and shared by every widget that needs it, not 15 times. Same for the `_limit=1` availability probes (cache or batch them per page load).
3. Measure before and after (request count, failing requests, time to finish) on a local stack, and write the numbers in the PR body and in accounts/app-state/launchpad.md.

Format what you touch, run the touched tests and lint, open the PR non-draft when green. End heartbeat: `end launchpad-live-errors-1220 <n> errors fixed, requests <before>-><after>`. When all goals are done create accounts/done/launchpad-live-errors-1220.
