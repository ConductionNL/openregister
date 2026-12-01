# The dashboard reads its audit totals in one grouped query

## What was wrong

`GET /api/dashboard` counts audit trail rows three ways: the instance totals
(one full count), each register's and pair's totals (one grouped read over the
answer's registers), and the orphaned rows (one count with an exclusion per
valid register/schema combination). On a fleet install (35 registers, 529
schemas, 573 combinations, ~27,000 audit rows) the orphan count carries 573
`(register IS NULL OR register <> ?) OR (schema IS NULL OR schema <> ?)` clauses
and takes ~300 ms on MariaDB; the three reads together ~360 ms of a ~930 ms
answer, against the 100 ms API rule.

## What changes

- `AuditTrailStatistics::totalsOfEveryPair()` (via
  `AuditTrailMapperInterface::statisticsTotalsOfEveryPair()`): one query
  grouped by register and schema over the whole table, keyed by the stored
  values ('' for none). Null when the read fails.
- `DashboardService` answers from that one read: the instance totals are the sum
  over every pair, a register and a pair as before, and the orphans the sum over
  the pairs that are not a valid combination (a row is valid only when both its
  stored register and schema equal a combination's ids, exactly as the exclusion
  query compares them).
- When the every-pair read is not available the answer falls back to the reads
  of before (grouped per register, then a count per scope).

The answer is byte-identical.

## Out of scope

- The per-pair object COUNT statements, and the size of the response itself.
