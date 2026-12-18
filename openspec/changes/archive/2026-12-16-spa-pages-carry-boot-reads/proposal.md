# The Applications and Files pages carry the shell's boot reads

## Why
Every OpenRegister page served by `UiController` (and the dashboard) carries the app
shell's boot reads in its initial state (`ShellBootReads`: walkthrough preferences,
setup status for administrators, organisations, user preferences), so nextcloud-vue's
shell starts with them instead of asking. `/applications` (`applications#page`) and
`/files` (`files#page`) rendered the same SPA template from their own controllers
without them, so on every load the shell asked GET preferences/walkthrough_seen_version,
preferences/walkthrough_seen_version-progress, setup/status, organisations and (on
Applications) preferences/columns.applications: 12 and 10 requests against ~6-8 on
the other OpenRegister pages (ADR-124).

## What changes
Both URLs are routed to `UiController::applications()` / `UiController::files()`, which
answer through `makeSpaResponse()` like every other page. The two `page()` stubs in
`ApplicationsController` and `FilesController` had no other caller and are removed.

## Impact
appinfo/routes.php (route names `applications#page` -> `ui#applications`,
`files#page` -> `ui#files`; no caller generates either name), UiController,
ApplicationsController, FilesController. Same template, same URLs.
