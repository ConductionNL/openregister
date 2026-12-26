# Audit trail honours writeOnly for every reader and at rest

## Why

A property declared `writeOnly` is never returned on any read, administrators included (row-field-level-security). The object read and a non-admin's object history follow that rule, but the administrator's audit-trail paths (an object's logs for an administrator, `GET /api/audit-trails`, a single entry, the export) only mask explicit-reveal values, so they disagree with the object view. The values are also stored in the audit table.

## What changes

- Every administrator audit read path removes writeOnly values (top-level and declared nested paths, and their `@self.relations` mirror keys), through the masker every such path already uses (`ExplicitRevealTrailMasker`).
- A new audit entry no longer stores a writeOnly value: a changed top-level writeOnly property keeps its key with the marker `[writeOnly changed]` on both sides, and the declared nested paths that changed are listed under `@writeOnlyChanged`.
- One class, `WriteOnlyChangeSets`, strips change sets for the reader paths and the write path; `HistoryEntryRedactor` uses it too.
- A post-migration repair step redacts the writeOnly values already stored in existing entries, recording the act and re-sealing the chain per object, once per schema writeOnly declaration.

## Impact

`ExplicitRevealTrailMasker` (new constructor argument `PropertyAccessInterface`), `HistoryEntryRedactor`, `AuditTrailMapper::buildEntry`. No API shape change: a writeOnly change simply no longer carries its values.
