# Tasks: example-set-abandoned-run

- [x] 1. `ExampleSetConfigTrigger::stillActive()` marks a run active for longer than `ABANDONED_AFTER` failed.
- [x] 2. Unit tests: an abandoned run is queued again; a recent run is left alone.
- [x] 3. Proof on NC 35.0.4: a run record forced to `running` three hours ago is marked failed, re-queued and finishes on the next cron.
- [x] 4. `ABANDONED_AFTER` lowered from 7200 to 1800 s; unit tests: a run dead for 45 minutes is retried, one started 20 minutes ago is waited for.
- [x] 5. A finished run records `peakMemory` and `memoryLimit`; an abandoned run's error names the memory limit (unit test).
- [x] 6. `ExampleSetRunJob` defers itself to a fresh cron process when its process already holds more than a quarter of `memory_limit` (at most 4 times, 5 minutes apart); unit tests for defer, give-up and the ini parsing.
- [x] 7. A start that answers busy because of an abandoned run reclaims it whatever the applied record says (cleared by hand, older release); the abandonment check moved to `ExampleSetAbandonedRun`; unit tests: an abandoned run under a cleared record is queued, a busy answer from a live run is left alone.
