## ADDED Requirements

### Requirement: A status history section may measure durations on a working-hours clock

A status history source MUST accept a `workingClock` with `days` (ISO week days, default Monday to Friday), `from` and `to` (`HH:MM`, defaults 09:00 and 17:00) and an optional `timezone` (default UTC). When it is set, the duration of a transition is the number of seconds of the visit that fall on a listed day between `from` and `to`. An unusable clock MUST be refused before anything is read.

#### Scenario: A weekend does not count on a working clock
- GIVEN a visit from Friday 16:00 to Monday 10:00 and a working clock of weekdays 09:00 to 17:00
- WHEN the duration is measured on that clock
- THEN it is 2 hours

#### Scenario: Without a clock nothing changes
- GIVEN a report without a working clock
- WHEN it renders
- THEN durations stay calendar time, as today
