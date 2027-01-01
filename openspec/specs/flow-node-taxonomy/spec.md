# Flow node taxonomy

## Purpose

Two independent facts about a step type: what kind of thing it is, and where
an author should find it. The first is semantic and is what a BPMN export
needs; the second is a grouping and is what a palette of 64 entries needs.

## Requirements

### Requirement: A node declares a semantic kind, drawn from BPMN

A step type SHALL be able to declare a kind, and the kind SHALL be one of the
BPMN element types: `userTask`, `serviceTask`, `scriptTask`,
`businessRuleTask`, `sendTask`, `receiveTask`, `manualTask`, `gateway`,
`event`, `subProcess`.

The vocabulary SHALL NOT be extended with terms of our own. The kind SHALL
describe what the step is, not what it is about: a step that calls another
system is a `serviceTask`, whatever it calls.

#### Scenario: The catalog reports a kind for a node that declares one

- **WHEN** the node catalog is read
- **THEN** the entry for `openregister.user-task` MUST report the kind
  `userTask`
- **AND** the entry for `openregister.switch` MUST report `gateway`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowNodeTaxonomyRealNodesTest::testTheCatalogReportsAKindForANodeThatDeclaresOne

---

### Requirement: A node declares a palette category, independent of its kind

A step type SHALL be able to declare a category, and the category SHALL be
one of `triggers`, `human`, `objects`, `logic`, `messaging`, `ai`,
`integrations`, `other`.

The category SHALL be independent of the kind; a node may pair them freely.
The palette SHALL present categories in a fixed order and SHALL NOT order
them by registration, which depends on the apps installed.

#### Scenario: Two nodes of one kind sit in different categories

- **GIVEN** `openregister.send-email` and `openregister.send-notification`,
  both `sendTask`
- **WHEN** the palette is grouped
- **THEN** both MUST appear under `messaging`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowNodeTaxonomyTest::testTheTwoAxesAreIndependent

#### Scenario: Two nodes of one category have different kinds

- **GIVEN** `openregister.user-task` (`userTask`) and
  `openregister.await-signal` (`receiveTask`)
- **WHEN** the palette is grouped
- **THEN** both MUST appear under `human`
- **AND** each MUST keep its own kind
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowNodeTaxonomyRealNodesTest::testTwoNodesOfOneCategoryHaveDifferentKinds

---

### Requirement: Both are optional, and a node that declares neither still works

A step type that declares no kind SHALL be served as `serviceTask`. A step
type that declares no category SHALL be served as `other`.

A node SHALL NOT be refused registration, hidden from the palette, or
excluded from the catalog for declaring neither: most step types come from
apps in other repositories, on their own release cycles.

#### Scenario: A contributed node with no declaration is still offered

- **GIVEN** an app contributing a node that implements neither method
- **WHEN** the catalog is read
- **THEN** the node MUST appear
- **AND** it MUST report `serviceTask` and `other`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowNodeTaxonomyTest::testAnUndeclaredNodeIsStillOfferedAsServiceTaskAndOther

---

### Requirement: A new node in this repository must declare both

A gate SHALL refuse a step type defined in this repository that declares
neither a kind nor a category.

The gate SHALL apply only to this repository's own nodes. It SHALL NOT
inspect nodes contributed by other apps, whose defaults are deliberate.

Without the gate the flat list grows back one node at a time, and each
addition is individually too small to argue with.

#### Scenario: The gate refuses an undeclared node here and ignores one elsewhere

- **GIVEN** a new step type added under this repository's node directory with
  no kind and no category
- **WHEN** the gate runs
- **THEN** it MUST fail, naming the node
- **AND** a node in another app's repository MUST NOT be reported
- @e2e exclude a repository gate with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\FlowNodeDeclaredTaxonomyTest::testEveryShippedNodeIsAccountedFor (it scans only this repository's lib/Service/Flow/Nodes; seen red, naming the node, with an undeclared node file added there)
