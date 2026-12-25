# Spec delta: flow and run detail pages

**Status:** proposed
**Scope:** openregister

## ADDED Requirements

### Requirement: The run page says a dry run wrote nothing

The run page SHALL show an information card reading "Dry run: nothing was written" when the run's `mode` is `dry-run`, above the run's summary. A run whose `mode` is anything else MUST NOT show it.

#### Scenario: A dry run opens
- **GIVEN** a stored run with `mode: "dry-run"`
- **WHEN** its run page opens
- **THEN** the page MUST show the card "Dry run: nothing was written"
- @e2e exclude asserted by jest:src/views/flows/flowDetail.spec.js "says a dry run wrote nothing, and only for a dry run"

#### Scenario: A real run opens
- **GIVEN** a stored run with `mode: "run"`
- **WHEN** its run page opens
- **THEN** the page MUST NOT show the dry-run card
- @e2e exclude asserted by jest:src/views/flows/flowDetail.spec.js "says a dry run wrote nothing, and only for a dry run"

### Requirement: The flow overview shows a flow's slug and configuration

The flow overview SHALL list the flow's `slug` and `configuration` under "How it runs" when the flow carries them, so a reader can tell which portable identity an imported flow holds (finding 45). A flow without them MUST show neither row.

#### Scenario: An imported flow opens
- **GIVEN** a flow with slug `jira-backfill` and configuration `conduction-sync`
- **WHEN** its overview opens
- **THEN** the page MUST show both values
- @e2e exclude asserted by jest:src/views/flows/FlowOverview.dom.golden.spec.js "shows the slug and configuration a flow carries, and nothing when it has none"
