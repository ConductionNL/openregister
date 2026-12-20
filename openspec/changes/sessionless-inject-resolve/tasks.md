# Tasks

## 1. Broker entry point

- [x] 1.1 `SystemOperationAdmission::isSystemOperation()` answers whether a system operation is active.
- [x] 1.2 `SystemOperationAdmission` refuses with a session, outside a system
      operation, for an app not on `allowedApps` and for an unknown or disabled
      owner, and names the owner or organisation as the acting identity.
- [x] 1.3 `SystemOperationCredentials::resolveForSystemOperation()` resolves through
      the broker's `resolveInjectableFor()` with that identity.
- [x] 1.4 `SystemOperationCredentials::verifyWebhookSignature()` checks the
      `github`, `jira` and `tempo` schemes in constant time (`WebhookSignatureSchemes`).
- [x] 1.5 One audit line per call, never the secret.

## 2. Tests

- [x] 2.1 Signed delivery verified; wrong signature, other credential ref, other
      app, unknown scheme and proxy credential refused; the secret is in no log line.
- [x] 2.2 Background resolve works for the allowed app (owner and organisation
      scope), is refused for another app, outside a system operation, with a
      session and for a disabled owner; the audit line is written.

## 3. Consumers

- [ ] 3.1 integriq's GitHub App reader and issue tracker jobs call
      `resolveForSystemOperation()` inside a system operation.
- [ ] 3.2 integriq's GitHub, Jira and Tempo receivers call `verifyWebhookSignature()`.
