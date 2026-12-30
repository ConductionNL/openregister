## ADDED Requirements

### Requirement: Quality statistics MUST be rendered by the report engine
The schema-scoped quality statistics SHALL be produced by the report template
`quality-statistics`, shipped in openregister's report template register and rendered by the
report engine for one register and schema. The template SHALL count the score at
`@self.quality.score`, falling back to the `qualityScore` property, and SHALL take the
`good` and `fair` thresholds as parameters that the stats route reads from the schema's
`x-openregister-quality` annotation (0.8 and 0.5 when it declares none). The route
`GET /api/objects/quality/{register}/{schema}/stats` SHALL keep its response shape
(`average`, `total`, `buckets`, `histogram`) and SHALL answer from the engine's json render;
other formats and schedules SHALL use the engine's writers and scheduler. The engine reads the
objects with the caller's rights, so an object the caller cannot read MUST NOT be counted.
OpenRegister MUST NOT keep its own code that computes these statistics.

#### Scenario: The template gives the same figures
- GIVEN a fixture of scored objects, some on the bucket edges 0.1, 0.5 and 0.8 and one without a score, and the figures `QualityStatisticsService::statisticsFor()` produces for it
- WHEN the template `quality-statistics` renders through the engine for the same register and schema
- THEN the average, the total, every status bucket and every histogram bucket equal the old output
- @e2e exclude a report computation compared to the old code, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Quality\QualityStatisticsTemplateParityTest::testTemplateGivesTheSameFiguresAsTheOldCode

#### Scenario: The screen and the route read the engine
- GIVEN the data quality page and the route `/api/objects/quality/{register}/{schema}/stats`
- WHEN a user opens the page, or a caller asks for the figures or for an export in another format
- THEN the figures come from the engine's render of `quality-statistics`, exports come from the engine's csv, xlsx, ods, html and pdf writers, and only objects the user may read are counted
- @e2e exclude the page's request is unchanged and already pinned by src/store/modules/quality.spec.js; the route answering from the engine is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\QualityControllerTest::testStatsRendersTheQualityStatisticsTemplate

#### Scenario: The schema's thresholds decide the buckets
- GIVEN a schema whose `x-openregister-quality` annotation declares `thresholds` `{ good: 0.9, fair: 0.6 }`
- WHEN the stats route renders the template for it
- THEN an object scoring 0.85 is counted in `fair` and one scoring 0.95 in `good`
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\QualityControllerTest::testStatsPassesTheSchemaThresholdsToTheTemplate

#### Scenario: The app's own statistics code is gone
- GIVEN openregister main after this change
- WHEN the tree is searched for `statisticsFor` and `QualityStatisticsRun`
- THEN neither exists, and the stats route answers from the engine render
- @e2e exclude a code-structure check with no screen; asserted by the parity test above running against the template only once the old code is removed (the fixture's expected figures are kept as literals)
