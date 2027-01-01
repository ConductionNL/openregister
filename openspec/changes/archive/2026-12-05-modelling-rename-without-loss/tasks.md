# Tasks: modelling-rename-without-loss

## 1. Schema rename operation

- [x] 1.1 `formerSlugs` on `Schema` with a migration; `renameSchema` operation in `SchemaMigrationPlanner` rewriting `$ref` and `items.$ref` in other schemas, with preview output. Verify: `SchemaMigrationPlannerRenameSchemaTest` covers plan, run and rollback.
- [x] 1.2 Preview warnings for flows, notification rules and saved views that name the old property or slug. Verify: unit test with one saved view naming the property.
  Built: `POST /api/schemas/{id}/migrations/preview` answers `warnings` beside `results`: every flow (trigger schema, nodes, edges, annotations), schema `x-openregister-notifications` block and saved view (query, presentation) that names the `from` of a `rename` or `renameSchema` step, as a whole token or a key, with the paths where. Nothing is rewritten (D-5). `RenameReferenceWarnings` (Core) reads the flows and views through two Kernel contracts, `FlowNamingDocumentsInterface` and `ViewNamingDocumentsInterface`, answered by `FlowNamingDocuments` (Processes) and `ViewNamingDocuments` (Search) and bound in their own wiring, so no area edge is added. Tests: `RenameReferenceWarningsTest` (6), `FlowNamingDocumentsTest` (3), `ViewNamingDocumentsTest` (2), `SchemaMigrationControllerRenameWarningsTest` (1, one saved view naming the property).

## 2. Resolution

- [x] 2.1 `SchemaMapper::findBySlug()` fallback to `formerSlugs` under the organisation filter, current slug first. Verify: unit tests for fallback and for a former slug taken by another schema.
- [x] 2.2 `Deprecation` and `Link` headers on object responses resolved through a former slug. Verify: API test on `GET /api/objects/{register}/{old-slug}`.
- [x] 2.3 Register import matches by former slug. Verify: import test that an app descriptor with the old slug updates the renamed schema and creates nothing.

## 3. Interface

- [x] 3.1 Migrations tab on `SchemaDetails.vue` with run list, operation builder, preview, run and rollback. Verify: `tests/e2e/schema-rename.spec.ts` renames a property, sees the preview count, runs it and finds the data under the new name.
- [x] 3.2 Schema rename in the same tab. Verify: same e2e renames a schema and the old API path still answers with the headers.

  Built: `src/views/schema/SchemaMigrationsTab.vue` (service `src/services/schemaMigrations.js`), tab `Migrations` on `SchemaDetails.vue`; unit `SchemaMigrationsTab.spec.js` (7). The first live run found the field rename LOSING values: it reported `migrated: 2` while both objects came back without the value, because an object is stored one column per declared property and the new name was not declared. `PropertyRenameDeclarations` now declares the target (with the source's definition) before any value moves, retires the source when the run completes without a failure, and a rollback restores the definitions first; `PropertyRenameDeclarationsTest` (8). `tests/e2e/schema-rename.spec.ts`: 2 passed on Nextcloud 34 + PostgreSQL 16 with cron running (field rename through the tab, values read back under the new name, rollback; record-type rename, old path answers with `Deprecation` and a `Link` to the new slug). Known leftover: after a field rename is rolled back, the new name's column keeps its copy of the value, so an object read still shows it beside the restored field until the next schema sync drops the column.

## 4. Docs

- [x] 4.1 `docs/` page on renaming fields and record types, including the old path signal. `docs/user/renaming-fields-and-record-types.md`.

Acceptance:
- No object loses a value in a rename, and rollback restores the previous state.
