## ADDED Requirements

### Requirement: A report template can judge a register's API document
A report template MAY set `dataSource.type` to `apiConformance`. Its rows MUST be the rules of the NL GOV rule catalogue, one row per rule, with `id`, `title`, `level`, `result`, `findingCount`, `findings` (one `path: message` line per finding) and `registerId`, where `result` is one of `pass`, `fail`, `deviation`, `manual` and `not-probed`, decided by the same rules the former conformance report used. `register` (slug, uuid or id) MUST narrow the rows to one register; without it the rows MUST judge the combined document of every register, as the public all-registers route does. `filters` MAY name `register`, `result` and `level`; any other filter MUST be refused with 400. A `total`, `grouped` or `entries` section MUST work over this source and every writer MUST render it unchanged. The rows are about API documents that the two public conformance routes already show to anyone, so this source MUST NOT filter them by the caller's read rights; who may call the engine's generate route is decided by the engine.

#### Scenario: The template gives the same figures
- GIVEN a fixture of objects and the figures the current NL GOV conformance report code produces for it
- WHEN the template `nl-gov-conformance-report` renders through the engine for the same period and filters
- THEN every figure equals the old output, and the spec names each deliberate difference

#### Scenario: The screen, exports and schedules read the engine
- GIVEN the NL GOV conformance report in OpenRegister
- WHEN a user opens it in the dialog, or asks for an export or a schedule
- THEN the figures come from the engine's json render or its csv, xlsx, ods, html and pdf writers

#### Scenario: The public conformance routes keep their shape and access
- GIVEN `GET /api/registers/oas/conformance` and `GET /api/registers/{id}/oas/conformance`, the documented public, anonymous API
- WHEN an anonymous caller asks either route
- THEN it answers with the same shape as before (`ruleset`, `generatedAt`, `probedAt`, `rules` and `counts`) and the same public access, built from `ApiConformanceRows`

#### Scenario: A filter the rules cannot answer is refused
- GIVEN a template with data source `apiConformance` and a filter on `ipAddress`
- WHEN it is rendered
- THEN the render is refused with 400 naming the filter

#### Scenario: The report judges the same documents the public routes do
- GIVEN registers A and B, and a user who may read only register A
- WHEN the user renders the template without a `register`
- THEN the rules are judged against the combined document of both registers, exactly as `GET /api/registers/oas/conformance` answers for an anonymous caller

#### Scenario: The app's own report code is gone
- GIVEN OpenRegister main after this change
- WHEN the tree is searched for `NlGovConformanceReport`
- THEN the class does not exist and the two public GET routes answer from `ApiConformanceRows`

## MODIFIED Requirements

### Requirement: The public conformance routes keep their shape and access
`GET /api/registers/oas/conformance` and `GET /api/registers/{id}/oas/conformance` MUST keep answering with the report shape they had (`rules` and `counts`, with `ruleset`, `generatedAt` and `probedAt`) and MUST stay public and anonymous, because integrators, the Newman collection and the `oas-validation` spec rely on them (decided by Ruben on 1 Jan 2027, option A). Their rows MUST come from `ApiConformanceRows`, the same judgement the engine's `apiConformance` source reads. `POST /api/registers/{id}/oas/conformance/probe` MUST keep running the probe and answering with that same shape.
