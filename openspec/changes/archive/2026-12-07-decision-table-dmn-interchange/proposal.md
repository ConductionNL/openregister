# Proposal: decision-table-dmn-interchange

## Why

Ruben decided on 7 Dec 2026 to build or-flow-engine 4.4, the DMN/CMMN
interchange. OpenRegister already runs decision tables (the shared evaluator,
stored tables in the `decision-tables` register, the flow's decision-table
step) and already exchanges flows as BPMN 2.0 (`flow-bpmn-interchange`). What
is missing is the same for tables and case plans: a municipality that keeps
its rules in a DMN modeller (Camunda Modeler, Trisotech, the VNG DMN examples)
cannot bring them in, and cannot take ours out.

## What changes

- Export a stored decision table as a DMN 1.3 XML document with one
  `decision` holding one `decisionTable`.
- Import the subset of DMN 1.3 the shared evaluator can run: one decision
  table per decision, the five hit policies, unary-test input entries,
  literal output entries. Anything else is refused by name, never dropped.
- A table exported here and imported here is reproduced exactly (the same
  round-trip rule as BPMN: the table's own JSON rides in
  `extensionElements`).
- CMMN 1.1 export of a case type's plan (stages, tasks, milestones) as a
  second, later section; import of CMMN stays out of scope until a case
  modeller users actually bring is named.

Interchange only: DMN and CMMN are never an execution semantic here, exactly
as BPMN is not. The shared evaluator stays the only rule engine.

## Out of scope

- FEEL beyond the unary-test grammar the evaluator already implements
  (REQ-SDT-003). A FEEL expression it cannot parse is refused at import.
- DRGs with several decisions wired by information requirements; a file with
  more than one decision imports only when the caller names which one.
- CMMN import.
