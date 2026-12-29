## ADDED Requirements

### Requirement: The run-subject repair step reads only the runs it still has to seed
The repair step `SeedFlowRunTriggerSubject` SHALL select, in SQL, only flow runs that have no recorded subjects and a non-empty `subject_uuid`, with only the columns it uses. It SHALL page through them by ascending `id` after the last id it read, not by offset.

#### Scenario: A seeded instance is updated again
- **GIVEN** an instance where every flow run already has a recorded subject, or has no `subject_uuid`
- **WHEN** `occ upgrade` or `occ app:enable openregister` runs the step
- **THEN** the step SHALL read no flow run row, write nothing and report 0 runs seeded
- @e2e exclude {repair step has no screen of its own; covered by SeedFlowRunTriggerSubjectTest and FlowRunUnseededSubjectsTest}

#### Scenario: Only unseeded runs are read
- **GIVEN** runs of which some already have subjects and some have a `subject_uuid` and no subjects
- **WHEN** the step runs
- **THEN** the query SHALL select only the runs without subjects and with a `subject_uuid`, and each of those SHALL get its trigger subject
- @e2e exclude {repair step has no screen of its own; covered by FlowRunUnseededSubjectsTest and SeedFlowRunTriggerSubjectTest}

#### Scenario: Paging does not skip runs
- **GIVEN** more unseeded runs than one page holds
- **WHEN** the step seeds them page by page
- **THEN** each next page SHALL be read after the last id of the page before, so no run is skipped or read twice
- @e2e exclude {repair step has no screen of its own; covered by SeedFlowRunTriggerSubjectTest and FlowRunUnseededSubjectsTest}
