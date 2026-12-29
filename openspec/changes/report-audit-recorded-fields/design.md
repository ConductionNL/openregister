# Design: report-audit-recorded-fields

## 1. Recorded fields are read after the walk

The trail's own columns (`action`, `user`, `object`, `cause`, register, schema, the period) still go to the trail as query filters. A filter or grouping field named `changed.<path>` is read from each entry's `changed` payload after the walk (`ReportRecordedFields`). The payload is JSON, and filtering in SQL on a dotted JSON path is not portable across the three databases, so it stays in PHP. The walk is already bounded: `ReadableAuditTrailEntries` refuses more than its page limit with a 400.

## 2. A missing number is left out, not counted as zero

`sum`, `avg`, `MEDIAN` and `P<n>` take only the entries that recorded a number under `field` (`ReportRecordedMetric`). A group where no entry recorded one shows null. Hermiq's run analytics report tokens as "not recorded" in that case rather than as 0, and this keeps that distinction.

## 3. The reference scope (next slice)

Today a counting section reads `ReadableAuditTrailInterface::readable($uid)`, which keeps an entry only when the reader may read the object the entry hangs on. For hermiq that object is a schedule, or the object a flow ran on in another register, while the analytics' boundary is the run's agent. Planned shape:

- The source declares `"scope": {"field": "changed.agentId", "register": "hermiq", "schema": "agent"}`.
- With a scope, the walk is not limited to the entry's own object. The entries are walked with the column filters only, the distinct referenced uuids are collected, and `MagicMapper::readableUuidsIn()` (fail-closed: null discloses none) decides which the reader may read. Only entries whose reference is readable are counted.
- Without a scope nothing changes.
- Tests: a reader who may read one of two agents sees only that agent's runs, even when the run hangs on an object the reader cannot read. When readability cannot be decided, nothing is counted.
