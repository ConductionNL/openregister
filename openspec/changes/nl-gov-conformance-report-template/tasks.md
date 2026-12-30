# Tasks

- [x] Write the OpenSpec change for this report (proposal, spec delta with these scenarios, tasks)
- [ ] Capture the old report's output for a fixture document and probe as a golden file (before the class is removed)
- [x] Add `Kernel\Contracts\ApiConformanceRowsInterface` (done, with `ReportApiConformanceCounts` in Search that answers total, grouped and entries sections); still open: `Service\Oas\ApiConformanceRows` (rows and filters, built in 7f0cc43..) is done, the result rules still move from `NlGovConformanceReport`
- [ ] Wire `apiConformance` into `ReportTemplateGenerator` (the type is accepted and `ReportApiConformanceCounts` exists; the generator still refuses it until the port has its Oas implementation bound in ComplianceServiceBindings-style bindings)
- [ ] Define the template `nl-gov-conformance-report` in `lib/Settings/report_templates_register.json`
- [ ] Parity test: golden figures against the template's render, rule by rule and in the counts
- [ ] Point `OasController::conformanceAll`, `conformance`, `probe` and `NlGovConformanceDialog.vue` at the engine's render
- [ ] Remove `NlGovConformanceReport`, its tests and routes' own assembly; keep the rule catalogue, rule classes and probe
- [ ] Unit tests for every scenario; Playwright or Newman for the routes
- [ ] Archive the change into the capability spec once merged
