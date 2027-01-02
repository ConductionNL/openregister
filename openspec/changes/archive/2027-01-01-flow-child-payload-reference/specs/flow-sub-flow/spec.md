## ADDED Requirements

### Requirement: A waited child that does not read payload gets a reference (REQ-FCPR-001)

A waited sub-flow step without `fanOut` SHALL start its child run without the parent's `payload` when the child flow's document (its trigger, its steps' configuration and its expressions) never mentions `payload`, and SHALL write the parent run's uuid to the child's context as `parentRunUuid` instead. When the child flow's document mentions `payload` anywhere, the child SHALL receive the parent's `payload` whole. A fanned-out step and a step that does not wait SHALL pass `payload` as before.

#### Scenario: A child that does not read payload gets a reference

- **GIVEN** a flow with a waited sub-flow step without `fanOut`, whose child flow's trigger and expressions never read `payload`
- **WHEN** the parent runs with a 200-row payload
- **THEN** the child's stored `context` holds `parentRunUuid` and no copy of the parent's `payload`
- @e2e exclude engine behaviour without a screen of its own; covered by PHPUnit (SubFlowChildPayloadReferenceTest::testAChildThatDoesNotReadPayloadGetsAReference)

#### Scenario: A child that reads payload still gets it

- **GIVEN** the same step, but the child flow's trigger or any of its expressions reads `payload`
- **WHEN** the parent runs
- **THEN** the child receives the parent's `payload` whole, as today
- @e2e exclude engine behaviour without a screen of its own; covered by PHPUnit (SubFlowChildPayloadReferenceTest::testAChildThatReadsPayloadStillGetsIt)
