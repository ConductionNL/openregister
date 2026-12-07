# The dashboard read carries schema ids and statistics, not every schema in full

## What was wrong

`GET /api/dashboard` (the dashboard store's `fetchRegisters()`: the OR Dashboard
sidebar, the register detail page, the register/schema cards) answers one entry per
register, and each entry embeds every schema of that register in full
(`Schema::jsonSerialize()` plus its statistics). The same page has already read the
same schemas from `GET /api/schemas`. On a fleet install (dossiq + pipelinq: 397
schemas, 32 registers) the answer is 2.2 MB, of which 1.34 MB is schema
`properties`, and the read takes 166-176 ms against the 100 ms API rule; Nextcloud's
CompressionMiddleware alone spends ~53 ms gzipping it in PHP and the JSON render ~8 ms.

## What changes

- `GET /api/dashboard?_schemas=stats`: each register entry's `schemas` holds only
  `{ id, stats }` per schema, the same schemas in the same order with the same
  statistics. Without the parameter the answer is unchanged.
- The dashboard store asks for `_schemas=stats` and puts the schema objects back
  from the schema store's own list (read in the same wave, shared), each with its
  dashboard `stats`. When a register lists a schema the list does not hold (a schema
  the reader's list does not show, an orphan id) or a read fails, it reads the full
  answer as before, so the store holds exactly what it held before.

## Out of scope

- The totals-only read (`_totals=1`) and the panels read: unchanged.
- The register entries themselves (register configuration stays in the answer).
