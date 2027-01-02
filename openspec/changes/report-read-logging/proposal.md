# Report engine: log the reads behind a report

## Why
A report over personal or confidential data reads those objects even when it only shows counts, and the law asks for a read trail. Apps that build reports as templates (dossiq's review throughput first) need the engine to leave that trail, so none of them writes its own read logging.

## What changes
A template takes an optional `logReads` (boolean, default `false`). When it is on, every render writes one `read` entry to the audit trail per object a section counted. Each entry carries the user and the time, as every read entry does, and names the template in its details.

Design:
- After the sections resolve, the generator runs one read pass per counted section (`total`, `grouped`, `metric`; a `series` counts the same objects as the template's source over the period). The pass uses the same source, filter and period as the section, through `ReportRowReader`, so it runs with the caller's rights and its `ROW_CAP`. A render that matches more objects than the cap is refused, just as a row-reading figure is.
- The pass reads the matching objects page by page (`ReportRowReader::entities()`) and defers each read with `ReadRecorderInterface::deferRead`, naming the template in the entry's result summary. The deferred reads are written in bulk at the end of the request (`flushDeferredReads`), or a hundred at a time in a long render, which keeps a large render fast.
- An object counted by several sections is logged once per render.
- Without `logReads`, nothing changes and no pass runs.

## Out of scope
Logging reads of the template object itself, and logging for the plain aggregation API (it has its own audit rules).

Story: ConductionNL/openregister#17173
