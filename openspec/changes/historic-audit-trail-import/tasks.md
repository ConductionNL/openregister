# Tasks

- [x] 1. Migration: nullable `occurred_at` (datetime) on `openregister_audit_trails`, with an index on `(object_uuid, occurred_at)`; `AuditTrail::$occurredAt` with getter/setter and `jsonSerialize()` output.
- [x] 2. Include `occurredAt` in the hashed entry data of `AuditTrailMapper::createAuditTrailEntry()` and in the chain verifier (`RechainAuditTrailCommand` and the verify path), null-safe for existing rows.
- [x] 3. `RegisterImportCall` / `ImportService`: read `@self.history` per row; refuse it with 400 when `historic` is not set; validate each entry (`action`, parseable `at`) and report a bad entry as that row's error.
- [x] 4. After the object of a row is saved, write its history entries oldest first through `createAuditTrailEntry()` with `cause: import`, the import's `importJobId`, `user`, `userName`, `changed` and `occurredAt`.
- [x] 5. Import rollback by `importJobId` removes the imported history rows together with the objects. (Tombstoned through the ledger, reason `import-rollback`: the trail is append-only, so the payload goes and the chain still verifies; reported as `historyRemoved`.)
- [x] 6. Object history and audit list: order by `COALESCE(occurred_at, created)`; show the original author and an "Imported" marker (l10n: `t('openregister', 'Imported')`, every locale per the l10n rules).
- [ ] 7. (partly: history written with original moment and cause/importJobId, tampered occurredAt changes the sealed form, bad entries refused, rows carry their history, rollback tombstones only the job's imported history) PHPUnit: history written with original moments and chain verifies; bad entry fails only its row; 400 without `historic`; 403 for a non-administrator; rollback removes history; tampered `occurredAt` breaks verification.
- [ ] 8. Check with opencatalogi and softwarecatalog that ordinary imports and audit lists are unchanged.
- [ ] 9. Quality gate: `composer check:strict`, `npm run test:l10n`, `npm run test:l10n:parity`, and the unit tests.
