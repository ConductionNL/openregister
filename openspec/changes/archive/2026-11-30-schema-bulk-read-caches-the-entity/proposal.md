# The schema bulk read caches the hydrated entity

## What was wrong

`SchemaMapper::findMultipleOptimized()` and `preloadUnfiltered()` serve the
dashboard, the registers list and every cross-schema read. They take each
schema's stored row from the host-local row cache, then hydrate it with
`Schema::fromRow()`. Nextcloud's `Entity::fromRow()` runs the magic setter per
column (44 columns: name mapping, type juggling, JSON decoding). For 529 schemas
that is ~59 ms per request (CLI benchmark), while unserializing the same 529
hydrated entities takes ~9 ms.

## What changes

- `SchemaRowCache::keepEntity()` and `entity()` keep the entity as
  `Schema::fromRow()` made it (serialized, so any local cache backend can hold
  it). It is keyed on the row's id and `updated` stamp plus a fingerprint of the
  Schema class's properties and field types, under the row's id prefix, so
  `forget()` drops it with the row. Unserializing allows only `Schema` and the
  date classes. A foreign or unreadable entry is a miss. Each read answers a
  fresh copy.
- `SchemaMapper::cachedSchemasWithIds()` takes the entity when the cache holds
  one for the probed id and stamp, and otherwise hydrates the row as before and
  keeps the entity. The probe's row order is kept.

## Out of scope

- `fetchSchemas()` (also used with narrowed column lists), the single-schema
  identifier read, and composition, which still runs per request on top.
