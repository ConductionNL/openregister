# flow-stale-runs Specification

## Purpose
Failing runs that a dead worker left in `running`, without restarting them, within a configurable window.

## Requirements

### Requirement: A run abandoned in `running` is failed, not left running

A run whose status is `running` and which has not been updated for longer than a
configured window SHALL be marked `failed`, with an error stating that the pass
which started it did not finish and that retrying will run it again.

Such a run SHALL NOT be left as-is. It is unreachable: the worker reads only
`queued` runs and due `suspended` ones, so nothing else will ever touch it, and
every surface that shows live runs shows it as running indefinitely.

#### Scenario: An abandoned run is failed with a readable reason

- **GIVEN** a run in `running` last updated two days ago
- **WHEN** the worker makes a pass
- **THEN** the run's status is `failed`
- **AND** its error says it was abandoned and can be retried
- @e2e exclude worker pass with no screen; the stale-run reaper runs in the FlowRunWorker background job and its GIVEN (a run left in running two days ago) cannot be produced from a browser; PHPUnit FlowRunWorkerStaleTest::testAnAbandonedRunIsFailedWithAReadableReason

### Requirement: An abandoned run is never restarted automatically

Reaping SHALL NOT requeue or re-execute the run.

A run that died mid-walk may already have written an object, sent a mail or
called a webhook; restarting it would repeat those side effects silently. Turning
a terminal run back into a fresh run is what the retry surface is for, and it is
a decision for a person.

#### Scenario: Reaping does not run anything

- **GIVEN** an abandoned run
- **WHEN** the worker reaps it
- **THEN** no run is queued and no flow is executed
- @e2e exclude worker pass with no screen; "nothing queued or executed" is an absence inside the FlowRunWorker background job; PHPUnit FlowRunWorkerStaleTest::testAnAbandonedRunIsNeverRequeued

### Requirement: The abandonment window is configurable and can be switched off

The window SHALL be read from configuration with a default of 15 minutes, and a
value of `0` or less SHALL disable reaping entirely.

A run executes synchronously inside ONE worker pass, so a pass still in flight
has touched its row far more recently than the default; the window exists to be
unambiguous rather than tight. An operator whose single steps genuinely run
longer SHALL be able to opt out rather than have live work failed.

#### Scenario: The configured window reaches the query

- **GIVEN** a configured window of 90 minutes
- **WHEN** the worker makes a pass
- **THEN** the stale query is asked for runs untouched since ~90 minutes ago
- @e2e exclude the cutoff the FlowRunWorker background job passes to FlowRunMapper::findStale, an internal query argument no screen shows; PHPUnit FlowRunWorkerStaleTest::testTheStaleWindowIsConfigurableAndPassedAsACutoff

#### Scenario: Zero disables the reaper

- **GIVEN** a configured window of `0`
- **WHEN** the worker makes a pass
- **THEN** no stale query is issued and no run is updated
- @e2e exclude worker pass with no screen; "no stale query issued" is only observable on the mapper inside the FlowRunWorker background job; PHPUnit FlowRunWorkerStaleTest::testAZeroWindowSwitchesTheReaperOff

### Requirement: Reaping happens before new work in the same pass

The reap SHALL run before the pass starts or resumes any run, so a pass cannot
mistake the `running` rows it has just created for abandoned ones.

#### Scenario: A pass does not reap its own work

- **GIVEN** a pass that starts a queued run
- **WHEN** that same pass reaps
- **THEN** the run it just started is not failed
- @e2e exclude worker ordering with no screen of its own; asserted by phpunit:BackgroundJob\FlowRunWorkerPassOwnWorkTest::testAPassDoesNotReapTheRunItJustStarted

### Requirement: A run's runtime is measured on a monotonic clock

The runtime budget of a flow run SHALL be measured on a monotonic clock, from the moment its pass starts walking. A change of the system's wall clock during the run SHALL NOT change the elapsed time the guard reports. Time the run spends queued SHALL NOT count.

#### Scenario: A wall-clock jump does not expire a run

- **GIVEN** a run with a budget of 3600 seconds that started walking a moment ago
- **WHEN** the system clock jumps forward by 2 hours 17 minutes
- **THEN** the run is not expired
- **AND** its elapsed time is still under a minute
- @e2e exclude {a system clock jump cannot be driven from a browser; covered by FlowRunGuardClockJumpTest}

#### Scenario: A backward jump does not make the elapsed time negative

- **GIVEN** a run that started walking a moment ago
- **WHEN** the system clock jumps backward by 2 hours 17 minutes
- **THEN** its elapsed time is zero or more
- @e2e exclude {a system clock jump cannot be driven from a browser; covered by FlowRunGuardClockJumpTest}
