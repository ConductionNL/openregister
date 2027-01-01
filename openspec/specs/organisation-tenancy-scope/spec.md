# organisation-tenancy-scope Specification

## Purpose
Distinguish an organisation that is a tenant of THIS installation from one that
is a counterparty — a tenant elsewhere, reachable across the federation — and
make every tenant enumeration honour the distinction.

## Requirements

### Requirement: REQ-OTS-001 An organisation states whether it is a local tenant

`Organisation` SHALL carry `isLocalTenant`, defaulting to true, and
`remoteInstanceUrl` naming the peer instance a counterparty belongs to.

`isLocalTenant` IS an authorization and lifecycle input, unlike `type`, which
ADR-002 keeps out of that role deliberately.

#### Scenario: Existing rows keep their meaning

- **GIVEN** an organisation stored before the column existed
- **WHEN** it is read
- **THEN** it is treated as a tenant of this installation
- @e2e exclude organisation mapper and tenant-job behaviour with no screen of its own; asserted by MapperLookupsDirectTest::testLocalTenantListKeepsUnmarkedAndLocalRows and OrganisationMapperBehaviourTest::testFindLocalTenantsKeepsLocalAndUnflaggedOrganisations

#### Scenario: A counterparty carries its peer instance

- **GIVEN** an organisation marked `isLocalTenant: false` with a
  `remoteInstanceUrl`
- **WHEN** it is read back
- **THEN** both values round-trip
- @e2e exclude organisation mapper and tenant-job behaviour with no screen of its own; the fields and their types are asserted by OrganisationDefaultsGoldenTest::testFieldTypesAreRegisteredInOrder and OrganisationJsonGoldenTest; gap: no test writes a counterparty and reads both values back

### Requirement: REQ-OTS-002 Tenant enumeration excludes counterparties

`OrganisationMapper` SHALL expose `findLocalTenants()`, which returns only
organisations that are tenants of this installation, and the tenant background
jobs SHALL read through it.

A NULL `isLocalTenant` SHALL count as a tenant. The column arrives by migration,
so a plain equality filter would make every pre-existing tenant invisible to
every tenant job at once — and each would report success over an empty list.

#### Scenario: A counterparty is not a tenant

- **GIVEN** a tenant, a pre-migration row, and a counterparty, all active
- **WHEN** `findLocalTenants()` is asked for active organisations
- **THEN** the tenant and the pre-migration row are returned and the counterparty is not
- @e2e exclude organisation mapper and tenant-job behaviour with no screen of its own; asserted by OrganisationMapperBehaviourTest::testFindLocalTenantsKeepsLocalAndUnflaggedOrganisations, MapperLookupsDirectTest::testLocalTenantListKeepsUnmarkedAndLocalRows and TenantDeprovisionJobBehaviourTest::testOnlyLocalTenantsInDeprovisioningAreArchived

#### Scenario: The purge job cannot see a counterparty

- **GIVEN** the purge job
- **WHEN** it selects archived organisations
- **THEN** it reads through the tenant-scoped path, so a counterparty is never
  among the rows it permanently deletes
- @e2e exclude a background job with no screen; asserted by TenantJobsScopeTest::testPurgeReadsThroughTheTenantScopedPath

### Requirement: REQ-OTS-003 The general listing still shows counterparties

`findAll()` SHALL keep returning every organisation regardless of tenancy.

The narrowing is confined to the tenant path on purpose: an organisation list
that hid counterparties would hide the ketenpartners the federation exists to
work with.

#### Scenario: A counterparty appears in the general listing

- **GIVEN** a counterparty organisation
- **WHEN** `findAll()` is called
- **THEN** it is returned
- @e2e exclude organisation mapper and tenant-job behaviour with no screen of its own; OrganisationMapperBehaviourTest::testFindAllAndFindByNamePage asserts findAll; gap: no test puts a counterparty in that listing

### Requirement: REQ-OTS-004 Reads admit the Default Organisation's shipped configuration

An object read through the organisation filter (`ObjectService::find`, `findAll`/search, related-object
reads and native aggregations) MUST admit rows owned by the configured Default Organisation for a caller,
or code acting for an organisation, whose scope names one or more organisations, because an app's
shipped configuration is stamped with the organisation that imported it. Rows of every other
organisation MUST stay outside unless an existing tenant rule admits them. Writes MUST NOT follow this
widening: updates, bulk saves, deletes, reverts, locks, archives and freezes decide on the caller's own organisations.

#### Scenario: A case in another organisation reads its shipped case type
- **GIVEN** a case type owned by the Default Organisation
- **AND** code acting for organisation `zuiddrecht` that finds it with `_multitenancy: true`
- **WHEN** the find runs
- **THEN** the case type MUST be returned
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicOrganizationHandlerShippedConfigurationTest.php::testCodeActingForAnOrganisationReadsTheDefaultOrganisationsRows (phpunit)

#### Scenario: Another organisation's row stays hidden
- **GIVEN** an object owned by an organisation that is neither the Default Organisation nor in the caller's scope
- **WHEN** the caller searches its schema
- **THEN** the object MUST NOT be returned
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicOrganizationHandlerShippedConfigurationTest.php::testACallerOfAnotherOrganisationReadsTheDefaultOrganisationsRows (phpunit)

#### Scenario: A delete stays with the Default Organisation
- **GIVEN** a caller of organisation `zuiddrecht` with delete rights on the schema
- **WHEN** it deletes a row owned by the Default Organisation
- **THEN** the delete MUST be refused
- @e2e exclude needs a second organisation reading the Default Organisation's shipped configuration, which the test stack does not seed; asserted by phpunit:Service\ObjectServiceDeleteHonoursScopeFlagsTest::testAShippedConfigurationRowReadFromAnotherOrganisationIsNotDeleted (refused, nothing deleted)

#### Scenario: A revert or lock stays with the Default Organisation
- **GIVEN** a caller of organisation `zuiddrecht` with update rights on the schema
- **WHEN** it reverts or locks a row owned by the Default Organisation
- **THEN** the revert or lock MUST be refused and the row MUST be unchanged
- @e2e exclude needs a second organisation reading the Default Organisation's shipped configuration, which the test stack does not seed; asserted by phpunit:Service\Object\RevertHandlerWriteGuardsTest::testShippedConfigurationOfAnotherOrganisationIsNotReverted (no update, audit or event) and phpunit:Service\Object\LockHandlerUpdatePermissionTest::testShippedConfigurationOfAnotherOrganisationIsNotLocked (no lock written)

#### Scenario: An archive or freeze stays with the Default Organisation
- **GIVEN** a caller of organisation `zuiddrecht` with update rights on the schema
- **WHEN** it archives, unarchives, freezes or unfreezes a row owned by the Default Organisation
- **THEN** the call MUST be refused and the row MUST be unchanged
- @e2e exclude needs a second organisation reading the Default Organisation's shipped configuration, which the test stack does not seed; asserted by phpunit:Service\Object\ArchiveHandlerTest::testShippedConfigurationReadFromAnotherOrganisationCannotBeArchived, ::testShippedConfigurationReadFromAnotherOrganisationCannotBeUnarchived, ::testShippedConfigurationReadFromAnotherOrganisationCannotBeFrozen and ::testShippedConfigurationReadFromAnotherOrganisationCannotBeUnfrozen (refused, nothing written, the marker unchanged)

#### Scenario: No Default Organisation configured
- **GIVEN** no Default Organisation in the app configuration, or a configuration that cannot be read
- **WHEN** any read runs
- **THEN** the organisation scope MUST be what it was without this rule
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicOrganizationHandlerShippedConfigurationTest.php::testWithoutADefaultOrganisationNothingExtraIsAdmitted (phpunit)
