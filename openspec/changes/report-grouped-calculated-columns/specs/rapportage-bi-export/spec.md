## ADDED Requirements

### Requirement: A grouped report section MAY list calculated columns per group

A grouped section's `metrics` MAY hold entries with an `expression` (and `decimals`, `as`, `label`) next to plain `metric` entries. Each expression is evaluated per group over the objects the caller may read, with `SUMPRODUCT` and `COUNT_DISTINCT` supported. The table has one row per group and one column per entry in the configured order. A column that cannot be computed for a group reads 0.

#### Scenario: Calculated columns per group
- @e2e exclude {no screen: a report template is evaluated by the reporting service when it renders; asserted by tests/Unit/Search/Service/Reporting/ReportGroupedColumnsTest.php::testCalculatedColumnsAreListedPerGroupInTheConfiguredOrder}
- **GIVEN** objects `{query: a, clicks: 3, impressions: 10, position: 2, page: /x}`, `{query: a, clicks: 1, impressions: 30, position: 8, page: /y}` and `{query: b, clicks: 0, impressions: 5, position: 4, page: /x}`
- **WHEN** a grouped section with `groupBy: query` and columns `SUM(clicks)`, `SUM(impressions)`, `SUM(clicks) / SUM(impressions)` (4 decimals), `SUMPRODUCT(position, impressions) / SUM(impressions)` (1 decimal) and `COUNT_DISTINCT(page)` renders
- **THEN** group `a` reads 4, 40, 0.1, 6.5 and 2, group `b` reads 0, 5, 0, 4 and 1, one row per group and one column per metric in the configured order

#### Scenario: Rights limit every column
- @e2e exclude {no screen: asserted by tests/Unit/Search/Service/Reporting/ReportGroupedColumnsTest.php::testOnlyTheObjectsTheCallerMayReadCountInEveryColumn}
- **GIVEN** a user who may read only some of the objects
- **WHEN** the section renders for that user
- **THEN** every column, the per-object SUMPRODUCT included, counts only the objects that user may read

#### Scenario: A ratio over an empty denominator
- @e2e exclude {no screen: asserted by tests/Unit/Search/Service/Reporting/ReportGroupedColumnsTest.php::testARatioOverAnEmptyDenominatorReadsZero}
- **GIVEN** a group whose impressions sum to 0
- **WHEN** the CTR and position columns are computed
- **THEN** both read 0, not an error and not empty

### Requirement: A multi-metric section MAY be ordered and cut on its columns

`orderBy` MAY be a list of `{as, direction}` entries naming the section's columns; ties fall to the next entry and then to the group key ascending. `limit` keeps the first groups and the section reports how many groups there were before the cut. An entry naming a column the section does not list is refused before anything is read.

#### Scenario: Ordered and cut on columns
- @e2e exclude {no screen: asserted by tests/Unit/Search/Service/Reporting/ReportGroupedColumnsTest.php::testGroupsAreOrderedOnColumnsCutAndTheUncutCountReported and testATieFallsToTheNextColumnAndThenTheGroupKey}
- **GIVEN** the same section with `orderBy` naming the clicks column, then the impressions column, both descending, and `limit: 1`
- **WHEN** it renders
- **THEN** only group `a` is listed, ties fall to the next column and then to the group key ascending, and the section also reports how many groups there were before the cut

### Requirement: A report expression's SUM takes a condition

`SUM`, `AVG`, `MIN` and `MAX` SHALL take a condition on a field after a comma, `SUM(total, status!='refunded')`, with the same `=` and `!=` forms as `COUNT`, and a grouped section SHALL apply it per group.

#### Scenario: A conditional SUM per group
- GIVEN a grouped section over posTransaction with the expression `SUM(total, status!='refunded') - SUM(total, status='refunded')`
- WHEN the report renders
- THEN each group's column is the sales minus the refunds, rounded to `decimals`, over the objects the caller may read

#### Scenario: A bad condition is refused
- GIVEN `SUM(total, status)` or `SUM(total,)`
- WHEN the template is validated
- THEN it is refused before any object is read

#### Scenario: An unknown condition field is refused
- GIVEN `SUM(total, nothing='x')` on a schema without that field
- WHEN the section renders
- THEN it is refused, naming the field, before any object is read
