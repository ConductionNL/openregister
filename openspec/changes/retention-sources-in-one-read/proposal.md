# The retention scan reads its schemas in one read

## Why
`GET /api/archival/overview`, `GET /api/archival/held-back` and `GET /api/transfers/eligible`
all run `RetentionRowScanner::scan()`, which resolves one magic-table source per
(register, schema) pair with one `SchemaMapper::find()` per schema id: one query per
schema of every register. On a 27-register / 43-schema instance the three reads took
91-115 ms against a ~60 ms core floor (ADR-124 API rule: every request <= 100 ms), and
the cost grows with the schema count. The budget's exceptions list names these routes.

## What changes
Before the pairs are resolved, the scanner hands every schema id its registers list to
`SchemaMapper::preloadFiltered()`, which reads the same entities `find()` returns (the
organisation filter applied, composition resolved) in one query per chunk and remembers
them; the per-pair `find()` calls then answer from memory. An id the filter refuses or
that does not exist is not remembered, so `find()` reads and refuses it as before. A
failing bulk read is logged at debug level and every schema is read on its own, as before.

## Impact
lib/Service/Archival/RetentionRowScanner.php only. Same answers; no API change.
Left: the table-existence probe per pair (~5 ms here), which a one-read listing could replace.
