# Tasks: decision-table-dmn-interchange

From or-flow-engine 4.4 (Ruben, 7 Dec 2026: BUILD the DMN/CMMN interchange).

## 1. DMN export

- [x] 1.1 `DmnExport`: a stored table to DMN 1.3 XML, one decision, one decision table, the table's JSON in `extensionElements`
  > 7 Dec 2026 (integriq-p1): `lib/Service/Dmn/Interchange/DmnExport.php`, pure (DOMDocument), FEEL literals for outputs, `-` for an empty unary test, `outputValues` from a column's `values`. PHPUnit `DmnExportTest` 11/11, phpcs and phpstan clean.
- [x] 1.2 `GET /api/decision-tables/{id}/dmn`, read access only
  > 7 Dec 2026 (integriq-p1): `DecisionTableInterchangeController::exportDmn`, the table found with the caller's RBAC and multitenancy (`DecisionTableStore::findReadable`, no validation: an export copies what is stored); 404 for a table out of reach, 409 for two readable tables with one key, the file named by the key made safe. PHPUnit: controller 4, store +5; phpcs, phpmd, phpstan clean; route and component gates green on the new files.
- [x] 1.3 Unit tests: every hit policy, typed inputs and outputs, the output validates against the OMG DMN 1.3 XSD
  > 7 Dec 2026: every hit policy, typed columns, child order and the round-trip copy (`DmnExportTest`); `DmnExportSchemaTest` validates seven exports (five hit policies, no rules, a key starting with a digit) against the OMG DMN 1.3 set vendored in `tests/Unit/Service/Dmn/Interchange/schema/` (from camunda-dmn-model 7.22.0, sums pinned; omg.org is unreachable from the sandbox). A hand-broken hitPolicy is refused by the schema.

## 2. DMN import

- [x] 2.1 `DmnImport` with `DmnMappingReport`: the subset in design.md, every other element refused by name; no network, no external entities
  > 7 Dec 2026 (integriq-p1): `lib/Service/Dmn/Interchange/` `DmnImport`, `DmnImportColumns`, `DmnDecisionChoice`, `DmnRoundTripCopy`, `DmnElements`, `DmnMappingReport`. A DOCTYPE is refused before parsing, `LIBXML_NONET`; DMNDI is skipped with a note; inputData, requirements, annotation columns, input values, default outputs, RULE ORDER/OUTPUT ORDER and aggregation are refused by name. The round-trip copy wins only while the decision still matches it (exclusive C14N of the re-exported copy); a table edited elsewhere is read from its elements with a note. Found while building: the evaluator reads a set as `in (a, b)` and would read DMN's `"NL","BE"` as one quoted value matching nothing, so import turns a list of values into `in (...)` and refuses a list of tests; export writes `in (...)` as the DMN list.
- [x] 2.2 The result passes through `DecisionTableValidator`, so import refuses exactly what save refuses
  > Every validator problem is a refusal on `decisionTable`; tested with a table without rules and an input the grammar cannot run.
- [x] 2.3 `POST /api/decision-tables/import/dmn`, create access in the `decision-tables` register
  > 7 Dec 2026 (integriq-p1): `DecisionTableInterchangeController::importDmn` (`xml`, a `file` upload or the raw body; `decision` for a file with several). 201 with uuid, table and report; 422 with the report when anything was refused, nothing stored; 409 when a table the caller can read has the key; 403 when the register refuses the write (`DecisionTableStore::createAsCaller`, RBAC and multitenancy on). Controller tests 8.
- [x] 2.4 Unit tests: a round trip export then import reproduces the table exactly; a Camunda Modeler file without our extension imports; FEEL the evaluator cannot run is refused with the rule and column named; a file with two decisions needs a named decision
  > `DmnImportTest` (22): round trip of nine tables (every hit policy, every column type, lists as outputs, a set of values), a Camunda Modeler 5.28 file (fixture) that imports and then decides as drawn, FEEL outputs refused with rule and column, two decisions, DOCTYPE, foreign constructs, a stale copy, FEEL literals.

## 3. CMMN export

- [x] 3.1 A case type's plan (stages, tasks, milestones) to CMMN 1.1 XML, `GET /api/case-types/{id}/cmmn`
  > 7 Dec 2026 (integriq-p1): `GET /api/cases/{objectUuid}/cmmn` (`CaseCmmnController`, `lib/Service/Case/Interchange/CmmnExport.php`). OpenRegister has no case-type entity; a plan is anchored to an object, so the route is keyed by it and reads the plan as `GET /api/cases/{objectUuid}` does. Spec amended to that (REQ-DMNX-003) and the flow-cases requirement that forbade any CMMN serialisation MODIFIED to allow this one export, per Ruben's BUILD decision; `CaseControllerTest::testCmmnIsExportOnly` replaces `testNoCmmnEndpointExists`. DECISION (lane) in COORDINATOR-QUEUE.
- [x] 3.2 Unit tests: the output validates against the OMG CMMN 1.1 XSD
  > `CmmnExportTest` (6): a stage with two tasks and a milestone plus a discretionary and a repeatable item, and an empty plan, validate against the OMG CMMN 1.1 set vendored in `tests/Unit/Service/Case/Interchange/schema/` (camunda-cmmn-model 7.22.0, sums pinned); structure, planning table, rules, every definitionRef resolves, criteria in extensionElements. `CaseCmmnControllerTest` (4).

## 4. Prove it

- [x] 4.1 E2E: export a table, import it into a fresh register, the flow decision-table step gives the same answer for the same item
  > Live, 7 Dec 2026, Nextcloud 34 (stable34) + PostgreSQL 16 + OpenRegister main 66623128. A FIRST table (`in ("NL", "BE")` sets, numeric ranges, a catch-all) on a flow's decision-table step by `tableRef`, run synchronously over four stored parcels: PostNL, DHL, DPD, UPS. Exported (200, `application/xml`), the table deleted (export then 404), the file imported into the emptied register (201, empty report; a second import 409), the same flow over the same parcels: the same four answers. Second pass: the export with OpenRegister's `extensionElements` stripped and a new decision id, as a modeler edit leaves it, imported as its own table (201, DMN elements read): the same four carriers.
  > Found and fixed on the way: the import answered 500. `createAsCaller` passed the register and schema in `@self`, which `saveObject()` does not read, so the cascade ran without a schema; it now saves with `ObjectSaveOptions` targeting the register. And a rule without an id was reported by its place among the matching rules (FIRST/UNIQUE/PRIORITY always `0`), not by its place in the table; three hit-policy goldens had pinned the wrong ids and now say 1, 1 and 2.
- [x] 4.2 Docs: a page under docs/features with a DMN round trip
  > `docs/features/decision-tables-dmn.md`, linked from the features README.
