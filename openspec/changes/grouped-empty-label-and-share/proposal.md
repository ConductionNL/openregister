# A grouped section names its empty group and gives each group's share

## Why

Launchpad's own report engine labelled the group of objects without a value
("Unassigned", "No type") and gave each area its share of the cases. Those
reports move onto OpenRegister's report engine (ConductionNL/launchpad#4749),
whose grouped section has neither, so the moved reports would read differently.
Story: ConductionNL/openregister#22261.

## What changes

- A grouped section may set `emptyLabel`: the objects whose `groupBy` value is
  missing, null or an empty string count in one group under that label. Without
  it, the groups stay as they are today.
- A grouped count section may set `share: true`: every group, the empty one
  included, carries `share`, its count over the section's total, rounded to four
  decimals; a section without objects gives 0. `share` with another metric is
  refused when the section renders, naming the section.

Both are applied in `ReportSectionRows::shaped()` before the ranking (`limit`),
so a share is of the whole section, not of the top groups.
