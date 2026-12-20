# credential-broker Specification (delta)

---
status: proposed
---

## ADDED Requirements

### Requirement: A sessionless credential use runs only inside a system operation

The credential broker SHALL serve a caller that has no user session and names no
user only through `SystemOperationCredentials`, and only while OpenRegister's
system-operation scope is active. The credential's owner (personal scope, an
existing enabled account) or its organisation (organisation scope) SHALL then be
the acting identity, and the calling app MUST be on the credential's `allowedApps`.
A call with a user session, a call outside a system operation, a call for an app
not on `allowedApps`, and a call for a credential whose owner is unknown or disabled
SHALL be refused.

#### Scenario: Outside a system operation the use is refused

- **GIVEN** an inject-only credential whose allowedApps include `integriq`
- **WHEN** `integriq` asks for it with no session and no system operation active
- **THEN** the broker refuses with an access-denied error
- @e2e exclude broker behaviour with no screen of its own (service only); asserted by SystemOperationCredentialsTest

#### Scenario: A signed-in caller gets no sessionless path

- **GIVEN** a user session is present
- **WHEN** an app asks for a sessionless use
- **THEN** the broker refuses, and the session rules of resolveInjectable() apply instead
- @e2e exclude broker behaviour with no screen of its own (service only); asserted by SystemOperationCredentialsTest

### Requirement: A webhook signature is verified inside OpenRegister

`verifyWebhookSignature()` SHALL resolve the secret held under the credential bound
to the caller's webhook connection, check the delivery against the `github`
(`X-Hub-Signature-256: sha256=<hex>`), `jira` (`X-Hub-Signature: sha256=<hex>`) or
`tempo` (`Tempo-Signature`, over the body followed by `Tempo-Timestamp`) scheme in
constant time, and return only a boolean. A stored JSON document's `webhookSecret`
member is the key; for `tempo` every string member of a JSON document is a candidate
key. The secret MUST NOT be returned, logged or echoed. Every refusal SHALL answer
false. A proxy credential and a GitHub App installation credential SHALL NOT be used.

#### Scenario: A signed delivery is verified

- **GIVEN** an inject-only credential owned by an administrator whose allowedApps include `integriq`
- **WHEN** `integriq` verifies a delivery signed with its secret, inside a system operation
- **THEN** the answer is true
- **AND** no log line contains the secret
- @e2e exclude broker behaviour with no screen of its own (service only); asserted by SystemOperationCredentialsTest

#### Scenario: A wrong signature is refused

- **WHEN** a delivery's signature was made with another key
- **THEN** the answer is false and no log line contains the secret
- @e2e exclude broker behaviour with no screen of its own (service only); asserted by SystemOperationCredentialsTest

#### Scenario: Another credential ref is refused

- **WHEN** the caller names a credential that does not exist, or one whose allowedApps do not include it
- **THEN** the answer is false
- @e2e exclude broker behaviour with no screen of its own (service only); asserted by SystemOperationCredentialsTest

### Requirement: A background job of an allowed app resolves an inject-only credential

`resolveForSystemOperation()` SHALL answer what `resolveInjectable()` answers for the
credential's owner or organisation: the secret of an inject-only credential, or null
for a proxy credential. It SHALL throw the access-denied error on every refusal.

#### Scenario: The allowed app resolves the secret as the owner

- **GIVEN** an inject-only credential owned by `admin` whose allowedApps include `integriq`
- **WHEN** an `integriq` background job resolves it inside a system operation
- **THEN** it receives the secret, and the audit line names `admin` as the acting identity
- @e2e exclude broker behaviour with no screen of its own (service only); asserted by SystemOperationCredentialsTest

#### Scenario: Another app is refused

- **WHEN** `pipelinq` asks for the same credential inside a system operation
- **THEN** the broker refuses with an access-denied error
- @e2e exclude broker behaviour with no screen of its own (service only); asserted by SystemOperationCredentialsTest

### Requirement: Every sessionless credential use is audited

Every call to `SystemOperationCredentials` SHALL write one audit line with the
credential id, the purpose, the calling app, the acting identity and the result
(and, when refused, a secret-free reason). The line MUST NOT contain the secret.

#### Scenario: The audit line is written

- **WHEN** a background resolve or a webhook verification runs, admitted or refused
- **THEN** one audit line records credential, purpose, app, acting identity and result
- @e2e exclude broker behaviour with no screen of its own (service only); asserted by SystemOperationCredentialsTest
