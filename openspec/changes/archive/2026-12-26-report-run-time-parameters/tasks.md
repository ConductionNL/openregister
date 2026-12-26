## Tasks
- [x] Write the OpenSpec change `report-run-time-parameters` against `rapportage-bi-export`
- [x] Add a parameter declaration to templates (`ReportParameters::declared`)
- [x] Bind parameters into filters without string concatenation (`ReportParameters::bind`, called by the endpoint and by a scheduled run)
- [x] Accept parameters on the render endpoint and in schedules
- [x] Unit tests for every scenario
- [x] Update the template documentation with an example (docs/Features/report-template-parameters.md)
