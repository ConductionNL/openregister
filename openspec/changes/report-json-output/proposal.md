# Report templates render as json

## Why
App screens and dashboard widgets need the figures of a report template as data, not as a file for people. Engine extension E17 of the report inventory (story 17165).

## What changes
- `format=json` joins csv, xlsx, ods, html and pdf, on the render endpoint, in schedules and for dashboards.
- The document has a stable, versioned shape: `version`, `title`, `description`, `organisation`, `generated` and `sections`. Each section has `title`, `period`, `type`, `groups` (`key`, `value`), and a `table` (`columns`, `rows`) when it is a pivot or lists several metrics, or a `metric` block (`value`, `decimals`, `unit`, `level`, `thresholds`) when it is a calculated metric. A section that compares with the previous year appears twice, once per period.
- The render counts with the caller's rights, as every format does.

- With `format=json` the render endpoint answers the document as the response body, so a widget's `endpointSource` (POST, `responsePath` into `sections`) reads it; nothing in `nextcloud-vue` changes, because `useEndpointSource` already sends POST params as the body and shares equal requests for five minutes.

## Not in this change
A server-side cache of rendered reports. The browser cache above covers repeated loads of one dashboard; a cache shared between users would have to key on the viewer's rights, so it needs its own decision.
