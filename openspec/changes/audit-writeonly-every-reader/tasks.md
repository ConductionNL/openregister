# Tasks: audit-writeonly-every-reader

- [x] 1.1 `WriteOnlyChangeSets::strip()`: writeOnly values out of both sides of a change set and the `@self.relations` mirrors; `HistoryEntryRedactor` uses it.
- [x] 1.2 `ExplicitRevealTrailMasker` strips writeOnly values on every administrator path (object logs, list, cursor page, single entry, export).
- [x] 2.1 `WriteOnlyChangeSets::record()` and `AuditTrailMapper::entryParts()`: a new entry stores a marker, never the value.
- [x] 2.2 PHPUnit: AuditTrailWriteOnlyForEveryReaderTest (reader paths and the stored form).
- [x] 3.1 `StoredWriteOnlyRedaction::redactObject()`: one object's stored rows brought to the stored form (`WriteOnlyChangeSets::record()`, idempotent, key order kept), the act recorded as `audit.writeonly_redaction` with the chain verdict before, the chain re-sealed from the first rewritten row (the archival anonymisation's pattern).
- [x] 3.2 PHPUnit: StoredWriteOnlyRedactionTest (rewrite + act + reseal, already-redacted rows untouched, schema without writeOnly not read).
- [ ] 3.3 Repair step or occ command that walks the schemas declaring writeOnly and, batched by id, the objects with audit rows, calling `redactObject()`; registered in appinfo/info.xml (or as an occ command), with a PHPUnit test.
- [ ] 4.1 Consuming apps' e2e for a writeOnly value in an administrator's history, green against this change.
