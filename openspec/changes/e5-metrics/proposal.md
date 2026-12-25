# e5-metrics

## Why
A report built as a template needs several figures per group, such as the count, the average duration and the total amount per channel. A grouped section named one metric only, so every such report needed app code.

## What
A grouped section may list `metrics`. Each group becomes one row with one value per metric, in the listed order. An unknown metric refuses the template and names the entry. A section without `metrics` behaves as before.

## Gap found
`FilterParams` and the aggregation runner already accept `metrics` for grouped queries. The report engine never passed the list on (`ReportSectionQuery`), and the template check did not validate it (`ReportTemplateGenerator`).
