# Measurement: agent budget under concurrency (hermiq)

Status 14 Dec 2026 (pool cb-8): question A measured; question B and the fail-open probe NOT measured yet.
Harness: ConductionNL/hermiq branch `measure/agent-budget-concurrency`, head c483b5ce, `tests/measurement/agent-budget-concurrency/`
(not wired into any suite). Raw rows: `results-a-2026-12-14.jsonl` on that branch.

## Method
1. Nextcloud 34.0.7 on PostgreSQL 16, OpenRegister main 4a9dae9c, hermiq main 04143e1, cron mode.
2. Model provider: hermiq's own `ollama` driver pointed at a local stub; every call answers a fixed text at 100 + 50 = 150 tokens. No real model, no keys.
3. Per repetition: fresh parent agent, N target agents on its delegation allowlist, a parent Schedule as anchor, the organisation budget's token limit set to current usage + C (C = 150, one sub-task's cost). `delegation.maxParallel` and `maxFanOut` set to N.
4. `DelegationService::delegateMany()` with N parts under a pushed delegation frame; 8 `php cron.php` loops run the queued `DelegatedRunJob`s in separate processes.
5. Actual spend = stub calls x 150; recorded spend = `BudgetService::status()` tokens used, after minus before.

## Results, question A (C = 150 tokens)

| N | reps | actual spend per rep | recorded spend | ceiling | overshoot (actual / ceiling) | parts refused |
|---|---|---|---|---|---|---|
| 1 | 5 | 150, 150, 150, 150, 150 | 0, 0, 0, 0, 0 | 150 | 1.0x | 0 |
| 2 | 5 | 300, 300, 300, 300, 300 | 0, 0, 0, 0, 0 | 150 | 2.0x | 0 |
| 4 | 5 | 600, 600, 600, 600, 600 | 0, 0, 0, 0, 0 | 150 | 4.0x | 0 |
| 8 | 5 | 1200, 1200, 1200, 1200, 1200 | 0, 0, 0, 0, 0 | 150 | 8.0x | 0 |

- The budget never moved: the delegated run's audit entry (`DelegationService::writeDelegationAudit()`, action `run` on the parent's Schedule) carries no `usage`, and `BudgetService::runTokens()` counts only `changed.usage`. So delegated spend is invisible to the budget at any N, parallel or not; the gate after the runs still says not blocked.
- Positive control (same harness, one `run` audit entry with usage 100 + 50 on the same Schedule, the shape `ScheduleService::writeRunAudit()` writes): recorded 150, budget blocked. The accounting works for scheduled runs.
- Gate control: with the cap already reached (C = 0), N = 4: all 4 parts refused `delegation_budget_exhausted`, 0 model calls. The gate checks every part before any runs, so it only stops delegation once other (non-delegated) usage has reached the cap.
- N >= 2 finished in 1.2 to 3.2 s, under the 10 s grace after which the parent runs a part inline, so the parts ran in the worker processes (inferred from timing; the claimant was not read back).

## Not measured, and why
- Question B (sub-agent tool T outside the parent's set P): not run in this pass (time). Code reading: the sub-run is `runAgentAsOwner(agentId: target)` with the target's own grants; `gate()` checks allowlist, depth, organisation, model policy, kill-switch, budget and approval, but no intersection with the parent's grants. Needs the run to confirm.
- Fail-open: not run. `isBlocked()` returns false on a budget read exception (BudgetService.php ~171); forcing that from outside the process needs a code hook. Given the result above, delegated spend is unbudgeted even when the read succeeds.
- "Several calls per sub-task": the stub never asks for a tool, so each sub-task made exactly one model call. Spend scales with calls; the zero recorded spend does not depend on it.
- SQLite: the first attempt on SQLite failed (concurrent cron processes made the driver exit silently), hence PostgreSQL.
