## ADDED Requirements

### Requirement: Edges mode reads the definition an object pins

An `edges` block MAY name `pin`, an object property holding a definition id.
When the object carries a value there, OpenRegister MUST read that definition of
the edges schema and MUST NOT select by `match` or `where`. A pin that names no
readable definition MUST refuse every move with `lifecycle-edges-no-definition`.

#### Scenario: a pinned object keeps its version's edges

- GIVEN definitions v3 (inactive, edge a to b) and v4 (active, edge a to c) for the same case type
- AND an object in state a that pins v3
- WHEN its available actions are read
- THEN they are v3's edge a to b only

#### Scenario: an unreadable pin refuses

- GIVEN an object that pins a definition id that does not exist
- WHEN the object's lifecycle field is written
- THEN the write is refused with `lifecycle-edges-no-definition`

#### Scenario: an empty pin selects by match

- GIVEN an object whose pin property is empty
- WHEN its edges are resolved
- THEN `match` and `where` select the definition as without a pin

### Requirement: Edges mode fills absent edge keys from defaults

An `edges` block MAY name `defaults`, values for `label`, `authorization`,
`requires` and `actions`. Each edge that does not set one of those keys MUST get
the default; an edge's own value MUST win. Schema validation MUST report
`defaults` for any other key, and a `pin` that is not a non-empty string, as
`lifecycle-edges-malformed`, advisory like the other `lifecycle-edges-*` codes.

#### Scenario: one guard on every edge

- GIVEN `defaults.requires` names an app guard
- AND a definition whose edges name no guard
- WHEN an edge is performed
- THEN the app guard is called for that edge

#### Scenario: an edge's own guard wins

- GIVEN `defaults.requires` names guard g1
- AND an edge that names guard g2
- WHEN that edge is performed
- THEN g2 is called and g1 is not

#### Scenario: defaults for an unknown key are reported

- GIVEN a schema whose `edges.defaults` names `from`
- WHEN the schema is saved
- THEN the validator reports `lifecycle-edges-malformed` naming the key
- AND the warning is logged with the schema's slug
