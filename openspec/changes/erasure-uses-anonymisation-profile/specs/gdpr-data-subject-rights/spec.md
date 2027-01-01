## MODIFIED Requirements

### Requirement: The archival anonymisation runs through the pseudonymise primitive (REQ-AAO-005)

An archival anonymisation SHALL execute through the same field-level anonymisation as the data subject's erasure, driven by the schema's declared anonymisation profile rather than by a request parameter. An erasure in pseudonymise mode SHALL treat the properties the profile declares with the profile, and SHALL replace other matching values with the fixed marker. There SHALL be one implementation that removes, replaces, pseudonymises and generalises property values, so the two routes cannot treat the same property differently.

#### Scenario: one implementation, two callers

- **GIVEN** a schema with an anonymisation profile
- **WHEN** the same property is anonymised once through an erasure and once through the archival pass
- **THEN** the resulting value is identical

#### Scenario: a schema without a profile keeps the marker

- **GIVEN** a schema with no anonymisation profile
- **WHEN** a data subject's erasure runs in pseudonymise mode
- **THEN** every value equal to the subject id or a matched value becomes `[erased]`
