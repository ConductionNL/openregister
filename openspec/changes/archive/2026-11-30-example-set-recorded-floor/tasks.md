# Tasks: example-set-recorded-floor

- [x] 1.1 A recorded entry follows a floor declared later: the key is raised when below it, and the record takes the floor and keeps the original for remove
  - Files: lib/Service/ExampleSet/ExampleSetAppConfig.php, lib/Service/ExampleSet/ExampleSetInstaller.php
  - Test: tests/Unit/Service/ExampleSet/ExampleSetAppConfigAtLeastTest.php
- [x] 1.2 Live: a REFRESH on :8080 raises pipelinq's ticket_reference_counter to 423 and reports it kept afterwards
  - Verified 30 Nov 2026 on NC 34 + PostgreSQL 16, with OR main 43db8a43 and pipelinq development.
  - Setup: the stored Zuiddrecht record's `pipelinq/ticket_reference_counter` entry was rewritten as a plain entry (no `atLeast`, `new: 402`), with the key at 402, the state of a set installed before the floor existed.
  - REFRESH 1 answers `raised` and the key is 423.
  - REFRESH 2 answers `already there`, the key stays 423, and nothing is reported lost.
  - The record entry then reads `new: 423, atLeast: true` and still holds the original `had: true, old: 1` for remove.
