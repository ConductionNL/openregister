---
kind: code
---

## Why

`unified-search-magic-table-storage` made unified search correct on magic-table
storage: a schema-only search resolves its registers, and a wide UNION drops to
a metadata-only projection instead of failing. It still scans every searchable
magic table per keystroke, which does not scale to installs with hundreds of
searchable schemas.

That change planned to read from the `search-index` capability. That capability
was removed with Solr and now guards that no external index exists, so the index
is a new storage design inside OpenRegister's own database. It is split out here
so the correctness half could ship and be archived on its own.

## What Changes

- A per-object index table: object uuid, register, schema, title, excerpt, a
  full-text column, organisation, owner, published.
- Magic-table save and delete upsert or remove the object's row.
- A chunked, resumable background job backfills existing objects.
- `ObjectsProvider` reads the index in one query with the searchable-schema
  allow-list and the RBAC, tenant and published predicates as WHERE clauses,
  behind a feature flag, and falls back to the magic-table path when the index
  is empty or off.

## Capabilities

### Modified Capabilities
- **unified-search-provider** — SHOULD use a per-object index for scale.

## Open question

Whether a second copy of every searchable object's text is wanted next to the
per-table trigram indexes of `searchable-property-index`, or whether those
indexes, once used by the planner, already make the magic-table path fast
enough. Measure the magic-table path on a large install before building.
