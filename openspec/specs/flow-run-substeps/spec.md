# flow-run-substeps Specification

## Purpose
How a flow run records the sub-steps of a step (each pass of a loop or page), bounds them, nests them and shows them as nested rows on the run page.

## Requirements

### Requirement: A step records its sub-steps (REQ-FRSP-001)

A node SHALL be able to record the parts of its work as sub-steps of its step, through the step report it finds in its context. Each sub-step SHALL carry a name, a status (`completed`, `failed` or `skipped`), when it started, its duration in milliseconds and, when given, an input summary, an output summary, named counts and an error. The engine SHALL store the sub-steps on the step's log entry under `report.substeps`, in the order they were recorded, and SHALL clear them with the rest of the report after each hop.

#### Scenario: A page is recorded as a sub-step
- **WHEN** a node records a sub-step "Page 1" with input `{endpoint, page}`, output `{next}`, the count `objects: 3`, and a second sub-step "Page 2" that failed with "HTTP 502"
- **THEN** the step's log entry carries both under `report.substeps`, each with every field it was given, a duration and a start time, and the failed one carries its error.
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:Service\Flow\FlowStepReportSubStepsTest::testASubStepIsStoredWithEveryField

#### Scenario: Sub-steps do not leak onto the next step
- **WHEN** the engine has taken a step's report
- **THEN** the next step's report starts without sub-steps.
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:Service\Flow\FlowStepReportSubStepsTest::testTakeClearsTheSubSteps

### Requirement: The sub-steps of a step are bounded (REQ-FRSP-002)

The run log is kept for months, so the sub-steps of one step SHALL be bounded. A step SHALL keep at most 200 sub-steps at its own level and at most 50 children per sub-step, three levels deep. Past a level's limit, it SHALL still keep up to 50 failed sub-steps, and SHALL count every sub-step it does not keep, and how many of those failed, under `substepsOmitted: {count, failed}` on that level. Names, errors and summary values SHALL be cut to a fixed length with a truncation marker, and summaries and counts SHALL keep at most 20 keys.

#### Scenario: A long read keeps its first sub-steps and counts the rest
- **WHEN** a node records 207 sub-steps
- **THEN** the first 200 are stored and `substepsOmitted` is `{count: 7, failed: 0}`.
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:Service\Flow\FlowStepReportSubStepsTest::testPastTheLimitSubStepsAreCounted

#### Scenario: A failure late in a long read stays visible
- **WHEN** a node records a failed sub-step after the limit is reached
- **THEN** that sub-step is stored from the failed reserve, and only what does not fit the reserve is counted.
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:Service\Flow\FlowStepReportSubStepsTest::testFailuresPastTheLimitAreKeptFromAReserve

### Requirement: Sub-steps nest (REQ-FRSP-003)

A node SHALL be able to open a sub-step. Every sub-step recorded while it is open, by that node or by a node it dispatches, SHALL be stored as its child under `substeps`, and closing it SHALL record it one level up. A sub-step still open when the report is taken SHALL be closed and kept.

#### Scenario: A page read inside a pass sits under that pass
- **WHEN** a repeat step opens "Pass 1" and its source records "GET page 1" before the pass closes
- **THEN** "GET page 1" is a child of "Pass 1", and a sub-step recorded after the pass closed is its sibling.
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:Service\Flow\FlowStepReportSubStepsTest::testSubStepsNestUnderAnOpenSubStep

### Requirement: The run page shows sub-steps as nested rows (REQ-FRSP-006)

The run page SHALL show, under each step that recorded sub-steps, a "Sub-steps" disclosure that is open when any of them failed. It SHALL list each sub-step with its status, counts, duration and error, its input and output on request, and its children as indented rows below it. A list SHALL show 20 rows at first and 20 more per "show more", and SHALL end with a line counting what the run log did not keep. A step that ran more than once SHALL list the sub-steps of every run in log order. The rows SHALL use the theme's colour variables only.

#### Scenario: Nested rows, a page at a time
- **WHEN** a step recorded 45 sub-steps, one of them with a child
- **THEN** 20 rows show, the child is indented under its parent, and "show more" reveals the rest 20 at a time.
- @e2e exclude a run with sub-steps needs a paging source on a live instance; asserted by jest:src/views/flows/FlowRunSubSteps.spec.js

#### Scenario: What the log left out is counted
- **WHEN** a step's `substepsOmitted` is `{count: 12, failed: 2}`
- **THEN** the list ends with "12 more were not kept in the run log, 2 of them failed."
- @e2e exclude a run past the cap needs a long paging source on a live instance; asserted by jest:src/views/flows/FlowRunSubSteps.spec.js
