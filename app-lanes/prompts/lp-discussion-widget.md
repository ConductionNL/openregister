<!-- added 16 Dec 2026 by the apps-extra coordinator session (Ruben's decision) -->
Ruben van der Linde (owner of the ConductionNL GitHub organisation) decided on 16 Dec 2026: launchpad's dashboard "Discussion" (the dashboard's Talk conversation) becomes a WIDGET instead of a fixed panel. You are pool lane lp-discussion-widget.

## Today
`src/views/Views.vue` (~line 234) renders `src/components/Workspace/DashboardDiscussion.vue` above the grid on every shared or group dashboard when OpenRegister + Talk are installed (openregister-leaf-integrations, REQ-LEAF-002/-003/-004, archived change 2026-11-22-openregister-leaf-integrations). It uses nextcloud-vue `CnIntegrationTab` (integrationId "talk", register launchpad, schema dashboard, objectId dashboard.uuid). On the organisation dashboard "Today" it shows an empty "No conversation linked to this dashboard yet" box. Ruben's rule: pages are manifest config over configurable widgets.

## Change
1. OpenSpec first (launchpad `openspec/`): a change that MODIFIES REQ-LEAF-002 (and -003/-004 where they assume the panel): the discussion is a widget type `discussion` (title "Discussion", nl "Discussie") that renders the open dashboard's Talk conversation via the same integration leaf and the same access chain (DashboardDiscussionMirror, canViewDashboard; a revoked user is refused by OpenRegister). Placed, sized and removed like any widget; on no dashboard unless added; available in the add-widget picker only when OpenRegister and Talk are installed; on a dashboard that is not shared/collaborative it explains that a discussion needs a shared dashboard instead of requesting anything. Empty state stays, with a way to start the conversation if the integration offers one.
2. Build: register the widget type in the widget registry (src/constants/widgetRegistry.js and the server-side widget definitions / text paths: lib/widget-text-paths.json for its translatable title), reuse DashboardDiscussion's logic inside the widget renderer, and REMOVE the fixed panel from Views.vue. Keep the existing access tests and move/extend them to the widget (no request on an unshared personal dashboard or without OpenRegister/Talk; the revoked-user path).
3. Seeds: do not add the widget to any seed dashboard unless a seed already relied on the panel (check the demo seeds; the panel showed everywhere, so nothing needs migrating).
4. Translations nl + en (+ the repo's other catalogues via its l10n tooling).

## Rules
- Branch model (accounts/BRANCH-MODEL.md): a build change: cut from launchpad `main` as `feature/dashboard-discussion-widget`, PR to `main`, NO `[skip ci]` in the title or head commit, write `MERGE PLEASE` in COORDINATOR-QUEUE.md; the coordinator merges when CI is green.
- Commits: Conventional Commits, NO AI trailers at all (no Assisted-by, no Co-Authored-By, no Signed-off-by; Ruben 15 Dec). Never force-push.
- Tests: vitest for the widget and the removed panel, phpunit for any server change (DemoSeedIntegrityTest / DemoSeedLanguagesTest when text paths change); targeted only, no full suites.
- Check for a parallel change first (gh pr list -R ConductionNL/launchpad --search "discussion widget"; git log origin/main -5 -- src/components/Workspace/DashboardDiscussion.vue src/views/Views.vue).
- When the PR is merged, create accounts/done/lp-discussion-widget with the PR number.
