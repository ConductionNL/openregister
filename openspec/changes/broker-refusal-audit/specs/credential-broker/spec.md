# credential-broker Specification (delta)

## ADDED Requirements

### Requirement: A refused browser broker call is logged

A session broker call refused because its per-app nonce does not admit the `appId` it names, or because it carries no nonce while one is required, SHALL write one log line naming the credential, the app and the user. The line SHALL NOT carry the nonce.

#### Scenario: a refusal by nonce is on the audit trail

- **GIVEN** Alice's credential granted only to `hermiq`
- **WHEN** a signed-in session call names `appId: hermiq` with a nonce minted for `dossiq`
- **THEN** the call is refused with 403 and one warning names the credential, `hermiq` and `alice`, without the nonce
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\CredentialControllerTest::testSessionBrokerNonceRefusalIsAudited

#### Scenario: a call without a required nonce is on the audit trail

- **GIVEN** Alice's credential granted only to `hermiq` and `broker_session_nonce_required` on
- **WHEN** a signed-in session call names `appId: hermiq` without a nonce
- **THEN** the call is refused with 403 and one warning names the credential, `hermiq` and `alice`
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\CredentialControllerTest::testSessionBrokerMissingNonceRefusalIsAudited

#### Scenario: a personal credential read without an identity fails closed

- **GIVEN** a personal-scope credential
- **WHEN** it is read with no session and no acting user
- **THEN** the broker refuses with a "no acting user" error and never reads the system namespace
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\NextcloudVaultCredentialStoreTest

#### Scenario: the cron path with an acting user still works

- **GIVEN** a personal credential and an explicit acting user who owns it
- **WHEN** a background job reads it
- **THEN** the read succeeds
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\NextcloudVaultCredentialStoreTest
