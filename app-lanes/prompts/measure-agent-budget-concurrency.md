Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this lane (14 Dec 2026). It is a MEASUREMENT, not a feature: we need hard numbers for a technical write-up that is due 19 Dec 2026. Decide everything yourself, never ask; record decisions in your final message.

RULES (all binding):
- Git identity in every clone, before any commit: git config user.name "Ruben van der Linde"; git config user.email "ruben@conduction.nl". NO Co-Authored-By and NO Signed-off-by trailers; add the trailer "Assisted-by: ClaudeCode:claude-opus-5-5". Conventional commits.
- Repo: ConductionNL/hermiq (main). Fetch with explicit refspecs. Never rebase, never force-push. Never touch other repositories, DNS, clusters or shared instances. Kill processes by PID only, never `pkill -f`.
- NO real language-model calls and no API keys: stub the model provider so every call returns a fixed answer with a fixed, configurable token cost.
- SAVE OFTEN: commit and push your measurement branch after every step.
- Do not fake results. If something cannot run in this environment, measure what can be measured, and say exactly what could not.

QUESTIONS:
A. Can parallel sub-tasks of one run together spend more than the run's budget ceiling?
B. Can a delegated sub-agent invoke a tool that its parent agent is not granted?

Known code (read it first):
- `lib/Service/BudgetService.php`, `isBlocked()`: check-then-act on `hardCapReached`; on a read error it returns false (fails open); usage is recorded after a run; no reservation.
- `lib/Service/Delegation/ParallelDelegation.php`: sub-tasks are queued and polled; no per-sub-task budget or reservation.
- `lib/Service/DelegationService.php` (around line 382): a sub-task's depth is taken from the stored record.
- `lib/BackgroundJob/DelegatedRunJob.php`: a sub-task in another process gets only a `delegatedRunId`; the chain context is rebuilt there.
- `lib/Service/Engine/FacadeToolInvoker.php`: tool approval and invocation.

TASK:
1. A: set a run budget ceiling of C cost units, stub each model call at cost k, and start N parallel sub-tasks through the real delegation path (background jobs in separate PHP processes, as production does), each wanting to make several calls. Measure total recorded spend versus C for N = 1, 2, 4, 8, five repetitions each. Also measure once with the budget read forced to fail (fail-open path).
2. B: grant a parent agent tool set P, give a sub-agent tool set S with one tool T not in P, and let the sub-agent call T through the delegation path. Record whether the call executes, is refused, and where. Repeat with the sub-task running in a separate process.
3. Commit the harness (stub provider, fixtures, script) on branch `measure/agent-budget-concurrency` under `tests/measurement/agent-budget-concurrency/`, NOT wired into the default test suites. Push. Do not open a PR, do not merge.

HAND BACK: write the result as `app-lanes/reports/measure-agent-budget-concurrency.md` on ConductionNL/openregister branch `sig-pipeline/state` (fetch, merge FETCH_HEAD, push; retry on rejection). Contents: the method in five lines, the results table for A (N, spend, ceiling, overshoot, per repetition), the outcome of B in both process set-ups, exactly what could not be measured and why, the branch head SHA. Keep it factual. Then say finished.
