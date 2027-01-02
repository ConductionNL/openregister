# Tasks

- [x] Write the OpenSpec change `report-read-logging` against `rapportage-bi-export` with these scenarios
- [x] Add the read logging option (`logReads`, validated with the template)
- [x] Write read entries in bulk so a large render stays fast (deferRead per counted object, flushed once per request)
- [x] Unit tests for every scenario
- [x] Update the template documentation with an example (docs/Features/report-template-read-log.md)
- [x] Log reads on the export package path of `ReportTemplateGenerator::generate()` (ConductionNL/openregister#21659)
- [x] Unit tests for a package export with and without the option (ConductionNL/openregister#21659)
- [x] Name the export package formats in the read-logging requirement (ConductionNL/openregister#21659)
