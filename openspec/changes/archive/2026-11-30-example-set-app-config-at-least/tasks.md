# Tasks: example-set-app-config-at-least

- [x] 1.1 The catalogue carries `atLeast` and refuses it on a generated or non-integer entry
  - Files: lib/Service/ExampleSet/ExampleSetCatalogue.php
  - Test: tests/Unit/Service/ExampleSet/ExampleSetAppConfigAtLeastTest.php
- [x] 1.2 Install raises but never lowers a floor; the read-back reports it lost only below the value; remove leaves a moved counter
  - Files: lib/Service/ExampleSet/ExampleSetAppConfig.php, lib/Service/ExampleSet/ExampleSetInstaller.php
  - Test: tests/Unit/Service/ExampleSet/ExampleSetAppConfigAtLeastTest.php
- [x] 1.3 Live: pipelinq declares `ticket_reference_counter` as a floor, and REFRESH reports it kept
  - Verified 30 Nov 2026 on NC 34 + PostgreSQL 16, with OR main 43db8a43 and pipelinq development (`"value": "423", "type": "int", "atLeast": true`).
  - The install reports `App config pipelinq/ticket_reference_counter: created` and the key is 423.
  - With the counter moved on to 500, REFRESH answers `already there`, leaves 500, and reports nothing lost.
  - With the counter pushed below the floor to 100, the read-back reports `Written but not kept: app config pipelinq ticket_reference_counter`, as 1.2 intends.
