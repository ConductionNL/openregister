# Proposal: a working-hours clock for status history durations

## Why
A template that reports how long cases wait counts weekends and nights today. The Dossiq process mining screen (ConductionNL/dossiq#10441) needs time measured in working time, and the engine lacks it.

## What changes
A `workingClock` option on the status history source (on the template's `dataSource` or on one section): week days, a start and an end hour, and an optional time zone. Durations of transitions are then the working seconds between two changes. Without the option nothing changes.

## Out of scope
Public holidays, and a different clock per status.
