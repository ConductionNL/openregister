---
status: in-progress
---

# import-resilient-per-entity-and-no-user-context Specification

**OpenSpec changes**
- `config-import-seed-objects` (active) — makes a top-level `objects` array an accepted seed-object source in `importFromJson()`, folded into the existing `components.objects` loop and imported idempotently by `@self` identity. Fixes app seed objects authored at the top level (e.g. shillinq's 78) importing as 0. OR-side only; no app change required.

## Purpose
Makes configuration import resilient by wrapping each register, object, and seed-data entity in its own try/catch so a single failure is logged, counted, and skipped instead of aborting the whole import. Returns a `skipped` map of per-entity-kind counters for callers and tests to assert against. When no user session exists (the `occ`/installer/cron path), resolves a fallback admin acting user so folder and object operations succeed, without overriding a real session user when one is present.

## Requirements

### Requirement: Per-register import resilience
The register import loop in `importFromJson()` SHALL wrap each register in its own try/catch. When `importRegister()` throws for one register, the handler SHALL log a WARNING carrying the register slug and the failure reason, increment a skipped-register counter in the returned result, and CONTINUE with the remaining registers, mappings, objects and seed data. A single failing register SHALL NOT abort the import of sibling registers or of any later import phase.

#### Scenario: One bad register does not abort sibling registers or schemas
- **GIVEN** a configuration whose `components.registers` contains one register that fails to persist and one that is valid
- **WHEN** `importFromJson()` runs
- **THEN** the valid register SHALL be created and present in `result['registers']`
- **AND** the failing register SHALL be skipped with a logged WARNING naming its slug and reason
- **AND** `result['skipped']['registers']` SHALL be incremented by one
- **AND** all schemas in the same configuration SHALL still be created
- @e2e exclude {no screen: per-register try/catch in ImportHandler::importFromJson() runs at app install/repair/occ and the ImportConfiguration modal renders no skipped counters; asserted by ImportHandlerResilienceTest::testOneBadRegisterDoesNotAbortSiblingRegisterOrSchemas}

### Requirement: Per-object import resilience for the main object loop
The main object loop in `importFromJson()` (covering both `components.objects` and the merged top-level `objects` array) SHALL wrap each object's resolve/search/save sequence in its own try/catch. When an object fails validation or persistence (e.g. a missing required property such as `name`), the handler SHALL log a WARNING carrying the object slug and reason, increment a skipped-object counter, and CONTINUE with the remaining objects. A single failing object SHALL NOT abort sibling object imports nor the overall app import. Objects lacking an `@self.slug` SHALL continue to be skipped by the existing slug guard, identically for both the `components.objects` and top-level sources.

#### Scenario: A name-missing object is skipped, not fatal
- **GIVEN** a configuration whose object source (`components.objects` or top-level `objects`) includes one object missing a required property and one valid object
- **WHEN** `importFromJson()` runs
- **THEN** the valid object SHALL be saved and present in `result['objects']`
- **AND** the failing object SHALL be skipped with a logged WARNING (not re-thrown)
- **AND** `result['skipped']['objects']` SHALL be incremented by one
- **AND** the import SHALL complete and return a result rather than throwing
- @e2e exclude {no screen: the per-object try/catch in ImportHandler::importFromJson() and result['skipped'] are never rendered by any page; asserted by ImportHandlerResilienceTest::testNameMissingObjectIsSkippedNotFatal and ImportHandlerTopLevelObjectsTest::testAFailingTopLevelSeedIsSkippedNotFatal}

#### Scenario: A slug-less top-level seed object is skipped
- **GIVEN** a top-level `objects` array containing one entry whose `@self` has no `slug` and one valid slugged entry
- **WHEN** `importFromJson()` runs
- **THEN** the slug-less entry SHALL be skipped by the existing slug guard
- **AND** the valid slugged entry SHALL be imported
- @e2e exclude {no screen: the slug guard on the top-level objects array in ImportHandler::importFromJson() is app-import internals with no UI; asserted by ImportHandlerTopLevelObjectsTest::testASluglessTopLevelSeedIsSkipped}

### Requirement: Seed-data import resilience
The `importSeedData()` invocation in `importFromJson()` SHALL be wrapped so a throw inside seed-data import never aborts the already-completed register/schema/object import. Inside `importSeedData()`, the per-schema preamble (target-register/schema resolution) SHALL be wrapped per `$schemaSlug` so one unresolvable or invalid schema slug skips only that schema's seed objects with a logged WARNING and continues. The existing per-object try/catch inside the seed loop SHALL be preserved.

#### Scenario: A bad seed schema slug skips only that schema's objects
- **GIVEN** seed data whose `x-openregister.seedData.objects` references one schema slug that cannot be resolved and one that can
- **WHEN** `importSeedData()` runs
- **THEN** seed objects for the resolvable schema SHALL still be imported
- **AND** the unresolvable schema's seed objects SHALL be skipped with a logged WARNING
- **AND** the overall import SHALL not throw
- @e2e exclude a seed import with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Configuration\ImportHandlerSeedDataGoldenTest::testSeedDataMatchesGolden (the corpus seeds an 'unknown' schema next to resolvable ones; the golden records its warning and the other schemas' objects; seen red with the unresolvable schema rethrown)

### Requirement: No-user-context acting-user fallback
When `IUserSession::getUser()` is null at import time (the `occ`/installer/cron path), the handler SHALL resolve a fallback system acting user — the first member of the `admin` group via `IGroupManager`, otherwise the first enabled user via `IUserManager` — and forward it as the explicit `currentUser` argument to `saveObject()` so folder/object operations that require an acting user succeed. When a real user session IS present, the handler SHALL NOT change behaviour (it MUST NOT override the session user). When no fallback user is resolvable, the handler SHALL log a WARNING and skip only the user-dependent operation, never the whole import.

#### Scenario: Import under no user session still creates registers and schemas
- **GIVEN** an import invoked with no logged-in user (e.g. `occ upgrade` repair step)
- **WHEN** `importFromJson()` runs against a configuration with registers, schemas and seed objects
- **THEN** all registers and schemas SHALL be created
- **AND** object/folder operations SHALL resolve a fallback admin acting user instead of failing default-deny
- **AND** if no admin is resolvable, only the folder-dependent operation SHALL be skipped with a WARNING while registers and schemas are still created
- @e2e exclude {no screen: the no-session path is occ/installer/cron where ImportHandler::resolveActingUser() picks the fallback admin, no browser session exists by definition; asserted by ImportHandlerResilienceTest::testImportUnderNoUserSessionStillCreatesRegistersAndSchemas and ImportHandlerActingUserAccessGoldenTest::testNobodyActsWhenNoUserIsResolvable}

#### Scenario: Real user session is not overridden
- **GIVEN** an import invoked within an authenticated HTTP request with a real session user
- **WHEN** the handler resolves the acting user for `saveObject()`
- **THEN** the session user SHALL be used and the admin-fallback resolution SHALL NOT run
- @e2e exclude {no screen: ImportHandler::resolveActingUser() choosing the session user is an internal seam with no visible output; asserted by ImportHandlerActingUserAccessGoldenTest::testASessionUserAlwaysActs}

### Requirement: Skipped-entity observability
The result returned by `importFromJson()` (and surfaced through `importFromApp()`) SHALL include a `skipped` map with integer counters per entity kind (`registers`, `objects`, `mappings`, `seedObjects`) so callers, migrations and tests can assert how many entities were skipped. Counters SHALL default to zero and only increment when an entity is skipped due to a caught failure.

#### Scenario: Result reports skip counters
- **GIVEN** a configuration that produces at least one skipped register and one skipped object
- **WHEN** `importFromJson()` returns
- **THEN** `result['skipped']['registers']` and `result['skipped']['objects']` SHALL each be at least one
- **AND** entity kinds with no skips SHALL report zero
- @e2e exclude an import result with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Configuration\ImportHandlerResilienceTest::testOneBadRegisterDoesNotAbortSiblingRegisterOrSchemas and ::testNameMissingObjectIsSkippedNotFatal (one skipped register and one skipped object are counted, the other kinds report zero; seen red with the register skip counter removed)

### Requirement: Seed-data `$ref` properties MUST resolve to the target UUID, not the raw seed slug
`ImportHandler::importSeedDataObjects()` MUST resolve a seed object's `$ref` property value (scalar
or array) authored as a slug to the target object's UUID before persisting, looking first in the
objects imported in the current run and then in the database, scoped to the target schema. An
unresolvable value MUST be kept as authored with a warning naming the property and the slug, and
MUST NOT abort the seed object's import.

#### Scenario: A seed object's $ref slug resolves to a UUID
- **GIVEN** seed data for schema `motie` includes an object with property `amends: "motie-duurzaamheid-2025"`
  (a slug, not a UUID), and a seed object with that slug was already imported earlier in the same run
- **WHEN** the referencing seed object is imported
- **THEN** the persisted `amends` value MUST be the earlier-imported object's UUID, not the raw slug
- @e2e exclude {no screen: seed-data $ref slug-to-UUID resolution in ImportHandler seed import runs at app install/repair with no UI; asserted by ImportHandlerSeedReferencesTest::testAnInRunSlugResolvesAndAnUnknownOneIsKept and ImportHandlerSeedReferencesTest::testASlugNotSeededInThisPassIsLookedUpInTheRegister}

#### Scenario: An unresolvable $ref slug is left as-authored with a warning
- **GIVEN** a seed object's `$ref` property names a slug that does not resolve to any object imported
  in this run or found in the database
- **WHEN** the seed object is imported
- **THEN** the import MUST continue with the raw slug value persisted as-authored
- **AND** a warning MUST be logged naming the property and the unresolved slug
- @e2e exclude {no screen: the unresolved-$ref warning is a server log from ImportHandler seed import that no page shows; asserted by ImportHandlerSeedReferencesTest::testAnInRunSlugResolvesAndAnUnknownOneIsKept}

#### Scenario: An already-resolved UUID value is left unchanged
- **GIVEN** a seed object's `$ref` property value is already a valid UUID (not a slug)
- **WHEN** the seed object is imported
- **THEN** the value MUST be persisted unchanged, with no resolution lookup performed
- @e2e exclude {no screen: UUID pass-through in ImportHandler seed $ref resolution happens at app install with no UI; asserted by ImportHandlerSeedReferencesTest::testAUuidIsStoredAsItIs}

### Requirement: Top-level objects array is an accepted seed-object source
`importFromJson()` SHALL treat a configuration's top-level `objects` array as a valid seed-object source, folding its entries into the same object-import loop that processes `components.objects`, so seed objects authored at the top level import identically to those nested under `components.objects`. The merge SHALL preserve `components.objects` entries and append top-level entries, de-duplicating by `@self` identity (slug within (register, schema), with `@self.id`/uuid fallback) so an object declared in both keys is imported once. `components.objects` SHALL remain the canonical export location; this requirement only adds the top-level array as an accepted equivalent on the import (including the app-init/forced) path. No app-side change to `loadConfiguration`/`importFromApp` SHALL be required for top-level seed objects to import.

#### Scenario: Top-level seed objects materialise after a forced app import
- **GIVEN** a register configuration with schemas and registers, and a **top-level `objects`** array whose entries each carry `@self` with `register`, `schema`, and `slug`
- **AND** no `components.objects` key is present
- **WHEN** the app triggers `importFromApp()` with `force: true` (the `loadConfiguration` path)
- **THEN** each top-level seed object MUST be persisted via `saveObject()`
- **AND** the saved objects MUST appear in `result['objects']`
- **AND** the schemas and registers MUST still import unchanged
- @e2e exclude {no screen: forced app import (loadConfiguration -> importFromApp -> importFromJson force) runs at app init with no page; asserted by ImportHandlerTopLevelObjectsTest::testTopLevelSeedObjectsMaterialise and ImportHandlerTopLevelObjectsTest::testTopLevelSeedIsSavedWithResolvedIds}

#### Scenario: Re-import of top-level seed objects is idempotent
- **GIVEN** a top-level `objects` seed array that has already been imported once
- **WHEN** the same configuration is imported a second time at the same object version
- **THEN** each seed object MUST be matched to its existing object by `@self` slug within (register, schema) (or `@self.id`/uuid)
- **AND** no duplicate object MUST be created
- **AND** an unchanged-version object MUST be skipped rather than re-created
- @e2e exclude {no screen: @self-identity matching on re-import in ImportHandler::importFromJson() is app-init internals with no UI; asserted by ImportHandlerTopLevelObjectsTest::testReimportAtTheSameVersionCreatesNoDuplicate}

#### Scenario: Both components.objects and a top-level objects array are merged once
- **GIVEN** a configuration that declares the SAME logical seed object in both `components.objects` and the top-level `objects` array
- **WHEN** `importFromJson()` runs
- **THEN** the object MUST be imported exactly once (the duplicate collapses by `@self` identity)
- **AND** objects unique to either key MUST each import
- @e2e exclude {no screen: merging components.objects with the top-level objects array in ImportHandler::importFromJson() has no UI; asserted by ImportHandlerTopLevelObjectsTest::testASeedInBothKeysImportsOnce and ImportHandlerTopLevelObjectsTest::testASeedIdIsItsIdentity}
