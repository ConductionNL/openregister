# A widget reads a report section of a chosen comparison period

## Why
Since `report-template-widget-source`, a widget reads one section of a json render by its key. A section that compares with the previous period or the previous year appears once per period under that same key, and a `years` section also has blocks ahead of the requested one. The engine answered the first block with the key. For a `years` section that was an earlier year, not the requested one. A comparison block could only be reached by its position, and positions move when someone adds a section. The shillinq profit and loss screen (shillinq#4284) needs this period's result and last year's result from one template. Story openregister#21500.

## What changes
- Each comparison block in the json document says which comparison it is: `comparison` is `previous-period`, `previous-year` or `earlier-year`. The block of the requested period has no `comparison`. This is an added key, so `version` stays 1.
- `period` on `POST /api/reports/generate` with `format=json` and `section` picks the block of that comparison. Without it, the block of the requested period is answered, also for a `years` section.
- A period the section does not have answers 404, and the message names the section and the period. A position cannot be combined with a period.

## Not in this change
The difference between a period and its comparison. A screen that shows one computes it from the two blocks.
