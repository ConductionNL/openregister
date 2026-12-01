# classification-clearance Specification

## Purpose

How a schema's `x-openregister-classification` block clears principals, administrators included, to read objects by their classification label.

## Requirements

### Requirement: A scale may bind administrators to their group clearance

The classification block MAY declare `administratorClearance`, one of `top`
(the default) or `groups`. With `top` an administrator SHALL receive the
highest declared level. With `groups` an administrator SHALL resolve their
clearance from the declared group mappings and `default` exactly as any other
signed-in principal, on the one-object check and on the list query alike,
including the reads that otherwise skip the schema's rules for an
administrator (the HTTP read of one object, the list, and the find that
retries across the register's tables).
Any other value SHALL be refused by the declaration validator.

#### Scenario: an administrator outside the team is refused on a binding scale

- **GIVEN** a block declaring `administratorClearance: groups`, `levels: [intern, team]`, a clearance mapping group `team-a` to `team` and no default
- **AND** an administrator who is not in `team-a`
- **WHEN** they read an object labelled `team`
- **THEN** the read is refused
- **AND** a list of the schema's objects does not return it
- @e2e exclude {unit-tested on the read gate, the list term and the list filter}

#### Scenario: an administrator's own HTTP read is narrowed on a binding scale

- **GIVEN** the same block, an object labelled `team`, and an administrator who is not in `team-a`
- **WHEN** they `GET /api/objects/{register}/{schema}/{uuid}` and `GET /api/objects/{register}/{schema}`, reads that skip the schema's rules for an administrator
- **THEN** the single read answers 404 and the list does not return the object, while an administrator in `team-a` reads both

#### Scenario: an administrator in the team reads on a binding scale

- **GIVEN** the same block and an administrator in `team-a`
- **WHEN** they read the object labelled `team`
- **THEN** the read is not refused on classification
- @e2e exclude {as above}

#### Scenario: a scale without the key keeps the administrator at the top

- **GIVEN** a block without `administratorClearance`
- **WHEN** an administrator in no mapped group reads an object labelled with the highest level
- **THEN** the read is not refused on classification
- @e2e exclude {as above}

#### Scenario: an unknown value is refused at declaration

- **GIVEN** a block declaring `administratorClearance: everyone`
- **WHEN** the schema is saved
- **THEN** the validator reports `administratorClearance must be "top" or "groups"`
- @e2e exclude {unit-tested on the validator}
