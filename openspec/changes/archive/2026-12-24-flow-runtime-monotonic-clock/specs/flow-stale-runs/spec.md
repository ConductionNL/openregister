# flow-stale-runs

## ADDED Requirements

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
