## ADDED Requirements

### Requirement: A report template MUST render as json in a documented, stable shape
`format=json` MUST return one document with `version` (an integer, raised only when a key is removed or changes meaning), `title`, `description`, `organisation`, `generated` and `sections`. Every section MUST carry `title`, `period`, `type` and `groups` (a list of `key` and `value`); a pivot or multi-metric section MUST also carry `table` (`columns` and `rows`), and a calculated metric MUST carry `metric` (`value`, `decimals`, `unit`, `level`, `thresholds`).

#### Scenario: Render as json
- GIVEN a template with total, grouped, series and metric sections
- WHEN `format=json` is requested
- THEN the response holds every section with its labels, values and the period, in a documented, stable shape
