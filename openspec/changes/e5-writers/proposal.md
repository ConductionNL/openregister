# E5 writers: every report writer renders a pivot section

## Why
A grouped section with `groupBy` and `columnBy` returns a cross table under `pivot` (change `e5-pivot`), but the writers only read `groups`. A csv, xlsx, ods, html or pdf report showed the row totals and lost the columns.

## What changes
- A pivot section also answers as a table with named columns (`table: {columns, rows}`), the shape every writer already renders for the Woo annual report.
- The header is the row field, one column per `columnBy` value and `Total`. Each row is its key, its cells and its row total; the last row holds the column totals.
- A pair without a cell is 0 for count and sum, and empty for avg, min and max.
- The corner cell stays empty: no grand total is right for every metric.
- Because all five writers read the same table, no writer has its own pivot code.

Several metrics per group (openregister#17220, PR #17222) answer in the same `{columns, rows}` table, so they render in every writer through the same path.

Out of scope: a grand total, and a pivot combined with several metrics in one section.
