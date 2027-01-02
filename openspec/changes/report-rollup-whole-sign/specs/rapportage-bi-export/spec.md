## ADDED Requirements

### Requirement: A roll-up section may set one sign for the whole tree

A `rollUp` MAY declare `sign`, `1` (the default) or `-1`. Every node MUST start with that sign, a node named in `rollUp.signs` MUST still set its own sign for itself and every node below it, and the total MUST follow the signed amounts. Any other value MUST be refused before anything is read.

#### Scenario: One sign for the whole roll-up
- GIVEN a roll-up section with `rollUp.sign: -1` and no `signs`
- WHEN it renders
- THEN every node and the total show the amounts with sign -1

#### Scenario: A node sign still wins
- GIVEN `rollUp.sign: -1` and `signs: {<node>: 1}`
- WHEN it renders
- THEN that node and every node below it show the amounts with sign 1, the rest with -1

#### Scenario: Existing templates are unchanged
- GIVEN a roll-up without `rollUp.sign`
- WHEN it renders
- THEN every figure is the same as before
