# flow-nodes Specification

## Purpose
How apps contribute step types to the one flow engine instead of writing their own engine, each type owned by one app.

## Requirements

### Requirement: Apps contribute node types through a registration event (REQ-FN-001)

An app SHALL be able to add step types to the flow palette without any change
to OpenRegister. Discovery SHALL use a dispatched `RegisterFlowNodesEvent`,
mirroring core's `RegisterOperationsEvent`, so an app contributing a flow node
writes the same listener it would write for Nextcloud Flow.

The event SHALL be dispatched lazily — only when the node catalogue is needed —
and exactly once per request. OpenRegister's own built-in nodes SHALL be
contributed through the same event rather than seeded directly, so the
contribution path is exercised by its owner.

#### Scenario: An app contributes a node

- **GIVEN** an app listening for `RegisterFlowNodesEvent`
- **WHEN** the node catalogue is first read
- **THEN** the app's node appears in it
- @e2e exclude {a node contributed by another app through a PHP event listener needs a second app installed, and the registry collection itself has no screen; PHPUnit FlowNodeRegistryTest::testAnAppContributesANodeThroughTheEvent}

#### Scenario: Contribution is collected once per request

- **GIVEN** a registry whose catalogue is read three times
- **WHEN** those reads happen in one request
- **THEN** the registration event is dispatched exactly once
- @e2e exclude {how often the registration event is dispatched within one request is registry internals with nothing on screen; PHPUnit FlowNodeRegistryTest::testContributionIsCollectedOnlyOncePerRequest}

### Requirement: A node declares metadata the way an IOperation does (REQ-FN-002)

`IFlowNode` SHALL expose `getDisplayName()`, `getDescription()`, `getIcon()`
and `isAvailableForScope()` with the same meaning as
`OCP\WorkflowEngine\IOperation`, and SHALL use Nextcloud's own
`IManager::SCOPE_*` constants. A palette SHALL therefore be renderable from the
catalogue alone, with no hard-coded list of node types anywhere.

A node SHALL additionally provide the two things `IOperation` cannot:
`validateConfig()` and `execute()`.

#### Scenario: The palette is built from the catalogue

- **GIVEN** a registered node
- **WHEN** the palette is requested
- **THEN** each entry carries `id`, `displayName`, `description` and `icon`

#### Scenario: The palette respects scope

- **GIVEN** one admin-scoped node and one user-scoped node
- **WHEN** the palette is requested for the user scope
- **THEN** only the user-scoped node is offered
- @e2e exclude covered by tests/Unit/Service/Flow/FlowNodeRegistryTest.php::testThePaletteIsNarrowedToTheRequestedScope (phpunit)

### Requirement: A node type is owned by exactly one app (REQ-FN-003)

A node id SHALL be namespaced by its owning app. Registering an id that is
already taken SHALL be refused and logged, and the first registration SHALL
win.

Allowing the second to overwrite would make the behaviour of a flow depend on
app load order, so which app's code ran would differ between instances — a
defect that only ever appears on someone else's system.

#### Scenario: A duplicate registration is refused

- **GIVEN** two apps registering the id `test.tag`
- **WHEN** the catalogue is read
- **THEN** the first registration is the one resolved
- **AND** the collision is logged as a warning
- @e2e exclude covered by tests/Unit/Service/Flow/FlowNodeRegistryTest.php::testADuplicateTypeIsRefusedRatherThanOverwriting (phpunit)

### Requirement: An unknown step type fails loudly (REQ-FN-004)

Resolving a step whose `type` no installed app provides SHALL throw, naming the
type and pointing at the likely cause. It SHALL NOT be skipped.

A skipped step produces a run that reports success while never having done the
work — the failure mode this codebase has repeatedly paid for.

A step carrying NO `type` at all SHALL pass its items through unchanged. That
is not leniency about unknown types; it is the pure-routing edge, where an
author drew an edge to shape the graph and asked for no work on it.

#### Scenario: An unknown type is refused

- **GIVEN** a step of type `ghost.step` that no app provides
- **WHEN** the run reaches it
- **THEN** it throws, naming `ghost.step`
- @e2e exclude {a flow engine refusal with no screen of its own; asserted by phpunit:Service\Flow\FlowNodeRegistryBehaviourTest::testARenamedTypeResolvesAndAnUnknownOneIsRefused (a type no app provides throws naming the type)}

#### Scenario: A routing-only edge passes items through

- **GIVEN** a step with no `type`
- **WHEN** it is dispatched
- **THEN** its input items are returned unchanged
- @e2e exclude {a typeless step passing items unchanged is step dispatcher internals with nothing distinct on screen; PHPUnit FlowNodeRegistryTest::testAStepWithNoTypePassesItemsThrough}

### Requirement: Consumers need no dispatcher of their own (REQ-FN-005)

OpenRegister SHALL provide `RegistryStepDispatcher`, resolving each step's
`type` out of the catalogue and calling that node. A consuming app SHALL
contribute node types and nothing else — no dispatcher, no engine, no graph
walking.

A dispatcher containing a type switch is half an engine, which is how this
fleet acquired six of them.

#### Scenario: A step reaches the node that owns its type

- **GIVEN** a registered node `test.tag`
- **WHEN** a step of that type is dispatched with a config
- **THEN** that node's `execute()` receives the step's items and config
- **AND** its returned items are the step's output
- @e2e exclude {routing a step to the execute method of the node that owns its type is engine dispatch internals; PHPUnit FlowNodeRegistryTest::testTheDispatcherRoutesAStepToTheNodeThatOwnsItsType}

### Requirement: A node is configured once and applied per item (REQ-FN-006)

A node SHALL receive the whole input item list and return its output list, so
one authored configuration applies to every item without the author drawing a
loop. Each output item SHALL carry a `pairedItem` naming the input it came
from.

#### Scenario: One configuration reshapes every item

- **GIVEN** three items and an "Edit fields" step setting `status`
- **WHEN** the step runs
- **THEN** all three items carry `status`
- **AND** each output item's `pairedItem` names its own input
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Flow\Nodes\SetFieldsNodeTest::testOneConfigurationIsAppliedToEveryItem

### Requirement: A configuration that would do nothing is refused (REQ-FN-007)

`validateConfig()` SHALL be called when a flow is saved, not when it runs, and
SHALL reject a configuration under which the step could not do its job.

Catching it at save time means the author learns in the editor rather than from
a scheduled run at 3am, and a step that silently does nothing is worse than one
that refuses to save.

#### Scenario: An empty "Edit fields" configuration is rejected

- **GIVEN** an "Edit fields" step with nothing to set, rename or remove
- **WHEN** the flow is saved
- **THEN** validation fails and names what is missing
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/SetFieldsNodeTest.php::testAnEmptyConfigurationNamesWhatIsMissing (phpunit; an Edit fields step with nothing configured is refused with "Choose at least one field to set, compute, rename or remove.")

### Requirement: A field path may be templated as well as its value (REQ-FN-009)

The "Edit fields" step SHALL resolve `{{dotted.path}}` placeholders in the
field PATH of both `set` and `compute`, not only in the value, so a flow can
write to a position the run decides rather than only a position the author
hardcoded. `compute` SHALL write through the same dotted-path writer as `set`,
so the two halves of the node address positions identically.

A path is a POSITION, not a value, so it SHALL be rendered one segment at a
time: the configured path is split on `.` first and each segment rendered on
its own. Rendering the whole string and then splitting would let item data
decide the SHAPE of the path rather than only the name of a segment.

The following SHALL be refused rather than written:

- A segment whose placeholder resolves to nothing. An unresolved placeholder is
  a broken path, not a path to a field named `""`.
- A segment that resolves to a value which is not a scalar, since a container
  cannot name a field.
- A segment that resolves to a value containing a `.`. A rendered segment names
  exactly one field and SHALL NOT introduce nesting. It is refused rather than
  escaped: the node has no escape syntax, so an escaped segment would produce a
  key that no other operation — including this node's own `rename` and
  `remove` — could address.

A configured path containing no placeholder SHALL be unaffected, and a literal
`.` in the configured path SHALL keep nesting as before.

An empty or blank configured path SHALL be rejected by `validateConfig()` when
the flow is saved (REQ-FN-007).

#### Scenario: A placeholder in the path decides where the value lands

- **GIVEN** an item with `stage: "review"`
- **AND** an "Edit fields" step setting `stages.{{stage}}.status` to `done`
- **WHEN** the step runs
- **THEN** the item carries `stages.review.status = "done"`
- **AND** it does NOT carry a key literally named `stages.{{stage}}.status`
- @e2e exclude {where a templated field path writes inside an item is engine item data with no screen that asserts the item shape; PHPUnit SetFieldsNodeTemplatedPathTest::testAPlaceholderInThePathDecidesThePosition}

#### Scenario: One configuration writes each item to its own position

- **GIVEN** two items with `stage: "build"` and `stage: "ship"`
- **AND** one step setting `stages.{{stage}}.ok`
- **WHEN** the step runs
- **THEN** the first item carries `stages.build.ok` and the second `stages.ship.ok`
- @e2e exclude {per-item placement from one templated path is engine item data with no screen that asserts the item shape; PHPUnit SetFieldsNodeTemplatedPathTest::testTwoItemsWriteToDifferentPositionsFromOneConfiguration}

#### Scenario: A rendered segment cannot introduce nesting

- **GIVEN** an item whose `stage` is `"a.b"`
- **AND** a step setting `stages.{{stage}}.status`
- **WHEN** the step runs
- **THEN** the item fails with an error naming the segment and the dot
- **AND** nothing is written
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\SetFieldsNodeTemplatedPathTest::testARenderedSegmentMayNotIntroduceNesting

#### Scenario: A segment resolving to nothing is refused

- **GIVEN** an item with no `stage`
- **AND** a step setting `stages.{{stage}}.status`
- **WHEN** the step runs
- **THEN** the item fails rather than writing to an empty field name
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\SetFieldsNodeTemplatedPathTest::testASegmentThatResolvesToNothingIsRefused

#### Scenario: An empty field path is refused when the flow is saved

- **GIVEN** an "Edit fields" step whose `set` carries an empty path
- **WHEN** the flow is saved
- **THEN** validation fails naming the offending configuration key
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/SetFieldsNodeTest.php::testAnEmptyFieldPathNamesTheConfigurationKey (phpunit; a blank `set` path is refused with the message naming the `set` key)

### Requirement: The Nextcloud Flow bridge is not duplicated (REQ-FN-008)

OpenRegister already bridges to Nextcloud Flow: `WorkflowEngine\RegisterObjectEntity`
exposes object events as a Flow entity and `WorkflowEngine\RunFlowOperation`
starts a named flow when a rule matches, both registered by
`FlowEngineRegistrationListener`.

This change SHALL NOT add a second operation or a second registration. A node
system whose own change ships a duplicate of an existing bridge would repeat
the defect it exists to prevent.

The reverse bridge SHALL NOT be built at all: an `IOperation` cannot be invoked
as a flow step, because `onEvent()` returns void and receives an event rather
than data. Faking it would mean synthesising an `Event` and an `IRuleMatcher`
and discarding output that does not exist.

#### Scenario: Only one operation is registered on the workflow engine

- **GIVEN** OpenRegister's bootstrap
- **WHEN** `RegisterOperationsEvent` is dispatched
- **THEN** exactly one OpenRegister operation is registered
- @e2e exclude covered by tests/Unit/Listener/FlowEngineRegistrationListenerTest.php::testTheOperationIsResolvedByItsClassName (phpunit)

### Requirement: Explode keeps the record without the exploded list

An explode step with `keepRecord` (the default) MUST give every element a copy of its item without the value at `path`, with the element under `as`. With `keep` set to a list of field paths, the copy MUST hold only those fields, nested paths included, and never the exploded list. A `keep` that is not a list of paths MUST be refused.

#### Scenario: A long list is not copied onto its elements
@e2e exclude covered by PHPUnit; asserted by phpunit:Service\Flow\Nodes\ExplodeNodeBehaviourTest::testTheListIsNotCopiedOntoEveryElement
- **GIVEN** an issue with 300 comments at `issue.fields.comment.comments`
- **WHEN** the step explodes that path
- **THEN** 300 items come out, each with the issue and its settings but without the comment list

#### Scenario: Keep names the fields
@e2e exclude covered by PHPUnit; asserted by phpunit:Service\Flow\Nodes\ExplodeNodeBehaviourTest::testKeepNamesTheFieldsThatComeAlong
- **GIVEN** an item with `facts`, `settings`, `issue` and a list
- **WHEN** the step explodes the list with `keep: ["settings", "facts.caseUuid"]`
- **THEN** every element carries only `settings`, `facts.caseUuid` and its entry

### Requirement: An object trigger accepts every object event the engine fires

An object trigger's `event` MUST be accepted for every object event the engine fires to start flows (`object.created`, `object.updated`, `object.deleted`, `object.locked`, `object.unlocked`, `object.reverted`, `object.transitioned`, and the note events `object.noteAdded`, `object.noteEdited`, `object.noteDeleted`). An event the engine never fires MUST still be refused, naming the events it does fire.

#### Scenario: A lock trigger is accepted
- GIVEN a flow whose object trigger listens for `object.locked`
- WHEN the flow is validated
- THEN it is accepted
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/TriggerObjectNodeTest.php::testEveryEventTheEngineFiresIsAccepted (phpunit; a trigger on every event the listener fires, `object.locked` included, passes validation)

#### Scenario: An unknown event is still refused
- GIVEN an object trigger with event `object.moved`
- WHEN it is validated
- THEN it is refused with "Unknown trigger event", listing the events the engine fires
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/TriggerObjectNodeTest.php::testAnUnknownEventIsStillRefusedAndTheMessageListsTheEngineEvents (phpunit; `object.moved` is refused with "Unknown trigger event" and the message lists the engine's events)
