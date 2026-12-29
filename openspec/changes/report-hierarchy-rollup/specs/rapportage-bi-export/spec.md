## ADDED Requirements

### Requirement: A grouped report section may roll up along a parent relation

A `grouped` report section MAY declare `rollUp`, naming the schema of a tree's nodes and their key, parent and label properties. Its groups MUST then be the nodes of that tree in depth-first order, each with its `level` and a value equal to its own signed amount plus the values of its children, followed by a total row equal to the sum of all signed amounts. `rollUp.signs` MAY set a sign of `1` or `-1` on a node, which applies to the node and every node below it unless a deeper node sets its own. `rollUp.depth` MAY limit the levels shown; an amount below that level MUST be counted in its ancestor at the last level shown. An amount on a key the tree does not hold MUST be shown as a root. Every writer MUST render the rows with their level. A `rollUp` that is not an object, names no `key`, or sits on a section with `columnBy` or `minGroupSize` MUST be refused before anything is read. Templates without `rollUp` MUST render as before.

#### Scenario: Subtotals per level
- GIVEN accounts in a three-level tree and amounts booked on the leaves
- WHEN a roll-up section groups along the tree
- THEN every level shows the sum of its children, and the top total equals the sum of all leaves

#### Scenario: Sign rules
- GIVEN a branch configured as credit (`signs: {<branch>: -1}`)
- WHEN the roll-up renders
- THEN amounts in that branch are shown with the configured sign and the totals follow it

#### Scenario: Depth limit
- GIVEN a roll-up limited to two levels
- WHEN it renders
- THEN deeper levels are summed into their level-two parent

#### Scenario: An amount outside the tree is not lost
- GIVEN an amount booked on a key the tree does not hold
- WHEN the roll-up renders
- THEN that key is shown as a root with its amount, and the total includes it
