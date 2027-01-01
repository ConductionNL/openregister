# authorization-rbac Specification

## Purpose
Who may do what on registers, schemas and objects, decided on the server. Mutations check the role-based permission, resolution fails closed, no Solr-era bypass remains on the read path, and the annotation vocabulary holds only keys the engine enforces. It also lists everything one principal can reach and revokes it in one act, puts an end date on grants to outside principals, and makes export a permission verb of its own.

## Requirements

### Requirement: Register and schema mutations enforce role-based permission

Creating, updating, or deleting a Register or a Schema SHALL enforce
`verifyRbacPermission()` for the corresponding action in addition to
`verifyOrganisationAccess()` tenant scoping. Membership of an organisation
SHALL NOT by itself grant the right to mutate that organisation's registers or
schemas; the caller SHALL also hold the role permitting the action.

#### Scenario: Org member without write role is denied

- **WHEN** an authenticated user is a member of an organisation but lacks the
  register-write role
- **AND** they attempt to create, update, or delete a register in that org
- **THEN** the operation is rejected with HTTP 403
- **AND** no register row is written
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\AuthorizationRbacScenariosTest::testAMemberWithoutTheRegisterWriteRoleIsRefusedAndNothingIsWritten with data sets create, update and delete (a non-admin member without the `editors` role gets 403 naming the action, and the database is never asked for a query builder)

#### Scenario: Role-holder succeeds

- **WHEN** an authenticated user holds the schema-write role for the organisation
- **AND** they update a schema in that org
- **THEN** the operation succeeds
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\AuthorizationRbacScenariosTest::testAMemberHoldingTheSchemaWriteRoleUpdatesASchemaInTheirOrganisation

#### Scenario: Internal bypass is explicit, not global

- **WHEN** a system/internal code path must skip RBAC (e.g. a repair/seed step)
- **THEN** it passes an explicit `_rbac: false` at the call site with a comment
- **AND** the mapper's default posture for all other callers remains RBAC-enforced
- @e2e exclude {no screen: a call-site posture of the mappers; asserted by AuthorizationRbacScenariosTest::testEveryRbacSwitchOnTheMappersDefaultsToEnforcing, testTheMutationsOfferNoRbacSwitch and testAForcedSchemaDeleteStillMeetsTheRbacGuard}

### Requirement: No dormant Solr-era RBAC bypass on the read path

Read-path RBAC on registers and schemas SHALL be enforced by default. The
previously-disabled "solr hotfix" bypass SHALL be removed, since the external
Solr backend no longer exists (ADR-007).

#### Scenario: Read RBAC is active

- **WHEN** a caller reads a register/schema via `find()` with default arguments
- **THEN** `verifyRbacPermission('read', ...)` is evaluated
- **AND** no `@todo remove this hotfix for solr` bypass remains in the mapper

### Requirement: Authorization resolution fails closed

An authorization resolver that CANNOT determine the effective permissions for a
register or schema SHALL deny access. It SHALL NOT report the failure as an
absence of rules.

"No authorization is configured" (`null` / `[]`) and "the authorization could not
be determined" are DISTINCT outcomes and SHALL NOT share a representation. The
former MAY mean open; the latter SHALL mean deny.

A resolution failure SHALL be logged at `error` level. A resolution failure
SHALL NOT be cached: a transient error SHALL NOT be frozen into a persistent
verdict.

Logging a fail-open does not satisfy this requirement. The denial is required,
not merely the diagnostic.

#### Scenario: Unresolvable authorization denies every action

- **WHEN** the register cascade cannot be resolved (mapper unavailable, register
  lookup throws)
- **THEN** every action (`read`, `create`, `update`, `delete`, `list`) is DENIED
- **AND** the failure is logged at `error` level
- **AND** the RBAC SQL filter is clamped to the impossible predicate rather than
  bypassed
- @e2e exclude {no screen: an authorization lookup that fails cannot be provoked from a page; asserted by PermissionHandlerFailClosedTest::testUnresolvableAuthorizationDeniesEveryAction, PermissionHandlerFailClosedTest::testUnresolvableAuthorizationIsLogged and MagicRbacHandlerApplyFiltersGoldenTest::testWebRequestsAndUnresolvableAuthorizationMatchGolden}

#### Scenario: A resolution failure is not cached as an answer

- **WHEN** an authorization resolution fails for a register
- **AND** a later resolution in the same request would succeed
- **THEN** the resolver re-resolves rather than replaying the failure
- **AND** the register's real rules are honoured
- @e2e exclude {no screen: an authorization lookup that fails cannot be provoked from a page; asserted by PermissionHandlerFailClosedTest::testResolutionFailureIsNotCachedAsAnAnswer}

#### Scenario: A schema with no register remains open

- **WHEN** a schema legitimately belongs to no register
- **THEN** authorization resolves to "none configured"
- **AND** the schema is NOT denied by the fail-closed path
- @e2e exclude {no screen: a schema outside every register has no object page; asserted by MagicRbacHandlerRegisterCascadeBypassTest::testHasPermissionWithNoBlockAnywhereStaysOpen}

### Requirement: Declared seed data is planted

Seed objects declared by a register descriptor SHALL be planted by an engine.
The canonical, engine-backed seed location is `components.objects` (or top-level
`objects`), consumed by the configuration importer.

A register SHALL NOT declare seed data in a location no engine reads.

#### Scenario: MDM trust rules are planted

- **WHEN** the trust-configuration register is imported
- **THEN** its 6 trust rules are declared at `components.objects`
- **AND** each carries an `@self` identity (`register`, `schema`, `slug`) that
  resolves against the descriptor's own declarations
- **AND** the importer plants them
- @e2e exclude {no screen: install-time repair step; asserted by TrustConfigurationSeedLocationTest::testTrustRulesAreDeclaredWhereTheImporterReadsThem and TrustConfigurationSeedLocationTest::testEverySeedObjectCarriesResolvableSelfIdentity}

### Requirement: The annotation vocabulary contains only engine-backed keys

`ANNOTATION_VOCABULARY` is the registry of supported declarative dialects. A key
in the vocabulary is a promise that an engine consumes it.

An `x-openregister-*` key SHALL be in the vocabulary IF AND ONLY IF an engine
reads it. Round-tripping through the configuration column SHALL NOT be treated
as evidence that a capability works — "not dropped" is not "consumed".

- A key in the vocabulary with NO engine is a phantom: it persists, looks
  supported to every app that declares it, and no-ops forever. It SHALL be
  removed so declaring it fails loudly via the dropped-key warning.
- A key an engine READS but the vocabulary omits is silently dropped: the engine
  never receives its input. It SHALL be added.

#### Scenario: An engine-read key reaches its engine

- **WHEN** a schema declares `x-openregister-processing` with `logReads: true`
- **THEN** the key survives the `setConfiguration()` round-trip
- **AND** the value read by `ProcessingLogService::ANNOTATION_KEY` is the value
  declared
- **AND** per-schema AVG read-logging can be enabled
- @e2e exclude {no screen: schema annotation round trip inside the Schema entity; asserted by SchemaAnnotationVocabularyTest::testProcessingAnnotationSurvivesRoundTripAndReachesItsEngine}

#### Scenario: An engine-less key is rejected loudly

- **WHEN** a schema declares `x-openregister-seed`, which no engine reads
- **THEN** the key is dropped from the configuration
- **AND** the key is recorded in the dropped-key buffer so the declaration is
  reported rather than silently accepted
- @e2e exclude {no screen: schema annotation handling inside the Schema entity; asserted by SchemaAnnotationVocabularyTest::testSeedAnnotationIsDroppedLoudlyBecauseItHasNoEngine}

### Requirement: Everything one principal can reach is listed and revoked in one act (REQ-DSR-004)

The system SHALL list everything a principal can reach, resolved from the
permission resolver rather than by walking surfaces, and SHALL show that
list before anything is removed. An authorised administrator SHALL be able
to revoke all of it in one act, which SHALL be recorded naming every grant
it removed.

#### Scenario: uitdiensttreding is one act

- **GIVEN** a principal holding grants from four sources
- **WHEN** an administrator opens the reach listing
- **THEN** all four are listed with where each comes from

#### Scenario: the revocation is recorded in full

- **GIVEN** that listing
- **WHEN** the administrator revokes everything
- **THEN** each grant is removed and one audit entry names all of them
- @e2e exclude covered by tests/Unit/Service/Rbac/ReachRevocationServiceTest.php::testTheRevocationIsRecordedInFull (phpunit)

### Requirement: A grant to a principal outside the organisation carries an end date (REQ-DSR-005)

A grant to a principal outside the organisation SHALL carry an end date,
and SHALL be refused without one. The holder SHALL be warned before it
lapses. When it lapses, what the principal created SHALL stay with the
organisation and SHALL stay attributed.

#### Scenario: a temporary adviser stays temporary

- **GIVEN** a grant to an external principal with no end date
- **WHEN** it is created
- **THEN** it is refused, naming the requirement
- @e2e exclude covered by tests/Unit/Service/Rbac/ExternalGrantGuardTest.php::testATemporaryAdviserStaysTemporary (phpunit)

#### Scenario: the work survives the access

- **GIVEN** an external grant that lapses
- **WHEN** the objects they wrote on are read
- **THEN** their contributions are present and attributed, and they can no longer reach them
- @e2e exclude {timing: the grant lapses when the clock passes its end date, which a page cannot advance; asserted in tests/Unit/Service/Rbac/ExternalGrantGuardTest.php::testTheWorkSurvivesTheAccess}

### Requirement: Export is its own permission verb (REQ-EXP-001)

The authorization layer SHALL carry an `export` verb, evaluated
independently of `read`. Every export path, the API included, SHALL check
it, and a refusal SHALL name the verb. A principal MAY hold `read` without
`export`. On upgrade the verb SHALL default to granted wherever `read` is
granted, so that no existing instance loses a working export silently.

#### Scenario: a reader who may not take the data

- **GIVEN** a principal holding read but not export on a register
- **WHEN** they export the list
- **THEN** the request is refused, naming the export verb
- @e2e exclude covered by tests/Unit/Service/Export/ExportRightServiceTest.php::testAReaderWhoMayNotTakeTheDataIsRefused (phpunit)

#### Scenario: the API is gated too

- **GIVEN** the same principal and a token that carries their rights
- **WHEN** the export endpoint is called
- **THEN** it is refused the same way
- @e2e exclude covered by tests/Unit/Controller/ExportProfilesControllerTest.php::testTheApiIsGatedToo (phpunit)

#### Scenario: an upgraded instance keeps working

- **GIVEN** an instance upgraded from before this change
- **WHEN** a principal who could export before exports
- **THEN** it succeeds
- @e2e exclude {migration rule: the upgrade path from an instance older than this change cannot be reproduced on a fresh test instance}

### Requirement: The owner sentinel limits an action to the record's owner

An `authorization.<action>` list MAY contain `@creator`. It SHALL NOT be read
as a group id. When it is the only entry, the action SHALL be admitted for the
object's owner only, in list queries, single reads and writes alike. The
stored authorization block SHALL NOT be rewritten.

#### Scenario: each user sees only the records they created

- **GIVEN** a schema `verzoek` whose authorization block has `read: ["@creator"]`, and users Anna and Bram who each created one `verzoek`
- **WHEN** Anna lists `GET /api/objects/{register}/verzoek`
- **THEN** the list holds Anna's record and not Bram's
- **AND** `GET` on Bram's record answers 403 or 404 for Anna, as any unreadable object does

### Requirement: A condition scope admits rows whose field matches

An authorization block MAY carry `conditions.<action>` with
`{ field, operator: "equals", value }`. OpenRegister SHALL admit signed-in
users for that action on rows whose `field` equals `value`, where the value
`@user.uid` means the caller's user id.

#### Scenario: a team lead sees the records of their own department

- **GIVEN** a schema `melding` with `conditions.read: { "field": "behandelaar", "operator": "equals", "value": "@user.uid" }`
- **WHEN** user Carla lists `GET /api/objects/{register}/melding`
- **THEN** the list holds exactly the meldingen whose `behandelaar` is `carla`
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

### Requirement: The capabilities document states the enforced scope kinds

OpenRegister SHALL publish `openregister.authorization.scopes` in the
Nextcloud capabilities document, listing `group`, `creator` and `condition`,
only in a build that enforces all three.

#### Scenario: buildiq's designer offers the own-records option

- **GIVEN** an instance with this change
- **WHEN** buildiq reads `GET /ocs/v2.php/cloud/capabilities`
- **THEN** `openregister.authorization.scopes` lists `group`, `creator` and `condition`
- **AND** buildiq's access editor offers "only their own records" and a condition
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

### Requirement: An export about one object evaluates row grants against it (REQ-EXP-002)

An export path that exports what belongs to one named object (a project, a
case) MAY name that object when it asks the export gate. The gate SHALL then
evaluate a grant with a `match` condition against that object, with the
object's owner as the record owner. An export that names no object SHALL be
decided as before: a grant with a `match` condition cannot be decided without
the row and SHALL NOT admit it, except for a list export whose rows are read
with the caller's read grant (REQ-EXP-003).

#### Scenario: a project manager exports their own project

- **GIVEN** a schema whose `read` grant is `{"group": "authenticated", "match": {"managers": {"$contains": "$userId"}}}` and no `export` grant
- **AND** a project object whose `managers` contains the caller
- **WHEN** the caller's export asks the gate about that schema naming the project
- **THEN** the gate allows it
- @e2e exclude {no screen in openregister: only consumer apps pass an object to ExportGate; asserted by ExportRightServiceTest::testARowGrantIsEvaluatedAgainstTheNamedObject and ExportGateTest::testTheNamedObjectReachesTheRightService}

#### Scenario: a schema-level export still needs an unconditional grant

- **GIVEN** the same schema and caller
- **WHEN** an export that does not read its rows as the caller (a scheduled run) asks the gate about the schema without naming an object
- **THEN** the gate refuses with rule `export-right-missing`
- @e2e exclude {no screen in openregister: only consumer apps call ExportGate; asserted by ExportRightServiceTest::testARowGrantIsEvaluatedAgainstTheNamedObject}

### Requirement: A list export by a row-grant holder exports only the rows the grant selects (REQ-EXP-003)

When a schema declares no `export` grant, so the export verb falls back to `read`,
an export that names no object SHALL be allowed for a caller who holds a `read`
grant with a `match` condition, and the exported rows SHALL be read with the same
row condition applied, so the file holds only rows the caller can read. When the
schema declares an `export` grant whose only entries for the caller carry a
`match` condition, an export that names no object SHALL still be refused with
rule `export-right-missing`.

#### Scenario: an employee exports their own expense claims

- **GIVEN** a schema whose `read` grant includes `{"group": "authenticated", "match": {"userId": "$userId"}}` and no `export` grant
- **AND** two objects whose `userId` is the caller and one whose `userId` is someone else
- **WHEN** the caller exports the schema's list as CSV
- **THEN** the export is not refused
- **AND** the file holds the caller's two objects and not the third

#### Scenario: a declared conditional export grant still refuses a list export

- **GIVEN** a schema whose `export` grant is only `{"group": "authenticated", "match": {"userId": "$userId"}}`
- **WHEN** the caller exports the schema's list without naming an object
- **THEN** the export is refused with rule `export-right-missing`
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Export\ExportRightServiceFilteredListTest::testADeclaredExportKeyWithOnlyARowGrantStillRefuses

#### Scenario: a caller outside every grant is refused

- **GIVEN** a schema with no `export` grant whose `read` grants do not name any group the caller is in
- **WHEN** the caller exports the schema's list
- **THEN** the export is refused with rule `export-right-missing`
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Export\ExportRightServiceFilteredListTest::testACallerOutsideEveryGrantsGroupIsRefused
