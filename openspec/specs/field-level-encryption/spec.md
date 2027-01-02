# field-level-encryption Specification

## Purpose
TBD - created by archiving change field-level-object-encryption. Update Purpose after archive.
## Requirements
### Requirement: Flagged properties are encrypted on save

A schema property carrying `x-openregister-encrypted: true` SHALL have its
value replaced with an encryption envelope
(`openregister:enc:v1:<ciphertext>`, produced via `OCP\Security\ICrypto`)
before the object is persisted. Encryption SHALL run after schema validation
and after every other save-time transform (cascading, default values,
computed fields) — those transforms operate on plaintext; only the final
persisted value is enveloped. A value already in envelope form SHALL be left
unchanged (idempotent — re-saving an already-encrypted object never
double-encrypts). A `null` or empty-string value SHALL be left unchanged. A
non-string value for a flagged property SHALL be left unchanged and logged
(scalar string properties only in v1).

#### Scenario: A flagged field is encrypted on create
- **WHEN** an object is created against a schema where property `bsn` carries
  `x-openregister-encrypted: true`, with `bsn: "123456789"`
- **THEN** the value persisted for `bsn` is an `openregister:enc:v1:`-prefixed
  envelope, never the plaintext `"123456789"`
- @e2e exclude no screen shows the stored value (every screen shows the decrypted one); asserted by MagicMapperTest::testTheSingleWritePathStoresAnEncryptedPropertyOnlyAsAnEnvelope and FieldEncryptionHandlerTest::testEncryptPropertiesEncryptsOnlyFlaggedFields

#### Scenario: An unflagged field is never encrypted
- **WHEN** an object is saved against a schema where property `name` carries
  no `x-openregister-encrypted` flag
- **THEN** the persisted value for `name` is unchanged plaintext
- @e2e exclude no screen shows the stored value; asserted by FieldEncryptionHandlerTest::testEncryptPropertiesEncryptsOnlyFlaggedFields and testEncryptPropertiesNoOpWhenSchemaHasNoEncryptedProperties

#### Scenario: Re-saving an already-encrypted value is idempotent
- **WHEN** an object whose flagged property already holds an
  `openregister:enc:v1:` envelope is saved again unchanged
- **THEN** the persisted envelope is unchanged — it is not re-encrypted or
  double-wrapped
- @e2e exclude no screen shows the stored envelope; asserted by FieldEncryptionHandlerTest::testEncryptPropertiesIsIdempotent

### Requirement: Authorized reads are decrypted; unauthorized reads never see ciphertext

On render, a flagged property's envelope value SHALL be decrypted back to
plaintext for a caller whose read survives the existing `writeOnly` and
property-authorization redaction. Decryption SHALL run strictly *after* that
redaction step and SHALL only act on a property that is still present in the
rendered data at that point — a property the redaction step already removed
SHALL NOT be decrypted, and SHALL be absent from the response exactly like
any other redacted property (never ciphertext, never plaintext). A value not
yet in envelope form (a plaintext value from before the property was flagged,
during rollout) SHALL be returned unchanged.

#### Scenario: Authorized caller receives decrypted plaintext
- **WHEN** an authorized caller reads an object whose `bsn` property holds an
  `openregister:enc:v1:` envelope
- **THEN** the response contains the decrypted plaintext value for `bsn`,
  never the envelope string
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\RenderObjectFieldEncryptionTest::testAuthorizedReadDecryptsFlaggedProperty

#### Scenario: Unauthorized caller never receives ciphertext
- **WHEN** a caller without read authorization for property `bsn` (denied by
  `writeOnly` or property-level `authorization.read`) reads an object whose
  `bsn` property holds an `openregister:enc:v1:` envelope
- **THEN** `bsn` is absent from the response — never the envelope ciphertext,
  never the decrypted plaintext
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\RenderObjectFieldEncryptionTest::testUnauthorizedReadNeverSeesCiphertextOrPlaintext

#### Scenario: Mixed rollout — unmigrated plaintext is returned unchanged
- **WHEN** an authorized caller reads an object whose flagged property still
  holds a plaintext value (written before the property was flagged, not yet
  migrated)
- **THEN** the response contains that plaintext value unchanged — it is not
  treated as a decryption failure
- @e2e exclude a decryption rule with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\FieldEncryptionHandlerTest::testDecryptPropertiesLeavesPlaintextRolloutStateUnchanged (seen red with a plaintext value no longer passed through)

### Requirement: Decryption failure surfaces a clear error, never silent data loss

The system SHALL NOT silently substitute `null`, an empty value, or the raw
ciphertext when an envelope value fails to decrypt (missing or rotated key
material, corrupted ciphertext). The default read-path behaviour SHALL
substitute a structured, unambiguous error marker for that property and log
the failure at ERROR level, without failing the entire response. A caller
that opts into strict mode (the migration command; any future integrity-check
caller) SHALL instead receive a thrown, typed exception.

#### Scenario: A single corrupted field does not break the whole read
- **WHEN** an object with two flagged properties is read, and one property's
  envelope fails to decrypt while the other decrypts successfully
- **THEN** the response is still returned (HTTP 200), the successfully
  decrypted property has its plaintext value, and the failed property carries
  a structured error marker instead of its value
- @e2e exclude a browser cannot corrupt stored ciphertext; asserted by RenderObjectFieldEncryptionTest::testDecryptionFailureSurfacesStructuredErrorNotSilentLoss and FieldEncryptionHandlerTest::testDecryptPropertiesFailureProducesErrorMarkerByDefault

#### Scenario: The migration command fails loud on a decryption failure
- **WHEN** the `openregister:encrypt-field` command's per-row encryption
  fails for a row (e.g. an environment/key issue)
- **THEN** the command reports the failure per row and exits with a non-zero
  (failure) status — it does not report success while data remains
  unprotected
- @e2e exclude an occ command, no screen; asserted by EncryptFieldCommandTest::testAValueThatCannotBeEncryptedFailsTheRun and testARowThatCannotBeWrittenFailsTheRunAndTheOthersStillEncrypt

### Requirement: Encrypted fields are excluded from search and facets

A property flagged `x-openregister-encrypted: true` SHALL be stored in its own
nullable, unindexed `text` magic-table column, whatever type the schema
declares, and that column SHALL hold only the encryption envelope. The property
SHALL be excluded from full-text search scanning, and SHALL be excluded from the
facetable-fields listing regardless of any `facetable` configuration on the same
property. A request that filters on an encrypted property SHALL be rejected with a clear,
typed error (HTTP 400) rather than silently executing against ciphertext and
returning zero results. A request that sorts on an encrypted property SHALL be
rejected the same way on every search path, a search across several schemas
included, rather than ordering on the envelope: the order of ciphertext means
nothing to the caller.

#### Scenario: The column of an encrypted property holds only the envelope
- **WHEN** a magic table is built for a schema where property `age`, declared
  `integer`, is flagged `x-openregister-encrypted: true`
- **THEN** `age` has a nullable `text` column without an index, and every value
  stored in it is an `openregister:enc:v1:` envelope
- @e2e exclude a database column, no screen; asserted by MagicMapperTest::testAnEncryptedPropertyGetsAColumnTheWritePathCanUse and testTheSingleWritePathStoresAnEncryptedPropertyOnlyAsAnEnvelope

#### Scenario: Filtering on an encrypted property is rejected, not silently empty
- **WHEN** a caller issues a list/search request with a filter on property
  `bsn`, which is flagged `x-openregister-encrypted: true`
- **THEN** the response is HTTP 400 with a structured body identifying `bsn`
  as not filterable because it is encrypted — never HTTP 200 with an empty
  result set
- @e2e exclude {an API refusal with no screen of its own; asserted by phpunit:Db\MagicSearchHandlerEncryptedFilterTest::testFilteringOnEncryptedPropertyThrows (a filter on an encrypted bsn throws and adds no clause, never an empty result) and phpunit:Middleware\EncryptedFieldFilterMiddlewareTest::testARefusedFilterIsABadRequest (400 naming bsn as encrypted-field-not-filterable)}

#### Scenario: Sorting on an encrypted property is rejected
- **WHEN** a caller issues a list/search request ordered on property `bsn`,
  which is flagged `x-openregister-encrypted: true`, in any form of `_order`
- **THEN** the response is HTTP 400 with a structured body identifying `bsn`
  as not sortable because it is encrypted, and no query runs
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\EncryptedOrderRefusalTest::testEveryFormOfOrderIsRefused

#### Scenario: A search across schemas refuses a sort encrypted in one of them
- **WHEN** a caller searches two schemas ordered on `bsn`, and only one of them
  flags `bsn` as `x-openregister-encrypted: true`
- **THEN** the response is HTTP 400 identifying `bsn`, and no rows are returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\EncryptedOrderRefusalTest::testASecondSchemaIsChecked

#### Scenario: GraphQL refuses a sort on an encrypted property
- **WHEN** a GraphQL list query sorts on an encrypted property
- **THEN** the HTTP status is 400, the error names the property and
  `extensions.code` is `BAD_REQUEST`
- @e2e exclude API-only (a GraphQL query); asserted by GraphQLResolverErrorsTest::testAListSortedOnAnEncryptedPropertyIsABadRequest

#### Scenario: An encrypted property never appears as a facet option
- **WHEN** a caller requests facetable fields or facet counts for a schema
  where property `medicalRecord` is flagged `x-openregister-encrypted: true`
  (with or without `facetable: true` also set)
- **THEN** `medicalRecord` is absent from the facetable-fields listing
- @e2e exclude a facetable-fields listing with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\FacetHandlerFacetableFieldsGoldenTest::testScenariosMatchTheGolden (its schema flags a facetable property encrypted, which the recorded listing omits; seen red with the encrypted exclusion removed)

#### Scenario: Full-text search does not scan an encrypted property
- **WHEN** a caller issues a full-text search request against a schema with a
  flagged encrypted string property
- **THEN** the encrypted property is not included in the full-text `LIKE`
  scan conditions
- @e2e exclude a search SQL contract with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicMapper\MagicSearchHandlerSearchLeafGoldenTest::testSearchSqlMatchesGolden (its schema carries an encrypted string property which the recorded `LIKE` conditions never name; seen red with the encrypted check removed)

### Requirement: Existing plaintext values can be migrated to encrypted

An idempotent CLI command SHALL encrypt existing plaintext values of a
property that has been newly flagged `x-openregister-encrypted: true`,
scoped optionally to a register and/or schema, with a dry-run mode that
reports counts without writing.

#### Scenario: Migrating existing plaintext data
- **WHEN** an operator runs `occ openregister:encrypt-field --property=bsn`
  after flagging `bsn` encrypted on a schema with existing plaintext `bsn`
  values
- **THEN** every existing plaintext `bsn` value across that schema's objects
  is replaced with an `openregister:enc:v1:` envelope, and objects that
  already held an envelope (or no `bsn` value) are left unchanged
- @e2e exclude an occ command, no screen; asserted by EncryptFieldCommandTest::testEncryptsPlaintextValuesAndPersistsEnvelope

#### Scenario: Dry run reports without writing
- **WHEN** an operator runs the migration command with `--dry-run`
- **THEN** the command reports the number of values that would be encrypted
  without modifying any stored data
- @e2e exclude an occ command, no screen; asserted by EncryptFieldCommandTest::testDryRunDoesNotWrite

#### Scenario: Re-running the migration is a no-op on already-migrated data
- **WHEN** the migration command is run a second time after a successful
  first run with no new plaintext data added
- **THEN** it reports zero newly-encrypted values — it does not re-encrypt
  already-enveloped values
- @e2e exclude an occ command, no screen; asserted by EncryptFieldCommandTest::testReRunIsIdempotentAndSkipsAlreadyEncryptedRows


### Requirement: The field encryption key can be rotated

An operator SHALL be able to rotate the key field values are encrypted under,
without downtime and without losing a value. `occ openregister:encryption:rotate-key
--new-key` SHALL add a new random key to the key ring (a sensitive app config
value, `field_encryption_keys`) and make it the active key
(`field_encryption_active_key`), then re-wrap every encrypted value of every
schema with encrypted properties under it. New values SHALL be written as
`openregister:enc:v2:<keyId>:<ciphertext>` under the active key; before any
rotation they stay `openregister:enc:v1:` envelopes under the instance secret.
A value SHALL be decrypted with the key its envelope names, so old keys stay in
the ring and a value not yet re-wrapped still opens. The command SHALL be
resumable and idempotent: a value already under the active key is skipped, so an
interrupted run is finished by running it again; `--dry-run` counts without
writing and adds no key, and `--register` / `--schema` narrow it. A value that
cannot be re-wrapped SHALL be reported and SHALL fail the run, leaving that value
as it was. An envelope naming a key the ring does not hold SHALL fail to decrypt
with an error naming the key, never silently. Multiple simultaneous keys per
tenant and non-scalar fields stay out of scope. Decision (#2709, 8 Dec 2026):
field encryption, key rotation only.

#### Scenario: Rotating the key re-wraps the old values
- **GIVEN** objects whose `bsn` is a v1 envelope under the instance secret
- **WHEN** an operator runs `occ openregister:encryption:rotate-key --new-key`
- **THEN** every `bsn` value is a v2 envelope naming the new key and decrypts to the same plaintext
- @e2e exclude {an occ command with no screen of its own; asserted by phpunit:Command\RotateFieldEncryptionKeyCommandTest::testANewKeyReWrapsEveryValue (--new-key re-wraps every bsn under the new active key id and each decrypts to its plaintext)}

#### Scenario: A value not yet re-wrapped still opens
- **GIVEN** a rotated key ring and a value still under the previous key
- **WHEN** an authorised reader reads it
- **THEN** it decrypts with the key its envelope names
- @e2e exclude {a read path with no screen of its own; asserted by phpunit:Service\FieldEncryptionKeyRotationTest::testAValueUnderThePreviousKeyStillOpensAndRewraps (a value under the previous key decrypts with the key its envelope names)}

#### Scenario: Running the rotation again changes nothing
- **WHEN** the rotation runs again without `--new-key` after a complete run
- **THEN** it reports zero re-wrapped values
- @e2e exclude covered by tests/Unit/Command/RotateFieldEncryptionKeyCommandTest.php::testRunningAgainChangesNothing (phpunit)
