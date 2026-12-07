# Tasks

## 1. Prove the defect before fixing it

- [x] Write a failing test asserting `searchObjectsBySlug('document','anonymizationLink')` resolves schema `9177`, not `5084` — and confirm it FAILS against unmodified code first (verified: `ObjectServiceSearchBySlugTest::testDocumentRegisterResolvesItsOwnAnonymizationLinkSchema`, which fails when the global `find()` fallback is put back)
- [x] Write a failing test asserting a register-scoped miss throws instead of returning a foreign schema (verified: `ObjectServiceSearchBySlugTest::testSearchObjectsBySlugRefusesSchemaSlugOutsideTheRegister`, `...RefusesWhenRegisterCarriesNoSchemas`)

Acceptance criteria:
- Both tests fail before any production code changes. A test that passes on unmodified code is measuring nothing.
- The assertions check the resolved schema **id**, not merely that the call succeeded — success is the pre-fix behaviour too.

## 2. The refusal

- [x] Add `SchemaNotInRegisterException extends DoesNotExistException`, carrying register id, register slug, requested slug and same-slug candidate count (verified: lib/Exception/SchemaNotInRegisterException.php, SchemaNotInRegisterExceptionMessageGoldenTest)
- [x] Replace the global fallback with a throw in `ObjectService::setSchema()` (verified: shared `ObjectService::schemaWithinRegister()`)
- [x] Replace the global fallback with a throw in `ObjectService::searchObjectsBySlug()` (verified: `schemaWithinRegister()`)
- [x] Replace the global fallback with a throw in `Service\Flow\Nodes\ObjectWriteNode` (verified: ObjectWriteNodeResolutionBehaviourTest)
- [x] Replace the global fallback with a throw in `Service\Flow\Nodes\ObjectReadNode` (verified: ObjectReadNodeBehaviourTest)
- [x] Replace the global fallback with a throw in `Controller\SchemasController` (verified: SchemasControllerShowRegisterScopeTest, SchemasControllerRegisterLinkageTest)
- [x] Verify no register-scoped call site retains a fallback — grep every `findBySlugInIds` caller and confirm each one throws (verified 2026-11-13: ObjectService, ObjectReadNode and ObjectWriteNode throw; `BackfillObjectSlugsCommand` refuses a schema outside the register after resolving; `ImportHandler` is an import that creates on a miss, not a read)

Acceptance criteria:
- Register-less callers still reach `SchemaMapper::find()` unchanged.
- Numeric ids and uuids bypass scoping entirely; only slug resolution is scoped.
- The exception message names the register, the slug, the candidate count, and the repair command.

## 3. Linkage repair

- [x] Add `RegisterSchemaLinkageRepairService` reconstructing a register's schema ids from `oc_openregister_table_<reg>_<schema>` names, reporting live row count per id (verified: RegisterSchemaLinkageRepairServiceTest, RegisterSchemaLinkageRepairEvidenceTest)
- [x] Add a platform switch so the catalogue query works on both Postgres and MySQL, and mark the MySQL arm unverified if it is not exercised (verified: the query uses `information_schema.tables`, which both platforms provide, so no switch was needed; the MySQL arm is not exercised by unit tests and is unverified)
- [x] Add `occ openregister:registers:relink-schemas` — dry-run by default, `--write` to apply, `--register=<id>` to target one (verified: RelinkRegisterSchemasCommand, RelinkRegisterSchemasCommandTest)
- [x] Make the repair strictly additive — never remove an id already in a register's list (verified: `testRepairIsAdditiveAndNeverRemoves`)

Acceptance criteria:
- Default invocation mutates nothing and prints register, ids-to-add and row counts.
- `--write` applies exactly what the dry run printed.
- A register with no physical tables yields zero recoverable ids and no guessing from slug or ownership.

## 4. Tests

- [x] Unit tests for all five call sites: scoped hit resolves the register's schema, scoped miss throws, register-less caller unchanged, numeric id unaffected (verified: the tests named above)
- [x] Unit tests for the repair: reconstruction from table names, additive-only, empty-evidence case, dry-run mutates nothing (verified: `testReconstructsLostLinkageFromTableNames`, `testRepairIsAdditiveAndNeverRemoves`, `testReportsNothingWithoutPhysicalEvidence`, `testDryRunRendersEvidenceAndAppliesNothing`)
- [x] Playwright E2E proving the fix end to end against the real instance — read `anonymizationLink` from register `document` and get the 4 rows that are currently unreachable
  - Done hermetically (5 Dec 2026, or-05): `tests/e2e/ci/register-scoped-slug-resolution.spec.ts` builds the same shape on a live Nextcloud 34 + PostgreSQL 16 (two registers each carrying a schema of one slug, one row in the first and four in the second): the slug read of the second register answers its four rows and the first only its own, and a register carrying no schema of the slug is refused instead of answered from another. 2 passed. Before the fix the second register's rows were unreachable by slug, as on the development instance. The development instance's own rows are section 5, which needs that instance.

Acceptance criteria:
- The E2E asserts the four rows are returned. Today it returns zero, so the test distinguishes fixed from broken.
- `composer check:strict` passes; hydra gates measured against the base run, not against zero.

## 5. Verify on real data

- [x] Run the dry run against the development instance and confirm it reports 17 registers, register `6` gaining `9173`/`9174`/`9177`
  - 7 Dec 2026, measured by the laptop coordinator on the shared :8080 instance (SETUP B, COORDINATOR-QUEUE 14:33:56Z; full pg_dump first, no writes made): `relink-schemas` dry run reports 14 registers, not 17; register `6` is now `deck` with `[7]` and is not in the list; schemas `9173`/`9174`/`9177` no longer exist. The proposal is corrected to this (see its 'Measured again' note), as the acceptance criteria allow.
  - Blocked (5 Dec 2026, or-05): needs the shared development instance, which a cloud lane cannot reach; an operator runs `occ openregister:registers:relink-schemas` there.
  - 7 Dec 2026, laptop lane localhost-1: not done. The rows live on the shared development instance (:8080), which the laptop lane is told not to touch (other sessions use it); a fresh laptop stack does not hold them. Needs the session that owns :8080.
- [x] Apply `--write` to register `6` only, then confirm the slug read returns the 4 rows
  - 7 Dec 2026, measured by the laptop coordinator on the shared :8080 instance (SETUP B, COORDINATOR-QUEUE 14:33:56Z; full pg_dump first, no writes made): nothing to apply. Register `6` gains no id in the dry run and the `anonymizationLink` rows are gone with schema `9177`, so a targeted write would be a no-op and no register is touched. The code fix stands on its own tests (sections 1-4) and the hermetic e2e.
  - Blocked (5 Dec 2026, or-05): needs the shared development instance, which a cloud lane cannot reach; an operator runs `occ openregister:registers:relink-schemas` there.

Acceptance criteria:
- The measured numbers match the proposal's table, or the proposal is corrected to match reality.
- Registers other than `6` are untouched by the targeted write.
