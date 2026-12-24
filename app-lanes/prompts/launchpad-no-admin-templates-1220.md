# Lane launchpad-no-admin-templates-1220: an organisation default is a normal dashboard, not an "admin template"

Repository: ConductionNL/launchpad (base `main`), ConductionNL/design-system for any admin-settings board. Write `Refs #n`, never `Closes`.

## Ruben's direction (20 Dec 2026, verbatim)
"Portal clients only log into the portal so should not have a dashboard in nc? And there should not be such a thing as an admin template functionality, admins can make normal dashboards but assign these as the org default (so an admin template is a normal template)."

## What cloud.conduction.nl showed (why this came up)
- `/apps/launchpad` showed the admin template "Vandaag" (type `admin_template`, served by the template rung of `DashboardService::resolveRoleLayoutOrDefaultGroupDashboard`).
- The dashboard list does not contain admin templates, so the list showed another "Vandaag": the `default` group dashboard at `/apps/launchpad/start`, which was older.
- Two dashboards with one name, the visible one missing from the list, and a "Standaard" badge on the other.
- It took a separate access fix (#4540) before a reader could even read an admin template's widgets.
- The coordinator has fixed cloud by hand:
  - Vandaag, Sales, Service and Development are now published group dashboards for `conduction-medewerkers` (Vandaag is their default);
  - the admin templates are untargeted;
  - the old `default`-group "Today" is deleted.

## Change: write the OpenSpec change first (`openspec/changes/organisation-default-is-a-normal-dashboard/`), then build it
1. **One kind of shared dashboard.**
   - An admin builds a normal dashboard (owned or group-shared) and marks it as the default, either for the organisation or for one or more groups. There is no `admin_template` type and no template rung in dashboard resolution.
   - Resolution order: a user's explicit default; their group's default; the organisation default; their own dashboards. One rule for the page shell and the API.
   - Templates stay as starting points only. Shipped templates (`data/templates/*.json`) and "save this dashboard as a template" create a normal dashboard when used. They are never served as a live dashboard.
2. **Migration** (code is right here, because every instance carries `admin_template` rows):
   - each admin template becomes a group-shared dashboard for its `targetGroups`, with that group's default flag when it was `isDefault`;
   - an untargeted default becomes the organisation default;
   - an untargeted non-default becomes a gallery template only;
   - placements, publication state and permission level are kept;
   - idempotent;
   - with a dry run.
3. **The list shows what you get.** Every dashboard a user can open appears in their switcher, and the default badge sits on the dashboard `/apps/launchpad` opens. `/apps/launchpad/start` (or a slug) opens the same dashboard as the list says.
4. **Portal clients get no Launchpad dashboard.**
   - A user who signs in only to a portal (a portaliq resident or client account, no staff group) is not offered Launchpad.
   - Launchpad answers such a user with no dashboard and no organisation default, and the app is hidden from their navigation.
   - Decide the test with portaliq's account model: for example, a user whose only groups are portal groups, or who has the portal account flag. Make it configuration, not a hard-coded group name.
5. Remove the admin-template-only code paths that become dead: `adminTemplateAccessLevel`, `ApplicableTemplatePicker` as a server of live dashboards, admin-template UI in settings. Keep the access rule semantics: a reader of a group or organisation default can read and react, and only its editors can change it.
6. Admin settings: "Groepsdashboards" becomes the place to set the organisation and group defaults. Amend the board in design-system first.

## Verify
Full PHPUnit + vitest + lint with main merged in, and `vendor/bin/hydra-gates --scope-to-diff --base origin/main` with no new failures. Then live in a Nextcloud 35:
- the migration turns a targeted admin template into a group default and an untargeted default into the organisation default;
- the list and `/apps/launchpad` agree;
- a portal-only user gets no dashboard and no Launchpad entry.

Do not release; the laptop releases and deploys.

## Hand back
`READY launchpad#<pr> [design-system#<pr>] launchpad-no-admin-templates-1220 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
