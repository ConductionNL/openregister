## ADDED Requirements

### Requirement: A system operation resolves an inject-only credential as its owner

The credential broker SHALL offer, through `SystemCredentialAccess`, exactly two sessionless
credential uses, each only inside a running system operation (`SystemOperationContextInterface`)
and only with no user session: verifying a webhook signature, and resolving an inject-only
secret for a background job of an app the credential allows. In both the credential's owner
(personal scope) or organisation (organisation scope) SHALL be the recorded acting identity and
the broker's own guards SHALL run unchanged on it. Every use SHALL be audited with the
credential id, purpose, calling app and result, and never the secret. Neither use is
HTTP-routed, and no other sessionless read exists.

#### Scenario: A signed webhook delivery is verified without the secret leaving the broker

- **GIVEN** an inject-only credential owned by `alice`, allowed for `integriq`, that `integriq` bound to its webhook
- **WHEN** `integriq`'s public receiver, inside a system operation, asks to verify a delivery signed with that secret (GitHub, Jira or Tempo scheme)
- **THEN** the answer is true
- **AND** the secret appears in no return value and no log line
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by SystemCredentialAccessTest

#### Scenario: A wrong signature or another credential is refused

- **GIVEN** the same receiver
- **WHEN** the signature is wrong, or the credential named is not allowed for `integriq`, or is a proxy credential
- **THEN** the answer is false
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by SystemCredentialAccessTest

#### Scenario: A background job of the allowed app resolves the secret as the owner

- **GIVEN** an inject-only credential owned by `alice`, allowed for `integriq`
- **WHEN** an `integriq` background job, inside a system operation and with no session, resolves it
- **THEN** it receives the secret, `alice` is the acting identity, and an audit line records the use
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by SystemCredentialAccessTest

#### Scenario: Another app, a session, or no system operation is refused

- **GIVEN** the same credential
- **WHEN** another app resolves it, or the call runs outside a system operation, or a user session is present
- **THEN** the resolve is refused with an access-denied error and nothing is looked up outside a system operation
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by SystemCredentialAccessTest

#### Scenario: A GitHub App connection document is checked against its webhook secret

- **GIVEN** an inject-only credential whose stored value is a JSON document with a `webhookSecret` member (a GitHub App connection)
- **WHEN** a delivery signed with that member is verified, through `SystemCredentialAccess` or the scalar entry point `SystemOperationCredentials` (`github`, `jira` or `tempo`)
- **THEN** the answer is true, and neither the member nor the rest of the document appears in a log line
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by SystemCredentialAccessTest
