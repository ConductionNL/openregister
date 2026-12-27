## ADDED Requirements

### Requirement: A report section may count distinct values

A `total` or `grouped` report section, and a calculated metric through `COUNT_DISTINCT(field)`, MAY use the metric `count_distinct` on a field. It MUST count the different non-null values of that field among the rows the caller may read, in total or per group. The metric MUST name a field. A cross-register report MUST refuse it, because adding per-register figures would count a value that is in two registers twice. Existing templates MUST give the same figures as before.

#### Scenario: A grouped section counts distinct values
- GIVEN completions with `userId` and `lessonSlug`, where one person completed the same lesson twice
- WHEN a `grouped` section by `userId` uses the metric `count_distinct` on the field `lessonSlug`
- THEN that person's figure counts the lesson once

#### Scenario: A total section counts distinct values
- GIVEN the same completions
- WHEN a `total` section uses the metric `count_distinct` on `userId`
- THEN the figure is the number of different people

#### Scenario: The metric names a field
- GIVEN a section or an aggregation with the metric `count_distinct` and no field
- WHEN it is asked for
- THEN it is refused with the message that the metric MUST specify a field

#### Scenario: A cross-register report refuses a distinct count
- GIVEN a cross-register report asked for `count_distinct`
- WHEN it runs
- THEN it is refused before any register is read

#### Scenario: Existing templates are unchanged
- GIVEN the shipped report templates
- WHEN they render before and after the change
- THEN every figure is the same, and the user's read rights still limit what is counted
