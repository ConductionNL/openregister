# Proposal: deleted-scans-skip-empty-tables

## Why
The trash reads every magic table: `GET /api/deleted/statistics` runs the
cross-table deleted count three times (total, today, last seven days) and
`GET /api/deleted` scans every table for deleted rows. On a fleet install
(dossiq + pipelinq demo data: 397 schemas) that is one query per table per
walk, most of them on tables without a single row: 232-263 ms and 205-222 ms
alone on the sandbox reference stack, over the 100 ms API budget (ADR-124).

## What changes
- Before such a walk, the tables it would read are probed once for rows
  (`EmptyTables::tablesWithoutRows`: the catalogue's estimate picks the
  candidates, one exact UNION ALL count decides), as the dashboard totals do
  since openregister#11670.
- A table without any row is passed by: it holds no deleted row for any
  reader. A failed probe passes none by. Answers are unchanged.
