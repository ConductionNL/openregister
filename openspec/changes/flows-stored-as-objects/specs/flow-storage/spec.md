# Delta: flow-storage

## ADDED Requirements

### Requirement: Every flow definition is copied into a flow object

OpenRegister SHALL offer `occ openregister:flows:to-objects`, which copies every row of
`openregister_flows` into an object of the `flow` schema in the `flows` register. The object SHALL
keep the row's uuid, owner and organisation, and SHALL carry every definition field of the row that
holds a value. Without `--apply` the command SHALL write nothing and SHALL report how many flows it
would copy and how many already have an object. A flow whose uuid already has an object SHALL NOT be
copied again, so a second run writes nothing. The `flow` schema SHALL declare every definition field
it carries, each with an English title and description.

#### Scenario: A dry run reports what it would copy
@e2e exclude a command-line migration with no screen; covered by PHPUnit FlowsToObjectsCommandTest and FlowObjectCopyTest
- GIVEN flows in `openregister_flows`
- WHEN `occ openregister:flows:to-objects` runs without `--apply`
- THEN it prints how many flows it would copy and how many already have an object, and writes nothing

#### Scenario: The copy keeps every field and its owner
@e2e exclude a command-line migration with no screen; covered by PHPUnit FlowObjectCopyTest and FlowObjectFieldsTest
- GIVEN a flow owned by `anna` in organisation `org-1`
- WHEN the command runs with `--apply`
- THEN one `flow` object exists with the flow's uuid, nodes, edges and trigger, owned by `anna` in `org-1`
- AND running the command again copies nothing

#### Scenario: The schema can hold every stored flow
@e2e exclude a schema declaration; covered by PHPUnit FlowObjectFieldsTest
- GIVEN the `flow` schema in `lib/Settings/flow_register.json`
- THEN it declares every field the copy writes, each with an English title and description

### Requirement: The flow engine reads flows from flow objects

The flow engine SHALL be able to read flow definitions from the `flow` objects through the same
lookup interface it uses for the flow table (`FlowLookupInterface`): by uuid, by declaring schema and
name, and by trigger. The engine's own read SHALL apply no RBAC and no multitenancy, as the table
lookup does, because a trigger fires for every organisation; it SHALL match a trigger with the table
lookup's rules (enabled flows only, an empty register or schema restriction means any, an organisation
restricts by equality). The flow objects of one trigger SHALL be held in the shared flow read cache,
and a created, updated or deleted `flow` object SHALL start a new generation of that cache, so
matching flows on an object write costs no more object-store reads than the table lookup did.
The app setting `flows_read_from_objects` SHALL choose the store the engine reads: off, the
default, reads the flow table; on reads the `flow` objects. It SHALL be read on every lookup, not
held by the engine, so an administrator turns it on after the copy.
What a user lists or opens SHALL be read with the objects' RBAC and multitenancy on, and a flow
object the user may not read SHALL answer exactly as a uuid that names no flow.

#### Scenario: The runner reads the object
@e2e exclude an engine read with no screen of its own; covered by PHPUnit FlowObjectLookupTest and FlowFromObjectTest
- GIVEN a flow copied into a `flow` object
- WHEN its trigger fires
- THEN the engine walks the nodes and edges of the object, not of the table row

#### Scenario: Trigger matching stays fast
@e2e exclude a cache property with no screen; covered by PHPUnit FlowObjectLookupTest and FlowObjectReadsListenerTest
- GIVEN the flow read cache holds the flow objects of trigger `object.created`
- WHEN an object is written and the trigger is matched again
- THEN the flow objects are not read again
- AND after a `flow` object is created, updated or deleted the next match reads them once

#### Scenario: A user who cannot read the object cannot read the flow
@e2e exclude covered by PHPUnit FlowObjectReaderTest until the flow pages read from the objects; a Playwright test follows with that switch
- GIVEN a flow object of another organisation
- WHEN a user lists or opens flows
- THEN that flow is not listed and opening it answers the same "does not exist" as an unknown uuid (404)
