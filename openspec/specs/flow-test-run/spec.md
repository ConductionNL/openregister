# flow-test-run Specification

## Purpose
Running a flow synchronously from the editor or an agent, so an author sees what each step did straight away.

## Requirements

### Requirement: A flow can be test-run synchronously (REQ-TR-001)

OpenRegister SHALL expose `POST /api/flow-runs/test` that runs a named flow
synchronously and returns the finished run. It SHALL accept an optional start
node (run-from-here), optional pins (step name → items, applied via the run
context) and optional seed items. A missing flow id SHALL be a 400; an unknown
flow SHALL be a 404. The run SHALL be persisted with trigger `test`.

#### Scenario: A test run returns the trace

- **GIVEN** a resolvable flow
- **WHEN** it is test-run
- **THEN** the response is the finished run with its per-step log and items
- @e2e exclude POST /api/flow-runs/test is called by no screen (the builder's Test button uses the dry-run route instead); PHPUnit FlowTestRunControllerTest::testTestRunsSynchronouslyAndReturnsTheResult and FlowEngineTest::testEachStepIsTracedInTheRunLog

#### Scenario: A test run carries startAt and pins

- **GIVEN** a test run with a start node and pins
- **WHEN** it runs
- **THEN** it starts at that node
- **AND** the pinned steps are not executed
- @e2e exclude startAt and pins are request fields of POST /api/flow-runs/test, which no screen sends; PHPUnit FlowTestRunControllerTest::testTestRunsSynchronouslyAndReturnsTheResult and FlowTestRunControllerTest::testTestPassesPinsOnTheRunContext

#### Scenario: An unknown flow is rejected

- **WHEN** a test run names a flow no resolver owns
- **THEN** the response is 404
- @e2e exclude covered by tests/Unit/Controller/FlowTestRunControllerTest.php::testTestWithAnUnknownFlowIsNotFound (phpunit)

live-verified on 8080 (DI + real queue/execute/persist through the service);
the builder button that calls it is a separate change
