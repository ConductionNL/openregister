# flow-pins Specification

## Purpose
Pinning a step's output so downstream steps can be re-run without repeating an expensive or irreversible step.

## Requirements

### Requirement: A run can pin a step's output (REQ-PIN-001)

The flow engine SHALL accept a `pins` map (step name → item list) and, for a
step whose name is in the map, use the pinned items as the step's output without
dispatching the step. A pinned step SHALL be traced as `pinned`. Pins SHALL be
read from the run context first and the flow document second, so a run's pins
override the flow's.

#### Scenario: A pinned step is not executed

- **GIVEN** a run that pins step "first"
- **WHEN** the flow runs
- **THEN** "first" is not dispatched
- **AND** the next step receives the pinned items
- **AND** the trace marks "first" as pinned
- @e2e exclude pins reach the engine only through the run context (POST /api/flow-runs/test); no screen captures or sends a pin; PHPUnit FlowEngineTest::testAPinnedStepIsNotExecutedAndItsOutputIsUsed

#### Scenario: A run pin overrides a flow pin

- **GIVEN** a flow that pins "first" and a run that also pins "first"
- **WHEN** the flow runs
- **THEN** the run's pinned items are used
- @e2e exclude pins reach the engine only through the run context and the stored flow definition; no screen captures or sends a pin; PHPUnit FlowEngineTest::testARunPinOverridesAFlowPin

### Requirement: A pinned step cannot fail (REQ-PIN-002)

Because a pinned step is not dispatched, it SHALL neither stop, suspend nor fail
— a pin skips the step that would otherwise have done so.

#### Scenario: Pinning past a failing step

- **GIVEN** a step that would throw, pinned
- **WHEN** the flow runs
- **THEN** the run completes using the pinned output
- @e2e exclude pins reach the engine only through the run context; no screen sends a pin; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowEngineTest::testAPinnedStepThatWouldHaveFailedStillSucceeds (seen red with usePinned() never using a pin)

the authoring UI that captures pins is a separate change

### Requirement: An author keeps pinned step output on the draft (REQ-PIN-003)

A flow SHALL store the author's pins on its draft (the flow row), set with
`PUT /api/flows/{id}/pins` and body `{pins: {<step id>: [items]}}`, under the
`flow.update` right and only by someone who may edit the flow. An empty map
SHALL clear every pin. A key that names no step of the flow, a value that is not
a list of items or a record, or a map over 256 KiB SHALL refuse the whole write
(400) and store nothing. The dry run (`POST /api/flows/{id}/dry-run`) SHALL walk
with the stored pins, so a pinned step is not walked or previewed and reports as
`pinned`. Stored pins SHALL NOT be part of the definition a version names, nor
of the document a live run walks: no live run reads them.

#### Scenario: The dry run uses the draft's pins

- **GIVEN** a flow whose draft pins step "tell"
- **WHEN** the author tries the flow with an example payload
- **THEN** "tell" reports as `pinned` with the pinned items as its output
- **AND** "tell" is not previewed
- @e2e exclude API-only, no screen sends a pin yet (the builder surface is nextcloud-vue's CnFlowDetail); PHPUnit FlowDryRunServiceTest::testAStepPinnedOnTheDraftIsNotWalkedAndReportsAsPinned

#### Scenario: A pin on a step the flow does not have is refused

- **GIVEN** a flow without a step "ghost"
- **WHEN** the author stores pins for "ghost"
- **THEN** the answer is 400 and the stored pins are unchanged
- @e2e exclude API-only; PHPUnit FlowDraftPinsTest::testAPinOnAStepTheFlowDoesNotHaveIsRefused, FlowPinControllerTest

#### Scenario: A live run never reads the draft's pins

- **GIVEN** a flow whose draft pins a step
- **WHEN** a trigger runs the flow
- **THEN** the step runs, because the document the run walks carries no pins
- @e2e exclude a trigger-driven run with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowDraftPinsTest::testTheDocumentALiveRunWalksCarriesNoPins (seen red with FlowLocator copying the draft pins into the run document)
