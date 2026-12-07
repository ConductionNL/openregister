# Tasks: decision-table-dmn-interchange

From or-flow-engine 4.4 (Ruben, 7 Dec 2026: BUILD the DMN/CMMN interchange).

## 1. DMN export

- [ ] 1.1 `DmnExport`: a stored table to DMN 1.3 XML, one decision, one decision table, the table's JSON in `extensionElements`
- [ ] 1.2 `GET /api/decision-tables/{id}/dmn`, read access only
- [ ] 1.3 Unit tests: every hit policy, typed inputs and outputs, the output validates against the OMG DMN 1.3 XSD

## 2. DMN import

- [ ] 2.1 `DmnImport` with `DmnMappingReport`: the subset in design.md, every other element refused by name; no network, no external entities
- [ ] 2.2 The result passes through `DecisionTableValidator`, so import refuses exactly what save refuses
- [ ] 2.3 `POST /api/decision-tables/import/dmn`, create access in the `decision-tables` register
- [ ] 2.4 Unit tests: a round trip export then import reproduces the table exactly; a Camunda Modeler file without our extension imports; FEEL the evaluator cannot run is refused with the rule and column named; a file with two decisions needs a named decision

## 3. CMMN export

- [ ] 3.1 A case type's plan (stages, tasks, milestones) to CMMN 1.1 XML, `GET /api/case-types/{id}/cmmn`
- [ ] 3.2 Unit tests: the output validates against the OMG CMMN 1.1 XSD

## 4. Prove it

- [ ] 4.1 E2E: export a table, import it into a fresh register, the flow decision-table step gives the same answer for the same item
- [ ] 4.2 Docs: a page under docs/features with a DMN round trip
