# Spec delta: credential broker

**Status:** proposed
**Scope:** openregister

## ADDED Requirements

### Requirement: A deleted credential whose secret cannot be removed is reported

`DELETE /api/credentials/{id}` SHALL delete the credential object before its stored secret, so a delete the object store refuses keeps both. When the object is deleted and the credential store then fails to remove the secret, the response SHALL be HTTP 500 with a message saying the credential was deleted but its stored secret could not be removed, and `id`, the credential's uuid. It MUST NOT be an unhandled error, and MUST NOT carry the secret or the store's exception text.

#### Scenario: The store cannot remove the secret
- **GIVEN** a credential nothing references
- **AND** a credential store whose delete fails
- **WHEN** the owner deletes the credential
- **THEN** the response MUST be HTTP 500 with the message and the credential's uuid as `id`
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\CredentialControllerTest::testASecretTheStoreCannotRemoveIsReported
