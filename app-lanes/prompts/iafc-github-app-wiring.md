# Lane iafc-github-app-wiring: the GitHub App setup wires the sync flows itself (23 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. App: integriq (packages `github-app` and `github-issues`, admin screen GitHub App connection). Small PRs to main. No live GitHub calls: unit fixtures only. Load the `writing` skill before any user-facing text.

Ruben will create the ConductionNL GitHub App on cloud.conduction.nl with the one-click "Create GitHub App" (manifest flow). `configurations/github-issues/README.md`, "The GitHub App", steps 5 and 6 are still manual:

5. set the `github-webhook` trigger's `verification.credentialRef` to the App credential and `secretSelector` to `jsonMember:webhookSecret`;
6. point every flow step that calls `github-api` at the App source (or give the App source the slug `github-api`).

Make these happen without a hand edit:

- After the manifest callback stores the App credential, the github-issues flows use it: the webhook trigger verifies with the App credential's `webhookSecret` member, and the API steps call through the App source (installation token per call). Configuration over code: a package-level setting that says "this package's GitHub connection is the App connection", resolved at run time, not a rewrite of every flow.
- The manifest's webhook URL is the `github-webhook` flow's address when that flow exists (`registration.webhookFlow`), so no separate webhook is registered.
- The App route and the token route stay alternatives: with no App credential, everything behaves as today (token + organisation webhook).
- The admin screen shows, after creation, which repositories the App is installed on, and a link to GitHub's install page when none are.
- Update the README to the shorter setup.

When the PRs are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-github-app-wiring`, say finished.
