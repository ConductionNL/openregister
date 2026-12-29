## 1. Implementation
- [x] 1.1 A mapper read for the step: the columns in `SeedFlowRunTriggerSubject::COLUMNS`, `subjects` NULL, `subject_uuid` not empty, `id > :after`, ordered by `id`, limited to one page
- [x] 1.2 `SeedFlowRunTriggerSubject::everyRun()` pages through that read by the last `id`
- [x] 1.3 Unit tests for the three scenarios
- [x] 1.4 Spec delta in `openspec/changes/seed-run-subjects-reads-unseeded/` (a requirement under `upgrade-performance`)
