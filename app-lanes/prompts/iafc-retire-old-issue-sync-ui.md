# Lane iafc-retire-old-issue-sync-ui: hide the hand-written GitHub issue sync and stop wiring into it (24 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. App: integriq, branch `feature/retire-old-issue-sync-ui` from `main`. Small PRs to `main`. Load the `writing` skill before any user-facing text.

## Why
Ruben (24 Dec): "lets cleanup the old sync". GitHub issue sync is now the `github-issues` configuration package (flows + mappings). The old hand-written sync (`lib/Service/IssueTrackerSync/**`, 41 classes; `IssueTrackerPollJob`; `IssueWriteBackJob`; the "Issues synchroniseren" settings screen writing app config `issue_tracker_sync`) still exists, and on cloud.conduction.nl Ruben found its screen and assumed it was the live route. Full deletion is task 7.5 of `openspec/changes/integrations-as-flow-configuration/tasks.md`, after the flows have run on cloud; that is a later lane. This lane does what is safe now.

## What to build
1. **Hide the old screen.** The "Issues synchroniseren" section (find it under `src/views/admin/` / the settings sections) no longer renders. Where it was, a one-line pointer: GitHub issues sync through the `github-issues` package, with a link to its flows. Remove its settings section registration if it has its own.
2. **Stop the old jobs from doing anything new.** `IssueTrackerPollJob` and `IssueWriteBackJob`: unregister them from `appinfo/info.xml` (background-jobs) and add a repair step that removes already-scheduled instances (`IJobList::remove`). Keep the classes for now (task 7.5 deletes them).
3. **The App connection stops writing into the old sync.** `lib/Service/GitHubApp/GitHubAppSyncWiring.php::wireSync()` writes `credentialId` into `issue_tracker_sync`, and `wireWebhook()` points the old `github-issues-webhook` consumer at the App. Remove both from the manifest callback path; the flow route is wired by `preferSource` (integriq#5089). Keep what the flows need. If something on the flow route still reads one of these, stop and report it instead of removing.
4. Tests updated/removed accordingly; openspec: a short delta in the `integrations-as-flow-configuration` change marking 7.4's "disable the old jobs" as done for GitHub.

## Do NOT
- Do not delete `Service/IssueTrackerSync/**`, `Service/JiraTempoSync/**` or `SessionlessCredentials` (task 7.5, later lane). Do not touch Jira/Tempo.
- Do not merge; the coordinator (local session apps-extra-11) merges.

## Finished
PR(s) open, `composer check:strict` once and `npm run lint`, inherited reds named. Append links to `iafc/RESULTS.md`, create `accounts/done/iafc-retire-old-issue-sync-ui`, say finished.
