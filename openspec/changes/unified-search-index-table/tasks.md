# Tasks — unified search index table

## 0. Decide
- [ ] 0.1 Measure the magic-table path (with `searchable-property-index`'s trigram indexes) on an install with many searchable schemas; build the table only if it is too slow.

## 1. Index-backed unified search (moved from unified-search-magic-table-storage group 3)
- [ ] 1.1 The index table row shape (object_uuid, register_id, schema_id, title, excerpt, search_text tsvector, organisation, owner, published), with its migration.
- [ ] 1.2 Write-path hook: upsert/remove the index row on magic-table object save/delete.
- [ ] 1.3 Backfill `BackgroundJob` to seed index rows for existing objects; chunked + resumable.
- [ ] 1.4 `ObjectsProvider` reads from the index (single query, allow-list + RBAC/tenant/published predicates) behind a feature flag; falls back to the magic-table path when the index is empty/disabled.
- [ ] 1.5 PHPUnit: `ObjectsProviderTest` covers index hit, fallback path, and RBAC/tenant filtering.

## 2. Verification
- [ ] 2.1 The Newman collection `openregister-unified-search-across-registers` stays green with the index on.
- [ ] 2.2 `composer check:strict` clean.
