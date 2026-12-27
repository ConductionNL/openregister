# Deletion audit trail: build what the spec promises

## Why

Six scenarios in `deletion-audit-trail` describe behaviour the code does not have, so none of them can be linked to a test (ConductionNL/openregister#17738). Ruben decided on 27 Dec 2026 to build the five missing behaviours rather than move them out of the spec. The sixth, "Audit entries are hash-chained", only needs its wording fixed: ADR-003 Rule 1 makes the seal sweep the only sealer.

## What changes

- **Government records keep deleted objects for ten years.** While any schema declares `x-openregister-archival` (the one definition of a legally retained record, `Schema::hasArchivalAnnotation()`), `PUT /api/settings/retention` refuses an `objectDeleteRetention` under ten years with 400. The scenario named a register flag `archive.governmentRecord`, which does not exist; registers carry no archive settings, so the rule reads the schema annotation every delete door already asks.
- **The purge writes an audit row per purged object** (`system.purge`). Not built yet.
- **The three erasure scenarios** get the `gdpr.pseudonymized` operation. Not built yet.
- **Hash-chain wording**: a cascade row is written unsealed and sealed by the sweep.

## Impact

- `lib/Service/Settings/GovernmentRetentionFloor.php` (new), `ObjectRetentionHandler`, `ConfigurationSettingsController::updateRetentionSettings`.
- Spec `deletion-audit-trail`.
- ADRs followed: ADR-003 (immutable hash-chained audit trail), ADR-022 (OpenRegister owns retention and audit), ADR-105 (controllers translate a service's refusal into a response).
