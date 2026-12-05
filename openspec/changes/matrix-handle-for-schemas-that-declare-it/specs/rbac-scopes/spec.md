## MODIFIED Requirements

### Requirement: Matrix `handle` resolution
A department matrix row granting `handle` MUST compile to `handle` when the schema declares `handle` in its
`x-openregister-action` configuration, and MUST fall back to `update` otherwise.

#### Scenario: The schema declares handle
- **GIVEN** a schema whose configuration declares the action `handle` and whose matrix keys on `assignedGroup`
- **AND** a matrix row for group `handlers`, value `$self`, actions `update` and `handle`
- **WHEN** the matrix compiles for a caller in group `handlers`
- **THEN** the compiled rules MUST contain a `handle` rule for group `handlers`
- **AND** an `update` rule for group `handlers`

#### Scenario: The schema does not declare handle
- **GIVEN** a schema that does not declare `handle`
- **AND** a matrix row granting `handle`
- **WHEN** the matrix compiles
- **THEN** the row MUST compile to `update` and no `handle` rule
