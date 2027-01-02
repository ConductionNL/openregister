# mdm-merge-ui Delta

## MODIFIED Requirements

### Requirement: Steward launches a merge wizard from a duplicate candidate pair

The Duplicate Candidates view SHALL be a shared index page over the duplicate candidates endpoint, for the register and schema the steward picks. It SHALL let a steward launch a merge wizard for a single candidate pair. The wizard SHALL be an isolated modal component under `src/modals/` (one modal per file) and SHALL be opened with the pair, mapping the surviving object (`objectA`) to the merge `into` and the merged-away object (`objectB`) to `from`.

#### Scenario: The list is a shared index over the endpoint

- **GIVEN** a register and schema picked on `/duplicates`
- **WHEN** the page loads
- **THEN** it lists the endpoint's candidate pairs with the columns Object A, Object B, Score and Matched on

#### Scenario: No register or schema picked

- **GIVEN** no register or schema is picked
- **WHEN** the page loads
- **THEN** it asks for them and lists nothing

#### Scenario: Merge action is offered per candidate pair

- **WHEN** the Duplicate Candidates view renders a candidate pair with a register and schema selected
- **THEN** a "Merge" action is shown for that pair
- **AND** activating it opens the merge wizard modal with the pair's two object identifiers pre-selected as `from` and `into`
