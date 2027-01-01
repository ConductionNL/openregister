# A total section renders its metric list

## Why

A `total` section with `metrics` fell through to the plain total and answered the object count, with no
table and no error ("Outstanding points: 6", the number of accounts, where 5,500 points were outstanding).
pipelinq's loyalty and lead pipeline templates hit it (ConductionNL/pipelinq#6875, #6889).

## What changes

- A `total` section with `metrics` renders one table row with one cell per metric and no group column,
  in the same `table` the writers already take, so csv, xlsx, ods, html and pdf carry the same figures.
- The metric list, and every calculated expression in it, is checked when the template is validated,
  before anything is read, so an
  expression the language cannot read (`SUM(a, a>0)`) is refused with its message instead of failing at render.
- Functions that need a per-object read (`DATEDIFF`, `SUMPRODUCT`, `SUMEXPR`) or percentiles (`MEDIAN`, `P<n>`), or another
  section (`WITHIN`, `GROUPS`) are refused at render in a total's list, naming the function.

## Impact

`ReportSectionQuery`, `ReportRowSections` and the new `ReportTotalSection`. Total sections without
`metrics` are unchanged.
