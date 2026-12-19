# Lane hub-github-dossiq-twoway-sync-1219: two-way sync between GitHub issues and dossiq cases

Goal (Ruben 19 Dec 2026): GitHub issues of ConductionNL repos and dossiq Issue cases stay in sync **in both directions**. Hours (humaniq) and client context hang off the dossiq case.

## State on 19 Dec
- dossiq has the configuration-only "Issue" case type: `lib/Settings/packages/conduction-issues/` (case-type.json, flows/conduction-issue.json, with an `externeSleutel` field) from #9978.
- integriq already verifies GitHub webhook signatures (the `github` scheme in `lib/Service/WebhookSignatureService.php`, `WebhookConnectionsSettingsController.php`) and pages and rate-limits GitHub in `SynchronizationService.php`, which is used for the publiccode harvest.
- No issue sync exists anywhere.

## Spec first (opsx change in integriq, `issue-tracker-sync`, with a delta for the dossiq package)
- **A generic issue-tracker sync with GitHub as the first adapter.** Name it by what it does; GitLab and Jira can follow later.
- **Inbound:** a GitHub webhook (issues, issue_comment, label) with polling as a fallback and for the first backfill. It creates or updates the case: title, body, state ↔ status, labels, assignees by email or GitHub-login map to Nextcloud users, comments ↔ case notes, milestone, and the repo as a case property.
- **Outbound:** dossiq status, title, body, label and comment changes write back to GitHub.
- **Conflict rule:** last write wins on each field. The losing value is kept in the case history (an audit trail entry), never silently dropped.
- **Loop prevention:** store the remote `updated_at` and a content hash per field, and ignore echo events of our own writes (an `X-GitHub-Delivery` and author check).
- **Auth:** a GitHub App installation token, with fine-grained `issues:write`, `metadata:read` and webhook secret, held in integriq's credential store. Never a personal token. Budget the requests: all Conduction cloud sessions share one 5,000/h quota.
- **Scope config:** which repos sync, which labels map to which case type or zaaktype, and a dry-run mode.
- **Admin screen:** a board on identity.conduction.nl/screens first.
- Every Scenario gets an @e2e or Newman test.

## Build
In small PRs to main in integriq and dossiq: the adapter, inbound, outbound, conflict and history, the admin screen, then docs. Test against recorded GitHub fixtures (payloads from GitHub's webhook docs). Never use a real Conduction repo for write tests. A sandbox repo is fine only if Ruben names one in FOR-RUBEN.

Finished when the spec is archived and the sync passes its Newman and Playwright tests locally. Write the GitHub App setup steps for Ruben in FOR-RUBEN and create accounts/done/hub-github-dossiq-twoway-sync-1219.

## Rules (apply to every hub-migration lane)
- Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. App repos: base `main`, branch `feature/<lane>`, small PRs, `Refs #n` never `Closes`. Commits as Ruben van der Linde; no Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only.
- Never read, print, log or commit credential files or token values (`~/.jira-migration.env`, `.npmrc`, `*.env`, keychains). You get no real Passwork, Jira, Tempo, GitHub-App or e-Boekhouden credentials: build against fixtures and dry runs. A real run is Ruben's, from the laptop, after he approves your dry-run report.
- Client data never leaves private repos. Public app repos get generic code and generic config only: no client names, people, amounts or issue text from the Jira dump, not even in tests, fixtures, PR bodies or COORDINATOR-QUEUE.md.
- Code is generic and named by what it does (an issue-tracker sync, an accounting source), never by a customer or procedure. Spec first (opsx change in the owning repo), then build. A new screen needs a drawn board on identity.conduction.nl/screens first; if none exists, draw it before building the screen.
- Verify per CLAUDE.md: diff check while building, the full suite once before pushing. Do not fix inherited findings.
- You may take several runs. Push what you reach, and log where you stopped in `accounts/app-state/<lane>.md`. Hand back each PR as `READY <repo>#<pr> <lane> <one line>` in COORDINATOR-QUEUE.md. Put anything that needs Ruben in accounts/FOR-RUBEN.md under `## <lane>`.
