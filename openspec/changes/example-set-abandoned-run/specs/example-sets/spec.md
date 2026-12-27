# example-sets delta

## ADDED Requirements

### Requirement: An abandoned run does not block the config line

When the config line's set has a queued or running run whose `startedAt` (else `queuedAt`)
lies more than `ExampleSetConfigTrigger::ABANDONED_AFTER` seconds in the past, the trigger
MUST mark that run `failed` with an `error` that names the PHP `memory_limit`, and queue the
set again in the same tick. This MUST hold whatever `example_set_config_applied` records for
the set (queued, done, refused, or nothing because it was cleared by hand or written by an
older release): a start that answers busy because of such a run reclaims it. `ABANDONED_AFTER` MUST NOT exceed 1800 seconds: a demo tenant
whose run died must come back within one cron half hour, not hours later.

#### Scenario: A run whose process died is queued again

- GIVEN `example_set_run_zuiddrecht` has state `running` and `startedAt` forty-five minutes ago
- WHEN the config trigger job ticks
- THEN the run reads `failed` with an error naming the time limit and the memory limit
- AND the set is queued again and finishes on a later cron run

#### Scenario: A dead run under an applied record that is not queued is queued again

- GIVEN `example_set_config_applied` does not record the set as queued
- AND `example_set_run_zuiddrecht` has state `running` and `startedAt` ten hours ago
- WHEN the config trigger job ticks and the start answers busy
- THEN the run reads `failed` and the set is queued in the same tick

#### Scenario: A run in progress is left alone

- GIVEN the run started twenty minutes ago
- WHEN the config trigger job ticks
- THEN the run record is not touched and nothing new is queued

### Requirement: A skipped set is queued again when the apps that ship it change

When the trigger cannot queue a configured set (no enabled app ships it at that tick, or
queueing threw or was refused), it MUST record the outcome `skipped` together with the apps
that ship the set at that moment. While the config line is unchanged, the trigger MUST queue a
skipped or refused set that is not installed again as soon as the apps that ship it differ from
the recorded ones, and MUST NOT queue it again while they are the same. A skipped record
written by an older release, which carries no apps, MUST count as one that recorded none.

#### Scenario: A set skipped in the middle of an upgrade installs once its app is back

- GIVEN the config line names `zuiddrecht` and no enabled app ships it while an upgrade runs
- WHEN the config trigger job ticks
- THEN the set is recorded `skipped` with no apps
- AND once an enabled app ships the set, the next tick queues it, though the line did not change

#### Scenario: A shipped set whose queueing keeps failing is not queued on every tick

- GIVEN an enabled app ships the set and queueing it throws
- WHEN the config trigger job ticks twice
- THEN the set is recorded `skipped` once and the second tick queues nothing

### Requirement: A finished run records the memory it used

When a queued example-set run finishes, done or failed, its record `example_set_run_<set>`
MUST carry `peakMemory` (bytes, the process's peak) and `memoryLimit` (the PHP
`memory_limit` it ran under), so an operator can tell from the record whether the cron
memory limit is close.

#### Scenario: An install reports its peak memory

- GIVEN the Zuiddrecht set is queued
- WHEN the run job performs it
- THEN `example_set_run_zuiddrecht` holds `peakMemory` greater than 0 and the `memoryLimit` string

### Requirement: A run starts in a fresh cron process

`cron.php` runs every due job in one PHP process, and earlier jobs can leave that process
holding much of `memory_limit`. When the run job finds its process already holding more than
`ExampleSetRunJob::DEFER_ABOVE_SHARE` of `memory_limit`, it MUST NOT start the run: it MUST
schedule itself again `DEFER_SECONDS` later with a `deferrals` count one higher, so a later
cron process picks it up. After `MAX_DEFERRALS` deferrals it MUST run anyway, and
`MAX_DEFERRALS × DEFER_SECONDS` MUST stay below `ABANDONED_AFTER`, so a deferred run is never
marked abandoned. With no memory limit (`-1`) it never defers.

#### Scenario: A run waits for a fresh process

- GIVEN the Zuiddrecht set is queued and the cron process already holds 300 MB of a 512M limit
- WHEN the run job is picked up
- THEN the run is not started and the job is scheduled again five minutes later with `deferrals` 1

#### Scenario: A run goes ahead after its last deferral

- GIVEN the run job already deferred `MAX_DEFERRALS` times
- WHEN it is picked up in a process that still holds much memory
- THEN it performs the run
