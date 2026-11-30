# Tasks

## 1. Server

- [x] 1.1 `SchemaRowCache::entity()` / `keepEntity()`: the hydrated entity under id + stamp + class fingerprint, serialized, `allowed_classes` limited, a fresh copy per read, dropped by `forget()`.
- [x] 1.2 `SchemaMapper::cachedSchemasWithIds()` takes a cached entity, else hydrates and keeps it; probe order kept.

## 2. Verification

- [x] 2.1 PHPUnit: `SchemaRowCacheTest` (fresh equal copy, newer stamp and other id miss, forget drops it, foreign classes and other ids not served), `SchemaMapperScopedRowCacheTest` (entity kept and taken next time, probe order, only the missing row read whole).
- [x] 2.2 Live on the sandbox reference stack with a fleet's schemas: TTFB of the dashboard, registers list and schemas list before and after, answers byte-identical, in the PR body.
