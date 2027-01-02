# The status history flags rework

## Why

Dossiq's process mining screen flags rework: a case moving back into a status it was in before. The report engine counts transitions but cannot tell a first visit from a return, so the screen cannot move onto a report template until it can (ConductionNL/dossiq#10441, story ConductionNL/openregister#23597, epic ConductionNL/openregister#17162).

## What changes

- Each status history transition carries `rework`: true when the object moves into a status it was in before, counting its first status.
- A status history section with `rework: true` keeps only those moves. Grouped by `to`, it counts per status how often a case came back into it; every metric works on the kept moves.
- `rework` set to anything but true or false is refused before anything is read.

## Impact

No schema, route or stored data changes. Sections without `rework` render as before.
