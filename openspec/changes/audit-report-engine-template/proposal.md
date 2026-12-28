# The audit report is a report template on the engine

## Why
OpenRegister computes its audit report with code of its own: `AuditReportController`, `Service/Audit/AuditReport`, `Service/Audit/AuditReportFile`, `Controller/Support/AuditReportServices` and the route `GET /api/reports/audit`, 847 lines in all. Since the report engine can count the audit trail (change `report-audit-trail-source`, story 17183), the same figures can come from a report template, so they are computed, exported and scheduled in one place and the app carries no report code of its own. Story 17186, part of epic ConductionNL/.github#1208.

## What the old report produces
For an optional register, actor (`userId`) and period (`from`, `to`), administrators only, as csv, xlsx or ods:
- a summary: the total number of entries, the count per action and the ten most active objects (uuid, name, count), each list ordered by count, largest first, then by key;
- one row per entry, newest first: timestamp, action, object uuid, object name, user id, IP address and the names of the changed fields;
- a `truncated` flag when more than 50,000 entries matched.

## What changes
- openregister ships a template with slug `audit` in `lib/Settings/report_templates_register.json`, `app: openregister`, data source `auditTrail`:
  - a `total` section: the number of entries;
  - a `grouped` section by `action`: the count per action;
  - a `grouped` section by `objectUuid` with `limit: 10`: the ten most active objects;
  - an `entries` section: one row per entry, newest first (the later id first at the same moment), with `created`, `action`, `objectUuid`, `objectName`, `user` and `changed`;
  - a parameter `user` that narrows the trail to one actor, and the engine's period for `from` and `to`.
- The screen, the route and the exports read the engine render of `audit` (json for the screen; the engine's csv, xlsx, ods, html and pdf writers for downloads). Scheduling uses the engine's scheduled template reports.
- The old controller, services, route and their tests are removed.

## Deliberate differences
Each is a difference the parity test names explicitly, not an accident.
1. **Rights.** The engine counts only entries about objects the rendering user may read (the scoped list of `GET /api/audit-trails/readable`). The old report read the whole trail and was limited to administrators instead. For an administrator the figures are the same; a non-administrator now gets a report over what they may read rather than a 403.
2. **Too long a trail.** The old report cut the list at 50,000 entries and set `truncated`. The engine refuses a walk of more than 1000 pages with a 400 that asks for a shorter period or a filter, because a partial count would look complete.
3. **IP address.** The old entry rows carried the IP address. The engine reads the scoped audit list, which withholds an entry's address, session and request from every reader, so the template lists no address. An administrator who needs it reads the audit trail itself.
4. **Names in the top ten.** The old summary gave each of the ten most active objects its name. The engine's grouped section gives the uuid and the count; the name is in the entry rows. Objects without a uuid are counted as their own group where the old summary left them out.
5. **Register narrowing.** The old report took the register as a query parameter. The engine narrows a template to a register through `dataSource.register`; until a data source accepts a parameter marker there, the register is chosen by rendering the template with that data source set (open question, below).

## Engine support
The entry list and the top ten come from change `report-audit-trail-entries` (story 20721): an `entries` section on the audit trail source and `limit` on a grouped section. `AuditReportEngineParityTest` renders the shipped template and the old `AuditReport` over one fixture and finds the same total, the same count per action, the same top ten in the same order and the same entry rows.

## Parameters
An optional parameter without a value or default used to make a render fail as soon as a filter named it. The template's `user` parameter is optional, so `ReportParameters` now leaves such a filter out instead: no user means no actor filter, as in the old report.

## Not in this change
The content report (`ContentReportService`) and report removal (`ReportRemoval`), which are separate reports.
