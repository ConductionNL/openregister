## ADDED Requirements

### Requirement: A register's files can be shared into Files without widening access

A register MAY declare `configuration.filesShare` as
`{ "group": "<gid>", "permission": "read" | "edit" }`. When it does, and the
share widens nothing, OpenRegister SHALL keep exactly one group share of the
register folder (owned by the `openregister` account) with that group, read
only for `read`, with edit for `edit`. When the setting is absent, or names
another group, OpenRegister SHALL remove the share it made and SHALL NOT touch
shares it did not make.

The share SHALL exist only while every object in the register is already
readable by every member of the group through OpenRegister's own rules: each
schema of the register grants `read` (and, for `edit`, `update`) to the group
without a condition, through an empty authorization block, `public`,
`authenticated`, or a plain entry naming the group. A rule with a `match`
condition, a grant only to other groups, or organisation scope on the
register or a schema SHALL refuse the share, and SHALL remove an existing one
at the next reconcile, with the reason logged (#4473).

#### Scenario: an open register is shared read only
- **GIVEN** a register whose schemas have empty authorization blocks and no organisation scope
- **WHEN** an admin sets `filesShare` to `{ "group": "team", "permission": "read" }`
- **THEN** the members of `team` see the register folder in their Files app, read only

#### Scenario: a conditional rule refuses the share
- **GIVEN** a schema of the register whose `read` rule for `team` carries a `match` condition
- **WHEN** the share is switched on or reconciled
- **THEN** no share exists and the refusal names the schema and the rule

#### Scenario: switching off removes only OpenRegister's share
- **GIVEN** a register shared with `team` and a user share an admin made by hand on the same folder
- **WHEN** the setting is removed
- **THEN** the group share is gone and the hand-made share remains
