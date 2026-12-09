## ADDED Requirements

### Requirement: A created filter's comparison is pinned by a fleet census

Every `created` `trigger.filter` declared in the fleet's register files SHALL
be kept in a census fixture with the declared type of each filtered field. A
replay test SHALL run the census through today's matcher and through any
comparison proposed to replace it, and SHALL name each rule whose selection
would change. No comparison change SHALL land while a rule it changes is not
named and fixed in its own app.

#### Scenario: a strict comparison is proposed
- **GIVEN** the census of 9 Dec 2026 (20 `created` filters in 8 apps)
- **WHEN** the replay compares today's matcher with a strict (`===`) comparison
- **THEN** it SHALL name dossiq `caseHandoffIntake` and `termResumedAfterPause`, shillinq `handoffReceived` (Contract, ARInvoice) and filinq `signingRequested`
- **AND** each SHALL differ only on an object whose filtered field is missing or null
- @e2e exclude {comparison semantics have no screen; covered by CreatedFilterCensusReplayTest}

#### Scenario: a type-aware comparison is proposed
- **GIVEN** the same census
- **WHEN** each side is read as the field's declared type, else as the filter value's type, and a string field reads a missing or null value as the empty string
- **THEN** the replay SHALL report no rule whose selection changes
- @e2e exclude {comparison semantics have no screen; covered by CreatedFilterCensusReplayTest}
