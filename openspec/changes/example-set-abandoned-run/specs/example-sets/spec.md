# example-sets delta

## ADDED Requirements

### Requirement: An abandoned run does not block the config line

When the config line's set has a queued or running run whose `startedAt` (else `queuedAt`)
lies more than `ExampleSetConfigTrigger::ABANDONED_AFTER` seconds in the past, the trigger
MUST mark that run `failed` with an `error` and queue the set again in the same tick.

#### Scenario: A run whose process died is queued again

- GIVEN `example_set_run_zuiddrecht` has state `running` and `startedAt` three hours ago
- WHEN the config trigger job ticks
- THEN the run reads `failed` with an error naming the time limit
- AND the set is queued again and finishes on a later cron run

#### Scenario: A run in progress is left alone

- GIVEN the run started one minute ago
- WHEN the config trigger job ticks
- THEN the run record is not touched and nothing new is queued
