## ADDED Requirements

### Requirement: An allowed app updates fields of a JSON-document credential atomically

The credential broker SHALL let a trusted in-process caller set and unset top-level fields of the
JSON object stored under an existing inject-only credential, admitted by the same access and
allowed-app guards as rewriting it. The broker SHALL read and write the document under the
per-credential lock that a rewrite uses, SHALL refuse with a retryable conflict when another
write holds the lock or when the caller's expected version no longer matches, SHALL keep every
untouched field as it was, and SHALL refuse a stored value that is not a JSON object. A proxy
credential, an OAuth2 token set, a client secret and an outside-vault credential SHALL be
refused. Every update SHALL write one audit line naming the credential, the app, the acting
user, the fields set and unset and the result, and SHALL NOT log any value.

#### Scenario: A provider-issued secret completes an existing credential

- **GIVEN** an inject-only credential whose allowedApps include `integriq` and whose secret is a JSON object with `appId`
- **WHEN** `integriq` sets `installationId` and `webhookSecret` and unsets `pending`
- **THEN** the stored object holds `appId`, `installationId` and `webhookSecret`, and no `pending`
- **AND** the update answers the sha256 of the new document as its version
- @e2e exclude broker behaviour with no screen of its own; asserted by CredentialBrokerFieldUpdateTest

#### Scenario: Concurrent field updates lose nothing

- **GIVEN** writer A holds the credential's lock between its read and its write
- **WHEN** writer B updates another field of the same credential
- **THEN** B is refused with a conflict and nothing of B is written
- **AND** after A finishes, B retries and the document holds both fields
- @e2e exclude broker behaviour with no screen of its own; asserted by CredentialBrokerFieldUpdateTest

#### Scenario: A stale version is refused

- **GIVEN** a caller that read version V of the document
- **WHEN** another writer changed the document and the caller updates with expected version V
- **THEN** the broker refuses with a conflict and the document is unchanged
- @e2e exclude broker behaviour with no screen of its own; asserted by CredentialBrokerFieldUpdateTest

#### Scenario: An app not on the allowed list cannot update fields

- **GIVEN** an inject-only credential whose allowedApps do not include `pipelinq`
- **WHEN** `pipelinq` asks to set a field
- **THEN** the broker refuses with an access-denied error and the stored document is unchanged
- @e2e exclude broker behaviour with no screen of its own; asserted by CredentialBrokerFieldUpdateTest

#### Scenario: The audit line names fields, never values

- **WHEN** a field update succeeds or is refused
- **THEN** one audit line records the credential, the app, the acting user, the field names and the result
- **AND** no log line contains a field's value
- @e2e exclude broker behaviour with no screen of its own; asserted by CredentialBrokerFieldUpdateTest
