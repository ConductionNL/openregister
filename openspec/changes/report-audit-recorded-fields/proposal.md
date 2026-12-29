---
kind: code
---

# Proposal: report-audit-recorded-fields

## Summary

An app that records its work in the audit trail cannot report on it through the engine yet. An audit trail section filters only on `action`, `user`, `object` and `cause`, groups only by the trail's own columns, and counts without aggregating. It counts the entries whose object the reader may read, which is not the same as the runs of the agents the reader may see: hermiq's `agent-run` entries hang on objects in other registers. Hermiq's run analytics (ConductionNL/hermiq#2658) need all four: they count run entries per recorded status and agent, take latency percentiles, sum token usage, leave dry runs out, and show each user only the runs of the agents they may see.

## What changes

- A source may filter on a recorded field, written `changed.<path>`: a single value, a list (one of) or `{"ne": value}` (anything else, including no value). These filters apply to each entry after the trail is read; the column filters still go to the trail.
- A grouped section may group by a recorded field. A missing value groups under an empty key.
- A total or grouped section may compute `sum`, `avg`, `MEDIAN` or `P<n>` over a recorded number named in `field`; an entry without that number is left out of the figure, and a group with no such number shows null.
- Next slice of this change: a source that counts an entry only when the object a recorded field references is readable by the reader.

## Out of scope

Hermiq's template and the removal of its own analytics code; that is ConductionNL/hermiq#2658.
