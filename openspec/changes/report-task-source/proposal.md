# The report engine reads the Nextcloud task store

## Why

A report template can count register objects, audit trails and related objects, but not the
Nextcloud tasks (CalDAV VTODO items) that are linked to those objects. The consultation report in
dossiq counts open advice tasks in app code for that reason, and dossiq#10439 waits on this change
before its routes move to the engine (Ruben, 1 Jan 2027, decision batch item 26).

Story: ConductionNL/openregister#23815.

## What changes

- A data source of type `tasks` in a report template: `"dataSource": {"type": "tasks", "register": ..., "schema": ...}`.
  Each task linked to an object of that register and schema is a row with the fields `object`,
  `status`, `summary`, `due`, `completed` and `created`.
- The engine's `total`, `grouped` and `rows` sections work over those rows like over objects, with
  the same conditions and date window (`dateField` is one of `due`, `completed`, `created`).
- The reader sits behind a Kernel contract (`TaskSourceReaderInterface`) in
  `lib/Search/Service/Reporting/`, so the engine does not depend on the CalDAV backend directly.
- Only the caller's readable tasks count: the reader reads through the caller's own calendars.
- Without a task store (no CalDAV backend), a `tasks` section answers an empty result with a
  reason, not a server error.

## Out of scope

- Writing tasks, and tasks not linked to a register object.
- Moving the dossiq consultation report onto the engine (dossiq#10439).

## Impact

New reader and contract, one branch in the section source resolution of `ReportTemplateGenerator`,
and the report-templates schema admits `dataSource.type: tasks`.
