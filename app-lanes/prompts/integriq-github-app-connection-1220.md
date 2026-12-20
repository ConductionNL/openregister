# Lane integriq-github-app-connection-1220: a GitHub App connection is a documented integriq feature

Ruben, 20 Dec 2026: the GitHub ↔ dossiq sync needs a GitHub App, and setting one up belongs to integriq as a generic, well-documented connection. It should not be a one-off step that lives only in FOR-RUBEN. The issue-tracker sync (integriq `issue-tracker-sync`, task 5.2 open) is the first consumer. The publiccode harvest and future GitHub sources can reuse it.

Repository: ConductionNL/integriq, base `main`. Read `openspec/changes/issue-tracker-sync/` (tasks 2.2 and 5.2), the GitHub App draft steps under `## hub-github-dossiq-twoway-sync-1219` in accounts/FOR-RUBEN.md, `lib/Service/WebhookSignatureService.php` (github scheme), and the credential broker path the sync already uses.

## Do
1. **Spec** (opsx change `github-app-connection`): a GitHub App connection type in integriq.
   - Fields: app id, installation id, a private key held as an inject-only broker credential, and a webhook secret.
   - Behaviour: it mints and caches installation tokens with JWT RS256, auto-refreshes them before expiry, and runs a connection test (GET /app, GET /installation/repositories).
   - It shows the granted permissions and repositories, and warns when a consumer needs a permission the App lacks.
   - Consumers reference the connection by id, never their own token.
   - Board for the connection screen on identity.conduction.nl/screens first. It sits on the same Connections tab as the sync settings.
2. **Build:** move the issue-tracker sync's token code onto the shared connection, without changing its behaviour.
3. **Docs** (`docs/`, written with the writing skill, Dutch-friendly plain English):
   - "Connect GitHub with a GitHub App": every click in GitHub (org settings → Developer settings → GitHub Apps → New), the permissions per consumer (issue sync: Issues read & write, Metadata read; webhook events: issues, issue_comment, label), webhook URL and secret, installing the App on chosen repos, where each value goes in integriq, the connection test, and rotating the key.
   - Screenshots are captured by the journeydoc capture spec if the app has it.
4. **dossiq docs too** (ConductionNL/dossiq `docs/`, same style): "Sync issues with GitHub": what the sync does in both directions, how a case links to an issue, the conflict rule (later write wins, the loser is kept in the case history), publishing a case to a repository (once lane case-publish-to-github-1220 lands), and a link to the integriq GitHub App page for the setup. Ruben asked explicitly that this process is documented for dossiq.
5. Then tick the sync's 5.2 against these docs. Write in FOR-RUBEN a short pointer to the doc page, replacing the long draft steps.

Finished when the spec is archived, the shared connection and docs are merged into main, and issue-tracker-sync 5.2 is ticked. Then create accounts/done/integriq-github-app-connection-1220.

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only. Never read or print credential values. You get no real GitHub App: test with generated test keys and recorded GitHub API fixtures. Hand back each PR as `READY integriq#<pr> integriq-github-app-connection-1220`.
