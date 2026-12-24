# flow-editor Specification

## Purpose
How the flow page edits a flow on the full canvas: adding, dragging and configuring steps, and the trigger and run panels beside them, as the OrFlow boards draw them.

## Requirements

### Requirement: The flow page opens on the full canvas

The `flowDetail` page SHALL render the shared flow page in the board look with `layout: "full"`: the canvas fills the content area and the heading, the actions and the inspector float over it. It SHALL declare no app sidebar, and it SHALL keep the list view (`listMode`) and the example-payload test (`testPayload`).

#### Scenario: A flow opens without the app sidebar

- **GIVEN** an administrator opening `/flows/{id}`
- **WHEN** the page renders
- **THEN** the canvas SHALL fill the content area with no app sidebar beside it
- **AND** selecting a step SHALL open its settings in a panel floating on the right

@e2e exclude The browser walkthrough runs after the nextcloud-vue release that ships `layout: "full"`; the component behaviour is asserted in nextcloud-vue tests/components/CnFlowBoardFullLayout.spec.js.
