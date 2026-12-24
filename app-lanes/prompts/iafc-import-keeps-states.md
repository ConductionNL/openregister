# Lane iafc-import-keeps-states: an imported leave request keeps its state, and gets no invented approval (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. Repos: openregister and humaniq; PRs to their working branches. Merge order: openregister first, then humaniq.

## Found by the local Tempo leave run (WP7, 22 Dec)
Ruben decided synced Tempo leave is APPROVED, including the requests the old load stored as draft. The package writes `status: approved` with `lifecycle: import`.
1. **New requests still land as draft.** humaniq's `LeaveRequestProcessStampListener` forces draft on create unless `HistoricImportScope` sees OpenRegister's `LifecycleStatesQueryInterface::isKeepingStates()`. That contract is openregister PR **#16508** (`feature/keeping-states-query`, open since 20 Dec, CI shows a phpstan red).
2. **Updated requests are stamped as if approved now:** `approvedBy: admin`, `approvedAt: <now>`, plus a `decisions` entry `{step: manager, by: admin, decision: approved}`. Historic leave then reads as "admin approved it today". **Coordinator decision:** an import never invents an approval. Under keepingStates (`lifecycle: import`) humaniq moves the state but does NOT stamp `approvedBy`/`approvedAt` and does NOT add a decision as the acting user. If a record is wanted, add one decision marked `source: import` (no person, the import time as `at`), and say so in the spec.

## Build
1. **openregister #16508:** merge main in; fix its phpstan red if it is its own (check whether it is inherited); keep its scope (a read-only kernel contract, bound). Make it ready for the coordinator to merge.
2. **humaniq:** with #16508's contract, skip the draft stamp on create AND skip the approver/decision stamps on an import move. Tests:
   - an imported create keeps `approved`;
   - an imported update to `approved` leaves approvedBy/approvedAt null (or the documented `source: import` decision);
   - a normal UI approval still stamps as before.
3. **A one-off repair** (dry run first, then apply) for the requests the local run already stamped. It clears `approvedBy`/`approvedAt` and the admin decision ONLY where the decision was added by a `lifecycle: import` write. Identify those safely (for example the run uuid in the audit trail, or `approvedAt` equal to a flow run's time plus `by: admin`); never touch a real human approval. If they can't be identified safely, list them for a human instead.

When the PRs are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-import-keeps-states`, say finished.
