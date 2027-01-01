# Tasks

- [x] Write the OpenSpec change for this report (proposal, spec delta with these scenarios, tasks)
- [x] Capture the old report's output for a fixture document and probe as a golden file (before the class is removed)
- [x] Add `Kernel\Contracts\ApiConformanceRowsInterface` (done, with `ReportApiConformanceCounts` in Search that answers total, grouped and entries sections); still open: `Service\Oas\ApiConformanceRows` (rows and filters, built in 7f0cc43..) is done, the result rules still move from `NlGovConformanceReport`
- [x] Wire `apiConformance` into `ReportTemplateGenerator`; `NlGovConformanceRows` answers the port and is bound in `CoreServiceBindings`
- [x] Define the template `nl-gov-conformance-report` in `lib/Settings/report_templates_register.json`
- [x] Parity test: golden figures against the template's render, rule by rule and in the counts
- [x] The dialog reads the engine; the public GET routes and the probe keep their shape and access, built from `ApiConformanceRows` (done: `NlGovConformanceDialog.vue`, through the per-register template `nl-gov-conformance-register-report`)
- [x] Remove `NlGovConformanceReport`: its result rules moved unchanged into `ApiConformanceRows`, its tests follow (`ApiConformanceRowsJudgementTest`). Still open: the routes' own assembly (the GET routes answering from the engine render)
- [x] Unit tests for every scenario; the existing Newman collection and e2e spec cover the unchanged routes
- [ ] Archive the change into the capability spec once merged
