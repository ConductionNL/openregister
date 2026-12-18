# Lane launchpad-widgets-without-dashboard-1218: Launchpad's widget cards work with the Dashboard app disabled

Repository: ConductionNL/launchpad, base `main`. One PR. Write `Refs #n`, never `Closes`.

Ruben, 18 Dec 2026: "all envornoments should use launchpad and not have dashbaor active". Measured the same day: Launchpad's frontend fetches widget cards from the Dashboard APP's OCS API (`/ocs/v2.php/apps/dashboard/api/v1/widgets`, `/api/v2/widget-items`, and `lib/Controller/PageController.php` references it too). With the dashboard app disabled those return 404 and the cards (unread mail, recent files, ...) go empty; on cloud.conduction.nl the coordinator had to re-enable the dashboard app.

## Change
- Add Launchpad's own endpoints for the widget list and widget items, backed by core's `OCP\Dashboard\IManager` (widgets registered by mail, files, calendar, deck ... live in core, not in the dashboard app): `IAPIWidget::getItems()` / `IAPIWidgetV2::getItemsV2()`, with the same options (since, limit, widget ids) and the same response shape the frontend consumes today, so the frontend switch is a URL change.
- Route auth: `#[NoAdminRequired]`, items only for the current user, like the dashboard app's controller. No admin IDOR (gate no-admin-idor).
- Point every frontend call (main, embed, kiosk, public where it applies) at the new endpoints; no reference to `apps/dashboard/api` may remain (add a unit or vitest guard that greps the built bundle / source).
- `PageController.php`: drop the dependency on the dashboard app being enabled.

## Verify
- PHPUnit for the new controller (widgets listed, items per widget, unknown widget id, v1 and v2 widgets), vitest for the URLs.
- Live, in a Nextcloud 35 with mail and files: `occ app:disable dashboard`, open Launchpad, the widget cards fill. Screenshot in the PR body.
- Release a beta after merge per the release process (publish a GitHub release on the bump's merge commit; the caller must listen for `release: published`, see ConductionNL/.github#1133; if launchpad's release.yml still listens for workflow_dispatch only, render it from the fixed template in the same PR).

## Hand back
`READY launchpad#<pr> launchpad-widgets-without-dashboard-1218 <one line>` in COORDINATOR-QUEUE.md. Kill processes by PID only.
