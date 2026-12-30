## ADDED Requirements

### Requirement: The broker names a user's own credential for a provider

The credential broker MUST answer, for a user and a provider, the id of that user's own personal credential for the provider, the oldest when there are several. It MUST answer none when the user has no such credential, and it MUST NOT answer an organisation credential or another user's. It MUST answer an id only, never a secret.

#### Scenario: the user has one credential for the provider

@e2e exclude covered by tests/Unit/Service/Credential/CredentialRecordsTest.php::testPersonalCredentialForAnswersTheUsersOwnCredential (a service lookup with no route or screen of its own)

- GIVEN a user with one personal credential for provider `github`
- WHEN an app asks the broker for that user's credential for `github`
- THEN the broker answers that credential's id

#### Scenario: the user has no credential for the provider

@e2e exclude covered by tests/Unit/Service/Credential/CredentialRecordsTest.php::testPersonalCredentialForIsNullWithoutAnOwnCredential (a service lookup with no route or screen of its own)

- GIVEN a user with no credential for provider `github`, or only organisation credentials or other users' credentials
- WHEN an app asks the broker for that user's credential for `github`
- THEN the broker answers none

#### Scenario: the user has several credentials for the provider

@e2e exclude covered by tests/Unit/Service/Credential/CredentialRecordsTest.php::testPersonalCredentialForAnswersTheOldestOfSeveral (a service lookup with no route or screen of its own)

- GIVEN a user with two credentials for provider `github`
- WHEN an app asks the broker for that user's credential for `github`
- THEN the broker answers the oldest one
