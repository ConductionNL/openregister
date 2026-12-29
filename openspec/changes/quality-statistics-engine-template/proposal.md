# Quality statistics as an engine template

## Why

The data quality page reads `GET /api/objects/quality/{register}/{schema}/stats`, which
`QualityStatisticsService::statisticsFor()` computes in its own code: an average score, a count
per status (`good`, `fair`, `poor`) and a ten-bucket histogram over `[0, 1]`. That is a report,
but it is computed, exported and scheduled outside OpenRegister's report engine, so it has no
csv, xlsx, ods, html or pdf export and cannot be scheduled. Epic ConductionNL/.github#1208 moves
every platform report onto the engine; this change does it for the quality statistics
(story ConductionNL/openregister#17188).

## What changes

- A report template `quality-statistics` ships in openregister's report template register
  (`lib/Settings/report_templates_register.json`), owned by openregister. It has three sections
  over the objects of one register and schema: a metric section (average and count of the
  score), a `classify` section (good, fair, poor) and a `histogram` section over the score.
- The template takes the parameters `register`, `schema`, `goodThreshold` and `fairThreshold`.
  The stats route reads the thresholds from the schema's `x-openregister-quality` annotation
  (falling back to 0.8 and 0.5, as `QualityScorer::status()` does) and passes them in, so the
  buckets keep honouring each schema's own thresholds.
- Three small engine additions the template needs, each usable by any template:
  1. A field `@self.<column>.<key>` reads one key inside a metadata column. The on-save listener
     writes the score to `@self.quality.score`; a template must be able to read it there.
     A section's `field` may also be a list, `["@self.quality.score", "qualityScore"]`, and then
     the first field with a value counts, so a schema that still declares a `qualityScore`
     property and has objects scored before the envelope existed is read as today.
  2. A condition operand `$<name>` reads a declared template parameter. A classify rule's
     condition is text, and a value must never be spliced into text, so the parameter is not
     bound as a `{"$param": ...}` filter marker: `ReportParameters::bind()` hands the typed
     values to the section, and `ReportCondition` resolves `$goodThreshold` from them when it
     compares. An undeclared `$name` is refused before anything is read.
  3. `SUM`, `AVG`, `MIN` and `MAX` of a key inside a metadata column are taken over
     the per-object values, as `MEDIAN` already is, because the aggregation runner reads columns
     and `@self.quality.score` is a key inside the `quality` json column.
- Two smaller fixes the template needs: the data source's `register` and `schema` may be
  `{"$param": ...}` markers (binding reaches only `filters` today), and the `report-templates`
  schema lists `histogram` as a section type (the engine renders one, but the schema's enum
  refuses a stored template that has it).
- The histogram needs no engine change: the engine's buckets already hold their lower bound and
  not their upper bound (`under 0.1`, `0.1 to under 0.2`, ..., `0.9+`), which are the old
  `[min, max)` buckets with the last one closed, because a score is never above 1. The route
  maps each engine bucket back to `{min, max, count}`.
- `GET /api/objects/quality/{register}/{schema}/stats` keeps its URL and response shape
  (`average`, `total`, `buckets`, `histogram`) and answers from the engine's json render of the
  template; a `format` query parameter returns the engine's other writers. The data quality page
  keeps reading that route, so the frontend does not change.
- `QualityStatisticsService::statisticsFor()`, `QualityStatisticsRun` and their tests are
  removed once a parity test shows the template gives the same figures on a fixture.

## Out of scope

The lowest-quality listing (`GET /api/objects/quality/{register}/{schema}`, `lowestQuality()`)
is a paged object list, not a report, and stays as it is. `QualityStatisticsService` therefore
keeps that method; only the statistics half moves. The duplicate-candidate listing is not
touched.

## Deliberate differences

None in the figures. The average is rounded to four decimals by the template's metric
`AVG(@self.quality.score)` with `decimals: 4`, as today. The total is the sum of the histogram's
buckets, which counts exactly the objects with a score, as today. An object without a numeric score is not counted in any
section, as today.

## Impact

- `lib/Settings/report_templates_register.json`: the new template.
- `lib/Search/Service/Reporting/ReportRowFields.php`, `ReportParameters.php`,
  `ReportCondition.php`, `ReportConditionParameters.php`, `ReportClassifier.php`,
  `ReportSectionQuery.php`, `ReportObjectMetrics.php`, `ReportValueAggregate.php`: the three
  engine additions, with tests.
- `lib/Controller/QualityController.php`: `stats()` renders the template.
- `lib/Service/Quality/QualityStatisticsService.php`, `QualityStatisticsRun.php`,
  `lib/Kernel/Contracts/Core/QualityStatisticsServiceInterface.php`: the statistics half removed.
- ADRs followed: the fleet's ADR-022 (one OpenRegister-owned abstraction per concern, here the
  report engine). The engine reads objects with the caller's rights, as `statisticsFor()` does
  through `ObjectService::findAll` today.
