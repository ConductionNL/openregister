---
kind: code
depends_on: []
---

# Proposal: schema-hydrated-once-per-request

## Why

One object list read resolved the same schema row up to three times in one
request, and built a `Schema` from it each time (`Schema::fromRow` plus
composition): the register-scoped resolution of the requested schema slug
(`findBySlugInIds` / `findInIds`), the render (`find($id, _multitenancy: false)`)
and the column map of the rows' table (`find($id)`). The scoped lookups kept
their answer only in their own memo, so the identity map that `find()` reads
never saw it. Measured on a dossiq case list read (excimer, 40 calls): ~7 ms of
schema loading per read, about half of it hydration.

## What changes

- A schema row is hydrated at most once per request. Whatever lookup picks the
  row (a register-scoped slug or identifier, a filtered or an unfiltered
  `find()`), the built schema is remembered under the row's id for unfiltered
  lookups, because the row with that id is what `find($id, _multitenancy: false)`
  resolves to (an exact id always wins).
- A later lookup still runs its own query to decide which row it names (the
  organisation filter and the register's schema list are asked as before), and
  only then takes the schema already built for that row instead of building it
  again.
- Nothing is shared across requests and no lookup answers from another
  lookup's identifier: a slug or uuid found inside one register never answers
  an unscoped slug or uuid lookup.

## Out of scope

- Cross-request caching of hydrated schemas.
- The organisation filter of `MagicMapper::loadColumnToPropertyMap` (it keeps
  its filtered `find()`; only its hydration is shared).
