## ADDED Requirements

### Requirement: The broker verifies an inbound HMAC without the secret leaving OpenRegister

The credential broker SHALL offer an internal `verifyHmac(HmacCheck)` that checks a claimed HMAC
over a message against the secret held under a credential and answers only a boolean. It SHALL run
the access guard with the check's acting user (a flow's credential identity) as the identity, with
any user session ignored, and the allowed-app guard with the check's app. It SHALL use only an
inject-only credential; a token set, a client secret and a proxy credential SHALL answer false. The
key SHALL be picked by the check's secret selector (`plain`, `jsonMember:<name>`, `anyJsonValue`),
the algorithm SHALL be one of `sha1`, `sha256`, `sha384`, `sha512`, the encoding `hex` or `base64`,
and the comparison SHALL run in constant time. Every check SHALL write one audit line with the
credential, app, acting user and result, and never the secret. It SHALL NOT be HTTP-routed and SHALL
NOT be part of `CredentialBrokerInterface`.

#### Scenario: A signature made with the credential's secret is valid
- **GIVEN** an inject-only credential owned by `alice`, allowed for `openregister`
- **WHEN** a check acting as `alice` presents the HMAC of the message under that secret
- **THEN** the answer is true and one audit line records the result
- **AND** the secret appears in no return value and no log line
- @e2e exclude broker behaviour with no screen of its own; asserted by phpunit:Service\Credential\CredentialBrokerVerifyHmacTest::testASignatureMadeWithTheSecretIsValid

#### Scenario: Wrong credential, wrong app and wrong identity are refused
- **GIVEN** the same credential
- **WHEN** the check names an unknown credential, or an app not on its allowed list, or acts as `bob`, or names no identity
- **THEN** the answer is false and the audit line records a refusal
- @e2e exclude broker behaviour with no screen of its own; asserted by phpunit:Service\Credential\CredentialBrokerVerifyHmacTest::testWrongCredentialAppAndIdentityAreRefused

#### Scenario: A session does not replace the acting identity
- **GIVEN** `bob` is signed in
- **WHEN** a check acting as `alice` runs
- **THEN** the guards evaluate `alice`, and a check acting as `bob` is still refused
- @e2e exclude broker behaviour with no screen of its own; asserted by phpunit:Service\Credential\CredentialBrokerVerifyHmacTest::testASessionDoesNotReplaceTheActingIdentity

#### Scenario: A proxy credential is never used for a check
- **GIVEN** a host-locked proxy credential
- **WHEN** a check names it
- **THEN** the answer is false
- @e2e exclude broker behaviour with no screen of its own; asserted by phpunit:Service\Credential\CredentialBrokerVerifyHmacTest::testAProxyCredentialIsNeverUsed

## REMOVED Requirements

### Requirement: A system operation resolves an inject-only credential as its owner

**Reason**: The sessionless facade (`SystemOperationCredentials`, `SystemCredentialAccess`) hard-coded the GitHub, Jira and Tempo signature schemes in OpenRegister, and its background resolve filled the acting identity from the credential's own owner, so the access guard always passed. Webhook verification moves to the flow webhook trigger's verification profile over `verifyHmac`; background calls use `resolveInjectable` or `requestForBackgroundUser` with an acting identity.

**Migration**: A webhook receiver becomes an OpenRegister flow with an `openregister.trigger-webhook` node whose `verification` profile names the credential. A background job resolves with `resolveInjectable(credentialId, appId, actingUserId|actingOrganisationId)` or calls `requestForBackgroundUser`. Callers that probe for the facade with `class_exists` see it absent from 2.2.0-beta.6 and must fail closed.
