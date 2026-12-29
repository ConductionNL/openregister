# Tasks

- [x] 1.1 Migration: table `openregister_audit_trails_archive` with the live table's columns and a unique index on id
- [x] 1.2 Setting `audit.archiveAfter` (ISO 8601 duration, unset means off), validated like `audit.administrativeRetention`
- [x] 1.3 `AuditArchiveJob`: move batches of rows older than the setting, copy and delete in one transaction, never the newest row
- [x] 1.4 `AuditHashService::verifyChain()` reads the archive before the live table; the report names `archiveBoundaryId`
- [x] 1.5 `GET /api/audit-trails/archive`: index filters and pagination, administrators and the auditor group
- [x] 1.6 Unit tests for the job, the boundary walk and the controller; a Newman test for the endpoint
- [x] 1.7 Docs: `docs/features/versioning-and-audit.md`
