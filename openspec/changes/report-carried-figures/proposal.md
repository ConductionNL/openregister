# A report section carries a figure from period to period and compares two figures as a flag

## Why

A section with `years: N` repeats over N periods, but the periods do not feed each other. A reserves overview
(ConductionNL/shillinq#4302) needs each year to open on the previous year's closing balance, a reserve to start from
its own opening balance in its first year, and two flags saying whether the closing balance is under a floor or over
a ceiling that are fields of the reserve. Today that has to be coded; it should be a template (openregister#21209).

## What changes

- A grouped section with `years` MAY declare `carry: {into, from, start}`. `into` names the metric that opens a
  period, `from` the metric that closes it. In every period but the first, a group's `into` value is its `from` value
  of the period before. In the first period it is the group's `start` metric, or zero when `start` is absent or the
  group has no value there (zero, never null).
- A grouped section MAY declare `flags`, a list of `{name, left, op, right}`. `left` and `right` each name a metric
  of the row; a field of the group enters as a metric over that field (`max` of `floor`); `op` is one of `<`, `<=`, `>`, `>=`, `=`, `!=`. Each row carries `name` as true
  or false; a missing operand gives false.
- A `carry` without `years`, a `carry` or flag naming an unknown metric, and an unknown `op` are refused before
  anything is read. Templates without these options render as before.

## Impact

- New `ReportCarriedFigures` (the carry over the period blocks and the flag columns), `ReportCarriedFiguresCheck`
  (the refusals) and `ReportFigureComparison` (the comparisons), called from `ReportTemplateGenerator`; and
  docs/Features/report-template-periods.md.
