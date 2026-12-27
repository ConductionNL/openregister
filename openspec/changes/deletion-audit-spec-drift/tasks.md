# Tasks

- [x] 1.1 Decide each of the six scenarios: change the spec or build the behaviour (DECIDED by Ruben, 27 Dec 2026: build all five)
- [ ] 1.2 Update `openspec/specs/deletion-audit-trail/spec.md` through this change
- [ ] 1.3 Build what is decided, with unit tests
  - [x] 1.3.1 Government records: refuse an `objectDeleteRetention` under ten years while an archival schema exists (400)
  - [x] 1.3.2 Purge: write a `system.purge` audit row per purged object
    - [x] 1.3.2a `ExpiredDeletionPurge` purges one due row: refusals, scope, destruction record, `system.purge` row, then the delete
    - [x] 1.3.2b A daily job pages the deleted rows across the magic tables (`findDeletedPageAcrossAllMagicTables`, no RBAC, no tenancy) and hands each to the purge under the system actor
  - [ ] 1.3.3 Erasure: build `gdpr.pseudonymized` for the three erasure scenarios
    - [x] 1.3.3a `AuditTrailPseudonymiser` hashes the subject's values in an object's diffs, leaves `user`, deletes nothing, records `gdpr.pseudonymized` and re-seals
    - [x] 1.3.3b `DataSubjectRequestService::erase` calls it for every object of the subject, deleted ones included, and the spec delta names the tests
  - [x] 1.3.4 Hash chain: reword the scenario to the sweep that seals cascade rows
- [ ] 1.4 Link each remaining scenario to its tests
