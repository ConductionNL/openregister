# Lane ncvue-widgets-without-dashboard-1218: nextcloud-vue's Nextcloud-widget components work with the Dashboard app disabled

Repository: ConductionNL/nextcloud-vue, base `development` (the one repo that stays on development). One PR. Write `Refs #n`, never `Closes`.

Ruben, 18 Dec 2026: every environment uses Launchpad and has the Dashboard app disabled. Measured the same day: with the dashboard app disabled, `/ocs/v2.php/apps/dashboard/api/*` returns 404, and these files of `@conduction/nextcloud-vue` (2.312.0-dev.143) call it directly:
- `src/utils/ncDashboardWidgetList.js`
- `src/composables/useDashboardView.js`
- `src/components/CnNcWidgetWidget/CnNcWidgetWidget.vue`
- `src/components/CnWidgetRenderer/CnWidgetRenderer.vue`
- `src/components/CnAppTileWidget/CnAppTileWidget.vue`
Launchpad already serves the same data from its own routes, backed by core's widget registry: `GET /apps/launchpad/api/widgets` (list) and `GET /apps/launchpad/api/widgets/items?widgets[]=<id>&limit=<n>` (answer `{ <widgetId>: { items: [...] } }`), see launchpad#4485.

## Change
- One place decides where widget lists and widget items come from: a small configurable source (e.g. `setNcWidgetSource({ list, items })` or a provide/inject key) with the Dashboard app API as the default, so other consumers keep working unchanged. Every listed file reads through it; no other file may build an `apps/dashboard/api` URL (add a vitest guard over `src/`).
- Handle both answer shapes (the Dashboard OCS envelope and Launchpad's plain `{ id: { items } }`).
- Docs: the component docs say how an app points the source at its own endpoint.

## Verify
- vitest for the source switch (default stays the Dashboard API; a configured source is used by all five call sites), full vitest once, lint.

## Then
- Merge per the nextcloud-vue integration rules; Launchpad follow-up: configure the source to its own routes on boot, bump nc-vue, and confirm in a NC35 with `occ app:disable dashboard` that every Launchpad card fills (screenshot). Put that Launchpad PR in the same hand-back.

## Hand back
`READY nextcloud-vue#<pr> launchpad#<pr> ncvue-widgets-without-dashboard-1218 <one line>` in COORDINATOR-QUEUE.md. Kill processes by PID only.
