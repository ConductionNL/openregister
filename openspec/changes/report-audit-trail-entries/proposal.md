# A report template on the audit trail lists its entries and keeps its largest groups

## Why
The audit report (story 17186) moves onto the report engine, but the engine's audit trail source only counts (change `report-audit-trail-source`). The old report also lists every entry and keeps the ten most active objects. Story 20721.

## What changes
- A section of type `entries` on a template with data source `auditTrail` lists the readable entries in the period, one row each, newest first and then the later id first. Its `columns` pick from `created`, `action`, `objectUuid`, `objectName`, `user`, `userName` and `changed`; `changed` names the changed fields joined by `, `. Another column is refused with 400. `ipAddress` is one of those: the old report showed it, but the scoped audit list a reader gets withholds the address, session and request of every entry, and the engine reads only that list.
- A `grouped` section over the audit trail MAY carry `limit` (a positive integer): only that many of its largest groups are shown, ordered by count, largest first, then by key.
- Every writer renders an `entries` section as a table.
- Rights as for the counts: the entries come from the scoped audit list a reader gets, and a walk that is too long is refused rather than cut short.
