# The audit totals per register and schema are read from a covering index

## What was wrong

`GET /api/dashboard` and the registers list with stats read
`COUNT(id), SUM(size)` of `openregister_audit_trails` grouped by register and
schema (one grouped read since #11429 and #11432). The existing
`(register, schema, created)` index cannot answer `SUM(size)`, so the read
visits every row of the trail: 31 ms on a fleet install with 27,000 rows, and
proportionally more on a production trail.

## What changes

- Migration `Version1Date20261129070000` adds `or_audit_reg_schema_size` on
  `(register, schema, size)`. The grouped read becomes index-only (MariaDB
  EXPLAIN: `Using index`); 31 ms -> 5 ms on the same data.
- The migration is idempotent and skips a table without the columns, as the
  earlier audit index migration does.

## Cost

One more secondary index per audit row written. The index is built once during
the upgrade, which runs in maintenance mode.
