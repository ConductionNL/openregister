# A widget reads one template section, from the report cache

## Why
`report-json-output` lets a dashboard widget read a template as json through its `endpointSource`, but the widget has to pluck a section by its position (`sections.0`), which moves when someone adds a section, and every reader of a busy dashboard counts the whole report again once the browser's short request cache has gone. It left a server-side cache out because a cache shared between users would have to respect the viewer's rights. Story 17165 asks for the second load to come from the report cache.

## What changes
- Every section of the json document carries its template `key` (an added key, so `version` stays 1).
- `section` on `POST /api/reports/generate` with `format=json` answers that one section, named by its key or its position; a section the report does not have is a 404.
- Flat `from` and `to` set the period beside `dateRange` and `year`, so a widget's `params` can pass the dashboard's dates as tokens.
- A json render is kept for 60 seconds in a distributed report cache. The key holds the signed-in reader, the template's bound content and the period, so a render counted with one reader's rights is never served to another and an edited template misses. The `X-OR-Cache` header says `hit` or `miss`.

## Not in this change
Evicting the report cache when an object changes; the 60-second lifetime bounds how stale a figure can be, as for the aggregation cache.
