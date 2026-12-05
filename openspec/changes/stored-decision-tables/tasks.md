# Tasks: stored-decision-tables

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 6. -->

- [x] 1.1 Ship the `decision-tables` register and its import repair step (REQ-SDT-01)
- [x] 1.2 Refuse a stored table the evaluator cannot run, and a duplicate key, at save (REQ-SDT-02)
- [x] 1.3 `DecisionTableStore` resolves by key or uuid and refuses an unknown reference (REQ-SDT-03)
- [x] 1.4 The decision-table step accepts `tableRef`, exactly one of `table` and `tableRef` (REQ-SDT-04)
- [ ] 1.5 Live: import the register on a running instance, store a table, run a flow step by `tableRef` (owed to the live pass)
  - Blocked on one half (5 Dec, or-11, live on Nextcloud 34 + PostgreSQL 16, OpenRegister main): the register was imported (`decision-tables`/`decision-table`), a stored table saved, a duplicate key refused 422, and a flow step by `tableRef` decided `ernstig` -> `bestuurlijke boete` and `licht` -> `waarschuwing`; an unknown `tableRef` fails the step at run. But an unknown `tableRef` is refused at save only through the objects path: the native `POST /api/flows` saves it (201), because `FlowService::save()` runs no `FlowNodePreflight`. FINDING in COORDINATOR-QUEUE.md for the flow-engine owner (draft-vs-publish refusal).
- [x] 1.6 Point the decision-table editor at the register (follow-up)
  - Done in dossiq (dossiq-3, 5 Dec, read on dossiq development a5b47ca6): dossiq's admin tab no longer edits tables. Its "Decision tables (DMN)" section (`src/views/settings/AdminRoot.vue`, `section-dmn`) says the tables live in OpenRegister's `decision-tables` register under keys that start with `dossiq.`, and sends the reader to OpenRegister to read or change one. dossiq reads and writes them only through `OCA\Dossiq\Service\Dmn\StoredDecisionTables`, which resolves this register's `DecisionTableStore` (register `decision-tables`, schema `decision-table`). OpenRegister and nextcloud-vue have no other editor to point.
