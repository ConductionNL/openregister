# Refuse nested sums together with currentValue or statusHistory

## Why

A grouped section that sums `items` or `entries` (report-grouped-item-sums) could also name `currentValue` or `statusHistory`. Both send the section down another route before the nested sum is reached. The nested sum was then silently ignored, and an `entries` section without `groupBy` grouped on an empty field. Found while reviewing #17859.

## What changes

- A grouped section that names `items` or `entries` together with `currentValue` is refused before anything is read, with a message that names both options.
- The same holds for `statusHistory`, whether the section names it or inherits it from the template's `dataSource`.

## Out of scope

Combining nested sums with a current value or a status history.

## Impact

- `ReportNestedSums` (the shape check) and the template generator's section checks under `lib/Search/Service/Reporting/`.
- Story: ConductionNL/openregister#19773.
