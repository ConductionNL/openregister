# Deletion audit trail: build what the spec promises

## Why

Six scenarios in `deletion-audit-trail` describe behaviour the code does not have, so none of them can be linked to a test (ConductionNL/openregister#17738). Ruben decided on 27 Dec 2026 to build the five missing behaviours rather than move them out of the spec. The sixth, "Audit entries are hash-chained", only needs its wording fixed: ADR-003 Rule 1 makes the seal sweep the only sealer.

## What changes

- **Government records keep deleted objects for ten years.** While any schema declares `x-openregister-archival` (the one definition of a legally retained record, `Schema::hasArchivalAnnotation()`), `PUT /api/settings/retention` refuses an `objectDeleteRetention` under ten years with 400. The scenario named a register flag `archive.governmentRecord`, which does not exist; registers carry no archive settings, so the rule reads the schema annotation every delete door already asks.
- **The purge writes an audit row per purged object** (`system.purge`): a daily `ExpiredDeletionPurgeJob` purges every row whose `purgeDate` passed, through the same refusals and destruction record as `deleted#destroy`.
- **The three erasure scenarios** get the `gdpr.pseudonymized` operation: an erasure hashes the subject's values in the audit trail of every erased object, and of a soft-deleted object the caller may read, keeps the acting user, deletes no entry and re-seals the chain. A purged object's trail (no row left to check read rights against) is follow-up work.
- **Hash-chain wording**: a cascade row is written unsealed and sealed by the sweep.

## Impact

- `lib/Service/Settings/GovernmentRetentionFloor.php` (new), `ObjectRetentionHandler`, `ConfigurationSettingsController::updateRetentionSettings`.
- Spec `deletion-audit-trail`.
- ADRs followed: ADR-003 (immutable hash-chained audit trail), ADR-022 (OpenRegister owns retention and audit), ADR-105 (controllers translate a service's refusal into a response).

## Notes for the remaining work

- **Purge.** No job purges expired soft-deleted rows today; the only permanent delete is `deleted#destroy` (`DeletedController::performDestruction`), which writes the destruction record through `DeletedDestructionSteps::scopeAndRecordDestruction()` before `objectEntityMapper->delete()`. The purge job should reuse those steps per row (so archival refusals, legal holds and destruction scopes apply the same way), select rows whose `purgeDate` has passed in bounded batches, run under the system actor, and write a `system.purge` audit row per purged object before the delete. A refused row stays and is reported, never skipped silently.
- **Erasure.** The three erasure scenarios need a `gdpr.pseudonymized` action on audit rows that replaces the data subject's personal data in a deletion entry's snapshot while keeping the deleting actor, and that is refused while the record is under legal hold (`ArchivalRetentionGuard`, retention wins over erasure).
