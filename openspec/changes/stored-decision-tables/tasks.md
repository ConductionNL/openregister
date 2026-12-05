# Tasks: stored-decision-tables

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 6. -->

- [x] 1.1 Ship the `decision-tables` register and its import repair step (REQ-SDT-01)
- [x] 1.2 Refuse a stored table the evaluator cannot run, and a duplicate key, at save (REQ-SDT-02)
- [x] 1.3 `DecisionTableStore` resolves by key or uuid and refuses an unknown reference (REQ-SDT-03)
- [x] 1.4 The decision-table step accepts `tableRef`, exactly one of `table` and `tableRef` (REQ-SDT-04)
- [x] 1.5 Live: import the register on a running instance, store a table, run a flow step by `tableRef` (owed to the live pass)
  - Blocked on one half (5 Dec, or-11, live on Nextcloud 34 + PostgreSQL 16, OpenRegister main): the register was imported (`decision-tables`/`decision-table`), a stored table saved, a duplicate key refused 422, and a flow step by `tableRef` decided `ernstig` -> `bestuurlijke boete` and `licht` -> `waarschuwing`; an unknown `tableRef` fails the step at run. But an unknown `tableRef` is refused at save only through the objects path: the native `POST /api/flows` saves it (201), because `FlowService::save()` runs no `FlowNodePreflight`. FINDING in COORDINATOR-QUEUE.md for the flow-engine owner (draft-vs-publish refusal).
  - Done (5 Dec, or-11 run 12, live on Nextcloud 34 + PostgreSQL 16, OpenRegister at this branch): per the coordinator decision of 30 Nov 07:41Z the native flow API keeps a draft with an unknown `tableRef` saveable (POST /api/flows 201) and refuses its publish (POST /api/flows/{id}/publish 409, reason `blocking-findings`, naming step `decide` and "No decision table has the key or id \"nope\""); the flow stays a draft. The same graph with a sound inline table publishes (200, published). REQ-SDT-04 amended to read "at publish" for the flow API. `FlowLifecycleGuard::refusePublishOnBlockingFindings`, FlowLifecycleGuardTest 10 OK, Flow unit suite 3266 with one inherited red (HumanTaskNodesGoldenTest, red on main).
- [ ] 1.6 Point the decision-table editor at the register (follow-up)
  - Blocked (5 Dec, or-11): the only decision-table editor is dossiq's admin tab; handed to dossiq in COORDINATOR-QUEUE.md. OpenRegister and nextcloud-vue have none to point.
