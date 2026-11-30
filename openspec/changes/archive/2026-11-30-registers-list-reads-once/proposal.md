# The registers list with stats reads its schemas and audit totals once

## What was wrong

`GET /api/registers?_extend[]=schemas&_extend[]=@self.stats` (the OpenRegister
Registers page) read and hydrated every schema of the page twice per request:
once for the per-schema object counts (`RegisterStatistics::schemaCounts()`)
and once for the expansion (`RegisterSerializer::warmSchemaCache()`). With 529
schemas that is ~50 ms each. It also counted the audit trail of each register
with its own statement, 35 statements on a fleet install.

## What changes

- `RegisterStatistics::schemasOf()` is public, and `schemaCounts()` takes the
  schemas when the caller already has them.
- `RegisterListExtension` carries the schemas the caller read. The serializer
  starts its warm-up from them and reads only the ids it still lacks.
- The controller reads the page's schemas once for both. It reads the audit
  totals of the page's registers in one grouped query
  (`statisticsTotalsPerPair`), summed per register, for administrators only. A
  failed read leaves each register to its own count, as before.

The answers are byte-identical.

## Out of scope

- The per-schema object counts themselves, and the 3 MB response.
