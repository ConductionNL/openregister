# Delta: flow-scheduled-trigger

## ADDED Requirements

### Requirement: A scheduled flow's next run is readable without firing it (REQ-SCH-005)

The scheduler SHALL expose the next run of every enabled scheduled flow, keyed
by flow uuid, computed by the same rule that decides whether the flow is due:
the first cron occurrence after the flow's last fire, or after its last save
when it never fired, read in the trigger's timezone when it declares one. A
flow the scheduler has not seen yet SHALL read as the first occurrence after
the moment asked about. Reading SHALL NOT record a baseline or a fire and SHALL
NOT queue a run. A flow whose cron cannot be read SHALL be left out, and no
readable flow store SHALL yield an empty answer rather than an error.

#### Scenario: The next run follows the last fire

- **GIVEN** an enabled flow on `*/5 * * * *` that last fired at 09:58
- **WHEN** a caller reads the next runs at 10:00:30
- **THEN** the flow's next run is 10:00
- **AND** no run is queued and no last-fire marker changes

#### Scenario: A flow never seen reads from now and stays unrecorded

- **GIVEN** an enabled hourly flow with neither a last fire nor a save time
- **WHEN** a caller reads the next runs at 10:00:30
- **THEN** the flow's next run is 11:00
- **AND** no baseline is recorded for it

#### Scenario: A trigger timezone is honoured

- **GIVEN** an enabled flow on `0 7 * * *` whose trigger declares Europe/Amsterdam
- **WHEN** a caller reads the next runs on a summer day at 10:00 UTC
- **THEN** the flow's next run is 05:00 UTC the following day

@e2e exclude {server-side read on the scheduler service with no browser
surface. Verified by FlowScheduleServiceTest.}
