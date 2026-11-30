## Why

A filter reaches the aggregation endpoints through the query string, so every
value is text: `filter[isDraft]=false`. Text against a boolean property counted
wrong on both paths:

- The PHP path compared `(string) false` (`''`) with `'false'` and matched no
  row. dossiq's My work tiles ("my open cases" and its siblings) showed 0 where
  the list endpoint counts 12.
- The native path bound `'true'` against MySQL's TINYINT column, which MySQL
  reads as 0: `isFinalStatus=true` counted the open cases (15) instead of the
  closed ones (4), and `isDraft=true` and `isDraft=false` both counted all 19.

And on MySQL and SQLite an ungrouped figure (a stat tile) never ran as SQL: the
shape gate kept it for Postgres, so every tile read up to 10,000 whole objects
into PHP to count them, about 900 ms per tile on 4,900 cases, and silently
truncated past the cap. `nativeAggregateSql()` already had a MySQL/SQLite
expression for every metric.

## What Changes

- The aggregation filter reads the query-string spellings `true`/`false`/`1`/`0`
  of a property the schema types as `boolean` as booleans, before either path
  runs (ad-hoc and named aggregations alike). Other properties and other text
  are untouched.
- The native path binds a boolean as `1`/`0` on MySQL and SQLite and as
  `true`/`false` on Postgres.
- The PHP path compares a boolean side as a boolean (`'0'`, `'1'`, `'true'`,
  `'false'` on the other side read as one).
- The ungrouped shape runs natively on every recognised platform; the PHP path
  stays the answer for an unknown platform and for what the native SQL cannot
  express.

## Impact

- Affected specs: `aggregation-api` (two added requirements).
- Affected code: `lib/Service/Aggregation/AggregationRunner.php`, new
  `lib/Service/Aggregation/BooleanFilterValues.php`.
- API: same endpoints and shape. A boolean-filtered figure now matches the list
  endpoint; an ungrouped figure on MySQL/SQLite reports `backend: mysql` /
  `sqlite` instead of `php-fallback` and is no longer truncated at 10,000 rows.
