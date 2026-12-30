# Tasks

- [x] Write the OpenSpec change for this report (proposal, spec delta with these scenarios, tasks)
- [ ] Capture the old report's output for a fixture document and probe as a golden file (before the class is removed)
- [x] Add `Kernel\Contracts\ApiConformanceRowsInterface` (done, with `ReportApiConformanceCounts` in Search that answers total, grouped and entries sections); still open: `Service\Oas\ApiConformanceRows` (rows and filters, built in 7f0cc43..) is done, the result rules still move from `NlGovConformanceReport`
- [x] Wire `apiConformance` into `ReportTemplateGenerator`; `NlGovConformanceRows` answers the port and is bound in `CoreServiceBindings`
- [x] Define the template `nl-gov-conformance-report` in `lib/Settings/report_templates_register.json`
- [ ] Parity test: golden figures against the template's render, rule by rule and in the counts
- [ ] Point `OasController::conformanceAll`, `conformance`, `probe` at the engine's render (done: `NlGovConformanceDialog.vue`, through the per-register template `nl-gov-conformance-register-report`)
- [x] Remove `NlGovConformanceReport`: its result rules moved unchanged into `ApiConformanceRows`, its tests follow (`ApiConformanceRowsJudgementTest`). Still open: the routes' own assembly (the GET routes answering from the engine render)
- [ ] Unit tests for every scenario; Playwright or Newman for the routes
- [ ] Archive the change into the capability spec once merged
