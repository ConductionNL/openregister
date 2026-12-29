## ADDED Requirements

### Requirement: A dashboard widget MUST be able to read one template section by its key, served from the report cache
Every section of the json document MUST carry the `key` its template section declares (empty when it declares none). `POST /api/reports/generate` with `format=json` and `section` MUST answer only that section, picked by key first and else by its position counted from 0; a section the report does not have MUST answer 404. Flat `from` and `to` MUST set the period when `dateRange` is absent. A json render MUST be kept in the report cache for at most 60 seconds under a key that holds the signed-in reader, the template with its bound parameter values and the period, and the response MUST carry `X-OR-Cache: hit` or `miss`.

#### Scenario: Widget reads a template section by its key
- GIVEN a template whose section has the key `cases`
- AND a dashboard widget whose `endpointSource` posts `{"templateId": "<template>", "format": "json", "section": "cases", "from": "@workspace.dateFrom", "to": "@workspace.dateTo"}` to `/api/reports/generate`
- WHEN the dashboard loads
- THEN the widget receives that section's figures, counted with the viewer's rights
- @e2e exclude an HTTP contract read by a widget's endpointSource, with no screen of its own in this change; asserted by phpunit:Search\Controller\ReportTemplateControllerTest::testAWidgetReadsOneSectionByItsKey, ::testAWidgetReadsOneSectionByItsPosition and ::testFlatFromAndToSetThePeriodForAWidgetsParams

#### Scenario: A section the report does not have
- GIVEN a widget whose `section` names no section of the template
- WHEN it loads
- THEN the answer is 404 with the section's name
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Search\Controller\ReportTemplateControllerTest::testASectionTheReportDoesNotHaveIsNotFound and Search\Service\Reporting\ReportJsonSectionTest

#### Scenario: Repeated loads are served from the report cache
- GIVEN a widget on a busy dashboard
- WHEN the same reader loads it twice within the cache lifetime
- THEN the second load is served from the report cache without counting the sections again, and says `X-OR-Cache: hit`
- @e2e exclude a cache hit has no visible effect in a browser beyond a response header; asserted by phpunit:Search\Controller\ReportTemplateControllerTest::testASecondReadWithinTheCacheLifetimeIsServedFromTheReportCache and Search\Service\Reporting\ReportJsonCacheTest::testARenderIsKeptForTheCacheLifetimeAndReadBack

#### Scenario: Another reader counts with their own rights
- GIVEN a json render kept in the report cache for one reader
- WHEN another reader, or the same reader for another period, asks for the same template
- THEN the report is counted again for that request
- @e2e exclude needs two signed-in readers against one shared cache entry; asserted by phpunit:Search\Controller\ReportTemplateControllerTest::testAnotherReaderIsNeverServedTheFirstReadersRender and Search\Service\Reporting\ReportJsonCacheTest::testTheKeyDiffersPerReaderTemplateAndPeriod
