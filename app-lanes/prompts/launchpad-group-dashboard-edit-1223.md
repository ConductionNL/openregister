# launchpad-group-dashboard-edit-1223 (laptop session, 23 Dec 2026)

A support report (LaunchPad 1.1.38) says that a Nextcloud admin cannot edit a group dashboard in the UI. The UI shows it as read-only, but `PUT` through the API succeeds. Ruben adds that sysadmins and the group's admins must always be able to edit a group dashboard. Regular members stay read-only (or `add_only` when the row says so).

## Root cause (verified on main 7fb7ff6b and on stable1.1 at 1.1.38)
- `lib/Service/PermissionService.php::getEffectivePermissionLevel($dashboard, $userId)` guards writes. For `group_shared` it calls `groupSharedPermissionLevel()`, which returns `full` for an NC admin, a LaunchPad Admin or an Editor.
- `lib/Service/DashboardResolver.php::getEffectivePermissionLevel($dashboard)` is a hand-made copy used by `buildResult()`. It receives no user and has no `group_shared` branch, so it returns the stored row level (`view_only`). Every read path in `DashboardService` that serves a group dashboard goes through it (`buildResultWithPlacements()`, `describeTemplateRung()`, the layered result near line 402).
- The frontend `canEdit` (`src/views/Views.vue`, computed `canEdit`) is `permissionLevel !== 'view_only'`. So the UI is read-only for everyone, admins included.
- No code anywhere checks Nextcloud group admins (`ISubAdmin::isSubAdminOfGroup`).

## Goal
1. **One implementation.** Delete the copy in `DashboardResolver`. `buildResult()` takes the acting user (`?string $userId`) and calls `PermissionService::getEffectivePermissionLevel(dashboard: ..., userId: ...)`. Thread the user through every `DashboardService` caller. Check for a circular DI dependency between the resolver and PermissionService. If there is one, inject the level into `buildResult()` from the caller instead.
2. **Group admins edit their group's dashboard.** In `PermissionService::groupSharedPermissionLevel()`, return `full` when the user is a Nextcloud subadmin of the dashboard's `groupId` (`IGroupManager::getSubAdmin()->isSubAdminOfGroup($user, $group)`). Ruben decided (23 Dec): a subadmin of **that** group only. A subadmin of another group gets nothing extra. For the reserved default/everyone group (`Dashboard` constant for the default `groupId`), only sysadmins and LaunchPad Admins edit, not subadmins. `canEditDashboard()` must give the same answer. Also check the delete, placement add/remove and settings paths in PermissionService for the same rule.
3. **Read-only notice.** The "Only the group's managers can change it" notice (`src/components/Workspace/moreMenuItems.js`) must no longer show for an admin or group admin. That follows from the backend fix, so check it on the page.
4. **Tests (PHPUnit).** For a `group_shared` dashboard, cover sysadmin → full, subadmin of its group → full, subadmin of another group → view_only, plain member → view_only, member on an `add_only` row → add_only, and default-group dashboard with a subadmin → view_only. Add a resolver/service test proving the level `GET` returns equals what `canEditDashboard()` allows for the same user.
5. **Third expectation from the report:** "New users automatically receive their group's default dashboard." Add or point to a test that proves it. If it is broken, fix it in the same PR. If it works, say so in the PR body with the test name.

## Shipping (Ruben, 23 Dec: main + backport)
- PR 1 on **main**. Merge on local green per the fleet rule (diff check, then `composer check:strict` once with `COMPOSER_PROCESS_TIMEOUT=0`, then `npm run lint`).
- PR 2: cherry-pick (`git cherry-pick -x`) onto **stable1.1**, so the fix ships as 1.1.39. The code there differs (the resolver copy sits near line 296). Resolve the conflicts by hand and run the same checks. Write `READY launchpad#<n>` for the stable1.1 PR; the release itself goes through the laptop.

## Rules
- Conventional commits, scope `permissions` (for example `fix(permissions): group dashboards report full to sysadmins and the group's admins`). No AI trailers, no Co-Authored-By. Never force-push or rebase.
- Comments describe the code, not the change. Keep the `@spec` tags; point new methods at `openspec/specs/permissions/spec.md`. If a REQ in that spec says only admins edit group dashboards, amend it to include the group's subadmins in the same PR.
- Do not reply to the report; Ruben does that himself.

Done when the main PR is merged and the stable1.1 PR is READY. Then create accounts/done/launchpad-group-dashboard-edit-1223.
