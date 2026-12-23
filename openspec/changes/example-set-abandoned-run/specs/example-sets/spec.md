# example-sets delta

## ADDED Requirements

### Requirement: An abandoned run does not block the config line

When the config line's set has a queued or running run whose `startedAt` (else `queuedAt`)
lies more than `ExampleSetConfigTrigger::ABANDONED_AFTER` seconds in the past, the trigger
MUST mark that run `failed` with an `error` that names the PHP `memory_limit`, and queue the
set again in the same tick. `ABANDONED_AFTER` MUST NOT exceed 1800 seconds: a demo tenant
whose run died must come back within one cron half hour, not hours later.

#### Scenario: A run whose process died is queued again

- GIVEN `example_set_run_zuiddrecht` has state `running` and `startedAt` forty-five minutes ago
- WHEN the config trigger job ticks
- THEN the run reads `failed` with an error naming the time limit and the memory limit
- AND the set is queued again and finishes on a later cron run

#### Scenario: A run in progress is left alone

- GIVEN the run started twenty minutes ago
- WHEN the config trigger job ticks
- THEN the run record is not touched and nothing new is queued

### Requirement: A finished run records the memory it used

When a queued example-set run finishes, done or failed, its record `example_set_run_<set>`
MUST carry `peakMemory` (bytes, the process's peak) and `memoryLimit` (the PHP
`memory_limit` it ran under), so an operator can tell from the record whether the cron
memory limit is close.

#### Scenario: An install reports its peak memory

- GIVEN the Zuiddrecht set is queued
- WHEN the run job performs it
- THEN `example_set_run_zuiddrecht` holds `peakMemory` greater than 0 and the `memoryLimit` string
