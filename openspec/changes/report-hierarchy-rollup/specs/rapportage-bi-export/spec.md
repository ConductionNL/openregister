## ADDED Requirements

### Requirement: A grouped report section may roll up along a parent relation

A `grouped` report section MAY declare `rollUp`, naming the schema of a tree's nodes and their key, parent and label properties. Its groups MUST then be the nodes of that tree in depth-first order, each with its `level` and a value equal to its own signed amount plus the values of its children, followed by a total row equal to the sum of all signed amounts. `rollUp.signs` MAY set a sign of `1` or `-1` on a node, which applies to the node and every node below it unless a deeper node sets its own. `rollUp.depth` MAY limit the levels shown; an amount below that level MUST be counted in its ancestor at the last level shown. An amount on a key the tree does not hold MUST be shown as a root. Siblings MUST be listed in natural key order. Every row MUST have a caption: a node without a label value MUST be captioned with its key, the root for amounts without a group value MUST be captioned "(no value)" (translated), and the total row MUST be captioned "Total" (translated) unless `rollUp.totalLabel` sets its own. Every writer MUST render the rows with their level. A `rollUp` that is not an object, names no `key`, has a `parent`, `label` or `totalLabel` that is not a string, or sits on a section with `columnBy` or `minGroupSize` MUST be refused before anything is read. Templates without `rollUp` MUST render as before.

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

#### Scenario: Siblings come in key order
- GIVEN a tree whose nodes are read in any order (accounts 2, 10, 1 under one parent)
- WHEN a roll-up section renders
- THEN siblings are listed in natural key order (1, 2, 10), depth first

#### Scenario: An empty label falls back to the key
- GIVEN a roll-up with `label` configured and a node without a value for it
- WHEN the section renders
- THEN that node's caption is its key

#### Scenario: The group without a value has a caption
- GIVEN amounts booked on objects without a value for the section's `groupBy`
- WHEN the section renders
- THEN that root's caption reads "(no value)" (translated), not an empty string

#### Scenario: A field name that is not text is refused
- GIVEN a `rollUp` whose `parent` or `label` is not a string
- WHEN the template is read
- THEN it is refused before anything is read, naming the option
