---
status: in-progress
---

# credential-broker Specification

## OpenSpec changes

- [shared-credentials-and-flows](../../changes/archive/2026-12-27-shared-credentials-and-flows/) _(archived 2026-12-27)_: a credential's
  `sharedWith[]` admits named users and groups to USE it through the broker (never to
  read the secret), inside the credential's tenant, without changing any other guard's verdict.
- `credential-broker-webhook-verification` (in-progress): adds the internal
  `verifyHmac(HmacCheck)` (now in `CredentialHmacVerifier`, over the broker's
  guarded `matchInjectOnlySecret`), which checks an inbound HMAC
  against an inject-only credential's secret without the secret leaving the broker,
  acting as a flow's credential identity. It REMOVES the sessionless
  `SystemOperationCredentials` / `SystemCredentialAccess` facade, its named
  `github`/`jira`/`tempo` webhook schemes and `resolveForSystemOperation`.
- `github-provider-shop-rules` (in-progress) — widens the runtime-immutable
  provider catalogue's `github` allow-rules for OpenBuild's redesigned app shop:
  adds `GET /search/repositories`, `GET /user`, `POST /user/repos`, and
  `POST /orgs/*/repos` (search, PAT identity, repo creation). Existing repo
  read/contents/git rules and the `gitlab`/`doffin` entries stay unchanged; the
  catalogue remains runtime-immutable, changed only via this reviewed release.
- `anthropic-cli-inject-only-provider` (in-progress) — registers `anthropic-cli`
  as the first `inject_only` provider justified by a NON-HTTP CONSUMER rather than
  an unbounded host: a Claude Max/Pro subscription token bound for the `claude`
  CLI's process environment, where there is no request to proxy and no header to
  substitute, so the constrained-proxy path cannot express it at any host.
  Generalises `inject_only` to mean "the broker cannot bound this call, so it
  refuses to make it". Records the personal-scope-only Anthropic ToS constraint
  (declared here; enforced by the consuming app, which owns the only resolution
  path). `anthropic`/`anthropic-oauth` and the `generic-*` entries stay unchanged;
  catalogue `1.5.0` → `1.6.0`.
- `system-operation-credential-access` (in-progress) — two sessionless credential uses,
  only inside a running system operation and only without a session: webhook signature
  verification (HMAC compared server-side, boolean answer, the secret never leaves the broker)
  and an inject-only resolve for a background job of an allowed app. The credential's owner or
  organisation is the acting identity; every use is audited.

## Purpose
A user gives a secret to OpenRegister once, and apps act on external providers on that user's behalf through OpenRegister without ever holding the secret, with per-app scoping, central revocation and an audit of every use.

## Requirements

### Requirement: Brokered credentials never expose the private key on disk

Loading a signing key for authorization SHALL NOT write the private key to a
predictable, world- or group-readable path. If a temporary file is used, it
SHALL be created with a random name and `0600` permissions before the key is
written, and removed immediately after use.

#### Scenario: No world-readable key window

- **WHEN** the service loads an RSA signing key
- **THEN** the key is never present in a file readable by other users
- **AND** any temporary file used is `0600` and deleted after use
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by AuthenticationServiceTest::testGetRsJwkWritesNoKeyFile

### Requirement: Broker capability tokens are bound to the specific request

A broker capability token SHALL bind to the specific outbound call it authorises
(method + path, optionally body digest), not merely to `{appId, credentialId,
exp}`. A token presented for a call that does not match its bound request digest
SHALL be rejected, even within its TTL.

#### Scenario: Token cannot be replayed against a different call

- **WHEN** a token is issued for `GET /repos/x`
- **AND** it is replayed against `PUT /repos/x/contents/y` within its TTL
- **THEN** the broker rejects the call with HTTP 403 (digest mismatch)
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialAppTokenBindingTest::testBoundTokenRejectsDifferentMethod

#### Scenario: Matching call is authorised

- **WHEN** a token bound to `GET /repos/x` is used for exactly that call
- **THEN** the broker authorises it (subject to the four allow-rule guards)
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialAppTokenBindingTest::testBoundTokenVerifiesWithMatchingMethodAndPath

### Requirement: Upstream transport failures carry a secret-free real reason

When the broker's outbound call fails at the transport level (after all four
guards passed and the secret was injected), the `CredentialUpstreamException`
thrown to in-process callers, and the corresponding server-side log line,
SHALL both carry the underlying exception's class and a redacted description
of its message — with the credential's own secret value removed — rather than
a single hardcoded generic string. The HTTP API response for the same failure
SHALL remain a static, generic message; this requirement governs only the
exception object and the log line, not the response returned across the HTTP
trust boundary.

#### Scenario: A header-format failure's real cause reaches the exception, not just the log

- **WHEN** the outbound HTTP client rejects the request because the injected
  auth header value is invalid (e.g. it contains a raw newline)
- **AND** the underlying transport exception's own message embeds the
  rejected header value, which contains the secret
- **THEN** the `CredentialUpstreamException` thrown by the broker contains
  the real failure reason (e.g. "is not valid header value") with the secret
  value redacted
- **AND** the log line the broker writes for this failure contains the same
  redacted reason, never the raw secret
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest::testUpstreamFailureExceptionCarriesRedactedRealReason

#### Scenario: The HTTP response stays generic regardless of the improved diagnosis

- **WHEN** a brokered call made over `POST /api/credentials/{id}/request` or
  `.../session-request` fails at the transport level
- **THEN** the JSON response is the static `{"message": "Upstream request
  failed"}` body with HTTP 502, unchanged by how much diagnostic detail the
  exception object itself now carries
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerTest::testUpstreamFailureMapsTo502

### Requirement: Every brokered call is recorded

Every brokered call that reaches the provider SHALL leave exactly one
secret-free record in the server log: the credential id, the calling app id,
the acting user (`system` for a sessionless call without one), the provider,
the method, the matched path without its query, the upstream status and the
duration. The record SHALL NOT contain the secret, an injected header or any
query value. Refused calls and transport failures keep their own lines
(see the requirements above).

#### Scenario: A successful call is recorded once, without secret or query

- **GIVEN** a credential `cred-1` whose secret is `SECRET123`, allowed for app `hermiq`
- **WHEN** `hermiq` brokers `GET /repos/o/r/issues?state=open&token=abc` and the provider answers 200
- **THEN** one `brokered call` entry is logged with credential `cred-1`, app `hermiq`, the acting user, provider `github`, method `GET`, path `/repos/o/r/issues` and status 200
- **AND** neither `SECRET123` nor `token=abc` appears in it
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest::testASuccessfulCallIsRecordedOnceWithoutSecretOrQuery

### Requirement: A credential secret is trimmed of surrounding whitespace before storage

Both places a caller-supplied secret is written to the credential vault
(minting a new credential, and rotating an existing credential's secret)
SHALL trim leading and trailing whitespace (including newlines) from the
secret before it is passed to `CredentialStore::put()`. A secret that trims
to an empty string SHALL be treated as no secret supplied.

#### Scenario: A secret rotated with a trailing newline is stored trimmed

- **WHEN** a credential's secret is rotated via `PUT /api/credentials/{id}`
  with a value ending in `"\n"`
- **THEN** the value stored in the vault has the trailing newline removed
- **AND** a subsequent brokered call injects the trimmed value into the
  outbound header, which is a valid header value
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerTest::testUpdateTrimsTrailingWhitespaceFromARotatedSecret; gap: later injection not asserted

### Requirement: Credential metadata schema

OpenRegister SHALL define a `credential` schema whose objects hold owner-scoped
metadata for a stored secret and MUST NOT contain the secret value. Each object
SHALL carry `name` (string), `provider` (a catalogue provider identifier),
`owner` (the owning user's OR-resolved identity), `allowedApps` (array of app
ids), and `createdAt` (ISO-8601 timestamp). The secret itself SHALL live behind
the `CredentialStore` abstraction, keyed by the credential's UUID — in
OpenRegister's application-owned Doriath vault when the Doriath leaf is active,
otherwise in the Nextcloud vault — and never in any `credential` object
property.

#### Scenario: Credential schema declared in the register descriptor

- **WHEN** the `credential-broker` register descriptor (`lib/Settings/credential_broker_register.json`) is read
- **THEN** it declares the `credential` schema with properties `name`, `provider`, `owner`, `allowedApps`, `createdAt`
- **AND** the schema declares no property that stores a secret/token value
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by OAuth2NoTokenLeakTest::testTheCredentialSchemaDeclaresNoPlaceATokenCouldBeStored

#### Scenario: Metadata never carries a secret

- **WHEN** a `credential` object is inspected via list, export, audit, or GraphQL
- **THEN** no secret or token value is present in the object
- **AND** only the metadata handle (`name`, `provider`, `owner`, `allowedApps`, `createdAt`) is returned
- @e2e exclude {a property of the shipped schema with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Settings\BrokeredCredentialMetadataTest (the handle properties exist and no property could hold a secret value; seen red with a `secret` property added to the schema)}

#### Scenario: Secret custody is store-resolved, never object-resident

- **WHEN** a credential's secret is stored or rotated
- **THEN** it is written only through the resolved `CredentialStore` leaf, keyed by the credential UUID
- **AND** no OR object, log line, export, or API response ever contains the secret value
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerMintTest::testMintPersistsMetadataAndStoresSecretPersonally

### Requirement: Provider catalogue as a runtime-immutable lib file

OpenRegister SHALL ship the curated provider catalogue as a runtime-immutable JSON file in
`lib/` (`lib/Settings/credential-providers.json`), NOT as an OR schema and NOT as
register-seeded objects. Each entry SHALL declare `identifier` (slug), `title`, `baseUrl`
(the host-locked API base), `authScheme` (an object with the header name and a `template`
containing the `{secret}` placeholder), and `allowRules` (an array of `{ method, pathPattern }`
entries defining the permitted HTTP method + path-prefix patterns for the constrained proxy).
The catalogue SHALL be read-only at runtime — there SHALL be no API that creates, updates, or
deletes a provider or an allow-rule (the allow-rules are a security control and MUST NOT be
widenable without a code review + release). The catalogue SHALL include `github` and `gitlab`
entries, each host-locked with allow-rules scoped to the minimum methods and path prefixes needed.

#### Scenario: Catalogue shipped and read-only

- **WHEN** OpenRegister loads the provider catalogue
- **THEN** it reads `lib/Settings/credential-providers.json` from disk, with each entry declaring
  `identifier`, `title`, `baseUrl`, `authScheme`, and `allowRules`
- **AND** no API exists to create, update, or delete a catalogue provider or allow-rule
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by ProviderCatalogueFileTest::testProvidersAreReadOnceAndLookedUpById; gap: absence of a write API is not asserted

#### Scenario: Provider declares host-lock and auth scheme

- **WHEN** a catalogue entry is read
- **THEN** its `baseUrl` defines the single host the broker is permitted to call
- **AND** its `authScheme.template` contains a `{secret}` placeholder for secret injection
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by ProviderCatalogueTest::testFleetProviderIsBrokerable

#### Scenario: GitHub entry present

- **WHEN** the catalogue is loaded
- **THEN** a `github` entry with `baseUrl` `https://api.github.com` and an
  `Authorization: token {secret}` auth scheme exists
- **AND** its `allowRules` permit `PUT /repos/*/contents/*` and `GET /repos/*`
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubShopRulesTest::testTheCatalogueCarriesEachShopRuleOnce; gap: PUT /repos/*/contents/* rule not asserted

#### Scenario: GitLab entry present

- **WHEN** the catalogue is loaded
- **THEN** a `gitlab` entry with `baseUrl` `https://gitlab.com/api/v4` and a `Bearer {secret}`
  auth scheme exists
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by ProviderCatalogueTest::testLoadsGitlabEntry

### Requirement: Seeded secret-less example credentials

OpenRegister SHALL seed example `credential` metadata objects using general
organisation data (municipality, travel agency) so the capability is testable on a
fresh install. Seed credentials SHALL carry only metadata and MUST use safe placeholder
values (nil UUID for `owner`); no secret is seeded for them.

#### Scenario: Example credentials present after install

- **WHEN** the register import completes
- **THEN** at least two `credential` objects exist, each referencing a seeded provider
- **AND** each seeded credential contains no secret value and uses the nil-UUID `owner` placeholder
- @e2e exclude covered by tests/Unit/Settings/CredentialBrokerRegisterTest.php::testTheSeededExampleCredentialsAreSecretLessAndNameACatalogueProvider (phpunit; the shipped register file the import reads)

### Requirement: App manifest declares provider usage

The shared app-manifest schema (`@conduction/nextcloud-vue`) SHALL gain an optional,
additive `credentials` array. Each entry SHALL declare `provider` (a catalogue provider
identifier), `reason` (human-readable string), and `scopes` (advisory
string array). The addition MUST be back-compatible — existing manifests without a
`credentials` field SHALL keep validating.

#### Scenario: Manifest with credentials validates

- **WHEN** an app manifest declares `credentials: [{ provider: "github", reason: "publish skills", scopes: ["repo"] }]`
- **THEN** `npm run check:manifest` validates the manifest successfully

#### Scenario: Manifest without credentials still validates
@e2e exclude a schema check with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Settings\ManifestCredentialsOptionalTest::testAManifestWithoutCredentialsValidates (a manifest with no `credentials` field validates against the vendored v2 schema; a non-list `credentials` is refused)

- **WHEN** an existing app manifest has no `credentials` field
- **THEN** the manifest continues to validate against the updated schema

### Requirement: Credential store backend resolution

OpenRegister SHALL resolve the active `CredentialStore` leaf at runtime through a
resolver that prefers a Doriath-backed store when the `doriath` app is enabled for
the instance (`IAppManager::isEnabledForUser('doriath')`), the required Doriath
service classes exist (`class_exists` — no compile-time dependency), the required
application-scoped service methods exist, and OpenRegister's Doriath
self-registration state is present. When any condition fails, the resolver SHALL
fall back to the Nextcloud-vault store. Consumers (broker, controller) SHALL keep
depending only on the `CredentialStore` interface; the selection SHALL be wired in
DI (replacing the static alias), with zero call-site changes.

#### Scenario: Doriath eligible selects the Doriath store

- **WHEN** the `doriath` app is enabled, its service classes and application-scoped methods exist, and OpenRegister is registered as a Doriath application
- **THEN** the resolver yields the Doriath-backed `CredentialStore` leaf
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialStoreResolverTest::testEligibleSelectsDoriathStore

#### Scenario: Doriath absent falls back to the vault store

- **WHEN** the `doriath` app is not installed, is disabled, or lacks the required classes/methods
- **THEN** the resolver yields the Nextcloud-vault `CredentialStore` leaf
- **AND** all broker and credential CRUD behaviour continues unchanged
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialStoreResolverTest::testDisabledAppFallsBackToVault

### Requirement: Lazy migration of vault secrets to Doriath

When the Doriath leaf is active, a secret read that misses in Doriath SHALL fall
back to the Nextcloud vault; on a vault hit, the store SHALL re-put the secret
into Doriath and delete the vault row, then return the secret. Writes and deletes
SHALL target Doriath (deletes SHALL also clear any residual vault row). A personal
secret SHALL only migrate in a user-session context (its vault row is keyed by the
session user); a sessionless read of an un-migrated personal secret SHALL fail
closed. An organisation secret's vault row sits under the reserved system identity,
so a sessionless read SHALL migrate it like a session read (openregister#4010).
A background sweep SHALL also move the vault backlog without waiting for a read
(openregister#4010): it reads each vault row under its stored owner and moves it
only when the credential object agrees (a personal row under the credential's
owner, an organisation row under the system identity). It SHALL never overwrite a
secret Doriath already holds; such a vault row is residue and is cleared. Any other
doubt (no credential, owners differ, an unreadable Doriath row, a failed write)
SHALL keep the vault row.

#### Scenario: Read migrates a legacy vault secret

- **WHEN** the Doriath leaf is active and `get(<credential-uuid>)` misses in Doriath but hits in the Nextcloud vault
- **THEN** the secret is stored into Doriath, deleted from the vault, and returned to the caller
- **AND** a subsequent `get` is served from Doriath alone
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathCredentialStoreTest::testLazyMigrationMovesVaultSecretExactlyOnce

#### Scenario: Sessionless read of an un-migrated secret fails closed

- **WHEN** a background (no-session) broker call reaches a credential whose secret still lives only in the per-user Nextcloud vault
- **THEN** the read misses in both stores and the broker denies with the static 403
- **AND** no partial migration occurs
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathCredentialStoreTest::testSessionlessReadOfUnmigratedSecretFailsClosed

#### Scenario: Sessionless read migrates an organisation secret

- **WHEN** a background (no-session) broker call reaches an organisation credential whose secret still lives only in the Nextcloud vault under the system identity
- **THEN** the secret is stored into Doriath, deleted from the vault, and returned to the caller
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathCredentialStoreTest::testSessionlessReadMigratesAnOrganisationSecret

#### Scenario: The background sweep moves a never-opened personal secret

- **WHEN** the Doriath leaf is active and the vault holds a personal credential's secret under the user who owns that credential
- **THEN** the vault backlog sweep stores the secret into Doriath and deletes the vault row, with no user session
- **AND** a later sessionless broker call for that credential reads it from Doriath
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by VaultBacklogMigratorTest::testANeverOpenedPersonalSecretMovesUnderItsOwner

#### Scenario: The background sweep leaves a doubtful vault row alone

- **WHEN** a vault row sits under a user who does not own the credential, or its credential no longer exists, or Doriath holds a row for it that does not decrypt
- **THEN** the sweep neither writes to Doriath nor deletes the vault row
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by VaultBacklogMigratorTest::testARowUnderAnotherUserStays

#### Scenario: The background sweep never overwrites Doriath

- **WHEN** Doriath already holds a readable secret for a credential that still has a vault row
- **THEN** the sweep deletes the vault row and leaves the Doriath secret unchanged
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by VaultBacklogMigratorTest::testDoriathIsNeverOverwrittenAndTheResidueIsCleared

### Requirement: OpenRegister self-registration as a Doriath application

OpenRegister SHALL register itself with Doriath through an idempotent repair step
(install + post-migration) that: generates an RSA-4096 keypair; stores the private
key SYSTEM-scoped in `ICredentialsManager` (never in `IAppConfig`, an OR object, or
a log); self-generates a PKCS#10 CSR from the keypair; and calls Doriath's
`ApplicationService::register` in-process with the name `openregister`, type
`internal`, the CSR, and `isAdmin: true` — so the registration auto-approves and
Doriath provisions the EncryptionSuite from the CSR. OpenRegister SHALL persist
the Doriath-assigned application UUID and its own public key PEM in `IAppConfig`.
The step SHALL skip when already registered and SHALL degrade (warn, not fail)
when Doriath is unavailable.

#### Scenario: First run registers and provisions

- **WHEN** the repair step runs on an instance with an eligible Doriath and no prior registration
- **THEN** an RSA-4096 keypair is generated, the private key is stored system-scoped in `ICredentialsManager`, and Doriath registers an active `openregister` application with an EncryptionSuite provisioned from the CSR
- **AND** the Doriath-assigned application UUID and the public key PEM are persisted in `IAppConfig`
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by RegisterOpenRegisterWithDoriathTest::testFirstRunRegistersAndPersists

#### Scenario: Re-run is a no-op

- **WHEN** the repair step runs again after a successful registration
- **THEN** it detects the existing registration and makes no new keypair, CSR, registration call, or suite
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by RegisterOpenRegisterWithDoriathTest::testSkipsWhenAlreadyRegisteredWithLiveRow

#### Scenario: Doriath unavailable degrades OpenRegister self-registration

- **WHEN** the repair step runs while Doriath is absent or disabled
- **THEN** it logs/outputs a warning and completes without error
- **AND** the credential broker keeps operating on the Nextcloud-vault leaf
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by RegisterOpenRegisterWithDoriathTest::testDegradesWhenDoriathUnavailable

### Requirement: Doriath-backed secret custody

The Doriath-backed store SHALL keep custody as application-owned Doriath secrets
in OpenRegister's single application vault: secret name equal to the credential
UUID, root folder. `put` SHALL encrypt the secret against OpenRegister's own
public certificate using Doriath's `rsa-oaep-sha256-chunked-v1` scheme —
preferring Doriath's stateless `EncryptService` invoked cross-app for scheme
compatibility — and SHALL upsert by name (create via
`SecretService::createByApplication`, rotate via `updateByApplication`). `get`
SHALL read the ciphertext in-process from the application vault and decrypt via
Doriath's `DecryptService::rsaDecrypt` with OpenRegister's private key from the
system-scoped `ICredentialsManager`. `delete` SHALL call Doriath's
`SecretService::deleteByApplication` (cross-repo dependency: Doriath change
`application-secret-delete`) and SHALL be idempotent. Doriath SHALL only ever
hold ciphertext for brokered secrets; the plaintext SHALL exist only in
OpenRegister process memory and never in a log, response, or OR object.
OpenRegister SHALL access Doriath through service-level seams only, never
Doriath's database mappers.

#### Scenario: Put stores ciphertext under the credential UUID

- **WHEN** `put(<credential-uuid>, <secret>)` runs on the Doriath leaf
- **THEN** the stored Doriath secret is application-owned, named `<credential-uuid>`, in the root folder, and its key material is the `rsa-oaep-sha256-chunked-v1` ciphertext of the secret under OpenRegister's public certificate
- **AND** a repeated `put` for the same UUID rotates the same row instead of creating a duplicate
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathCredentialStoreTest::testPutCreatesCiphertextRowNamedByCredentialUuid

#### Scenario: Get round-trips the secret

- **WHEN** `get(<credential-uuid>)` runs on the Doriath leaf for a stored secret
- **THEN** the in-process read returns the ciphertext and decryption with OpenRegister's private key yields the original secret
- **AND** the plaintext appears in no log line, error, or API response
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathCredentialStoreTest::testGetRoundTripsSecret

#### Scenario: Delete is idempotent and complete

- **WHEN** `delete(<credential-uuid>)` runs on the Doriath leaf
- **THEN** the application-owned Doriath secret is removed via `deleteByApplication` and any residual Nextcloud-vault row is cleared
- **AND** deleting an absent secret is a no-op
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathCredentialStoreTest::testDeleteRemovesDoriathRowAndResidualVaultRow

#### Scenario: Per-user isolation enforced at the broker layer

- **WHEN** an authenticated user attempts to broker a call with another user's credential id while custody lives in the shared application vault
- **THEN** the owner guard (guard 1) denies with the static 403 before any store read occurs
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerActingUserTest::testUserBCannotBrokerUserAsCredentialOnDoriathPath

### Requirement: Manifest-driven credential app onboarding

OpenRegister SHALL auto-register a consuming app with the credential broker
(`CredentialAppTokenService::registerApp(appId)`) when an AppHost leaf
initialises or a virtual-app manifest declaring `credentials[]` is registered —
idempotently: auto-onboarding SHALL skip apps that already hold a signing secret
and SHALL never silently rotate one. In-process server-side consumers MAY call
`CredentialBrokerService::request` passing their `appId` directly without an HMAC
token — same-instance PHP is trusted. Signed tokens SHALL remain required for all
cross-runtime and HTTP callers, and the HTTP controller path SHALL be unchanged
(app identity taken only from the verified `X-Credential-Token`, never a body
field).

#### Scenario: Leaf initialisation registers the app once

- **WHEN** an AppHost leaf whose manifest declares `credentials[]` initialises for the first time
- **THEN** the app is registered with the broker without any admin action
- **AND** a subsequent initialisation run detects the existing registration and does not rotate the signing secret
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GenericInitializeSettingsCredentialTest::testRegistersManifestCredentialConsumerOnce

#### Scenario: In-process consumer calls without a token

- **WHEN** an in-process server-side consumer invokes `CredentialBrokerService::request` with its own `appId` and no HMAC token
- **THEN** the four ordered guards run unchanged against that `appId` (including `allowedApps[]`)
- **AND** the call succeeds or fails solely on the guards
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest::testDisallowedAppRejected

#### Scenario: HTTP path still requires the signed token

- **WHEN** an HTTP caller posts to the broker endpoint without a valid `X-Credential-Token`
- **THEN** the request is denied with the static 403 exactly as before this change
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerCharacterisationTest::testTheTokenEndpointMapsEveryRefusal

### Requirement: Background acting-user resolution

`CredentialBrokerService::request` SHALL accept an optional `actingUserId`
honored ONLY for in-process trusted callers when no user session exists. For a
`personal` credential the owner guard SHALL then evaluate ownership against
`actingUserId`. For an `organisation` credential the organisation guard SHALL
admit a sessionless caller asserting `actingUserId` only when that user exists,
is enabled, and is a REAL member of the credential's organisation. A Nextcloud
administrator who is not on the organisation's member list SHALL NOT be admitted
on this path, although the session path keeps admitting administrators. When a user
session exists, the session identity SHALL win unconditionally. The HTTP
controller SHALL NEVER forward an acting user, and both broker endpoints SHALL
refuse a caller without a session, so on the HTTP path identity remains
session-only. All guard ordering, the provider allow-rules, the host-lock and
the fail-closed behaviour SHALL be unchanged.

#### Scenario: A personal secret is never read from the system namespace

- **WHEN** the vault store is asked for a `personal` credential's secret with no user session
- **THEN** it refuses with an explicit "no signed-in user" denial
- **AND** it does not read or write the organisation (system) namespace
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by NextcloudVaultCredentialStoreTest::testPersonalScopeWithoutASessionFailsClosed

#### Scenario: Background job acts for its configuring user

- **WHEN** a background job (no user session) invokes the broker in-process with `actingUserId` set to the credential owner's id
- **THEN** the owner guard evaluates against `actingUserId` and the call proceeds through the remaining guards
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerActingUserTest::testSessionlessActingUserIsHonored

#### Scenario: Background task acts for a member of the credential's organisation

- **GIVEN** an `organisation` credential for organisation O that allows the calling app
- **AND** an enabled user U who is a member of O
- **WHEN** a background task (no user session) invokes `request()` in-process with `actingUserId` U
- **THEN** the organisation guard admits the call
- **AND** the secret is read from the organisation vault and injected by the broker
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerActsForOrganisationMemberTest::testSessionlessActingMemberIsAdmittedAndTheOrgSecretIsInjected

#### Scenario: Background task for a non-member is refused

- **GIVEN** an `organisation` credential for organisation O
- **WHEN** a background task invokes `request()` with an `actingUserId` that is not a member of O, does not exist, or is disabled
- **THEN** the broker denies the call before any secret is read
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerActsForOrganisationMemberTest::testSessionlessActingNonMemberIsDenied

#### Scenario: A background task for an administrator outside the organisation is refused

- **GIVEN** an `organisation` credential for organisation O
- **AND** a Nextcloud administrator A who is not on O's member list
- **WHEN** a background task invokes `request()` with `actingUserId` A and no session
- **THEN** the broker denies the call before any secret is read
- **AND** A, signed in, may still use the credential through the session path
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerActsForOrganisationMemberTest::testSessionlessActingAdminWhoIsNotAMemberIsDenied

#### Scenario: A background call inside a user switch is still judged as background

- **GIVEN** trusted code answers a background task for user U inside a `runAs()` switch, so a session user exists
- **WHEN** it calls the PHP-internal `requestForBackgroundUser()` with `actingUserId` U
- **THEN** every guard ignores the session and only the sessionless rules apply
- **AND** an administrator switched in by `runAs()` who is not a member of the credential's organisation is refused
- **AND** a call naming no user is refused
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerActsForOrganisationMemberTest::testBackgroundRequestIgnoresAnAdministratorSession

#### Scenario: A personal credential serves only its owner in the background

- **GIVEN** a `personal` credential owned by user A
- **WHEN** a background task invokes `request()` with `actingUserId` B
- **THEN** the broker denies the call before any secret is read
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerActsForOrganisationMemberTest::testPersonalCredentialForAnotherActingUserIsDenied

#### Scenario: Session identity cannot be overridden

- **WHEN** a caller with an active user session passes an `actingUserId` differing from the session user
- **THEN** the owner and organisation guards evaluate against the session user, ignoring `actingUserId`
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerActingUserTest::testSessionIdentityWinsOverActingUserId

#### Scenario: HTTP callers cannot supply an acting user

- **WHEN** an HTTP request to the broker endpoint carries any acting-user parameter
- **THEN** the controller ignores it entirely and the guards use only the session identity
- **AND** a request without a session is refused before the broker is called
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerActingUserTest::testHttpControllerNeverForwardsActingUser

### Requirement: The catalogue may describe an OAuth2 provider

A provider catalogue entry MAY carry a `kind` field and, when that kind is `oauth2-token-set`, an `oauth2` block declaring the authorization endpoint, the token endpoint, the revoke endpoint where the provider has one, the refresh grant shape, the scope separator, and whether the token request authenticates with a client secret or with PKCE alone. These fields SHALL be read only from the shipped, runtime-immutable file, so an endpoint the broker will exchange a code or a refresh token at can only ever change in a reviewed release.


#### Scenario: An OAuth2 endpoint cannot be supplied at runtime

- **WHEN** a caller supplies a token endpoint in a request body
- **THEN** the broker ignores it and uses the catalogue's value
- @e2e exclude a broker rule with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\CredentialBrokerOAuth2Test::testATokenEndpointSuppliedByTheCallerOrTheObjectIsIgnored (the refresh target carries the catalogue's endpoint, not the object's or the request's)

#### Scenario: An entry missing its oauth2 block cannot act as a token set

- **WHEN** an entry declares `kind: "oauth2-token-set"` but carries no `oauth2` block
- **THEN** the broker denies every call on credentials for that provider
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\CredentialBrokerOAuth2Test::testAnOAuth2EntryWithNoOauth2BlockIsDenied

### Requirement: Injection is selected by kind

`CredentialBrokerService::request()` SHALL resolve the value substituted into the provider's `authScheme` template through a kind-aware step: for a `secret` kind the stored secret verbatim, for an `oauth2-token-set` kind the access token in force after any refresh required by the margin. All four existing guards SHALL run before that step, unchanged and in the same order.


#### Scenario: Guards still run before any refresh

- **WHEN** a caller is not admitted by the owner or allowed-app guard
- **THEN** the call is denied before any token endpoint is contacted
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\CredentialBrokerOAuth2Test::testAGuardRefusalHappensBeforeAnyTokenEndpointIsContacted

#### Scenario: An inject-only provider is still refused by the proxy

- **WHEN** `request()` is called for an `inject_only` provider
- **THEN** it is denied exactly as before, whatever kind the entry declares
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerOAuth2Test.php::testAnInjectOnlyProviderIsStillRefusedByTheProxy (phpunit)

### Requirement: A token set is never resolved app-side

`CredentialBrokerService::resolveInjectable()` SHALL refuse a credential whose catalogue entry declares the `oauth2-token-set` kind, and SHALL decide that on the kind rather than on the entry's `inject_only` flag. A refusal SHALL return the same "call `request()` instead" signal every other proxied credential returns, so a caller learns nothing about why. The stored document for this kind is a whole token set including a long-lived refresh token, and handing it to an app is the case ADR-064 decision #8 closes.


#### Scenario: A token set marked inject-only is still refused

- **WHEN** an `oauth2-token-set` entry also carries `inject_only: true`
- **THEN** `resolveInjectable()` resolves nothing and `request()` denies as well, so the credential fails closed on both paths
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\CredentialBrokerOAuth2Test::testATokenSetIsNeverHandedToAnAppEvenWhenTheEntrySaysInjectOnly and phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\CredentialBrokerOAuth2Test::testAnInjectOnlyProviderIsStillRefusedByTheProxy

#### Scenario: An ordinary inject-only secret is unaffected

- **WHEN** `resolveInjectable()` is called for an entry with no `kind`
- **THEN** it behaves exactly as before, so an OpenConnector source still receives its client secret
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Credential\CredentialBrokerOAuth2Test::testAnOrdinaryInjectOnlySecretStillResolvesAppSide

### Requirement: Doffin provider entry

The provider catalogue SHALL include a `doffin` entry declaring the Doffin Public
API as a host-locked, GET-only provider. The entry SHALL declare `baseUrl`
`https://betaapi.doffin.no/public/v2`, an `authScheme` injecting the header
`Ocp-Apim-Subscription-Key` whose template is exactly the `{secret}` placeholder
(no prefix), and `allowRules` containing ONLY GET rules limited to the
notice-search path used by the spectr ingestion connector (`/notices`). No rule
for the `doffin` provider SHALL permit a non-GET method, and the entry SHALL be
mutable only through a reviewed release like every other catalogue entry.

#### Scenario: Doffin entry present and host-locked

- **WHEN** the provider catalogue is loaded
- **THEN** a `doffin` entry exists with `identifier` `doffin` and `baseUrl`
  `https://betaapi.doffin.no/public/v2`
- **AND** any brokered call for a `doffin` credential resolves only to the
  `betaapi.doffin.no` host (host-lock guard)
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoffinProviderTest::testCatalogueContainsDoffinEntryHostLockedAndGetOnly

#### Scenario: Subscription-key header injected

- **WHEN** the broker performs a permitted call for a `doffin` credential whose
  stored secret is `YOUR_API_KEY_HERE`
- **THEN** the outbound request carries the header
  `Ocp-Apim-Subscription-Key: YOUR_API_KEY_HERE`
- **AND** any caller-supplied `Ocp-Apim-Subscription-Key` header is discarded
  before injection
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoffinProviderTest::testBrokerAllowsNoticeSearchAndInjectsSubscriptionKey

#### Scenario: Notice search allowed with query parameters

- **WHEN** a brokered call requests `GET /notices?cpvCodes=48000000&pageNumber=1&pageSize=25`
- **THEN** the query string is stripped for rule matching and the `GET /notices`
  allow-rule matches, so the call proceeds
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoffinProviderTest::testBrokerAllowsNoticeSearchAndInjectsSubscriptionKey

#### Scenario: Non-GET and unlisted paths are denied

- **WHEN** a brokered call requests `POST /notices`, or `GET` on any path other
  than `/notices`
- **THEN** no `doffin` allow-rule matches and the broker denies the call with the
  static 403, failing closed
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoffinProviderTest::testBrokerDeniesPostNotices

### Requirement: Per-app Doriath application registration

OpenRegister SHALL register each consuming app that onboards to the credential
broker as its OWN Doriath `Application`, in addition to the existing OR app-key
registration (`CredentialAppTokenService::registerApp`). Onboarding means an
AppHost leaf initialising, or a virtual-app manifest declaring a non-empty
`credentials[]` being registered. Registration SHALL reuse Doriath's
`ApplicationService::register` in-process (resolved via `class_exists` +
`OCP\Server::get`, no compile-time dependency on Doriath), with the application
name equal to the consuming appId, description drawn from the app's manifest,
and type `internal`. Because this is identity-only, the registration SHALL NOT
supply a CSR and SHALL NOT provision an EncryptionSuite; brokered secret custody
SHALL remain under OpenRegister's single self-registered Doriath application
vault, unchanged.

The registration SHALL be **pending by default** (Doriath's non-admin
registration path), so an administrator approves the app before it is active.
The registration SHALL be **idempotent**: OpenRegister SHALL persist the
Doriath-assigned application UUID in `IAppConfig` under a per-app key (namespaced
by appId and distinct from OpenRegister's own application UUID), and SHALL skip
when that UUID is set and the Doriath row still exists — it SHALL NEVER
re-register or rotate an existing application. When Doriath is absent, disabled,
or its `ApplicationService` is unloadable, the step SHALL degrade (warn, never
throw); the app's OR app-key onboarding and the broker SHALL continue unchanged.

#### Scenario: Onboarding app registers its own Doriath application

- **WHEN** an app whose manifest declares a non-empty `credentials[]` onboards to the broker on an instance with an eligible Doriath
- **THEN** OpenRegister registers a Doriath `Application` named after the consuming appId, description from the manifest, type `internal`, with no CSR
- **AND** the app appears in Doriath's Applications list with its own identity, separate from OpenRegister's own application
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathApplicationRegistrarTest::testRegistersPendingIdentityOnlyApplicationOnFirstOnboarding

#### Scenario: Per-app registration is pending until an admin approves

- **WHEN** the per-app Doriath `Application` is registered via the non-admin path
- **THEN** it is created with status `pending` and an admin-approval notification is dispatched
- **AND** the app becomes active only after an administrator approves it in Doriath
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathApplicationRegistrarTest::testRegistersPendingIdentityOnlyApplicationOnFirstOnboarding; gap: notification and admin activation live in Doriath

#### Scenario: Registration is idempotent

- **WHEN** the onboarding hook runs again after a successful per-app registration and the persisted application UUID still matches a live Doriath row
- **THEN** OpenRegister makes no new registration call and does not rotate or mutate the existing application
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathApplicationRegistrarTest::testIdempotentWhenLiveRow

#### Scenario: Custody is unchanged

- **WHEN** a per-app Doriath `Application` is registered
- **THEN** no brokered secret is moved, re-keyed, or re-encrypted
- **AND** brokered secret custody remains under OpenRegister's single self-registered Doriath application vault
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathApplicationRegistrarTest::testRegistersPendingIdentityOnlyApplicationOnFirstOnboarding

#### Scenario: Doriath unavailable degrades per-app registration

- **WHEN** the onboarding hook runs while Doriath is absent, disabled, or its `ApplicationService` is unloadable
- **THEN** it logs/outputs a warning and completes without error
- **AND** the app's OpenRegister app-key onboarding and the credential broker continue to operate unchanged
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by DoriathApplicationRegistrarTest::testDegradesWhenServiceUnavailable

### Requirement: The catalogue registers anthropic-cli as an inject-only provider

The provider catalogue (`lib/Settings/credential-providers.json`) MUST register an `anthropic-cli`
provider carrying `inject_only: true`, and it MUST NOT carry a `baseUrl` or `allowRules`. Its secret is a
Claude Max/Pro subscription OAuth token destined for the `claude` CLI's process environment, so there is
no outbound request for the broker to proxy and no header for `injectAuth()` to substitute into — the
constrained-proxy path cannot express this credential at any host.

The entry's `$comment` MUST record that the secret leaves OpenRegister into the calling app, MUST name
the two guards that bound it (owner/IDOR and `allowedApps`), and MUST state the personal-scope-only
Terms-of-Service constraint.

#### Scenario: the entry is inject-only and unbounded by host

- **WHEN** the catalogue is read
- **THEN** `anthropic-cli` carries `inject_only: true`
- **AND** it declares no `baseUrl` and no `allowRules`
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by ProviderCatalogueTest::testInjectOnlyProvidersCarryNoProxyAffordance; gap: does not pin anthropic-cli by name as inject_only

#### Scenario: the existing anthropic proxy providers are untouched

- **WHEN** `anthropic-cli` is added
- **THEN** the host-locked `anthropic` and `anthropic-oauth` entries are unchanged
- **AND** both keep their `baseUrl` and `allowRules`, so the zero-knowledge proxy path is unaffected
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by ProviderCatalogueTest::testEveryProxyProviderIsHostLockedOverHttps; gap: not pinned by name

### Requirement: An inject-only credential is never proxied

The broker MUST refuse to proxy any `inject_only` credential, for every method and every path, and MUST
release its secret only through the app-side resolution path after both guards pass. This holds for
`anthropic-cli` by virtue of the flag alone — no provider-specific branch may be added.

#### Scenario: a proxied request against an inject-only credential is denied

- **WHEN** a caller invokes the broker's proxy path with an `anthropic-cli` credential
- **THEN** the broker denies the call and makes no outbound request
- **AND** the denial reason directs the caller to the app-side resolution path
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest::testRequestRefusesToProxyAnInjectOnlyProvider

#### Scenario: the secret is released app-side only after both guards pass

- **WHEN** the owning user's `anthropic-cli` credential grants the calling app and app-side resolution is requested
- **THEN** the raw secret is returned only after the owner/IDOR guard and the `allowedApps` guard have both passed
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest::testResolveInjectableReturnsSecretForOwnerAndAllowedApp

#### Scenario: a non-owner is refused

- **WHEN** app-side resolution is requested for a credential owned by another user, or by an app the credential does not grant
- **THEN** the broker denies and returns no secret
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest::testResolveInjectableEnforcesOwnerGuard

#### Scenario: proxy providers remain zero-knowledge

- **WHEN** app-side resolution is requested for the host-locked `anthropic-oauth` credential
- **THEN** it returns nothing, because a proxy credential's secret never leaves OpenRegister
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest::testResolveInjectableReturnsNullForProxyCredential

### Requirement: A subscription credential is personal-scope only

An `anthropic-cli` credential MUST be treated as personal-scope only: a Claude Max/Pro subscription
serves its own subscriber under the Anthropic Terms of Service, so the credential may serve only its
owner and MUST be rejected at organisation scope.

This catalogue entry *declares* the constraint. Enforcement lives in the consuming app's resolution
path, which is the only place a scope decision can be made — a catalogue entry has no resolution path of
its own. Until a consumer exists, no code can use the credential, so the constraint is inert rather than
bypassed.

#### Scenario: the constraint is recorded normatively

- **WHEN** the `anthropic-cli` entry is reviewed
- **THEN** its `$comment` states that the credential is personal-scope only and must be rejected at organisation scope
- **AND** it names the Anthropic Terms of Service as the reason
- @e2e exclude covered by tests/Unit/Settings/CredentialBrokerRegisterTest.php::testTheSubscriptionEntryRecordsItsPersonalScopeConstraint (phpunit)

#### Scenario: the API-key proxy provider is preferred where it works

- **WHEN** an operator needs pay-per-token Anthropic API access rather than a subscription
- **THEN** the host-locked `anthropic` provider is the correct choice, because it is zero-knowledge and strictly stronger
- @e2e exclude covered by tests/Unit/Settings/CredentialBrokerRegisterTest.php::testTheHostLockedApiKeyEntryIsThePreferredAnthropicProvider (phpunit)

### Requirement: GitHub code search allow-rule

The provider catalogue's `github` entry SHALL permit `GET /search/code` so a
caller can find files by name across every repository the token can see. The
rule SHALL match the path exactly (after the broker strips the query string),
SHALL be GET only, and SHALL NOT grant any other search endpoint or any sub-path
of `/search/code`. The per-file read stays covered by the existing
`GET /repos/*` rule; no additional contents rule is added.

#### Scenario: Code search with a query and a page is allowed

- **WHEN** a brokered call for a `github` credential requests
  `GET /search/code?q=filename%3Apubliccode.yml+path%3A%2F&per_page=100&page=3`
- **THEN** the query string is stripped for rule matching and the
  `GET /search/code` rule matches
- **AND** the outbound URL is
  `https://api.github.com/search/code?q=filename%3Apubliccode.yml+path%3A%2F&per_page=100&page=3`
  with the broker-injected `Authorization` header
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubCodeSearchRuleTest::testHarvestCallIsAllowedAndHostLocked

#### Scenario: The per-file contents read stays allowed

- **WHEN** a brokered call requests
  `GET /repos/ConductionNL/opencatalogi/contents/publiccode.yml?ref=main`
- **THEN** the existing `GET /repos/*` rule matches and the call proceeds
  host-locked to `api.github.com`
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubCodeSearchRuleTest::testHarvestCallIsAllowedAndHostLocked

#### Scenario: Writes and other searches stay refused

- **WHEN** a brokered call requests `POST`, `PUT` or `DELETE` on `/search/code`,
  or `GET /search/commits`, `GET /search/users`, `GET /search/code/extra` or
  `GET /search/codes`
- **THEN** the broker refuses it with `no allow-rule matches` and makes no
  outbound call

- **THEN** the broker refuses it with the static 403 (`Request not permitted`;
  the reason is logged, never returned) and makes no outbound call
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubCodeSearchRuleTest::testOtherSearchCallsAreRefusedBeforeAnyOutboundCall

### Requirement: Provider titles are plain words in the reader's language

Every `title` in the provider catalogue SHALL be written in sentence case and SHALL NOT contain an
em-dash or an en-dash, because the title is what a person reads in the "Add credential" picker.
`GET /api/credentials/providers` SHALL return each title translated through the app's l10n bundle
for the requesting user's language, falling back to the English catalogue title when no translation
exists, and to the identifier when an entry has no title. Provider identifiers SHALL NOT change when
a title is reworded.

#### Scenario: A catalogue title carries no dash

- **GIVEN** the shipped `lib/Settings/credential-providers.json`
- **WHEN** the catalogue is loaded
- **THEN** no entry's `title` contains an em-dash or an en-dash
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialProviderLabelsTest::testEveryCatalogueTitleIsFreeOfDashes

#### Scenario: The picker receives dash-free titles with unchanged identifiers

- **GIVEN** a signed-in user
- **WHEN** they request `GET /api/credentials/providers`
- **THEN** every returned `title` is free of em-dashes and en-dashes
- **AND** the identifiers `anthropic`, `anthropic-oauth`, `anthropic-cli`, `github-push` and `bluesky` are still returned

#### Scenario: A Dutch reader gets Dutch titles

- **GIVEN** a signed-in user whose language is Dutch
- **WHEN** they request `GET /api/credentials/providers`
- **THEN** the `anthropic` entry's title is "Anthropic Claude API-sleutel"
- **AND** an entry without a Dutch translation keeps its English title

### Requirement: An organisation credential names and lets the admin choose its organisation

`GET /api/credentials/organisations` SHALL list the organisations the caller may
manage (a Nextcloud administrator: every organisation; anyone else: the ones they
own), each with uuid, name and whether it is the caller's active organisation.
`GET /api/credentials?scope=organisation&organisation=<uuid>` SHALL list that
organisation's credentials only when the caller has access to it, and SHALL answer
403 otherwise. `POST /api/credentials` with `scope=organisation` SHALL keep
re-checking that the caller may manage the organisation it names, whatever the
client sent, defaulting to the caller's active organisation when none is named.

#### Scenario: The picker lists the organisations the admin may manage

- **GIVEN** an administrator whose active organisation is O
- **WHEN** they request `GET /api/credentials/organisations`
- **THEN** every organisation is listed, and only O is flagged active
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerOrganisationTest::testOrganisationsListsWhatTheCallerMayManageWithTheActiveOneFlagged

#### Scenario: Another organisation's credentials are listed on request

- **GIVEN** a caller with access to organisation P
- **WHEN** they request `GET /api/credentials?scope=organisation&organisation=P`
- **THEN** only P's organisation credentials are returned
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerOrganisationTest::testIndexOrganisationListsTheChosenOrganisation

#### Scenario: A foreign organisation is never trusted from the client

- **GIVEN** a caller without access to organisation Q
- **WHEN** they list `scope=organisation&organisation=Q`, or create a credential naming Q
- **THEN** the server answers 403 and stores nothing
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerOrganisationTest::testIndexOrganisationRefusesAnOrganisationTheCallerCannotSee; gap: create-naming-Q half not asserted here

### Requirement: Credential scope

A `credential` object SHALL carry a `scope` property whose value is `personal` or `organisation`, defaulting to `personal` when absent, plus an `organisation` property (an OpenRegister organisation UUID) that MUST be present when `scope` is `organisation` and MUST NOT act as an access key for a personal credential.

#### Scenario: Absent scope defaults to personal

- **WHEN** a `credential` object is read with no `scope` property
- **THEN** it is treated as `scope = personal`
- **AND** its access control and secret storage behave exactly as the pre-existing personal credential
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerOrganisationScopeTest::testPersonalCredentialNeverEntersOrganisationBranch

#### Scenario: Organisation credential requires an organisation

- **WHEN** a credential is created with `scope = organisation`
- **THEN** an `organisation` UUID MUST be supplied (defaulting to the caller's active organisation when omitted)
- **AND** the object records the provisioning admin in `owner` for attribution only, never as the access-control key
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerOrganisationTest::testOrganisationDefaultsToActiveOrganisation

### Requirement: Organisation secret storage

An organisation credential's secret SHALL be stored in the Nextcloud vault under a single reserved system identity keyed by the credential UUID, never under an individual user, so that membership changes never orphan it and different organisations never collide.

#### Scenario: Organisation secret stored under the system identity

- **WHEN** an organisation credential is created or rotated
- **THEN** its secret is written to `ICredentialsManager` under the system identity keyed by the credential UUID
- **AND** no `credential` object property holds the secret value
- **AND** a personal credential's secret continues to be stored under its owning user, unchanged
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by NextcloudVaultCredentialStoreTest::testOrganisationScopePutStoresUnderSystemIdentity

#### Scenario: Vault owner is selected from scope at read and write

- **WHEN** the broker resolves, or the controller writes/rotates, a credential's secret
- **THEN** the vault owner is derived from the credential's `scope` by a single shared selector (system identity for organisation, owner uid for personal)
- **AND** the vault key is used only after the access guards have admitted the caller
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialScopeIsNotAnAccessScopeTest::testOnlyOrganisationReachesTheSharedIdentity

### Requirement: Organisation broker guard

The broker's owner guard SHALL dispatch on `scope` such that a `personal` credential is admitted only when the acting user equals its `owner` (unchanged), and an `organisation` credential is admitted only when the acting user is a member of the credential's `organisation`; the existing allowedApps, provider allow-rule, and host-lock guards then apply to both scopes.

When a user session exists it is AUTHORITATIVE for the organisation branch: membership is resolved against the session user and any asserted acting organisation is ignored, so a request-context caller can never escalate via an assertion. When NO session exists, an `organisation` credential MAY be admitted for a trusted in-process caller that asserts an `actingOrganisationId` equal to the credential's `organisation` (openregister#450); this is the only sessionless admit path, it is honored ONLY without a session, and the value SHALL NOT be settable from request input — the HTTP-routed broker call passes none, and the assertion is reachable only through the non-routed in-process resolution path. The match keeps resolution decoupled from any individual user's membership (ADR-064 Rule 4): the sessionless `actingUserId` fallback SHALL NOT be consulted for the organisation branch, so org scope is never recoupled to one user.

#### Scenario: Organisation member drives an organisation credential

- **WHEN** an authenticated member of the credential's organisation triggers a broker call for an app listed in `allowedApps`
- **THEN** the call is admitted and the secret is injected server-side from the system vault
- **AND** the personal owner-equality branch is not evaluated for this credential
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerOrganisationScopeTest::testOrganisationMemberDrivesCredential

#### Scenario: Non-member is denied an organisation credential

- **WHEN** a user who is not a member of the credential's organisation triggers a broker call against it
- **THEN** the broker denies the call before any provider call is made
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerOrganisationScopeTest::testNonMemberIsDenied

#### Scenario: Routed organisation call still requires a session

- **WHEN** an HTTP-routed broker call for an organisation credential has no authenticated user session
- **THEN** the broker denies it (the routed path asserts no acting organisation, and the sessionless `actingUserId` fallback applies to personal credentials only)
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerOrganisationScopeTest::testOrganisationCallRequiresSession

#### Scenario: Sessionless in-process caller resolves an organisation credential by matching assertion

- **WHEN** a trusted in-process caller with no user session resolves an organisation-scoped inject-only credential and asserts an `actingOrganisationId`
- **THEN** the credential is admitted and its organisation-scoped secret is returned only when the asserted organisation equals the credential's `organisation`
- **AND** it is denied when the assertion is absent, empty, or does not match
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerSessionlessOrganisationTest::testSessionlessMatchingActingOrganisationResolvesSecret

#### Scenario: A session ignores an asserted acting organisation

- **WHEN** a broker call for an organisation credential has an authenticated user session AND also carries an `actingOrganisationId`
- **THEN** membership is resolved against the session user and the asserted organisation is ignored, so a session member is admitted despite a wrong assertion and a session non-member is denied despite a matching one
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerSessionlessOrganisationTest::testSessionMemberIgnoresWrongActingOrganisation

#### Scenario: Personal guard is unchanged

- **WHEN** a broker call resolves a personal (or scope-absent) credential
- **THEN** it is admitted only when the acting user equals the credential `owner`, identical to the behaviour before organisation scope existed
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerServiceTest::testOwnerGuardRejectsNonOwner

### Requirement: Organisation credential administration

Creating, updating, or deleting an `organisation` credential SHALL require the caller to be an administrator of that organisation (or a Nextcloud administrator), while listing organisation credentials returns the metadata of the caller's active organisation to any member and never returns a secret.

#### Scenario: Only an org admin creates an organisation credential

- **WHEN** a non-admin member POSTs a credential with `scope = organisation`
- **THEN** the request is denied
- **AND** an administrator of that organisation (or a Nextcloud admin) performing the same POST succeeds
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerOrganisationTest::testNonAdminMemberCannotCreateOrganisationCredential

#### Scenario: Members list organisation credentials without secrets

- **WHEN** a member requests `GET /api/credentials?scope=organisation`
- **THEN** the response lists the active organisation's credential metadata
- **AND** no secret value is present in any listed credential
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerOrganisationTest::testIndexOrganisationListsActiveOrgMetadataWithoutSecrets

#### Scenario: Personal API is unchanged

- **WHEN** a client calls `GET /api/credentials` with no scope, or `POST` with no `scope` field
- **THEN** the personal credential path is used with identical behaviour to before this change
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerOrganisationTest::testPersonalCreateIsUnchanged

### Requirement: Provider resolution consults the shipped catalogue first, then an admitted declaration

`CredentialBrokerService` SHALL resolve a credential's provider by looking up the
shipped, runtime-immutable catalogue first and, only when that yields nothing, an
app declaration that is currently admitted. Any other outcome MUST deny. A
pending, rejected, revoked, invalid, or digest-drifted declaration MUST NOT
resolve, and the shipped catalogue MUST remain unwritable at runtime.

#### Scenario: A reviewed provider resolves from the catalogue

- **WHEN** a credential names `mollie`
- **THEN** the shipped catalogue entry is used and no declaration is consulted
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerDeclaredProviderTest::testTheReviewedCatalogueWinsWithoutConsultingDeclarations

#### Scenario: An admitted declaration resolves

- **WHEN** a credential names `alpha:codeberg` and that declaration is admitted
- **THEN** the declared entry is used
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerDeclaredProviderTest::testAnAdmittedDeclarationIsCalledHostLockedWithTheBrokerAuthHeader

#### Scenario: An unknown or non-admitted provider denies

- **WHEN** a credential names a provider that is neither in the catalogue nor an
  admitted declaration
- **THEN** the broker denies with HTTP 403 and a secret-free reason
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerDeclaredProviderTest::testADeclarationThatIsNotAdmittedDenies

### Requirement: A declared provider is guarded by the same four guards as a reviewed provider

A resolved declaration SHALL yield the same provider entry shape as a catalogue
entry, so the owner/organisation guard, the allowed-app guard, the allow-rule
guard, and the host-lock guard MUST run unchanged and in the same order for a
declared provider. No guard may be skipped, reordered, or weakened for a declared
provider.

#### Scenario: The host-lock applies to a declared baseUrl

- **WHEN** a caller supplies a path that would resolve to a host other than the
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerDeclaredProviderTest.php::testTheHostLockAppliesToADeclaredBaseUrl and tests/Unit/Service/Credential/CredentialBrokerDeclaredProviderTest.php::testAPathThatWouldLeaveTheDeclaredHostIsRefused (phpunit; a path that would leave the host is refused by the path rule before the host-lock)
  declared `baseUrl` host
- **THEN** the host-lock guard denies with HTTP 403

#### Scenario: The allow-rule guard applies to declared rules

- **WHEN** a caller requests a method and path not matched by any declared
  allow-rule
- **THEN** the allow-rule guard denies with HTTP 403
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerDeclaredProviderTest::testTheAllowRuleGuardStillAppliesToAnAdmittedDeclaration

#### Scenario: Denials remain secret-free

- **WHEN** any guard denies a declared-provider call
- **THEN** the logged reason carries only the credential UUID and a static reason
  and never any part of the secret
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialBrokerDeclaredDenyPathsTest::testAPendingDeclarationDenies

### Requirement: Minting against a declared provider validates admission and forces app scope

`CredentialController::create()` SHALL accept a namespaced declared provider
identifier only when that declaration is currently admitted, and MUST set the new
credential's `allowedApps` to exactly the declaring app. Minting against a
pending, rejected, revoked, or unknown declaration MUST be refused.

#### Scenario: Minting against a pending declaration is refused

- **WHEN** a user creates a credential for a declared provider awaiting approval
- **THEN** the request is refused and no vault secret is written
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerDeclaredProviderTest::testADeclaredProviderThatIsNotAdmittedMintsNothing

#### Scenario: Minting forces the declaring app as the only allowed app

- **WHEN** a user creates a credential for the admitted provider `alpha:codeberg`
  and supplies `allowedApps: ["alpha", "beta"]`
- **THEN** the stored credential has `allowedApps` equal to `["alpha"]`
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerDeclaredProviderTest::testAnAdmittedDeclaredProviderMintsScopedToTheDeclaringAppOnly

#### Scenario: Reviewed providers keep their existing mint behaviour

- **WHEN** a user creates a credential for `github`
- **THEN** provider validation and `allowedApps` handling are exactly as before
  this change
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by CredentialControllerDeclaredProviderTest::testAReviewedProviderKeepsTheRequestedAppsAndNeverAsksTheDeclarationLayer

### Requirement: GitHub shop allow-rules

The provider catalogue's `github` entry SHALL add exactly six allow-rules: `GET /search/repositories`, `GET /user`, `POST /user/repos`, `POST /orgs/*/repos`, `PATCH /repos/*/git/refs/*` and `PUT /repos/*/topics`. None of the six SHALL permit issues, pull requests, workflows, webhooks or deletes. Other entries SHALL stay unchanged and change only through a reviewed release.

#### Scenario: Repository search allowed with query parameters

- **WHEN** a brokered call for a `github` credential requests
  `GET /search/repositories?q=topic:nextcloud-app&per_page=25`
- **THEN** the query string is stripped for rule matching and the
  `GET /search/repositories` allow-rule matches, so the call proceeds host-locked to
  `api.github.com`
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubShopRulesTest::testAShopCallIsAllowedAndHostLocked

#### Scenario: Token identity lookup allowed and distinct from user-repos

- **WHEN** a brokered call requests `GET /user`
- **THEN** the `GET /user` allow-rule matches exactly and the call proceeds
- **AND** the already-shipped `GET /user/repos` rule is unaffected (a call to
  `GET /user/repos` still matches its own rule, and `GET /user` does not match
  `/user/repos`)
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubShopRulesTest::testAShopCallIsAllowedAndHostLocked

#### Scenario: Repository creation under the user and an organisation

- **WHEN** a brokered call requests `POST /user/repos`, or `POST /orgs/conduction/repos`
- **THEN** the corresponding new allow-rule (`POST /user/repos` /
  `POST /orgs/*/repos`) matches and the call proceeds host-locked to `api.github.com`
- **AND** a `GET` on `/user/repos` still matches only its own read rule, never the
  create rule (method + path are matched together)
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubShopRulesTest::testAShopCallIsAllowedAndHostLocked

#### Scenario: Existing repo reads and writes remain covered

- **WHEN** a brokered call requests `GET /repos/owner/repo/contents/path`,
  `GET /repos/owner/repo/git/trees/main`, `PUT /repos/owner/repo/contents/file`, or
  `POST /repos/owner/repo/git/blobs`
- **THEN** each is permitted by the pre-existing `github` rules (the `GET /repos/*`
  glob spans path separators), so no additional GET contents/git rule is added
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubShopRulesTest::testAShopCallIsAllowedAndHostLocked; gap: PUT contents and POST git/blobs not exercised

#### Scenario: Branch ref update allowed, repo-settings PATCH denied

- **WHEN** a brokered call requests `PATCH /repos/owner/repo/git/refs/heads/main`
  (fast-forwarding a branch to a new commit during publish)
- **THEN** the `PATCH /repos/*/git/refs/*` allow-rule matches and the call proceeds
  host-locked to `api.github.com`
- **AND** a `PATCH /repos/owner/repo` call (repository settings) matches no rule and
  the broker denies it with the static 403
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubShopRulesTest::testAShopCallIsAllowedAndHostLocked

#### Scenario: Discovery-topic write allowed

- **WHEN** a brokered call requests `PUT /repos/owner/repo/topics` (setting the
  `openbuild-app` discovery topic on a freshly published repository)
- **THEN** the `PUT /repos/*/topics` allow-rule matches and the call proceeds
  host-locked to `api.github.com`
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubShopRulesTest::testAShopCallIsAllowedAndHostLocked

#### Scenario: Out-of-scope GitHub calls stay denied

- **WHEN** a brokered call requests an issues, pull-request, workflow, webhook, or
  delete path (e.g. `POST /repos/owner/repo/issues`, `DELETE /repos/owner/repo`), or
  any other path not in the `github` rule set
- **THEN** no `github` allow-rule matches and the broker denies the call with the
  static 403, failing closed
- @e2e exclude broker behaviour with no screen of its own (service, API or catalogue file only); asserted by GithubShopRulesTest::testACallOutsideTheRulesIsRefusedBeforeAnyOutboundCall

### Requirement: A credential can reference a secret held in an outside vault

A brokered credential MAY declare `custody: "outside"` with a `vaultRef` naming
an `outside-vault` connection credential, a secret path and a key. The broker
SHALL read that secret from the vault each time an authorized call needs it,
SHALL keep it only for the duration of the request, and SHALL NOT write it to
the custody leaf, the database, a log or a response.

#### Scenario: an administrator keeps a source password in HashiCorp Vault

- **GIVEN** an administrator who created an `outside-vault` connection to the organisation's Vault, and a source credential with `vaultRef: { path: "integriq/zaaksysteem", key: "password" }`
- **WHEN** integriq calls the source through the credential broker's proxy
- **THEN** the call carries the password read from the vault at that moment
- **AND** the credential page shows the path and the last read time, and no stored secret exists for that credential

#### Scenario: the vault refuses the read

- **GIVEN** the same credential after the vault revoked the AppRole
- **WHEN** integriq calls the source
- **THEN** the broker answers with an upstream error naming the vault connection, not the source
- **AND** the credential's `lastError` holds a fixed sentence without the vault's response body
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\CredentialBrokerOutsideVaultTest::testARefusingVaultNamesTheConnectionAndLeavesAFixedLastError

### Requirement: Authorization is decided before an outside secret is read

The broker SHALL apply the owner and membership guard and the allowed-app
guard to an outside credential exactly as to a held one, and SHALL NOT contact
the outside vault for a caller the guards refuse.

#### Scenario: an app that is not allowed gets nothing

- **GIVEN** an outside credential whose `allowedApps` lists only integriq
- **WHEN** another app asks the broker to resolve it through `resolveInjectable()`
- **THEN** the broker refuses the app and makes no request to the vault
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Credential\CredentialBrokerOutsideVaultTest::testAnAppThatIsNotAllowedGetsNothingAndTheVaultIsNotContacted

### Requirement: A multi-field credential is read field by field

A credential's secret store MAY hold several named values for one credential
(keepiq: a plaintext `url`, an encrypted `login`, the encrypted `key` and the
members of an encrypted `additionalFields` object that a secret request
fills). The store SHALL offer a field-aware read, `getFields()`, alongside the
single-value `get()`, which SHALL keep returning the `key` alone. Every field
SHALL carry its sensitivity: `url` and `login` are configuration an operator
may see (`secret: false`); `key` and every additional member are secret
(`secret: true`). A member named like a column SHALL NOT overwrite that
column. A read where any encrypted part fails to decrypt SHALL answer nothing
(fail closed), never a partial set. A single-value store answers only `key`.
The broker SHALL resolve the fields through `resolveInjectableFields()`
behind the same access, allowed-app, inject-only, token-set and outside-vault
rules as `resolveInjectable()` (#4009).

#### Scenario: a ZGW source credential answers its URL, client id and HMAC secret

- **GIVEN** a keepiq secret with url `https://zaken.example.nl`, login `client-42`, key `hmac` and additionalFields `{"mtls-key": "PEM"}`
- **WHEN** an allowed app resolves it through `resolveInjectableFields()`
- **THEN** it receives `url` and `login` with `secret: false`, and `key` and `mtls-key` with `secret: true`
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\DoriathCredentialStoreFieldsTest::testReadsEveryFieldWithItsSensitivity

#### Scenario: a single-value store answers only the key

- **GIVEN** a credential held in the Nextcloud vault
- **WHEN** an allowed app resolves its fields
- **THEN** it receives one field, `key`, with `secret: true`
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\NextcloudVaultCredentialStoreFieldsTest::testAStoredSecretIsOneSecretField

### Requirement: A credential that is still referenced is not deleted

`DELETE /api/credentials/{id}` SHALL refuse to delete a credential that something still references, with HTTP 409 and `{message, references}`, where each reference is `{app, location, label}`. The references SHALL be collected from every app's config values that contain the credential id (`location` `config:<key>`) and from the listeners of `OCA\OpenRegister\Event\CredentialReferencesEvent`, which an app that keeps a credentialRef elsewhere answers with `addReference()`. Nothing SHALL be deleted on a 409, neither the object nor the vault secret. `force=true` SHALL delete anyway, for a reference an uninstalled app left behind. A credential nothing references SHALL be deleted as before. Decision (#2706, 8 Dec 2026): deleting a referenced credential returns 409 with its references.

#### Scenario: An app setting still points at the credential
- **GIVEN** an app config value that holds the credential's id
- **WHEN** the owner deletes the credential
- **THEN** the response MUST be HTTP 409 listing that app and config key, and the credential and its secret MUST still exist
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\CredentialControllerTest::testAReferencedCredentialIsNotDeleted and phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\CredentialReferencesTest::testAConfigValueHoldingTheIdIsAReference

#### Scenario: Another app reports a reference
- **GIVEN** a listener that adds a reference for the credential
- **WHEN** the owner deletes the credential
- **THEN** the response MUST be HTTP 409 and list that reference
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\CredentialReferencesTest::testAListenerAddsItsOwnReference and phpunit:OCA\OpenRegister\Tests\Unit\Controller\CredentialControllerTest::testAReferencedCredentialIsNotDeleted

#### Scenario: Force deletes a referenced credential
- **GIVEN** a referenced credential
- **WHEN** the owner deletes it with `force=true`
- **THEN** the credential MUST be deleted
- @e2e exclude covered by tests/Unit/Controller/CredentialControllerTest.php::testForceDeletesAReferencedCredential (phpunit)
### Requirement: A GitHub App credential resolves to a short-lived installation token

A catalogue entry of kind `github-app-installation` (provider `github-app`,
inject-only) SHALL store a JSON document holding a GitHub App's `appId`,
numeric `installationId`, PEM `privateKey`, a non-empty `repositories` list of
repository names and a non-empty `permissions` map of name to `read` or
`write`. `resolveInjectable()` and `resolveInjectableFields()` SHALL NEVER
return that document. Behind the same access and allowed-app guards, the
broker SHALL sign an RS256 JWT with the private key (`iss` = `appId`, lifetime
under ten minutes), exchange it at
`POST https://api.github.com/app/installations/{installationId}/access_tokens`
and return only the installation token. Every mint SHALL send `repositories`
and `permissions` explicitly, because GitHub answers a mint without them with
the installation's full grant. A document without either, with a malformed
entry, or asking for the `workflows` permission SHALL be refused (fail
closed). A minted token MAY be cached until five minutes before its expiry;
a failed mint SHALL raise an upstream error and return nothing (#2281).

#### Scenario: an allowed app gets a narrowed installation token

- **GIVEN** a `github-app` credential with repositories `["hydra"]` and permissions `{"contents": "write"}`
- **WHEN** an allowed app resolves it through `resolveInjectable()`
- **THEN** the broker posts a signed App JWT to the installation's access_tokens endpoint with exactly those repositories and permissions
- **AND** the app receives the installation token, never the private key
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\GitHubAppInstallationTokensTest::testMintSendsASignedJwtAndTheNarrowingAndAnswersTheToken and phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\GitHubAppInstallationTokensTest::testTheBrokerHandsOutTheTokenNeverTheKey

#### Scenario: a document that would mint the full installation grant is refused

- **GIVEN** a `github-app` credential whose document has no `repositories`, no `permissions`, or a `workflows` permission
- **WHEN** an allowed app resolves it
- **THEN** the broker refuses without calling GitHub
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\GitHubAppInstallationTokensTest::testAnUnsafeDocumentIsRefusedWithoutCallingGitHub

### Requirement: A client-credentials provider exchanges its secret for a token before the call

A catalogue entry MAY declare `kind: "client-credentials"` with a `tokenExchange`
block: `grantType` (only `client_credentials`), an absolute https `tokenEndpoint`,
`clientAuth` (`client_secret_basic`, the default, or `client_secret_post`) and
optional `scope`, `audience` and `resource` values. A credential for such an entry
stores the OAuth2 client secret as its secret and names its client id in the
credential's `clientId` metadata (or the `login` field of a multi-field store).
After every guard has passed, `request()` SHALL post the grant to the catalogue's
token endpoint, never to one from a request, and inject only the `access_token`
it answers with through the entry's `authScheme`. The token SHALL be kept in the
server's local memory cache until `expires_in` minus 60 seconds, under a key that
carries a hash of the client secret, so a rotated secret starts a new token; an
answer without `expires_in` is not cached. When the provider answers 401 to a
cached token, the broker SHALL exchange once more and repeat the call once. A
refused or failed exchange SHALL surface as an upstream failure that names the
HTTP status and the OAuth2 `error` code, never the answer body, the secret or the
token. The client secret SHALL never be resolved app-side, and an outside vault
cannot hold it. A declared provider cannot carry this kind (#2720).


#### Scenario: the exchanged token is injected, the client secret never leaves

- **GIVEN** a credential for a `client-credentials` entry with client id `client-abc` and a stored client secret
- **WHEN** an allowed app calls a path the allow-rules permit
- **THEN** the broker posts `grant_type=client_credentials` with the client id and secret to the catalogue's token endpoint
- **AND** the call carries `Authorization: Bearer <access_token>` and not the client secret
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\CredentialBrokerClientCredentialsTest::testTheExchangedTokenIsInjectedThroughTheAuthScheme and phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\ClientCredentialsExchangeTest::testItPostsTheGrantWithBasicClientAuthByDefault

#### Scenario: guards run before the token endpoint is contacted

- **WHEN** the calling app is not allowed, or the method and path match no allow-rule
- **THEN** the call is denied and no token request is made
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Credential\CredentialBrokerClientCredentialsTest::testAGuardRefusalHappensBeforeTheTokenEndpointIsContacted

#### Scenario: a burst of calls costs one exchange

- **GIVEN** the token endpoint answered with `expires_in: 3600`
- **WHEN** the same credential makes a second call within the hour
- **THEN** the cached token is injected and no second exchange is made
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Credential\ClientCredentialsExchangeTest::testASecondCallUsesTheCachedTokenUntilJustBeforeItExpires

#### Scenario: a cached token the provider refuses is replaced once

- **GIVEN** a cached token the provider now answers 401 to
- **WHEN** a call is made
- **THEN** the broker exchanges a fresh token and repeats the call once, and a 401 to the fresh token goes back to the caller as it is
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Credential\CredentialBrokerClientCredentialsTest::testACachedTokenTheProviderRefusesIsReplacedOnce

#### Scenario: the client secret is never resolved app-side

- **WHEN** an allowed app asks `resolveInjectable()` for a client-credentials credential
- **THEN** it receives null and no token request is made
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerClientCredentialsTest.php::testTheClientSecretIsNeverResolvedAppSide (phpunit)

### Requirement: A browser broker call is bound to the app whose page was booted

The session broker endpoint (`POST /api/credentials/{id}/session-request`) SHALL check a per-app session nonce (#2718). On every logged-in full-page render OpenRegister SHALL provide the initial state `openregister/broker-session` = `{appId, nonce}`, where `appId` is the app that renders the page and `nonce` is an HMAC over that app id, the session user and the session id, keyed with the instance secret. Nothing is stored. A call SHALL carry the nonce in the `X-OpenRegister-Broker-Nonce` header or the `appNonce` body field. A call whose nonce was not minted for the `appId` it names SHALL be refused with 403. A call without a nonce SHALL be refused only while the app setting `broker_session_nonce_required` is on; it is off until the shared frontend sends the nonce in every consuming app.

#### Scenario: a nonce minted for another app is refused

- **GIVEN** a user on dossiq's page, which received the nonce for `dossiq`
- **WHEN** a session broker call names `appId: hermiq` and carries that nonce
- **THEN** the call is refused with 403 and no upstream request is made
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\CredentialControllerTest::testSessionBrokerNonceBindsTheBootedApp

#### Scenario: a call without a nonce while it is required

- **GIVEN** `broker_session_nonce_required` is on
- **WHEN** a session broker call carries no nonce
- **THEN** the call is refused with 403
- @e2e exclude {app setting without a screen; covered by CredentialControllerTest}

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

### Requirement: Share-principal broker guard

The broker's access guard (Guard 1) SHALL gain a THIRD admit branch, evaluated
only after the existing personal-owner and organisation-member branches have
failed to admit: a call SHALL be admitted when the acting identity matches an
entry in the credential's `sharedWith[]` — either a `user` entry equal to the
acting user id, or a `group` entry naming a group the acting user belongs to.

This branch SHALL NOT change any existing verdict. A credential with no
`sharedWith[]` SHALL be admitted or denied exactly as it is today. The remaining
three guards (`allowedApps`, provider allow-rules, host-lock) SHALL apply
unchanged to every call admitted through this branch, and every denial SHALL
continue to funnel through the single static 403 with the reason logged
secret-free (ADR-004 Rule 4).

The branch SHALL fail closed: an unresolvable principal, an unauthenticated
caller, a malformed entry, or a store error SHALL deny.

The share branch SHALL be evaluated against the credential's own object data
inside the broker's guard chain, NOT delegated to the object RBAC evaluator. The
broker deliberately loads the credential with RBAC disabled and substitutes its
own stricter chain; routing credential access through schema-configurable RBAC
would make a security-critical verdict depend on admin-editable schema
configuration.

A share SHALL NOT admit across a tenant boundary: a principal outside the
credential's organisation SHALL be denied even when named in `sharedWith[]`.

#### Scenario: Shared user is admitted

- **WHEN** an authenticated user named in `sharedWith[]` triggers a broker call for an app listed in `allowedApps`
- **THEN** the call is admitted and the secret is injected server-side
- **AND** the allowedApps, allow-rule, and host-lock guards are still evaluated
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testNamedUserIsAdmitted and tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testShareRecipientNeverReceivesTheSecret and tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testShareRecipientIsStillSubjectToAllowedApps (phpunit)

#### Scenario: Member of a shared group is admitted

- **WHEN** an authenticated user belonging to a group named in `sharedWith[]` triggers a broker call
- **THEN** the call is admitted
- **AND** the group is used only as a permission principal, never as a tenant key
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testMemberOfNamedGroupIsAdmitted and tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testShareCannotCrossATenantBoundary (phpunit)

#### Scenario: Unshared user is denied

- **WHEN** an authenticated user who is neither the owner, an organisation member for an organisation-scoped credential, nor named in `sharedWith[]` triggers a broker call
- **THEN** the call is denied with the standard static 403
- **AND** the reason is logged with the credential UUID only
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testUnsharedUserGetsTheStaticRefusalAndALogKeyedByTheUuidOnly (phpunit)

#### Scenario: The share branch never overrides a later guard

- **WHEN** a user named in `sharedWith[]` triggers a call for an app NOT listed in `allowedApps`
- **THEN** the call is denied by the allowedApps guard
- **AND** being a share recipient does not bypass it
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testShareRecipientIsStillSubjectToAllowedApps (phpunit)

#### Scenario: Existing verdicts are unchanged

- **WHEN** a credential carries no `sharedWith[]`
- **THEN** the personal-owner and organisation-member branches decide exactly as they did before this change
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testOwnerIsStillAdmittedWithNoShareList and tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testNonOwnerIsStillDeniedWithNoShareList and tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testOrganisationMemberIsStillAdmittedWithNoShareList and tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testOrganisationNonMemberIsStillDeniedWithNoShareList (phpunit)

#### Scenario: A share cannot cross a tenant boundary

- **WHEN** a user outside the credential's organisation is named in `sharedWith[]` and triggers a broker call
- **THEN** the call is denied
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerShareGuardTest.php::testShareCannotCrossATenantBoundary (phpunit)
