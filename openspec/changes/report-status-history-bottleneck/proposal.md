# The status history scores the bottleneck per status

## Why

A report author can see the median time per status and how often a status was visited, but not where cases wait longest overall. A status that is slow and visited often costs more than one that is slow once. Dossiq's process mining screen ranks statuses on exactly that (ConductionNL/dossiq#10441, story ConductionNL/openregister#23619, epic ConductionNL/openregister#17162).

## What changes

- A status history section accepts `metric: bottleneck`, grouped or as a total.
- The score of a group is its median time in hours (the median of #23596) times its number of visits.
- The score is in hours whatever the section's `durationUnit`. On a working clock the hours are working hours.
- A grouped bottleneck section without its own `orderBy` lists the highest score first.

## Impact

No schema, route or stored data changes. Templates that use the existing metrics render as before.
