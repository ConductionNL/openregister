# A report template can count the audit trail

## Why
Reports on who changed what (an audit report, change volumes per register, a user's activity) are built by hand today, because a report template can only count stored objects. Engine extension E7, first part, of the report inventory (story 17183).

## What changes
- A template's `dataSource` may carry `type: "auditTrail"` (the default stays `objects`). Its sections then count audit trail entries instead of objects.
- `register` and `schema` are optional for this source and narrow the trail to them (slug, uuid or id). `filters` may name `action`, `user`, `object` and `cause`; any other filter is refused, so a typo cannot silently count the whole trail.
- A `total` section counts the entries; a `grouped` section groups by `action`, `user`, `userName`, `register`, `schema`, `object`, `objectUuid` or `cause`; a `series` section counts per interval of the entry's `created`. A `metric` section is refused for this source.
- The period narrows the entry's `created`.
- Rights: the count walks the same scoped audit list a non-admin reader gets (`GET /api/audit-trails/readable`): an entry about an object the signed-in user may not read is not counted. A scheduled run counts with its owner's rights, as for objects. An anonymous render is refused.
- Every writer renders these sections unchanged, because the sections answer in the same `{groups: [{key, value}]}` shape as an object source.

## Design
- Search reaches the trail through a new Kernel port, `Kernel\Contracts\Compliance\ReadableAuditTrailInterface`, which Compliance answers with `ReadableAuditTrailEntries` over its existing `ReadableAuditTrailLister`. No new edge between Search and Compliance.
- A walk that needs more than 1000 pages of the scoped list is refused with a message to narrow the period or filters, rather than cut short: a partial count would look complete.

## Not in this change
Status history as a data source (story 17184).
