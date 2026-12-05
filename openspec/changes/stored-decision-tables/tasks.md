# Tasks: stored-decision-tables

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 6. -->

- [x] 1.1 Ship the `decision-tables` register and its import repair step (REQ-SDT-01)
- [x] 1.2 Refuse a stored table the evaluator cannot run, and a duplicate key, at save (REQ-SDT-02)
- [x] 1.3 `DecisionTableStore` resolves by key or uuid and refuses an unknown reference (REQ-SDT-03)
- [x] 1.4 The decision-table step accepts `tableRef`, exactly one of `table` and `tableRef` (REQ-SDT-04)
- [x] 1.5 Live: import the register on a running instance, store a table, run a flow step by `tableRef` (owed to the live pass)
  - Blocked on one half (5 Dec, or-11, live on Nextcloud 34 + PostgreSQL 16, OpenRegister main): the register was imported (`decision-tables`/`decision-table`), a stored table saved, a duplicate key refused 422, and a flow step by `tableRef` decided `ernstig` -> `bestuurlijke boete` and `licht` -> `waarschuwing`; an unknown `tableRef` fails the step at run. But an unknown `tableRef` is refused at save only through the objects path: the native `POST /api/flows` saves it (201), because `FlowService::save()` runs no `FlowNodePreflight`. FINDING in COORDINATOR-QUEUE.md for the flow-engine owner (draft-vs-publish refusal).
  - Second half built (5 Dec, overflow lane stackiq, decision 30 Nov 07:41Z option a): `FlowLifecycleGuard::refusePublishOnBlockingFindings()` runs the node preflight on the graph being published from `FlowVersionService::pinPublishable()` and refuses with reason `blocking-findings`; drafts stay saveable, REQ-SDT-04 reads 'at publish'. Unit: `FlowLifecycleGuardTest::testPublishingAGraphWithABlockingStepIsRefused`. Live (5 Dec, NC 34 + PostgreSQL 16, this branch): a draft naming `tableRef: nope-unknown-table` saves (201), publishing it answers 409 `blocking-findings` naming `decide (node-config-rejected)`, the draft is still there (200), and a sound flow publishes (200).
- [ ] 1.6 Point the decision-table editor at the register (follow-up)
  - Blocked (5 Dec, or-11): the only decision-table editor is dossiq's admin tab; handed to dossiq in COORDINATOR-QUEUE.md. OpenRegister and nextcloud-vue have none to point.
