# Lane launchpad-admin-template-view-1220: a user who is shown the admin template may read its widgets' data

Repository: ConductionNL/launchpad. Base `main`. Write `Refs #n`, never `Closes`.

Ruben, 20 Dec 2026, on cloud.conduction.nl: "Why is my calendar integration not yet working". The Vandaag card shows "Afspraken laden mislukt".

## Measured (cloud, launchpad 1.2.0-beta.8, as a signed-in staff account)
- `GET /apps/launchpad/api/dashboard` serves dashboard id 2, uuid c80db941-…, name "Vandaag", **type `admin_template`**, userId null, permissionLevel `add_only`. The account owns no dashboard (`/api/dashboards` → items []), so the admin template is what it sees.
- Every widget data call on that dashboard is refused:
  - `GET /api/widgets/calendar/{placementId}/events` → 403 `Access denied`;
  - `POST /api/dashboards/c80db941…/view-event` → 403;
  - `GET /api/dashboards/c80db941…/reactions` → 403 `Permission denied`;
  - `GET /api/dashboards/2/personal-layer` → 404 `dashboard_not_found`.
- Cause: `PermissionService::resolveAccessLevel()` knows group-shared (`groupSharedAccessLevel`) and owned-or-shared (`ownedOrSharedAccessLevel`). An admin template has no owner and no share rows, so it resolves to null. `canViewDashboard` / `canViewPlacement` then say no to a dashboard the same app just served the user. `WidgetApiController::calendarEventsIn` uses `placementViewRefusal` → `canViewPlacement`.

## Change
1. Give `resolveAccessLevel` an admin-template branch. It must answer exactly the question the resolver behind `GET /api/dashboard` answers: "is this template served to this user?" Reuse that resolver (template targeting, groups, default) rather than a second rule. A user it is served to gets the template's own permissionLevel (view or add_only, never edit, never more than the template grants). A user it is not served to gets null, as now.
2. Check every caller of `canViewDashboard`/`canViewPlacement`/`resolveAccessLevel` (calendar events, reactions, view-event, personal layer, other widget data endpoints). A viewer of the served template must be able to read and react, and must still be unable to edit the template (`canEditDashboard` keeps REQ-PERM-011: admin templates are edited by Nextcloud admins only). Personal layer: if a served template should give the user a personal layer, make `/personal-layer` find it; if not, the frontend must not ask for it.
3. Tests:
   - served user can read calendar events, reactions and view-event;
   - a user the template is NOT served to gets 403 on each;
   - nobody but an admin can edit it;
   - a group-shared and an owned dashboard behave exactly as before.
   - Run the change through the security gates (hydra no-admin-idor, semantic-auth).

## Verify and release
Full PHPUnit + vitest with main merged in. Live in a Nextcloud 35: a non-admin user with no dashboard of their own sees the admin template and the Vandaag calendar card shows today's events; another user outside the template's target gets 403. Do not release; the laptop releases and deploys.

## Hand back
`READY launchpad#<pr> launchpad-admin-template-view-1220 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
