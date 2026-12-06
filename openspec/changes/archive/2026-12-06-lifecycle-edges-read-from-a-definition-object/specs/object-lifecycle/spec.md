## ADDED Requirements

### Requirement: Lifecycle edges mode reads the transitions from a definition object

`x-openregister-lifecycle` SHALL support an `edges` block naming a definition
schema (`schema`), how the object finds its one definition (`match`, optional
`where`), the property holding the edge list (`list`, an array or a JSON-encoded
array) and optional edge key names (`keys`). Each edge SHALL become a transition
of the static `transitions` map's shape, keyed by its id, and SHALL be enforced
by the same code as a static transition on both the named-action route and the
ordinary save path.

#### Scenario: Only the declared edges are offered
- **GIVEN** a `case` schema whose `status` lifecycle declares `edges` over `workflowTemplate`, matching `caseType` to the case's `caseType` where `lifecycleStatus` is `published`
- **AND** the one published template of the case's case type lists edges `Ontvangen -> In behandeling` and `Ontvangen -> Buiten behandeling`
- **AND** the case's `status` is `Ontvangen`
- **WHEN** `availableActions()` is called for the case
- **THEN** the result MUST hold exactly the two actions named by those edges' ids
- **AND** no action to `Afgehandeld`

#### Scenario: A direct write outside the edges is refused on the save path
- **GIVEN** the same case at `Ontvangen`
- **WHEN** a caller saves the case through `ObjectService::saveObject()` with `status` `Afgehandeld`
- **THEN** the update MUST be rejected with the code a static map refuses an undeclared move with
- **AND** the stored `status` MUST stay `Ontvangen`

#### Scenario: An edge's authorization and guard run as a static transition's would
- **GIVEN** an edge `In behandeling -> Afgehandeld` whose `authorization` is `["behandelaars"]` and whose `requires` names a registered guard that denies
- **WHEN** a member of `behandelaars` applies that edge
- **THEN** the move MUST be refused with `lifecycle-guard-denied`
- **AND** a caller outside `behandelaars` MUST be refused with `lifecycle-transition-unauthorized` before the guard runs

#### Scenario: An edge's actions run on either transition form
- **GIVEN** an edge declaring `actions` with one registered action
- **WHEN** the case moves along that edge through `transition()` or through a plain save of the lifecycle field
- **THEN** the action MUST run once

#### Scenario: A JSON-encoded edge list is read
- **GIVEN** a definition whose `list` property holds the edges as a JSON-encoded string
- **WHEN** the edges are resolved
- **THEN** they MUST be read as if the property held the decoded array

### Requirement: Edges mode fails closed when the definition is missing, ambiguous or empty

With no matching definition, OpenRegister SHALL offer no action and refuse a
direct write of the lifecycle field (`lifecycle-edges-no-definition`); with more
than one it SHALL do the same (`lifecycle-edges-ambiguous-definition`) and MUST
NOT pick one. A malformed edge SHALL be skipped and logged; a list with no usable
edge SHALL count as no definition.

#### Scenario: Two published templates for one case type
- **GIVEN** two definitions that both match the case
- **WHEN** a caller saves a new `status`
- **THEN** the update MUST be rejected with `lifecycle-edges-ambiguous-definition`

#### Scenario: No published template
- **GIVEN** no definition matches the case
- **WHEN** `availableActions()` is called
- **THEN** the result MUST be empty
- **AND** a save of a new `status` MUST be rejected with `lifecycle-edges-no-definition`

#### Scenario: A broken edge does not hide the good ones
- **GIVEN** a list with one edge lacking `to` and one complete edge
- **WHEN** the edges are resolved
- **THEN** exactly the complete edge MUST be offered
- **AND** a warning MUST be logged naming the definition and the skipped position

### Requirement: Schema validation accepts the edges block and refuses a second mode beside it

`LifecycleAnnotationValidator` SHALL accept a well-formed `edges` block and SHALL
refuse: a missing or empty `schema`, `match` or `list` with
`lifecycle-edges-missing-key`; a `match` or `where` that is not a map of strings
or scalars, or `keys` with a non-string value, with `lifecycle-edges-malformed`;
and `edges` beside a non-empty `transitions`, `graph` or `provider` with
`lifecycle-edges-mode-conflict`. Whether the definition schema exists SHALL stay
a runtime concern.

#### Scenario: Edges beside a static map
- **GIVEN** a lifecycle declaring both `edges` and a non-empty `transitions` map
- **WHEN** the schema is saved
- **THEN** validation MUST fail with `lifecycle-edges-mode-conflict`

#### Scenario: Edges without a list property
- **GIVEN** an `edges` block without `list`
- **WHEN** the schema is saved
- **THEN** validation MUST fail with `lifecycle-edges-missing-key` naming `list`
