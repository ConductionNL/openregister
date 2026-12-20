# Lane github-app-cloud-fixes-1220: integriq GitHub App, the cloud-review fixes that need no OpenRegister change (C, D, E)

> **FAST TRACK (Ruben, 20 Dec 21:30): priority 0.** Merge on local green is authorised for this lane's PRs: once the diff check, the full suite and main merged in are all green locally, hand back `MERGE ON LOCAL GREEN <repo>#<n> <lane>` in COORDINATOR-QUEUE.md. The laptop merges with --admin and doesn't wait for CI. Don't wait on other lanes: do whatever has no dependency first.

Read the cloud-readiness review in accounts/app-state/integriq-github-app-connection-1220.md (items A to E). The merged one-click flow (#4938, released v0.5.0-dev.20261220165156) must not be used on cloud until A, B and C land. A and B depend on lane or-sessionless-inject-resolve-1220, which is being built on the laptop now. **This lane does C, D and E NOW** in integriq, base main, branch `feature/github-app-cloud-ready`. Structure the code so that A and B become a small follow-up switch:
- Have one GitHubAppCredentialReader seam that the background jobs call, and one webhook verification seam in WebhookConnection.
- Today they call the existing resolve. When the OR API exists, they call the new one: `verifyWebhookSignature` and the system-operation resolve. Lane or-sessionless-inject-resolve-1220 will write the exact API in this lane's app-state.

C (fail safely):
- start() checks that the broker can mint before issuing a nonce.
- When convert() fails after GitHub created the App, the message names the slug and the recovery path.
- convert() and install() set issue_tracker_sync.credentialId when it is empty.
- The webhook secret also lands where the receiver (or, after A/B, OR) verifies it: upsert the github-issues-webhook consumer, or read it from the broker through the seam.

D: the knock-on changes of the localhost patch (manifest without hook_attributes and default_events when the URL is not public): the test, the e2e, the banner copy plus en/nl, the spec scenario. The patch itself is described in the app-state entry "from Ruben's live test on localhost". Apply it.

E: the docs fixes listed in the review.

Also, if cheap: bind the `installed` GET to the nonce (installations/new?state=), `#[\SensitiveParameter]` on the secret, and fixed error codes instead of free-text `githubAppError`.

Finished when the PR is merged. Then create accounts/done/github-app-cloud-fixes-1220 and write in integriq-github-app-connection-1220's app-state what remains (A/B switch). Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No trailers. Kill processes by PID only.
