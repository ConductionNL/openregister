# The NL GOV conformance report is a report template

## Why
The NL GOV conformance report (how well a register's API document follows the Dutch API design rules) is assembled by `NlGovConformanceReport` and served by its own routes. Figures, exports and schedules for it therefore live outside the report engine, while every other report is a template. Story 17191, platform report OR-3 of the report inventory, engine needs E1 (conditional counts) and E4 (row lists).

## What changes
- A report template can name `dataSource.type: "apiConformance"`. Its rows are the rules of the NL GOV rule catalogue, one row per rule, with `id`, `title`, `level`, `result` (`pass`, `fail`, `deviation`, `manual`, `not-probed`), `findingCount` and `registerId`. `register` narrows it to one register; without it the combined document of every register is judged, as the all-registers route does today.
- The template `nl-gov-conformance-report` ships in OpenRegister's own register configuration (`lib/Settings/report_templates_register.json`), owned by OpenRegister. It has a `grouped` section per `result` (the counts the dialog shows), an `entries` section listing the rules with their result and findings. A `metric` for the share of rules that pass is not shipped yet.
- The conformance dialog reads the engine's json render of that template. `GET /api/registers/oas/conformance` and `GET /api/registers/{id}/oas/conformance` are a documented public, anonymous API: they keep their shape and access and are built from `ApiConformanceRows` (decision of 1 Jan 2027, option A). Exports (csv, xlsx, ods, html, pdf) and schedules use the engine's writers.
- `NlGovConformanceReport` is deleted. Its result rules (which findings make a rule `fail`, `deviation`, `pass` or `manual`, and how a probe lifts `not-probed`) move, unchanged, into `ApiConformanceRows`, the row source.

## What does not change
The rule catalogue, the document rule classes (`NlGov*Rules`), the response probe and `POST .../conformance/probe` stay. They analyse an API document; they are not report code. The probe route keeps its own answer because it runs a probe, not a report.

## Design
- Search must not depend on the Oas area. The per-register view is a second shipped template, `nl-gov-conformance-register-report`, with a required `register` parameter, because the engine cannot leave a filter unbound. The rows also carry `deviation`, `ruleset` and `probedAt`, so the dialog loses nothing. A new Kernel port, `Kernel\Contracts\ApiConformanceRowsInterface`, is answered by `Service\Oas\NlGovConformanceRows` (bound in `CoreServiceBindings`, built on `ApiConformanceRows`), so the engine reads rows through the port and no new edge appears between the areas (the same shape as `ReadableAuditTrailInterface` for the audit trail source).
- Rights: the rows are about API documents, not stored objects, and the two public conformance routes show them to anyone (decision of 1 Jan 2027, option A). The source therefore does not filter by the caller's read rights: without a register it judges the combined document of every register. Who may call the engine's generate route is the engine's rule.
- A `total`, `grouped` or `entries` section works over this source; a filter other than `register`, `result` and `level` is refused with 400, so a typo cannot silently judge everything.
- The dialog asks the engine for the current year and sends `fresh` on the read after a probe, so the engine's 60-second json cache cannot hide the probe's results (`X-OR-Cache: fresh`).
- Parity: a fixture document and probe, the figures `NlGovConformanceReport::build` produced for them (captured before the class is removed, kept as a golden file in the test), and the template's render must agree rule by rule and in `counts`. Any deliberate difference is named in the spec delta.

## Out of scope
New rules, changes to the probe, and the frontend look of the dialog beyond reading the engine's shape.
