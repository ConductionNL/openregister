# A report template can count everything up to a date

## Why

`/api/reports/generate` requires a period, and every section is narrowed to it on the template's date field, by default the creation date. A balance to date, such as shillinq's balance sheet (shillinq#4283), counts every object up to the period's end, whenever it was stored, so the narrowing drops older objects. With the date field set to the posting date, the period's lower bound also overwrites a section's own lower bound, so a "result of the running year" section cannot start at its parameter.

## What changes

- A template, its data source or one section can set `cumulative: true`. The period then caps only the upper end of the date field, and the section's own bounds on that field stay. A section can set `cumulative: false` to opt out.
- Templates without the key are narrowed exactly as before.

Story: ConductionNL/openregister#22343.
