# Lane or-sessionless-inject-resolve-1220: OpenRegister resolves an inject-only credential without a session, narrowly

Blocks three things on Ruben's critical path (20 Dec 2026):
- integriq's Jira and Tempo webhook receivers (lane integriq-jira-tempo-sync-1220): every signed delivery answers 401 on a live stack;
- the GitHub App webhook (item B of lane integriq-github-app-connection-1220);
- the GitHub App key read by the background poll and write-back jobs (item A of that lane).

All three fail the same way: OR's broker `resolveInjectable()` (and integriq's BrokeredCallService::resolveCredentialRef) refuses with "request denied: unauthenticated" when there is no session and no actingUserId. The credential is personal, owned by the admin who created it.

Decision (coordinator, delegated by Ruben, 20 Dec 19:50:50Z; see COORDINATOR-QUEUE.md): **the narrowest sessionless path.**

Repository: ConductionNL/openregister, base `main`. This builds on openregister#16497 (SystemOperationContext becomes an injected contract; lane system-operation-contract-1220). If #16497 is not merged yet, branch from it and say so in the PR. Do not duplicate it.

## Build
1. A broker entry point for **system-operation resolves**. Only inside OR's system-operation scope (SystemOperationContextInterface) is a credential resolved with **its owner (or owning organisation) recorded as the acting identity**. It serves exactly two cases, and must not become a general sessionless read:
   - (a) **Webhook verification:** `verifyWebhookSignature(connectionRef, scheme, payload, headers)`. OR resolves only the one credential bound to that connection's webhook, computes or compares the HMAC (GitHub sha256, Jira and Tempo schemes) server-side, and returns a boolean. The secret is never returned, logged or echoed.
   - (b) **Background jobs of the app the credential allows:** a resolve for an inject-only credential whose `allowedApps` contains the calling app, inside a system operation started by that app's background job, with the owner recorded as acting user. The secret is injected into the outbound call as today (inject-only stays inject-only).
2. Everything else stays refused. A public route gets no general credential read. Audit every call: credential id, purpose, calling app, result, and never the secret.
3. Tests:
   - (a) a signed delivery is verified, a wrong signature is refused, the secret never appears in a log or response, and another credential ref is refused;
   - (b) a background resolve works for the allowed app, is refused for another app, is refused outside a system operation, and the audit trail is written.
4. Spec delta on credential-broker. Release with the next OR build (dev builds are automatic on merge; the beta follows).
5. Then write in the app-state of integriq-jira-tempo-sync-1220 and integriq-github-app-connection-1220 the exact API to call. Their integriq PRs switch to it. You may also open those small integriq PRs yourself if the lanes are idle.

Finished when the OR PR is merged and a dev release contains it. Then create accounts/done/or-sessionless-inject-resolve-1220. Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No trailers. Kill processes by PID only. Security-sensitive: write the PR body plainly, without exploit detail.
