# Lane iafc-app-owner-check: refuse an App owner that is not an organisation before sending the browser to the provider (24 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. App: integriq, branch `feature/app-owner-check` from `main`. One small PR to `main`. Load the `writing` skill before any user-facing text (Dutch and English l10n).

## Why
23 Dec, on cloud.conduction.nl, Ruben chose "Een GitHub-organisatie" and typed `Conduction`. On GitHub `Conduction` is a USER account (the organisation is `ConductionNL`). integriq sent the browser to `https://github.com/organizations/Conduction/settings/apps/new`, GitHub silently created the App on Ruben's personal account instead, and it was installed on all 39 of his personal repositories with issues write access. Nothing warned him. Ruben asked: check that the given organisation exists and is an organisation before creating the App.

## What to build
- **Where:** both owner paths: `lib/Service/AppRegistration/AppRegistrationStart.php::action()` (generic, configuration-driven: `createUrl` / `orgCreateUrl` / `ownerPattern`) and `lib/Service/GitHubApp/GitHubAppManifest.php::action()` (used by `GitHubAppManifestController`). If one path is dead or only delegates, say so in the PR and check once in the live path.
- **Configuration, not code** (COMMON: no provider-named code in generic services): the registration config gets an owner check, for example `ownerCheck: {"url": "https://api.github.com/users/{{organization}}", "field": "type", "equals": "Organization"}`, rendered with the same template engine as `orgCreateUrl`. The GitHub App package / registration ships that value. A registration without `ownerCheck` behaves as today.
- **The check:** one unauthenticated GET through Nextcloud's `IClientService`, short timeout (5 s). Outcomes:
  - 200 and the field equals the expected value: continue.
  - 200 with another value (a user account): refuse with a clear message naming what was found, e.g. "Conduction is a personal GitHub account, not an organisation. Choose 'Mijn persoonlijke GitHub-account', or type the organisation's name (for example ConductionNL)." Keep the provider name out of generic code: take it from the registration's label.
  - 404: "No organisation called X exists."
  - Timeout, 403 rate limit, 5xx: refuse with "could not check the organisation, try again", never fall through to the provider (fail closed).
- **Frontend:** `src/views/admin/GitHubAppCreate.vue` shows the refusal inline under the Organisation field and keeps the form filled. Optionally check on blur through a small integriq endpoint (admin only, route-auth annotated), but the server-side check before the redirect is the requirement.
- **Tests:** unit tests with a mocked HTTP client for each outcome, both paths, plus no-ownerCheck config. A vitest for the inline error if the component has tests. No live GitHub calls.
- openspec: add the scenario to the existing `github-app-manifest-flow` / app-registration spec in the same PR.

## Also: a way to disconnect (Ruben, 24 Dec)
After deleting the wrong App on GitHub, Ruben found no way to remove it from the integriq admin screen. Add a "Verbinding verwijderen" / "Disconnect" action to the GitHub-app-verbinding screen (admin only, confirm dialog in its own file under `src/dialogs/`):
- deletes the `github_app_connection` app config value;
- removes `credentialId` from `issue_tracker_sync` when it names this connection's credential. This matters: `GitHubAppSyncWiring::wireSync()` only wires a new App when that value is empty, so a stale id silently leaves a NEW App unwired;
- deletes the App credential through the broker as the acting admin (an organisation credential); if the broker refuses, say so and still clear integriq's own values;
- tells the admin to delete or uninstall the App on GitHub too (link to its settings page when the slug is known).
Tests for each step, including the stale-id case. Same PR is fine; split if it grows past ~400 lines.

## Do NOT
Do not merge or release; the coordinator (local session apps-extra-11) merges. Do not touch the credential broker.

## Finished
PR open, `composer check:strict` once and `npm run lint`, inherited reds named in the PR body. Append the PR link to `iafc/RESULTS.md`, create `accounts/done/iafc-app-owner-check`, say finished.
