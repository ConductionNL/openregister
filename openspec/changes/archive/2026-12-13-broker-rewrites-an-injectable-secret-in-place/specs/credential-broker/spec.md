## ADDED Requirements

### Requirement: An allowed app rewrites an inject-only secret in place

The credential broker SHALL let a trusted in-process caller replace the stored secret of
an existing inject-only credential under the same credential id, admitted by the same
access and allowed-app guards as resolving it, under the per-credential lock, and SHALL
change no other property of the credential.

#### Scenario: A rewritten secret is read back under the same id

- **GIVEN** an inject-only credential whose allowedApps include `integriq`
- **WHEN** `integriq` rewrites its secret in process and then resolves it
- **THEN** the resolved secret is the rewritten value
- **AND** the credential id, name, provider, allowedApps and scope are unchanged
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest

#### Scenario: An app not on the allowed list cannot rewrite

- **GIVEN** an inject-only credential whose allowedApps do not include `pipelinq`
- **WHEN** `pipelinq` asks to rewrite its secret
- **THEN** the broker refuses with an access-denied error
- **AND** the stored secret is unchanged
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest

#### Scenario: A token set is not rewritten this way

- **GIVEN** an OAuth2 token-set credential
- **WHEN** an allowed app asks to rewrite its secret
- **THEN** the broker refuses, because a token set rotates through its own refresh
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest

#### Scenario: A concurrent rewrite loses the lock and re-reads

- **GIVEN** one rewrite of a credential holds its lock
- **WHEN** a second rewrite of the same credential starts
- **THEN** the second is refused without writing
- **AND** a resolve after the first finishes returns the first rewrite's value
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest

#### Scenario: A personal secret rewritten without the owner's session lands in the owner's vault

- **GIVEN** a personal inject-only credential owned by `alice`, allowed for `integriq`
- **WHEN** `integriq` rewrites its secret in process with no user signed in, asserting `alice` as the acting user
- **THEN** the new secret is stored in `alice`'s vault
- **AND** a later resolve as `alice` returns the new secret
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest
