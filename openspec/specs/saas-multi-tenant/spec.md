---
status: done
---

# saas-multi-tenant Specification

## Purpose
Manages per-tenant HMAC signing keys for multi-tenant deployments, guaranteeing each tenant has exactly one active key that is stored encrypted via Nextcloud's crypto service and bootstrapped or rotated through a single write path. The service is DI-registered for server-side use only — used by audit-trail and evidence signers — and never exposes plaintext key material over REST, in logs, or in audit output.

@e2e exclude Backend per-tenant HMAC key lifecycle (single-active-row lookup, bootstrap/rotation inserts, encryption-failure abort, DI constructability, no-plaintext-key-over-REST invariant). Data-layer service with no user-facing OpenRegister UI surface — exercised via PHPUnit (mapper/service units). Covered by PHPUnit.

## Requirements
### Requirement: Per-tenant active HMAC key MUST be a single most-recent row

The system SHALL expose, for each tenant, exactly one active key at a
time. Lookup SHALL key on (`tenant_id`, `status = 'active'`) and SHALL
return the most-recent row when more than one is matched (defensive
against partial-rotation states). The active-key lookup MUST be the
single read path used by both the get-current and rotate flows.

#### Scenario: Active key exists for tenant

- **GIVEN** the `openregister_tenant_keys` table contains exactly one
  row for `tenant_id = "org-A"` with `status = "active"`
- **WHEN** `TenantKeyService::getCurrentTenantKey("org-A")` runs
- **THEN** the service SHALL `SELECT id, encrypted_key FROM
  openregister_tenant_keys WHERE tenant_id = "org-A" AND status =
  "active" ORDER BY id DESC LIMIT 1`
- **AND** the service SHALL pass the resulting `encrypted_key` through
  `ICrypto::decrypt()` and return the plaintext
- @e2e exclude a key-store read with no screen of its own; asserted by phpunit:Service\TenantKeyActiveRowQueryTest::testTheActiveRowIsReadNewestFirstAndDecrypted

#### Scenario: No active key exists for tenant

- **GIVEN** `openregister_tenant_keys` has zero rows for `tenant_id =
  "org-B"`
- **WHEN** `TenantKeyService::getCurrentTenantKey("org-B")` runs
- **THEN** the active-row lookup SHALL return `null` and the service
  SHALL bootstrap a fresh key (see Requirement 2)
- @e2e exclude a key-store read with no screen of its own; asserted by phpunit:Service\TenantKeyServiceTest::testBootstrapCreatesKeyOnFirstCall and Service\TenantKeyServiceTest::testBootstrapInsertsExactlyOneActiveRow

#### Scenario: Multiple active rows exist (defensive)

- **GIVEN** `openregister_tenant_keys` has more than one row for
  `tenant_id = "org-C"` with `status = "active"` (e.g. a partial
  rotation left both rows active)
- **WHEN** the active-row lookup runs
- **THEN** the row with the highest `id` SHALL be returned
- **AND** lower-`id` rows SHALL be ignored for this read (cleanup is
  out of scope for this REQ)
- @e2e exclude a key-store read with no screen of its own; asserted by phpunit:Service\TenantKeyActiveRowQueryTest::testOfSeveralActiveRowsTheHighestIdIsUsed

### Requirement: New active keys MUST be stored encrypted with status='active'

The system SHALL insert new key rows through a single write path that
encrypts the plaintext key material via `OCP\Security\ICrypto::encrypt`
before persistence, sets `status = 'active'`, and stamps the row with
an ISO-8601 timestamp. The plaintext key material MUST NOT be persisted
to the row, the audit log, or any HTTP response.

#### Scenario: Bootstrap insert on first access

- **GIVEN** no active key exists for `tenant_id = "org-D"`
- **WHEN** `TenantKeyService::getCurrentTenantKey("org-D")` is called
- **THEN** the service SHALL generate 32 bytes of CSPRNG output via
  `random_bytes(32)`, hex-encode it to a 64-character string, and
  pass that string to `ICrypto::encrypt`
- **AND** the service SHALL `INSERT INTO openregister_tenant_keys
  (tenant_id, encrypted_key, status, created_at) VALUES ("org-D",
  <ciphertext>, "active", <iso8601>)`
- **AND** the service SHALL return the plaintext (caller-side use)
  while the row stores only the ciphertext
- @e2e exclude a server-side key service with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\TenantKeyServiceTest::testBootstrapCreatesKeyOnFirstCall, OCA\OpenRegister\Tests\Unit\Service\TenantKeyServiceTest::testBootstrapInsertsExactlyOneActiveRow, OCA\OpenRegister\Tests\Unit\Service\TenantKeyServiceTest::testEncryptedKeyIsStoredEncrypted and OCA\OpenRegister\Tests\Unit\Service\TenantKeyServiceTest::testReturnedKeyIsPlaintext

#### Scenario: Rotation insert after retiring previous active row

- **GIVEN** an active key row already exists for `tenant_id = "org-E"`
- **WHEN** `TenantKeyService::rotateTenantKey("org-E")` is called
- **THEN** the existing row SHALL be flipped to `status = 'retired'`
- **AND** a new row SHALL be inserted via the same encrypted-insert
  path with `status = 'active'` and a fresh `created_at` timestamp
- **AND** the rotation SHALL return metadata only (`tenant_id`,
  `rotated_at`, `retired_key_id`) — never the plaintext key material
- @e2e exclude a server-side key service with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\TenantKeyServiceTest::testStoreStateAfterRotation and OCA\OpenRegister\Tests\Unit\Service\TenantKeyServiceTest::testRotationReturnsMetadataOnlyAndNewKeyDiffers

#### Scenario: Encryption failure aborts the write

- **GIVEN** `ICrypto::encrypt` throws a `RuntimeException` (e.g.
  instance secret is missing)
- **WHEN** an insert is attempted
- **THEN** no row SHALL be written to `openregister_tenant_keys`
- **AND** the exception SHALL propagate to the caller
- @e2e exclude a server-side key service with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\TenantKeyServiceTest::testAnEncryptionFailureWritesNoRowAndPropagates

### Requirement: TenantKeyService MUST be DI-registered as a server-side internal API

The `TenantKeyService` SHALL be registered in the Nextcloud DI
container so it can be injected into audit-trail signers and future
per-tenant evidence-signing call sites. The service MUST NOT be wired
into any HTTP controller, OCS controller, or CLI command that exposes
key material outside the server boundary.

#### Scenario: Service is constructable via the DI container

- **WHEN** the Nextcloud DI container resolves
  `OCA\OpenRegister\Service\TenantKeyService`
- **THEN** it SHALL receive `IDBConnection`, `ICrypto`, and
  `LoggerInterface` constructor arguments
- **AND** the resolved instance SHALL be the same singleton across
  the request (standard Nextcloud DI behaviour)
- @e2e exclude container wiring with no screen of its own; asserted by phpunit:Service\TenantKeyServiceWiringTest::testTheConstructorAsksOnlyForPlatformServices and Service\ComplianceServiceRegistrarTest::testRegisterBuildsTheTenantKeyService (registerService is shared by default)

#### Scenario: No REST endpoint surfaces the plaintext key

- **WHEN** the OpenRegister app's routes are loaded from
  `appinfo/routes.php`
- **THEN** no route SHALL map to a controller method that returns
  `TenantKeyService::getCurrentTenantKey()` output in its HTTP
  response body, headers, or logs
- **AND** the rotation endpoint (if exposed) SHALL return only the
  metadata array (`tenant_id`, `rotated_at`, `retired_key_id`)
- @e2e exclude covered by tests/Unit/Architecture/TenantKeyNotExposedTest.php::testNoRestEndpointSurfacesThePlaintextKey and tests/Unit/Service/TenantKeyServiceTest.php::testRotationReturnsMetadataOnlyAndNewKeyDiffers (phpunit)

### Requirement: A register or schema may be shared master data across organisations (REQ-SLE-001)

An organisation MAY be declared the holder of a register or a schema, and
other organisations MAY be declared its consumers. A consumer SHALL read
the holder's objects through the same tenant-scoped query path as its own,
and SHALL be refused any write to them, with the refusal naming the
holder. The organisation UUID SHALL remain the only tenant key, and a
shared row SHALL NOT be copied into the consumer.

#### Scenario: two entities read one code list

- **GIVEN** organisation A holds a code list register and organisation B consumes it
- **WHEN** a user of B lists the code list
- **THEN** the rows A holds are returned

#### Scenario: a consumer cannot write the holder's row

- **GIVEN** the sharing above
- **WHEN** a user of B updates one of those rows
- **THEN** the write is refused and the message names organisation A
- @e2e exclude refusal with no screen of its own; asserted by phpunit:Db\Tenancy\SharedMasterDataWriteGuardGoldenTest::testAConsumerIsRefusedNamingTheHolder and Exception\SharedMasterDataWriteExceptionMessageGoldenTest::testRefusalSentence

#### Scenario: an organisation that consumes nothing is unchanged

- **GIVEN** an organisation with no shared master declaration
- **WHEN** it lists its registers
- **THEN** it sees exactly what it saw before this change

### Requirement: An object graph moves between organisations under a per-type policy (REQ-SLE-002)

The system SHALL move an object and the graph beneath it from one
organisation to another. Each object type under the root SHALL carry a
policy of `move`, `copy` or `drop`. The operation SHALL be previewed
first, listing every object and the policy that will apply to it, and
SHALL only run on an approved preview. The completed move SHALL be written
to the audit trail of both organisations under one correlation.

#### Scenario: a case moves to the omgevingsdienst with its documents

- **GIVEN** a case with documents, notes and a shared party, and a policy of move, drop and copy in that order
- **WHEN** the move to the other organisation is previewed and approved
- **THEN** the documents move, the notes are dropped, the party is copied, and both audit trails hold the act

#### Scenario: an unapproved move does not run

- **GIVEN** a preview that has not been approved
- **WHEN** the move endpoint is called
- **THEN** it is refused and nothing is written
- @e2e exclude covered by tests/Unit/Service/Organisation/ObjectGraphTransferTest.php::testAnUnapprovedTransferDoesNotRun (phpunit)

### Requirement: A schema can derive an object's organisation from a property (REQ-OOP-001)

`x-openregister-organisation` with `fromProperty` SHALL be an accepted schema annotation; import SHALL refuse it when the property is not declared or is neither a string nor a reference. For an object of such a schema, every create and update SHALL set `@self.organisation` to the `Organisation` the property names (a uuid, or a reference's `uuid` or `id`). A client-supplied `@self.organisation` that differs SHALL be refused with 422. A value naming no organisation SHALL be refused with 422. A caller who is neither an administrator nor a member of that organisation SHALL be refused with 403, with no fallback to the caller's active organisation. An empty property SHALL receive the organisation the save would stamp today, so the property and `@self.organisation` are equal after every save.

#### Scenario: naming the unit is what scopes the rights
- **GIVEN** the publication schema declares `fromProperty: "organization"` and an officer who is a member of both `Gemeente Voorbeeld` and `Omgevingsdienst Voorbeeld`, with `Gemeente Voorbeeld` active
- **WHEN** the officer creates a publication with `organization` set to `Omgevingsdienst Voorbeeld`
- **THEN** the publication's `@self.organisation` is `Omgevingsdienst Voorbeeld`
- **AND** a user who is only a member of `Gemeente Voorbeeld` does not see it in the list

#### Scenario: a non-member cannot plant an object in another unit

- **GIVEN** a caller who is not a member of `Omgevingsdienst Voorbeeld`
- **WHEN** they save an object whose property names it
- **THEN** the save is refused with 403 and nothing is stored

#### Scenario: a contradicting @self.organisation is refused

- **GIVEN** a body whose property names unit A and whose `@self.organisation` names unit B
- **WHEN** it is saved
- **THEN** the response is 422 naming both values
- @e2e exclude covered by tests/Unit/Service/Organisation/OrganisationFromPropertyTest.php::testAContradictingSelfOrganisationIsRefused (phpunit)

#### Scenario: an empty property is filled

- **GIVEN** a body with no value for the property
- **WHEN** it is saved by a member of the active organisation
- **THEN** the property and `@self.organisation` both hold the active organisation
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Organisation\OrganisationFromPropertyTest::testAnEmptyPropertyIsFilledWithTheStampedOrganisation

### Requirement: Existing disagreements are reported and reconciled (REQ-OOP-002)

`occ openregister:organisation:reconcile` SHALL list every object of the given schema whose property and `@self.organisation` disagree, and SHALL change nothing without `--apply`. With `--apply` it SHALL set `@self.organisation` from the property and write one audit row per changed object with cause `migration`.

#### Scenario: a dry run changes nothing
<!-- @e2e exclude occ command; covered by PHPUnit ReconcileOrganisationCommandTest::testADryRunChangesNothing. -->

- **GIVEN** three publications whose property and organisation disagree
- **WHEN** the command runs without `--apply`
- **THEN** it lists the three and no object changes
