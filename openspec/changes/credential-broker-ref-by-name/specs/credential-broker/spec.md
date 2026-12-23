# Credential broker (delta)

## ADDED Requirements

### Requirement: A credential reference may be the credential's name

A broker call that names a credential by a reference that is not a uuid MUST resolve it to the one credential with exactly that name that the caller is admitted to, and MUST refuse the call when there is none or more than one. A uuid MUST resolve as before. The secret MUST NOT be returned or logged.

#### Scenario: A name resolves for the identity that may use it
- GIVEN Alice and Bob each own a credential named `hook-signing-secret`
- WHEN a webhook signature is checked against `hook-signing-secret` acting as Alice
- THEN Alice's credential is used, and acting as Bob, Bob's
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerVerifyHmacTest.php::testANameResolvesToTheCredentialTheIdentityMayUse (phpunit)

#### Scenario: An ambiguous name is refused
- GIVEN Alice may use two credentials named `twin-secret`
- WHEN a call names `twin-secret` acting as Alice
- THEN the call is refused and no secret is used
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerVerifyHmacTest.php::testAnAmbiguousOrUnknownNameIsRefused (phpunit)

#### Scenario: An unknown name is refused
- WHEN a call names a credential that does not exist, or one the calling app is not allowed to use
- THEN the call is refused as "credential not found" or "app not allowed", as for a uuid
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerVerifyHmacTest.php::testAnAmbiguousOrUnknownNameIsRefused (phpunit)
