## ADDED Requirements

### Requirement: A report template MUST render as json in a documented, stable shape
`format=json` MUST return one document with `version` (an integer, raised only when a key is removed or changes meaning), `title`, `description`, `organisation`, `generated` and `sections`. Every section MUST carry `title`, `period`, `type` and `groups` (a list of `key` and `value`); a pivot or multi-metric section MUST also carry `table` (`columns` and `rows`), and a calculated metric MUST carry `metric` (`value`, `decimals`, `unit`, `level`, `thresholds`).

#### Scenario: Render as json
- GIVEN a template with total, grouped, series and metric sections
- WHEN `format=json` is requested
- THEN the response holds every section with its labels, values and the period, in a documented, stable shape

### Requirement: A dashboard widget MUST be able to read a template section as json
`POST /api/reports/generate` with `format=json` MUST answer with the report as the response body, counted with the viewer's rights, so a widget's `endpointSource` can read it. The library's `useEndpointSource` already sends `params` as the JSON body of a POST, plucks `responsePath` from the answer and shares one request for equal calls within five minutes.

#### Scenario: Widget reads a template
- GIVEN a dashboard widget whose `endpointSource` is `{"url": "/apps/openregister/api/reports/generate", "method": "POST", "params": {"templateId": "<template>", "year": "@workspace.year"}, "responsePath": "sections.0.groups"}` with `format` set to `json` in `params`
- WHEN the dashboard loads
- THEN the widget shows that section's figures, and the render respects the viewer's rights

#### Scenario: Repeated loads stay cheap
- GIVEN a widget on a busy dashboard
- WHEN it loads twice within the cache lifetime
- THEN the second load is served from the shared endpoint response cache of `useEndpointSource` without a second request
