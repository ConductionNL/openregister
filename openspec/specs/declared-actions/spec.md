# declared-actions Specification

## Purpose
A schema can declare actions beyond create, read, update and delete, such as a macro or a named flow. Only declared actions can be authorised. Every action raises an event, a macro run lists its changes in the audit trail, and the mcp scope says which actions may be offered to an assistant.

## Requirements

### Requirement: A schema may declare additional actions, and only declared ones may be authorised

A schema MAY declare actions under `x-openregister-action`, each with a `name`
and a `description`. An `authorization` block MAY name an action only when it is
one of `create`, `read`, `update`, `delete`, `list`, or is declared on that
schema. Any other action SHALL fail the schema import.

Declaring an action SHALL NOT itself grant or enforce anything. It defines a name
that authorization blocks, event listeners and the grantable-rights index may
refer to.

#### Scenario: A declared action can be authorised
- **GIVEN** a schema declares `sendMail` under `x-openregister-action`
- **WHEN** its authorization block grants `sendMail` to a group
- **THEN** the schema imports successfully
- @e2e exclude {no screen: a schema's authorization block is checked when the schema is imported or saved through the API or occ, and no page drives that check or shows its verdict; asserted by AuthorizationBlockCheckDirectTest::testAVerbTheSchemaDeclaresAsAnActionPasses}

#### Scenario: An undeclared action fails the import
- **WHEN** a schema's authorization block names an action that is neither canonical nor declared
- **THEN** the import fails, naming the offending action and the allowed set
- **AND** the schema is not written
- @e2e exclude {no screen: a schema's authorization block is checked when the schema is imported or saved through the API or occ, and no page drives that check or shows its verdict; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\SchemaAuthorizationRolesTest::testAnUndeclaredActionFailsTheImportNamingItAndTheAllowedSet and OCA\OpenRegister\Tests\Unit\Db\SchemaMapperConfigurationCheckTest::testAnUndeclaredAuthorizationActionRefusesTheInsertBeforeAnyQuery}

#### Scenario: A typo is rejected rather than silently ineffective
- **WHEN** an authorization block names `raed`
- **THEN** the import fails
- **AND** it does NOT import as a right that can never be granted and never errors
- @e2e exclude {no screen: a schema's authorization block is checked when the schema is imported or saved through the API or occ, and no page drives that check or shows its verdict; asserted by SchemaAuthorizationRolesTest::testAnUnknownActionIsStillRefused}

#### Scenario: A declared verb is answered by its own group list, not by read (#4034)
- **GIVEN** a schema declares `query` under `x-openregister-action`
- **AND** its authorization block is `{"read": ["admin"], "query": ["brp-beheer"]}`
- **WHEN** a member of `brp-beheer` who is not an admin asks for `query`, and then for `read`
- **THEN** `query` is granted and `read` is refused, so "may query this connector" no longer has to widen "may read the row that holds its keys"
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\PermissionHandlerCustomScopeTest::testSchemaDeclaredVerbIsAnsweredByItsOwnGroupList

#### Scenario: A declared verb on one object's block is answered per object (#4034)
- **GIVEN** a schema declares `query` and two objects carry `{"query": ["brp-beheer"]}` and `{"query": ["other"]}` in their own authorization blocks
- **WHEN** a member of `brp-beheer` asks for `query` about each object in process (`PermissionHandler::hasPermission()` with the object, read by the calling service in system context)
- **THEN** the first object admits the caller and the second refuses it, and the caller never receives the object's stored values to get that answer
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerCustomScopeTest::testSchemaDeclaredVerbOnAnObjectBlockIsAnsweredPerObject

### Requirement: Actions raise events

Every action SHALL dispatch an event carrying the register, schema, action,
object id and actor. Events SHALL fire for refused actions as well as permitted
ones. No listener SHALL be registered by default.

#### Scenario: A refusal is observable
- **WHEN** an actor attempts an action they are not permitted
- **THEN** an event is dispatched recording the attempt and its refusal
- @e2e exclude {no screen: ActionEvaluatedEvent is dispatched by PermissionHandler to event listeners, none registered by default, and no page shows or drives it; asserted by PermissionHandlerActionEventTest::testARefusalIsDispatched}

#### Scenario: A permitted action is observable
- **WHEN** an actor performs a declared action successfully
- **THEN** an event is dispatched carrying register, schema, action, object id and actor
- @e2e exclude {no screen: ActionEvaluatedEvent is dispatched by PermissionHandler to event listeners, none registered by default, and no page shows or drives it; asserted by PermissionHandlerActionEventTest::testAPermittedActionIsDispatched and PermissionHandlerActionEventTest::testADeclaredActionIsDispatched and PermissionHandlerActionEventTest::testTheObjectAndRegisterTravelWithTheEvent}

### Requirement: The `mcp` scope describes what may be offered, never what is held

`mcp` SHALL be recognised beside `public`, `authenticated` and `admin`. An action
authorised to `mcp` on a schema means that action MAY be offered to an agent.

It SHALL NOT make any tool callable by any agent. Whether a specific agent holds
a right SHALL remain resolved by Hermiq against that agent's own grants, because
RBAC groups are per user and cannot separate two agents owned by one person.

The scope SHALL NOT grant an action to any caller, including a member of a real
Nextcloud group named `mcp`.

An `mcp` entry written into an `authorization` block SHALL opt the schema into
authorization, exactly as any other rule does. A block whose only content is an
`mcp` offer SHALL remain a non-empty, fail-closed block and SHALL NOT be treated
as absent — "absent" is default-open, which would publish the schema to
anonymous callers rather than restrict it. Recording an agent surface without
affecting enforcement SHALL be done with the `x-openregister-mcp` dialect.

An explicitly empty rule list SHALL be preserved. `"read": []` means "grant this
action to nobody" and is the strictest rule the grammar can express; treating it
as "no rule" would make it default-open.

#### Scenario: The scope does not confer the right
- **GIVEN** a schema authorises `read` to `mcp`
- **AND** an agent holds no grant for that tool
- **WHEN** the agent calls it
- **THEN** it is refused exactly as an ungranted tool is
- @e2e exclude covered by tests/Unit/Service/Object/PermissionHandlerMcpScopeTest.php::testAnOfferAdmitsNobodyOnItsOwn (phpunit; read offered to mcp grants nobody on its own) and tests/Unit/Service/Mcp/McpAgentScopeGoldenTest.php::testAToolOutsideTheGrantIsAuditedAsNotGranted (phpunit; an agent without a grant for the tool is refused as not-granted)

#### Scenario: A real group named `mcp` is not the scope
- **GIVEN** an administrator has created a Nextcloud group named `mcp`
- **AND** a schema authorises `read` to `mcp`
- **WHEN** a member of that group reads
- **THEN** the scope does not admit them
- @e2e exclude {no screen: the `mcp` scope is resolved inside PermissionHandler when an API or MCP caller asks for a right, and no page drives it or shows its verdict; asserted by PermissionHandlerMcpScopeTest::testMembershipInARealGroupNamedMcpGrantsNothing and PermissionHandlerMcpScopeTest::testComplexEntryNamingMcpGrantsNothing}

#### Scenario: An offers-only block does not become world-readable
- **GIVEN** a schema whose only authorization content is `"read": ["mcp"]`
- **WHEN** an anonymous caller reads
- **THEN** the read is refused
- **AND** an unrelated authenticated user is refused as well
- @e2e exclude {no screen: the `mcp` scope is resolved inside PermissionHandler when an API or MCP caller asks for a right, and no page drives it or shows its verdict; asserted by PermissionHandlerMcpScopeSecurityTest::testAnonymousReadOfAnMcpOnlyBlock and PermissionHandlerMcpScopeSecurityTest::testUnrelatedUserReadOfAnMcpOnlyBlock}

#### Scenario: A deny-all rule survives the scope being stripped
- **GIVEN** a schema authorising `read` to nobody via an empty rule list
- **WHEN** the `mcp` scope is stripped from the block
- **THEN** the action is still denied
- @e2e exclude {no screen: the `mcp` scope is resolved inside PermissionHandler when an API or MCP caller asks for a right, and no page drives it or shows its verdict; asserted by PermissionHandlerMcpScopeTest::testAnAlreadyEmptyRuleListIsPreservedNotDropped and PermissionHandlerMcpScopeTest::testAnOffersOnlyBlockStaysEnforceable}

#### Scenario: Two agents under one owner differ
- **GIVEN** two agents owned by the same user
- **WHEN** one is granted a tool and the other is not
- **THEN** only the granted one may call it
- @e2e exclude {no screen: grants are checked inside McpAgentScope on each MCP tool call; asserted by phpunit:Service\Mcp\McpAgentScopeGoldenTest::testTwoAgentsOfOneOwnerKeepTheirOwnGrants (two agents owned by `bob`, each bound to its own session; the granted one may delete, the other is refused as not-granted)}

### Requirement: The grantable-rights index is cached and write-invalidated

The system SHALL maintain an index of every `(register, schema, action)` that may
be offered, built across all schemas. It SHALL be invalidated when a schema is
created, updated or deleted, and SHALL NOT rely on time-based expiry.

#### Scenario: A revoked right stops being offered
- **WHEN** a schema's authorization is changed to remove an action from `mcp`
- **THEN** the index no longer lists it
- **AND** it is not served as grantable
- @e2e exclude {no screen: the grantable-rights index is read only by the MCP grantable-rights API endpoint and rebuilt on schema writes, and no page shows or drives it; asserted by GrantableRightsIndexTest::testARevokedRightStopsBeingOffered and GrantableRightsInvalidationListenerTest::testAWriteInvalidatesTheIndex}

#### Scenario: An absent index rebuilds rather than serving stale data
- **WHEN** the index is missing
- **THEN** it is rebuilt on read
- **AND** no stale entry is served in the meantime
- @e2e exclude {no screen: the grantable-rights index is read only by the MCP grantable-rights API endpoint and rebuilt on schema writes, and no page shows or drives it; asserted by GrantableRightsIndexTest::testInvalidationClearsTheCacheItself and GrantableRightsIndexTest::testARevokedRightStopsBeingOffered}

### Requirement: A macro can name a flow its schema declares

A macro binding's `flow` MAY name a flow the same schema declares in `x-openregister-flows`. Saving the schema SHALL
accept it when that declaration has a manual trigger and SHALL refuse it when it has none; a name no stored or declared
flow answers to SHALL be refused. Running the macro SHALL run the stored flow the declaration was imported as.

#### Scenario: dossiq ships "Opschorten voor aanvulling"

- **GIVEN** the case schema declares the flow "Opschorten voor aanvulling" with a manual trigger
- **AND** the action `suspend-for-supplement` binds it by that name
- **WHEN** the register is imported and a handler runs the macro
- **THEN** OpenRegister runs the stored flow the declaration became
- @e2e exclude covered by tests/Unit/Service/Flow/MacroFlowByNameTest.php::testARunResolvesTheNameToTheStoredFlow (phpunit)

### Requirement: A macro run's audit entry lists the changes it made

The `action.macro` audit entry SHALL carry `changes`: one entry per completed step of the run that wrote an object,
sent a message or created a task, in run order, each with the node's label (else its id) and the kind of change. Steps that changed
nothing or did not complete SHALL NOT be listed.

#### Scenario: Opschorten voor aanvulling

- **GIVEN** a macro whose flow writes the case ("Termijn opgeschort") and sends an email ("Bericht verstuurd")
- **WHEN** a handler runs it
- **THEN** the audit entry's `changes` lists those two steps, a write and a message

### Requirement: A declared action may assign the caller to one empty property

A schema MAY declare an action whose body is `"selfAssign": {"field": "<property>"}`. The field SHALL be a string
property of the schema. The action SHALL accept no `inputs`, no `elevate` and no `async` mode.

Running it SHALL set only that property, to the uid of the signed-in caller taken from the session. Any value in the
request SHALL be refused. It SHALL be refused with 409 when the property is not empty. The write SHALL change the
stored row only while the property is still empty, so of two callers who both read it as empty exactly one succeeds
and the other is refused with 409. It SHALL NOT require or imply the
caller's `update` right. The audit entry and the object's history SHALL name the caller.

It SHALL run only for a caller the schema grants it by name, through its authorization block or a matrix row (declared
or provided by an app). When neither names it, nobody may run it, administrators included, also on a schema whose
authorization block is empty. Owning the object SHALL NOT grant it, also on a private-scope object: the owner and the owning group may run it only
when a rule or row grants it to them. On a private-scope object only an administrator may run it: a share carries only
CRUD and share bits, so a share holder, the owner and a member of the granted group SHALL be refused with 403.

#### Scenario: A reader takes an unassigned object
- **GIVEN** a schema that declares `claim` with `"selfAssign": {"field": "assignee"}` and grants `read` and `claim` to `team`
- **WHEN** a member of `team` runs `claim` on an object whose `assignee` is empty
- **THEN** `assignee` is the member's uid and no other property changed
- @e2e exclude no screen: OpenRegister renders no page that runs a declared action, so this run is reached only through the object actions API; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectAction\ObjectActionSelfAssignTest::testAReadOnlyMemberTakesAnUnassignedCase

#### Scenario: An assigned object is not taken
- **WHEN** the same member runs `claim` on an object whose `assignee` is set
- **THEN** the run is refused with 409 and the object is unchanged
- @e2e exclude no screen: OpenRegister renders no page that runs a declared action, so this run is reached only through the object actions API; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectAction\ObjectActionSelfAssignTest::testAnAssignedCaseIsRefused

#### Scenario: A uid in the request is refused
- **WHEN** the member runs `claim` with `{"inputs": {"assignee": "someone-else"}}`
- **THEN** the run is refused with 422 and the object is unchanged
- @e2e exclude {no screen: OpenRegister renders no page that runs a declared action, so this run is reached only through the object actions API, and no page shows its verdict; asserted by ObjectActionSelfAssignTest::testTheRequestCannotChooseTheUidOrAnotherField}

#### Scenario: Two claims on one empty object
- **GIVEN** two members of `team` who both read the object with an empty `assignee`
- **WHEN** both run `claim`
- **THEN** exactly one run succeeds and the other is refused with 409
- @e2e exclude {no screen: two concurrent runs of a self-assign action are reached only through the object actions API, OpenRegister renders no page that runs a declared action, and no page shows the race; asserted by ObjectActionSelfAssignTest::testOfTwoClaimsOnOneEmptyCaseExactlyOneWins}

#### Scenario: The owner is not granted it by owning the object
- **GIVEN** a schema that grants `claim` to `team` only
- **WHEN** the object's owner, who is not in `team`, runs `claim`
- **THEN** the run is refused with 403
- @e2e exclude {no screen: OpenRegister renders no page that runs a declared action, so this run is reached only through the object actions API, and no page shows its verdict; asserted by ObjectActionSelfAssignTest::testTheOwnerOutsideTheGrantIsRefused and ObjectActionSelfAssignTest::testOnAPrivateObjectOwnershipGrantsNothing}

#### Scenario: Without a grant nobody may run it
- **GIVEN** a schema that declares `claim` and names it in no rule and no matrix row
- **WHEN** anybody runs `claim`
- **THEN** the run is refused with 403
- @e2e exclude {no screen: OpenRegister renders no page that runs a declared action, so this run is reached only through the object actions API, and no page shows its verdict; asserted by ObjectActionSelfAssignTest::testWithoutAGrantNobodyMayRunIt and ObjectActionSelfAssignTest::testWithoutAGrantNotEvenAnAdministratorMayRunIt}

### Requirement: A matrix row may grant an action the schema declares

A row of `authorization.matrix`, declared or provided by an app, MAY name in `actions` an action the schema declares
under `x-openregister-action`. A name that is neither a matrix action nor declared by the schema SHALL be refused at
save, and an app row naming one SHALL be dropped.

#### Scenario: A row grants a declared action
- **GIVEN** a matrix row `{"group": "team", "value": "$self", "actions": ["read", "claim"]}`
- **WHEN** a member of `team` whose value matches runs `claim`
- **THEN** it is granted
- @e2e exclude {no screen: the grant is decided when the action is run through the object actions API; SchemaRightsTab only edits the row and no page runs the action or shows the verdict; asserted by ObjectActionSelfAssignTest::testAMatrixRowGrantsTheAction and ObjectActionSelfAssignTest::testAnAppProvidedRowGrantsTheAction}

### Requirement: @self.can lists the declared actions the caller may run

`_extend[]=@self.can` SHALL return `update` and one boolean per runnable declared action: true when the caller holds its
right, its `when` holds and, for a self-assign action, its property is empty. It SHALL be computed for the caller of the
request.

#### Scenario: Two callers read the same object
- **GIVEN** an unassigned object whose schema grants `claim` to `team`
- **WHEN** a member of `team` and a non-member read it with `_extend[]=@self.can`
- **THEN** the member sees `claim: true` and the non-member sees `claim: false`
- @e2e exclude {no screen: the declared-action booleans of `_extend[]=@self.can` are read only through the objects API, OpenRegister's pages use only its `update` entry, and no page shows them; asserted by RenderObjectUpdateRightTest::testTheDeclaredActionsAreListedPerCaller and ObjectActionSelfAssignTest::testCanRunAnswersForEachCaller}

### Requirement: A declared action may carry inputs, a precondition, surfaces and one body

A declared action under `x-openregister-action` MAY carry `label`, `icon`, `surfaces`, `inputs` (a JSON Schema
object), `when` (JSONLogic over `object`, `user` and `inputs`) with `whenMessage`, `confirm`, `mode` (`sync` or
`async`), `next`, `elevate` and `reversible`. It SHALL carry at most one body: `transition` (a key of the same
schema's `x-openregister-lifecycle`), `flow` (a macro binding; `macro: true` remains accepted as part of it) or
`steps` (an inline list of flow nodes). Schema save SHALL refuse the following, naming the action and the reason:

- more than one body;
- a `transition` the lifecycle does not declare;
- `inputs` that are not a valid JSON Schema object;
- a `when` that is not valid JSONLogic;
- `surfaces` outside `header`, `row`, `bulk`, `detail-menu`;
- `bulk` on an action whose inputs default from `@object`.

An action without a body SHALL remain valid and SHALL keep its current meaning: a grantable verb that is never
listed as runnable.

#### Scenario: an action with two bodies is refused

- **GIVEN** a schema declaring action `publish` with both `transition` and `steps`
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422 naming `publish` and saying an action has one body
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\ObjectAction\ObjectActionDefinitionTest::testTwoBodiesAreRefusedNamingTheAction

#### Scenario: an existing macro declaration keeps working

- **GIVEN** a schema declaring `close-and-notify` with `macro: true` and `flow`
- **WHEN** the schema is saved and the action is invoked
- **THEN** the save succeeds and the action runs the flow exactly as before
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ObjectAction\ObjectActionDefinitionTest::testAnExistingMacroDeclarationReadsAsAFlowAction

#### Scenario: a bodiless action is grantable but not runnable

- **GIVEN** a schema declaring `sendMail` with only `name` and `description`
- **WHEN** a user granted `sendMail` lists the actions on an object
- **THEN** `sendMail` is not in the list
- **AND** its authorization grant still imports
- @e2e exclude no screen: OpenRegister renders no page that lists or runs a declared action; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectAction\ObjectActionListTest::testABodilessActionIsNeverListed and OCA\OpenRegister\Tests\Unit\Db\SchemaAuthorizationRolesTest::testAGrantForABodilessDeclaredActionStillImports

### Requirement: A register may declare actions its schemas inherit

A register's `configuration['x-openregister-action']` SHALL be inherited by every schema in that register. A schema
entry with the same key SHALL replace the inherited entry entirely. Inheritance SHALL be resolved when the schema's
actions are read and SHALL NOT be copied into the schema. An inherited action SHALL be runnable on a schema only
under that schema's own authorization rules.

#### Scenario: a register-wide publish reaches every schema

- **GIVEN** a register declaring `publish` and two schemas that declare no actions
- **WHEN** the actions of an object in either schema are listed by a user that schema authorises for `publish`
- **THEN** `publish` is listed on both
- @e2e exclude no screen: OpenRegister renders no page that lists or runs a declared action; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectAction\ObjectActionListInheritedTest::testARegisterWidePublishIsListedOnBothSchemas and OCA\OpenRegister\Tests\Unit\Service\ObjectAction\ObjectActionListInheritedTest::testTheInheritedPublishFollowsEachSchemasOwnRule

#### Scenario: a schema overrides an inherited action

- **GIVEN** a register declaring `publish` with one step and a schema declaring `publish` with two
- **WHEN** `publish` runs on that schema's object
- **THEN** the schema's two steps run and the register's step does not
- @e2e exclude no screen: OpenRegister renders no page that runs a declared action; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectAction\ObjectActionDefinitionsTest::testASchemaEntryReplacesTheInheritedOneWhole

### Requirement: Elevation is declared, scoped and attributed

An action MAY declare `elevate` as a list of `{register, schema, verbs}`. Schema save SHALL refuse:

- an `elevate` containing `*` in any field;
- an `elevate` on an action that no authorization rule grants;
- an `elevate` saved by a caller who is not an administrator.

At run time, a write inside the action's run that the person's own rights refuse and that matches an `elevate` entry
SHALL be retried once as the system. Any other refused write SHALL stay refused. Every elevated write SHALL be audited
with the action, the person as `triggeredBy` and `runAs: system`.

#### Scenario: a handler publishes into a register they cannot write

- **GIVEN** action `publish` elevating `create` on the publication schema, and a handler with no create right there
- **WHEN** the handler runs `publish` on their case
- **THEN** the publication is created
- **AND** its audit entry names `publish`, the handler as `triggeredBy` and `runAs: system`
- @e2e exclude no screen: OpenRegister renders no page that runs a declared action; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectAction\ObjectActionElevationTest::testAHandlerPublishesIntoARegisterTheyCannotWrite and phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectAction\ObjectActionElevationTest::testAnElevatedWriteIsAttributedAndAnOrdinaryOneIsNot

#### Scenario: an unlisted write is not elevated

- **GIVEN** the same action, and a step that also updates an object in a schema not listed in `elevate`
- **WHEN** the handler lacks the right for that update
- **THEN** the step fails with the permission refusal and nothing is written there
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\ObjectAction\ObjectActionElevationTest::testAnUnlistedWriteIsNotElevated

#### Scenario: a wildcard elevation is refused at save

- **WHEN** an administrator saves an action with `elevate: [{"register": "*", "schema": "*", "verbs": ["create"]}]`
- **THEN** the save fails with HTTP 422 naming the action
- @e2e exclude covered by tests/Unit/Service/ObjectAction/ObjectActionDefinitionTest.php::testAWildcardElevationIsRefused (phpunit, the schema-save refusal)

### Requirement: A declared action may run a manual flow as a macro

A declared action MAY carry `flow` naming a published flow with a manual
trigger and `macro: true`; schema save SHALL refuse a flow that is missing,
unpublished or has no manual trigger. Invoking the action on one object
SHALL queue the flow with the object as subject, attributed to the caller,
`sync` unless the flow declares otherwise, and SHALL answer with the run id,
outcome and `next`, and SHALL write one audit entry `action.macro` on the
object naming the action, the flow and the run. Invoking it on a selection
(`POST /api/object-actions/{register}/{schema}/{action}` with `ids`, at most
100) SHALL run one flow per object through the same single-object path, so
the action's right is checked per object and one refusal does not stop the
others, and SHALL answer with a per-object summary and `next` (`list` unless
the flow declares otherwise).
The action's own authorisation SHALL govern; the flow SHALL NOT widen it.

#### Scenario: a macro closes and notifies in one click

- **GIVEN** an action `close-and-notify` bound to a manual flow that sets `status` and sends a notification
- **WHEN** a handler with the action's right invokes it on a case
- **THEN** the response carries the run outcome, the case reads `closed` and the audit trail names the action and the run
- @e2e tests/e2e/ci/macro-action.spec.ts

#### Scenario: a user without the action's right cannot run the flow through it

- **GIVEN** the same action and a user without its right
- **WHEN** the user invokes it
- **THEN** the response is 403 and no run is queued
- @e2e exclude covered by tests/Unit/Service/ObjectAction/ObjectActionRunnerTest.php::testNoRightIs403BeforeAnythingElse and tests/Unit/Service/ObjectAction/ObjectActionRunnerGoldenTest.php::testRefusalsInOrderWithTheirExactAnswers (403 before the flow is asked to run) (phpunit)

#### Scenario: a bulk macro reports per object

- **GIVEN** a selection of three cases, one of which the flow refuses
- **WHEN** the action is invoked on the selection
- **THEN** the summary reads two succeeded, one failed with its reason, and `next` is `list`
- @e2e exclude covered by tests/Unit/Controller/ObjectActionsControllerTest.php::testASelectionRunsEachObjectThroughTheSinglePath (the summary counts, the refused object's reason and `next` is `list`) (phpunit)
