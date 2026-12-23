# Proposal: example-set-abandoned-run

## Why

On zuiddrecht-prod (23 Dec 2026) the `openregister.example_sets` config line started the
Zuiddrecht install, but the set never finished: no demo password on the login page, no
portal. A run whose PHP process dies (out of memory at the image's memory_limit, a pod
restart, `occ upgrade` mid-run) keeps state `running` in `example_set_run_<set>` for ever.
`ExampleSetConfigTrigger::settle()` skips a set while its run is active, and every new start
answers `busy`, so nothing ever finishes or retries.

## What changes

`ExampleSetConfigTrigger` treats a queued or running run older than `ABANDONED_AFTER`
(7200 s, from `startedAt`, else `queuedAt`) as abandoned: it marks the run `failed` with an
`error`, logs a warning, and the same tick settles it as `retry` and queues the set again.

## Impact

Only runs started by the config line are recovered (the wizard shows the run's state and an
admin can start again once it reads failed). A run that legitimately takes longer than two
hours would be queued a second time; observed runs take minutes.
