# Audit trail archive

## Why

The spec `audit-trail-immutable` has the scenario "Archive old entries for performance": entries older than a configured age move out of the live table, stay readable through a separate archive endpoint, and the hash chain stays verifiable across the boundary. No archive exists today, so every audit query scans the whole trail. Found in ConductionNL/openregister#18108; Ruben decided the spec's MUST requirements are built, not removed.

## What changes

- A new table `openregister_audit_trails_archive` with the same columns as `openregister_audit_trails`. A row keeps its id, `created`, `hash` and `previous_hash` when it moves, so the chain is unchanged.
- The setting `audit.archiveAfter`, an ISO 8601 duration (for example `P2Y`). Unset means no archiving.
- A background job moves rows older than that age, oldest first, in batches. Each batch is copied and then deleted in one transaction. The newest row of the trail is never moved, so the chain head stays in the live table.
- `GET /api/audit-trails/archive` reads archived rows with the filters and pagination of `GET /api/audit-trails`, for administrators and the auditor group, like the index.
- `AuditHashService::verifyChain()` reads the archive before the live table, in id order, so one walk verifies the chain across the boundary. The report names the boundary id.

## Out of scope

Moving rows back from the archive, and compressing or exporting it to cold storage.
