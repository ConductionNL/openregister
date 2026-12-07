# built-in-dashboards

## ADDED Requirements

### Requirement: The register page mounts its schema cards in batches

The register detail page SHALL mount the first 24 schema cards at once and the remaining
cards in batches of 24 when the browser is idle, until every card is mounted. When the
schema list changes, the page SHALL keep at least the cards it showed. Leaving the page
SHALL stop the batches.

#### Scenario: a register with 198 schemas
- **GIVEN** a register that lists 198 schemas
- **WHEN** an administrator opens its page
- **THEN** 24 cards SHALL mount with the page
- **AND** the other cards SHALL mount in idle-time batches of 24 until all 198 show
- @e2e exclude {batching is a timing property; covered by cardBatches.spec.js, RegisterDetail.logic.spec.js and the live long-task measurement}

#### Scenario: the schema list refreshes
- **GIVEN** the page shows 60 cards
- **WHEN** the schema list is read again
- **THEN** the page SHALL keep showing at least those 60 cards
- @e2e exclude {covered by RegisterDetail.logic.spec.js}
