# Tasks: example-set-abandoned-run

- [x] 1. `ExampleSetConfigTrigger::stillActive()` marks a run active for longer than `ABANDONED_AFTER` failed.
- [x] 2. Unit tests: an abandoned run is queued again; a recent run is left alone.
- [x] 3. Proof on NC 35.0.4: a run record forced to `running` three hours ago is marked failed, re-queued and finishes on the next cron.
