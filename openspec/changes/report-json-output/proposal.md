# Report templates render as json

## Why
App screens and dashboard widgets need the figures of a report template as data, not as a file for people. Engine extension E17 of the report inventory (story 17165).

## What changes
- `format=json` joins csv, xlsx, ods, html and pdf, on the render endpoint, in schedules and for dashboards.
- The document has a stable, versioned shape: `version`, `title`, `description`, `organisation`, `generated` and `sections`. Each section has `title`, `period`, `type`, `groups` (`key`, `value`), and a `table` (`columns`, `rows`) when it is a pivot or lists several metrics, or a `metric` block (`value`, `decimals`, `unit`, `level`, `thresholds`) when it is a calculated metric. A section that compares with the previous year appears twice, once per period.
- The render counts with the caller's rights, as every format does.

## Not in this change
A dashboard widget whose `endpointSource` names a template and a section, and serving repeated loads from the report cache. Both build on this json document and stay open on the story.
