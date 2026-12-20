# sessionless-inject-resolve

## Why

The credential broker admits a personal credential only for its owner and an
organisation credential only for a member of its organisation. A caller with no
user session and no named user is refused. Two kinds of trusted in-process
callers have no such identity and are blocked by it:

- a public webhook receiver (integriq's GitHub, Jira and Tempo receivers), which
  must check a delivery's signature against the secret held under the credential
  bound to its connection;
- a background job of an app on a credential's `allowedApps` (integriq's issue
  tracker poll and write-back jobs), which must use an inject-only credential an
  administrator created.

## What changes

- A new entry point, `SystemOperationCredentials`, serves exactly those two uses.
  Both run only with no user session and only inside OpenRegister's
  system-operation scope; the credential's owner (personal scope) or its
  organisation (organisation scope) is then the acting identity, and the broker's
  existing guards decide.
- `verifyWebhookSignature()` resolves the secret inside OpenRegister, checks the
  `github`, `jira` or `tempo` HMAC scheme in constant time and returns a boolean.
  The secret never leaves OpenRegister.
- `resolveForSystemOperation()` answers what `resolveInjectable()` answers for the
  owner or organisation: the inject-only secret, or null for a proxy credential.
- Every call writes one audit line (credential, purpose, calling app, acting
  identity, result), never the secret.

Everything else stays refused: a call with a session, a call outside a system
operation, an app not on `allowedApps`, a disabled or unknown owner, and every
refusal the broker already makes (token sets, outside vaults, proxy credentials
for webhooks).

## Relation

Builds alongside openregister#16497 (SystemOperationContext becomes an injected
contract). The scope check is one method, `SystemOperationAdmission::isSystemOperation()`,
so that change only has to swap its one static call for the injected contract.
