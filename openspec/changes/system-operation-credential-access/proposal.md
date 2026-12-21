# System-operation credential access

## Why

Public webhook receivers and background jobs run with no user session and no acting user.
The broker then refuses every resolve, so a signed webhook delivery cannot be checked and a
background job cannot read the inject-only credential its app is allowed to use (integriq's
Jira and Tempo receivers, the GitHub App webhook and its poll and write-back jobs).

## What changes

- New `SystemCredentialAccess` service with two methods, nothing more:
  - `verifyWebhookSignature(credentialId, appId, scheme, payload, headers): bool` computes the
    HMAC server-side (GitHub, Jira and Tempo schemes) and answers a boolean. The secret is never
    returned, logged or echoed.
  - `resolveForBackgroundJob(credentialId, appId): ?string` resolves an inject-only secret for an
    app the credential allows, as `resolveInjectable()` does.
- Both only inside a running system operation and only without a session; the credential's owner
  or organisation is the acting identity, and the broker's own guards decide.
- Every use is audited (credential, purpose, app, result).

## Impact

Builds on the injected `SystemOperationContextInterface` (openregister#16497). No route, no
schema change, no catalogue change. Callers: integriq's webhook receivers and background jobs.
