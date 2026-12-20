> **STATUS (20 Dec 21:20, apps-extra-ce): NOT waiting on Ruben.** #4938 is merged, but the cloud review (app-state, items A to E) found it does not work on cloud yet. Next step: one new PR with A to E. A and B use the OR change from lane or-sessionless-inject-resolve-1220. Do NOT write `waits on Ruben` until that PR is merged and released. Delete this banner when you do.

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

## One-click "Create GitHub App" (Ruben, 20 Dec 2026: "people should just press Create app and go")
Measured on 20 Dec: a hand-made manifest page with `redirect_url: https://cloud.conduction.nl/` lost the `?code=`, because Nextcloud redirects `/` to the default app and drops the query string. So the App got created, but its private key and webhook secret were never collected. integriq must own the whole flow:
1. On the connection screen, an admin picks the owner (an organisation slug, or a personal account) and clicks **Create GitHub App**. integriq builds the manifest from the consumers that are switched on (issue sync: Issues read & write, Metadata read; events issues, issue_comment, label), with:
   - `hook_attributes.url` = this instance's own integriq webhook URL, from IURLGenerator (absolute), `active: true`;
   - `redirect_url` = an integriq callback route, e.g. `/apps/integriq/api/github-app/manifest/callback`, never the instance root;
   - `setup_url` = an integriq install callback, so the installation id comes back after "Install";
   - `public: false`.
   It POSTs the form to `https://github.com/organizations/<org>/settings/apps/new?state=<nonce>` (or `/settings/apps/new`), with the nonce bound to the admin's session and expiring after 1 hour.
2. The callback (admin-only, nonce checked before anything else) exchanges the code: `POST https://api.github.com/app-manifests/{code}/conversions`. It stores `pem`, `webhook_secret` and `client_secret` straight into the OpenRegister credential broker (provider `github-app`, allowedApps integriq) and never shows or logs them. It saves the App id, slug and owner on the connection, then redirects the admin to `https://github.com/apps/<slug>/installations/new`.
3. The setup callback records `installation_id`, runs the connection test, and shows granted repos and permissions. Done: no copy-paste anywhere.
4. A manual fallback ("I already have an App") takes the App id, installation id and a .pem upload, which goes straight to the broker.
5. Tests: PHPUnit for manifest building, nonce validation (missing, expired, other user) and the conversion with a recorded response. Playwright for the button through to a mocked callback. The docs page leads with the one-click route.

### Constraints from Ruben's first attempt (20 Dec, 11:51)
- **It must not depend on the instance's default app** (launchpad, portaliq or anything else). Every URL GitHub sends the browser to (`redirect_url`, `setup_url`, and the post-install redirect) is an absolute integriq route built with IURLGenerator::linkToRouteAbsolute. Never the instance root, never a front-end route that a default-app redirect can swallow. The callback handles a logged-out admin by passing through Nextcloud login with `redirect_url` preserved, query string included.
- The App **name is editable** on the form (default "<instance name> integriq"). GitHub App names are global, so a name collision comes back from GitHub as an error that the screen shows. Let the admin rename and retry.
- **Local testing:** GitHub redirects the browser, so creation works from http://localhost:8080 too. When the instance URL is not publicly reachable (localhost, private IP, .local), create the App with the webhook `active: false` and show "webhooks need a public URL". The admin can still create and install the App, and polling still works. Test it end to end on a local stack with a throwaway App called "integriq local test".
- **Acceptance (Ruben):** once released, Ruben creates Conduction's real App by pressing the button on cloud.conduction.nl's integriq. Write in FOR-RUBEN only: the version to deploy, and "press Create GitHub App, then Install, then done".

Finished when the spec is archived, the shared connection and docs are merged into main, and issue-tracker-sync 5.2 is ticked. Then create accounts/done/integriq-github-app-connection-1220.

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only. Never read or print credential values. You get no real GitHub App: test with generated test keys and recorded GitHub API fixtures. Hand back each PR as `READY integriq#<pr> integriq-github-app-connection-1220`.
