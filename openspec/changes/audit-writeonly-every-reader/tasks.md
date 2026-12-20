# Tasks: audit-writeonly-every-reader

- [x] 1.1 `WriteOnlyChangeSets::strip()`: writeOnly values out of both sides of a change set and the `@self.relations` mirrors; `HistoryEntryRedactor` uses it.
- [x] 1.2 `ExplicitRevealTrailMasker` strips writeOnly values on every administrator path (object logs, list, cursor page, single entry, export).
- [x] 2.1 `WriteOnlyChangeSets::record()` and `AuditTrailMapper::entryParts()`: a new entry stores a marker, never the value.
- [x] 2.2 PHPUnit: AuditTrailWriteOnlyForEveryReaderTest (reader paths and the stored form).
- [ ] 3.1 Repair step (idempotent, batched by id, schema by schema) that redacts writeOnly values in stored entries, recording the redaction the way archival anonymisation does so the hash chain stays verifiable.
- [ ] 3.2 PHPUnit for the repair step.
- [ ] 4.1 Consuming apps' e2e for a writeOnly value in an administrator's history, green against this change.
