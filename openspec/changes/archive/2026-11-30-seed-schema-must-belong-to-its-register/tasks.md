## 1. Guard

- [x] 1.1 `seedSchemaIsForeign(Register, Schema, ?appId)` in `ImportHandler`, with a warning naming register, schema and owner.
- [x] 1.2 Call it in the `components.objects` loop (count as `skipped.objects`), in `resolveImportRegisterSchema()` (return a null schema) and in `importSeedDataObjects()` (count as `skipped.seedObjects`).

## 2. Verification

- [x] 2.1 `tests/Unit/Service/Configuration/ImportHandlerForeignSeedSchemaTest.php` drives the real `importFromJson()`: the stale `organization` seed is skipped while the sibling `catalog` seed is saved (fails on the old code); the app's own unlinked schema, an ownerless schema and a cross-app seed into a register that lists the schema are all still saved.
- [x] 2.2 The Configuration unit suite stays green.
- [x] 2.3 (2026-11-30, sandbox NC 34 + PostgreSQL 16, OpenRegister main 12774b4c with the unrelated #11489/#11490 applied, dossiq + opencatalogi development. The stale opencatalogi `default-org` seed is already gone from opencatalogi development, so the stackiq/opencatalogi order can no longer reproduce; checked the same guard with an equivalent seed: a `occ openregister:seed:import` file whose register `seedcheck` lists only its own `note` seeds one `note` and one object naming dossiq's `case` (application dossiq, not listed). Result: `objects 1/1/0 imported/skipped/failed`, the warning "Skipping seed object: its schema belongs to another app and is not in its register" with registerSlug seedcheck, schemaSlug case, schemaApplication dossiq; the `note` row is stored and no `case` row was written anywhere.) Live: install opencatalogi on a stack where stackiq is installed; the `default-org` seed is skipped with the warning and no row lands in a publication x organization table.
