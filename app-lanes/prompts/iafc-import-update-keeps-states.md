# Lane iafc-import-update-keeps-states: an import UPDATE must not invent an approval either (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. openregister and humaniq; PRs to main; openregister first.

## Found on the local :8080 (WP7) after #16508 + humaniq #1681 were deployed
1. **openregister:** under `lifecycle: import`, `keepingStates()` wraps only `ObjectWriteLifecycleImport::create()`. An UPDATE goes through `withInputs()` / `persistUpdate()` with no keepingStates scope. So humaniq's `HistoricImportScope::isActive()` is false on an update, and `LeaveRequestProcessStampListener` stamps the draft→approved edge as approvedBy=admin, approvedAt=now, plus a manager decision by admin. The coordinator decision ("an import never invents an approval") is not met for updates. Run the same keepingStates (historic import) scope around the update path of `lifecycle: import`. Test with an app-style listener that reads `isKeepingStates()` on an update.
2. **humaniq:** `LeaveImportApprovalRepair::stampDecision` compares `decision.at` to `approvedAt` as strings with `===`. The stored values differ only in format (`2026-12-22T14:31:46Z` against `2026-12-22T14:31:46+00:00`), so the repair finds nothing. Compare them as instants at second precision. Test both formats.
3. Locally, 10 leave requests now carry an invented stamp. After both PRs land, the coordinator runs the repair as a dry run (it must find exactly those 10) and applies it.
When the PRs are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-import-update-keeps-states`, say finished.
