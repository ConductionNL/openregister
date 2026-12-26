# A calculated report metric can sum the product of two fields

## Why

pipelinq's search query report weights the average search position by impressions: a page-one position seen once must not outweigh a page-three position seen a thousand times. The calculated-metric grammar has COUNT, SUM, AVG, MIN, MAX and DATEDIFF, and none of them multiplies two fields per object. Without that, the report cannot become a template on the engine (ConductionNL/pipelinq#5654).

## What changes

- A new call, `SUMPRODUCT(field, field)`: the sum, over the section's objects, of the first field times the second. `SUMPRODUCT(position, impressions) / SUM(impressions)` is the impressions-weighted mean position.
- It is evaluated like DATEDIFF: the objects are read with the caller's rights through `ReportRowReader`, so an object or property the caller may not read is not counted, and a property the caller may not read at all refuses the metric.
- An object missing either number, or holding something that is not a number, adds nothing.

## Out of scope

Using the call inside grouped sections. That follows with the grouped-section work in #17222.

## Impact

- `lib/Search/Service/Reporting/ReportMetricExpression.php` (grammar) and `ReportSectionQuery.php` (wiring).
- New `ReportFieldProduct.php` (the per-object product sum) and `ReportObjectMetrics.php` (hands DATEDIFF and SUMPRODUCT to their readers, replacing `ReportDateDifference` as `ReportSectionQuery`'s second constructor argument).
- `ReportMetricTokens.php` (the tokenizer) and `ReportMetricEvaluator.php` (the tree walk) move out of `ReportMetricExpression`, so the class stays within phpmd's complexity bound.
- Story: ConductionNL/openregister#17302.
