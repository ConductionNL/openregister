# The dashboard's orphaned-items walk reads the registers' schemas once

## What was wrong

Every dashboard answer ends with the Orphaned Items entry, whose walk
(`DashboardService::validCombinations()`) finds each register's linked schemas
one by one through `RegisterMapper::getSchemasOfRegister()`. An unscoped answer
gets away with it because its statistics walk bulk-reads every pair's schema
first. A register- or schema-scoped answer (`GET /api/dashboard?registerId=…`,
`?_totals=1&registerId=…`: register detail pages) bulk-reads only its own pairs,
so the orphaned walk read every other register's schemas with one query each:
~380 queries and ~67 ms on a fleet install, making a scoped answer slower than
the unscoped one (128-134 vs 107-125 ms for the totals).

## What changes

- `DashboardService::validCombinations()` loads the numeric schema ids every
  register links (each once) with one `SchemaMapper::preloadUnfiltered()` before
  the walk; the walk's own finds then hit the request cache. A failed bulk read
  leaves each schema to its own read, as before.

Answers are identical.
