## ADDED Requirements

### Requirement: A grouped report section MUST support two grouping fields and several metrics
A grouped section MAY group by two fields (`groupBy` as a list of two field names) and MAY list several metrics (`metrics`). Both MUST answer as a table with the groups as rows. A pivot MUST carry the total of every row and column and the grand total, computed over the data and not from the cells. A section that lists a metric the engine does not know, a metric without its field, three grouping fields, or two metrics in a pivot MUST be refused before anything is read.

#### Scenario: Pivot by two fields
- GIVEN objects with `type` and `month`
- WHEN a grouped section groups by `type` (rows) and `month` (columns)
- THEN every cell holds the metric for that pair, with row and column totals

#### Scenario: Several metrics per group
- GIVEN a grouped section with COUNT, AVG of a duration and SUM of an amount
- WHEN it renders
- THEN each group is one row with one column per metric, in the order configured
