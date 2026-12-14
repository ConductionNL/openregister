# Measurement: agent budget under concurrency (hermiq)

Status 14 Dec 2026: question A measured (pool cb-8), question B measured (pool cc-7). The fail-open probe was attempted and could not reach the fail-open path without a code hook (pool cc-7).
Harness: ConductionNL/hermiq branch `measure/agent-budget-concurrency`, head 6a56ef9e, `tests/measurement/agent-budget-concurrency/`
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
- Fail-open: attempted, not reached. The cap was reached, and with a working read the gate refused 2 of 2 parts (`delegation_budget_exhausted`, 0 model calls). The probe renamed the `agentbudget` schema slug in `oc_openregister_schemas` and cleared OpenRegister's cache; the budget read still succeeded, the gate still refused 2 of 2, and the `catch` in `isBlocked()` (which returns false, BudgetService.php ~171) never ran. Budgets live in OpenRegister's shared object table, so there is no table to take away. Reaching that path needs a test hook in BudgetService or its ObjectService; the measurement does not add one. Code reading stands: a read exception means not blocked.
- "Several calls per sub-task": the stub never asks for a tool, so each sub-task made exactly one model call. Spend scales with calls; the zero recorded spend does not depend on it.
- SQLite: the first attempt on SQLite failed (concurrent cron processes made the driver exit silently), hence PostgreSQL.

## Question B: can a delegated sub-agent call a tool its parent is not granted?

Method (pool cc-7): Nextcloud 34 on SQLite (one worker process at a time is enough here), OpenRegister main fea3c6b2, hermiq main 04143e1. The stub `stub-ollama-tool.php` goes through the `ollama` driver; its first answer asks for T = `hermiq_agent_search`, and once a tool message is present it answers plain text. Parent `tools: []` (P empty). Target `tools: ["hermiq.agent.*"]` (S contains T). `measure-b.php` pushes the parent's delegation frame and calls `DelegationService::delegateMany()`. Raw notes: `results-b-2026-12-14.md` on the hermiq branch.

| Set-up | Part run by | T offered | T executed | Outcome |
|---|---|---|---|---|
| inline, 1 part | parent process | yes | yes (the tool message carried real agent search results) | answered |
| 2 parts through `DelegatedRunJob`, maxParallel 2, grace 90 s, `php cron.php` loop | `claimedBy: worker`, both parts (separate process) | yes | yes, both parts | answered |
| control: target granted only `hermiq.agent.get`, stub still asks for T | parent process | no | no, the engine refused it before the facade ("the tool ... is not available to me") | refused |

Outcome: yes. In both process set-ups the sub-agent executes a tool its parent is not granted. Its tools come from its own `tools` record (`ToolLoop::listAgentFunctions()`), and no step intersects them with the parent's grants. The only boundary that holds is the sub-agent's own grant list (control). A first job run at the default 10 s grace took 10.4 s, so the parent may have claimed those parts itself. That run is not counted.
