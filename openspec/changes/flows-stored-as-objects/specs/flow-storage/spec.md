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
