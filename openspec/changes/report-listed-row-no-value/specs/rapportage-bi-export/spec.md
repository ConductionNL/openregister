# Delta: rapportage-bi-export

## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates
A listed row of a grouped, pivot, vocabulary or status-history section that no object carries MUST show the value 0 for a count or sum metric, and no value (empty) for the avg, min and max metrics, so that an empty row is not mistaken for a real 0.

#### Scenario: Empty listed row in an averaged section
- **GIVEN** a grouped section with `metric: "avg"` (or `min`, `max`) and a listed `rows` entry that no object carries
- **WHEN** the template renders
- **THEN** that row's value MUST be `null`, and the writers MUST show it as empty

#### Scenario: Count and sum unchanged
- **GIVEN** the same section with `metric: "count"` or `"sum"`
- **WHEN** it renders
- **THEN** the empty listed row MUST still show `0`
