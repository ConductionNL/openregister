# A calculated column of a grouped section carries a threshold level per row

## Why

Thresholds work today only on a `metric` section, which has one value. A report that lists a status per group, such as the BBV compliance dashboard in shillinq (on-track, at-risk or non-compliant per programme, ConductionNL/shillinq#4298), has to keep that status in app code. Tracked by ConductionNL/openregister#24622.

## What changes

- A calculated column of a grouped section may declare `thresholds`, in the same form as a metric section's: `[{min?, level}]`, highest `min` first, the entry without `min` as the floor.
- The thresholds are validated when the section is checked, before any data is read. A refusal names the column.
- The section's table carries `levels`, with one entry per row giving the level each levelled column reaches (null for a null value), and `thresholds` by column key, for the frontend.
- A section without levelled columns renders exactly as before.

- The tabular writers show a `<column> level` column after each levelled column. The spreadsheet writer covers csv, xlsx and ods, and the html writer covers html and pdf. The json output carries `levels` and `thresholds` as they are.
