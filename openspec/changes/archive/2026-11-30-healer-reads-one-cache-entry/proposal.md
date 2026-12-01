# The metadata-column healer answers many tables from one cache entry

## What was wrong

Every first use of a magic table in a request asks the distributed cache
whether its metadata columns are known to be complete: one `get` per table.
`GET /api/dashboard` walks every register/schema table, which is 573 on a fleet
install. That comes to 573 Redis round trips, ~70 ms of a ~550 ms answer.

## What changes

- The healer keeps a healthy-table map as ONE distributed-cache entry per
  metadata column version: bare table name => the time its healthy answer
  expires. A process reads it once. A table it vouches for (unexpired) is
  healthy without a per-table read.
- A table that is inspected and found complete is added to the map with the
  same lifetime as its per-table key (HEALTHY_TTL). A table that cannot be
  healed, and a table that is forgotten (dropped), is taken out. Before taking
  a table out, the healer reads the map again.
- The per-table keys stay as they are and are still read for any table the
  map does not vouch for, so the map fills as tables are inspected (within
  HEALTHY_TTL after an upgrade). A write lost to a concurrent request only
  leaves that table to its per-table key.

## Out of scope

- The per-table COUNT statements of the dashboard walk.
