# flow-tasks Specification

## Purpose
One fleet-generic human-or-agent task: a durable record of work owed by a
performer, its authorized lifecycle, its append-only audit, and the inbox
query that answers "what is waiting for me?". A task may be attached to a
flow run, but a standalone task is equally first-class.

## Requirements

### Requirement: A task is a first-class record, not a flow artefact

The system SHALL persist a task as a native record with its own identity,
independent of any flow run.

`run_uuid` and `node_id` SHALL be OPTIONAL and SHALL carry provenance only.
A task created with neither SHALL be valid, listable, claimable,
completable and auditable by every rule in this capability — no code path
may treat "no run" as a degraded or unsupported case.

A task SHALL be addressable by uuid. `title` SHALL be nullable: of the 23
fleet task shapes inventoried on 2026-08-22, four (`approval_request`,
`ApprovalStep`, `parafeeractie`, `handhavingsactie`) carry no title at all.
When `title` is null the system SHALL synthesize a display title from the
task's action and its subject object, and SHALL NOT persist the synthesized
value — a synthesized title that is stored becomes stale the moment the
subject is renamed.

A task SHALL carry an unstructured `metadata` map for fields a migrating
app needs to preserve and this capability does not model. `metadata` SHALL
NOT be readable by any lifecycle, authorization or inbox rule: it is
carried, not interpreted.

#### Scenario: A task with no run behaves identically to one with a run

- **GIVEN** two otherwise identical tasks, one carrying a `run_uuid` and one
  with `run_uuid` null
- **WHEN** each is offered, claimed, and completed by the same performer
- **THEN** both MUST succeed with the same lifecycle states and the same
  audit entries
- **AND** neither MUST require a flow definition to exist
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Task\TaskServiceTest::testARunlessTaskCompletesIdenticallyToARunfulOne

#### Scenario: A titleless task still displays

- **GIVEN** a task with `title` null anchored to a subject object
- **WHEN** it is returned from the inbox
- **THEN** the response MUST carry a non-empty display title derived from
  the task action and the subject
- **AND** the stored `title` MUST still be null
- @e2e exclude validation and audit logic with no screen of its own; asserted by phpunit:Service\Task\TaskInboxServiceTest::testATitlelessTaskGetsADisplayTitleAndStaysTitleless

### Requirement: One lifecycle, with every legacy value mapped onto it

A task's state SHALL be one of the CMMN plan-item states `available`,
`enabled`, `active`, `completed`, `terminated`, `disabled` (ADR-098 D4).
No other value SHALL be persistable.

The system SHALL publish a mapping from the legacy vocabularies in use
across the fleet onto these six, and every migration and every API that
accepts a legacy value SHALL resolve it through that one mapping. The
mapping SHALL cover at minimum: `open`, `pending`, `todo`, `blocked`,
`in_progress`, `in-progress`, `in-execution`, `done`, `resolved`,
`approved`, `rejected`, `waived`, `skipped`, `cancelled`, `expired`,
`error`, `dead_letter`, `reopen`. Values that collapse onto one state
(`done`/`completed`; `cancelled`/`terminated`; the four spellings of
in-progress) SHALL resolve to the SAME state — the distinction they carried
SHALL survive on `outcome`, never on state.

The system SHALL materialise a boolean `is_terminal` alongside the state so
that "is anything still open on this object?" is one indexed predicate and
not a set-membership test that each caller re-derives.

Every state change SHALL be effected by a NAMED transition action (for
example `claim`, `complete`, `reject`, `cancel`). The action name SHALL be
recorded, because downstream notification rules (ADR-031
`transition(action)` triggers) address the action, not the resulting state.

An unrecognised legacy value SHALL be REJECTED with an error naming the
value. It SHALL NOT be silently coerced to a default state.

#### Scenario: Two legacy spellings converge without losing the distinction

- **GIVEN** one task imported with a legacy status `done` and one with
  `approved`
- **WHEN** both are read back
- **THEN** both MUST report state `completed` with `is_terminal` true
- **AND** their `outcome` values MUST still differ
- @e2e exclude validation and mapping logic with no screen of its own; asserted by phpunit:Service\Task\TaskStateTest::testDoneAndApprovedCollapseButOutcomesDiffer

#### Scenario: An unmapped status is refused, not defaulted

- **GIVEN** an import carrying the status `'open'` against a vocabulary that
  does not define it — the defect procest/dossiq carried at
  `CreateTaskHandler.php:76` (fixed in ConductionNL/dossiq#1326, which the
  other apps' copies still carry)
- **WHEN** the task is written
- **THEN** the write MUST fail with an error naming the unmapped value
- **AND** no task record MUST be created
- @e2e exclude validation and mapping logic with no screen of its own; asserted by phpunit:Service\Task\TaskStateTest::testOpenAgainstAVocabularyWithoutItIsRefused and Service\Task\TaskStateTest::testUnknownValueIsRefusedByName

### Requirement: Overdue is derived and MUST NOT be stored

The system SHALL NOT provide any column, state value, or persisted field
that records whether a task is overdue.

Overdue SHALL be computed at read time by comparing `due_at` (and, where
set, `expires_at`) against the current time. The same computation SHALL
back the inbox filter, the API projection, and any notification recipient
query — one derivation, no second opinion.

The reason is measured: three fleet schemas store `overdue` as a status
value, and decidesk's `actionOverdue` notification filters
`taskStatus: 'overdue'`, so it fires only when something remembered to
write that value. A clock-derived fact maintained by hand is a fact that is
wrong between writes.

#### Scenario: A task becomes overdue with no write

- **GIVEN** a task with `due_at` in the future and no writes performed on it
- **WHEN** the clock passes `due_at`
- **THEN** reading the task MUST report it as overdue
- **AND** the inbox overdue filter MUST return it
- **AND** the task's stored row MUST be byte-identical to before
- @e2e exclude covered by a clock-controlled unit test

### Requirement: due_at advises, expires_at enforces

`due_at` and `expires_at` SHALL be separate columns with separate meanings.

`due_at` is ADVISORY: passing it changes what the task is reported as and
what may be notified about it, and SHALL NOT change its state.

`expires_at` is ENFORCING: passing it makes the task eligible for automatic
transition to a terminal state. Of the 23 inventoried shapes, only
openconnector's `approval_request` carries enforcing expiry; conflating the
two would silently arm auto-termination on every advisory deadline in the
fleet.

Setting `expires_at` earlier than `due_at` SHALL be rejected: a task that
dies before it is due is a configuration error, not a schedule.

The ACT of enforcing expiry — the sweep, the business-day arithmetic, the
escalation matrix — is NOT part of this capability and is specified by
`flow-business-timers`. This capability specifies only that the two columns
exist, mean different things, and that nothing in it auto-transitions a
task on `due_at`.

#### Scenario: A due date passing does not change state

- **GIVEN** an `active` task whose `due_at` has passed and whose
  `expires_at` is null
- **WHEN** it is read
- **THEN** its state MUST still be `active`
- **AND** it MUST be reported overdue
- @e2e exclude covered by a clock-controlled unit test

#### Scenario: expires_at before due_at is refused

- **GIVEN** a task write with `expires_at` earlier than `due_at`
- **WHEN** it is submitted
- **THEN** it MUST be rejected with an error naming both values
- @e2e exclude validation and mapping logic with no screen of its own; asserted by phpunit:Service\Task\TaskServiceTest::testExpiryBeforeDueIsRefusedNamingBothValues

### Requirement: The performer model spans people, groups, agents and workers

Every task SHALL carry a `performer_type` of `user`, `group`, `agent` or
`worker` (ADR-098 D3) alongside the performer reference. An AI agent or an
external worker SHALL claim and complete a task through the SAME verbs and
the SAME authorization as a person; there SHALL be no agent-only or
worker-only completion path.

The model SHALL express, without app-specific columns:
a Nextcloud uid; a uid together with a group (only pipelinq separates
`assigneeUserId` from `assigneeGroupId`); a group-only CANDIDATE POOL with
no assignee yet (openconnector `approverGroup`); and a ROLE name resolved
to people at authorization time — `lib/Db/ApprovalStep.php:81-87` stores a
role, not a uid, and today the word "assignee" means a uid, a
non-binding recorded string, and a role name in three different fleet apps.

Assignment from a candidate pool SHALL support the routing strategies
`single-role`, `or-set`, `hierarchical`, `round-robin` and `least-loaded`,
plus a `fallback` performer used when a strategy resolves to nobody. A
strategy that resolves to nobody and has no fallback SHALL leave the task
unassigned in the pool and SHALL NOT assign it to the requester, the
system, or an arbitrary member.

Delegation SHALL be first-class: a delegate acts with `on_behalf_of`
naming the original performer and a `mandate` recording the authority
relied on. The audit SHALL show both the acting identity and the
on-behalf-of identity; a delegated completion SHALL NOT be recorded as the
original performer acting.

The task SHALL additionally carry a `requester` distinct from the
performer, and a `watchers` list that confers read visibility and no
lifecycle rights whatsoever.

#### Scenario: A group task has no assignee until someone claims it

- **GIVEN** a task with `performer_type` `group` and a candidate group
- **WHEN** it is created
- **THEN** its assignee MUST be empty
- **AND** it MUST appear in the unclaimed inbox of every group member
- @e2e exclude create and inbox query logic with no screen of its own; asserted by phpunit:Service\Task\TaskServiceTest::testAGroupTaskIsCreatedWithoutAnAssignee and phpunit:Db\TaskMapperQueriesTest::testAGroupMembersUnclaimedInboxAsksForNoAssigneeAndTheirGroup

#### Scenario: An agent completes a task exactly as a person does

- **GIVEN** a task with `performer_type` `agent` assigned to a registered
  agent identity
- **WHEN** the agent completes it
- **THEN** the completion MUST pass the same authorization checks as a user
  completion
- **AND** the audit entry MUST record performer type `agent`
- @e2e exclude authorization and audit logic with no screen of its own; asserted by phpunit:Service\Task\TaskServiceTest::testAnAgentCompletesThroughTheSameCheckAndIsAuditedAsAnAgent and phpunit:Service\Task\TaskAuthorizationServiceTest::testTheAssigneeMayCompleteWhateverThePerformerType

#### Scenario: A delegate's action names both identities

- **GIVEN** a task assigned to one user and delegated to another with a
  recorded mandate
- **WHEN** the delegate completes it
- **THEN** the audit MUST record the delegate as actor and the original
  performer as on-behalf-of
- **AND** the mandate MUST be recorded on the audit entry
- @e2e exclude validation and audit logic with no screen of its own; asserted by phpunit:Service\Task\TaskServiceTest::testADelegatedCompletionNamesBothIdentities

#### Scenario: A routing strategy that finds nobody assigns nobody

- **GIVEN** a `least-loaded` strategy over a candidate group whose members
  have all been filtered out, with no fallback configured
- **WHEN** assignment runs
- **THEN** the task MUST remain unassigned in the pool
- **AND** no implicit assignment to requester or system identity MUST occur
- @e2e exclude covered by tests/Unit/Service/Task/TaskPerformerResolverTest.php::testAStrategyThatFindsNobodyAssignsNobody (phpunit)

### Requirement: Every lifecycle verb is authorized fail-closed

The system SHALL expose the verbs `create`, `offer`, `claim`, `unclaim`,
`assign`, `reassign`, `delegate`, `resolve`, `complete` and `cancel`.

Each verb SHALL evaluate authorization BEFORE any mutation, and SHALL DENY
when the answer cannot be determined — an unresolvable role, an
unavailable group backend, or an unknown performer type SHALL produce a
denial, never a skipped check. No verb SHALL be reachable by an
authenticated caller merely because they know the task's uuid. This closes
the hole measured at `lib/Controller/FlowRunController.php:423-436`, where
`resume` checks only that the flow is runnable and never that the caller is
the person being waited on.

At minimum: `claim` SHALL require membership of the candidate pool;
`complete` and `resolve` SHALL require being the assignee, an authorized
delegate of the assignee, or an administrator; `reassign` and `cancel`
SHALL require the requester, an authorized supervisor, or an
administrator; `unclaim` SHALL require being the current assignee.

`claim` SHALL be atomic: concurrent claims on one unassigned task SHALL
result in exactly one assignee, and the losing caller SHALL receive a
conflict, not a silent overwrite.

A verb applied to a task already in a terminal state SHALL be refused with
a conflict naming the current state.

Where a task's `outcome` is a rejection or a return, a non-empty `comment`
SHALL be MANDATORY and the verb SHALL be refused without one — openconnector
and procest's `parafeeractie` both require this today and both enforce it
in their own app code.

#### Scenario: A stranger cannot complete someone else's task

- **GIVEN** a task assigned to one user
- **WHEN** a different authenticated user who knows its uuid calls complete
- **THEN** the call MUST be denied
- **AND** the task state and assignee MUST be unchanged
- @e2e a stranger is refused on the task detail route

#### Scenario: Two claims race and one loses

- **GIVEN** an unassigned task in a candidate pool with two members
- **WHEN** both claim it concurrently
- **THEN** exactly one MUST become the assignee
- **AND** the other MUST receive a conflict response
- @e2e exclude covered by a concurrency unit test against the mapper

#### Scenario: An unresolvable role denies rather than passes

- **GIVEN** a task whose performer is a role name that the role resolver
  cannot resolve
- **WHEN** any user attempts to complete it
- **THEN** the call MUST be denied with a reason naming the unresolvable
  role
- **AND** the failure MUST NOT be reported as success or as "no check
  applicable"
- @e2e exclude validation and audit logic with no screen of its own; asserted by phpunit:Service\Task\TaskAuthorizationServiceTest::testAnUnresolvableRoleDeniesNamingTheRole

#### Scenario: A rejection without a comment is refused

- **GIVEN** a task being completed with a rejecting outcome and an empty
  comment
- **WHEN** complete is called
- **THEN** it MUST be refused
- **AND** the task MUST remain in its pre-call state
- @e2e exclude validation and mapping logic with no screen of its own; asserted by phpunit:Service\Task\TaskServiceTest::testARejectionWithoutACommentMovesNothing

### Requirement: A task that has become moot is terminated, not orphaned

When a flow run reaches a terminal status, every non-terminal task carrying
that `run_uuid` SHALL be transitioned to `terminated` with a reason naming
the run and its terminal status.

When a branch decision makes a pending task unreachable — a competing
branch resolved a choice, or a stage the task belonged to closed — the task
SHALL likewise be terminated with a reason.

Termination by propagation SHALL be recorded in the audit with the
propagation source as actor. It SHALL NOT be silently deleted and SHALL NOT
remain visible in any inbox as actionable work.

A task with no `run_uuid` SHALL NEVER be terminated by propagation: nothing
about it is derived from a run.

#### Scenario: Killing a run empties its inboxes

- **GIVEN** a run with three tasks pending across two assignees
- **WHEN** the run is stopped
- **THEN** all three tasks MUST become `terminated` with a reason naming the
  run
- **AND** neither assignee's inbox MUST list them as actionable
- @e2e exclude behaviour with no screen of its own, asserted by the unit test (terminated and terminal, so no inbox lists them as actionable); asserted by phpunit:Service\Task\TaskServiceTest::testTerminateForRunTerminatesOpenTasksWithTheReason

#### Scenario: A standalone task survives everything

- **GIVEN** a task with `run_uuid` null
- **WHEN** unrelated runs terminate
- **THEN** the task MUST remain in its current state
- @e2e exclude covered by tests/Unit/Service/Task/TaskServiceTest.php::testABlankRunUuidTerminatesNothingSoAStandaloneTaskSurvives and tests/Unit/Db/TaskMapperQueriesTest.php::testFindOpenByRunUuidSelectsByRunAndOpenness (phpunit)

### Requirement: The inbox answers "what is waiting for me?" in one query

The system SHALL expose an inbox query supporting at minimum: tasks
assigned to the calling user; unclaimed tasks in the calling user's
candidate pools; tasks the caller watches; and tasks anchored to a given
object.

Each returned row SHALL carry the subject object's identifying context
(register, schema, uuid and its display title) alongside the task, so a
list is readable without a second request per row. This is the capability
`AwaitSignalNode` provably lacks: its answer lives in
`$run->getContext()['signal']` (`lib/Service/Flow/FlowRunService.php:521-537`),
which is not listable, not countable and not poolable.

The query SHALL support filtering by state, by `is_terminal`, by derived
overdue, by priority, by anchor, and by a search term (`_search`) that every
listed task's title or description holds; and SHALL support sorting by `due_at`,
priority and creation time. It SHALL be paginated, and its result SHALL
carry a total so a badge count does not require fetching every row.

Filtering and pagination SHALL be performed in the datastore. A
client-side filter applied over a server-paginated result SHALL NOT be
used, because it silently drops rows that the current page did not contain.

The inbox SHALL return only tasks the caller may see: assignee, candidate
pool member, requester, watcher, or administrator. Visibility SHALL be
enforced in the query, not by filtering a wider result afterwards.

#### Scenario: The inbox narrows to a search term

- **GIVEN** tasks titled "Check bouwtekeningen", "Check constructie" and "Check situatie" in the caller's inbox
- **WHEN** they request their inbox with `_search=bouwtekeningen`
- **THEN** only the task whose title or description holds "bouwtekeningen" SHALL be listed, filtered in the datastore, with the total counting only that task
- @e2e exclude {an inbox query contract with no screen of its own; asserted along the chain by phpunit:Controller\TaskControllerTest::testIndexPassesTheSearchTermIntoTheCriteria (_search reaches the criteria trimmed), Service\Task\TaskInboxServiceTest::testPaginationReportsTheDatastoreTotalOverTheSameCriteria (page and total read the same criteria) and Db\TaskMapperFilterPredicatesTest::testATermMatchesEveryWordInTitleOrDescription (title-or-description ILIKE per word in SQL; countInbox runs the same applyInboxPredicates)}

#### Scenario: One request lists my work with case context

- **GIVEN** a user assigned four tasks anchored to four different objects
- **WHEN** they request their inbox
- **THEN** the response MUST contain four rows
- **AND** each row MUST carry its subject object's register, schema, uuid
  and display title
- @e2e exclude inbox read logic with no screen of its own; asserted by phpunit:Service\Task\TaskInboxServiceTest::testOneRequestListsFourTasksEachWithItsOwnSubject

#### Scenario: A pooled task is visible to the pool and to nobody else

- **GIVEN** an unclaimed task in a candidate group
- **WHEN** a group member and a non-member each request their inbox
- **THEN** the member's response MUST include it
- **AND** the non-member's response MUST NOT include it, and MUST NOT
  reveal its existence through the total
- @e2e exclude inbox query logic with no screen of its own; asserted by phpunit:Db\TaskMapperQueriesTest::testAPooledTaskIsVisibleToThePoolAndToNobodyElse

#### Scenario: Filtering happens in the datastore

- **GIVEN** 120 tasks matching a filter, with a page size of 25
- **WHEN** the filtered inbox is requested
- **THEN** the first page MUST contain 25 matching rows
- **AND** the reported total MUST be 120
- @e2e exclude covered by mapper-level pagination tests

### Requirement: One generic anchor, plus typed relations

A task SHALL anchor to its subject through ONE generic reference:
`object_uuid` together with `register_id` and `schema_id`.

Additional related objects SHALL be recorded in a typed relation table
carrying the relation's ROLE (for example `subject`, `case`, `decision`,
`contract`, `evidence`). The 23 inventoried shapes anchor to at least
eighteen distinct entity kinds — case, client, ticket, project, column,
zaakUuid, decision, meeting, goal, phase, endpoint, rule, synchronization,
tenant, contract, clause, agendaItem, motion. Modelling those as columns
would produce a table that grows a column per consuming app; the relation
table absorbs the nineteenth without a migration.

The anchor SHALL be optional: a task about nothing in particular is valid.

#### Scenario: A new consuming entity kind needs no schema change

- **GIVEN** a task anchored to an object of a schema this capability has
  never seen
- **WHEN** it is created with a relation role of that schema's choosing
- **THEN** it MUST be stored and queryable by that role
- **AND** no column MUST have been added
- @e2e exclude covered by TaskRelationMapper unit tests

### Requirement: A templated task freezes its template at creation

Where a task is created from a template, the system SHALL record
`template_id`, `template_version`, and a `template_snapshot` holding the
template content as it stood at creation.

All lifecycle evaluation, checklist rendering and completion validation for
that task SHALL read the SNAPSHOT, never the live template. Editing a
template SHALL NOT change any task already created from it.

A task's checklist SHALL be a typed array of
`{id, label, description, checked}` entries. It SHALL NOT be a string
containing JSON — procest stores it that way today, which makes a checklist
unqueryable and its item state unaddressable.

#### Scenario: Editing a template leaves running tasks alone

- **GIVEN** a task created from a template with three checklist items
- **WHEN** the template is edited to have five
- **THEN** the existing task MUST still present three items
- **AND** its `template_version` MUST still name the version it was created
  from

#### Scenario: A checklist item is addressable

- **GIVEN** a task with a three-item checklist
- **WHEN** one item is checked by its id
- **THEN** only that item's `checked` MUST change
- **AND** the change MUST appear in the task audit
- @e2e exclude a task service rule with no screen of its own; asserted by phpunit:Service\Task\TaskServiceTest::testAChecklistItemIsAddressableById (one item flips, the other stands, one audit row)

### Requirement: The task audit is append-only and names the performer type

Every lifecycle verb that succeeds, and every authorization denial, SHALL
append an audit entry recording: the task, the transition action, the
resulting state, the ACTING identity, the PERFORMER TYPE
(`user|group|agent|worker`), any `on_behalf_of` and `mandate`, the
timestamp, and the reason or comment where one was supplied.

Audit entries SHALL NOT be updatable or deletable through any API. Deleting
a task SHALL NOT delete its audit entries.

An audit entry SHALL be written in the same transaction as the mutation it
records, so a completed task without its audit entry is not a reachable
state.

#### Scenario: A completion and its audit entry are inseparable

- **GIVEN** a task being completed where the audit write fails
- **WHEN** the transaction resolves
- **THEN** the task MUST NOT be recorded as completed
  failure
- @e2e exclude validation and audit logic with no screen of its own; asserted by phpunit:Service\Task\TaskServiceTest::testAnAuditFailureLeavesTheTaskNotCompleted

#### Scenario: A denial is auditable

- **GIVEN** an unauthorized completion attempt
- **WHEN** it is denied
- **THEN** an audit entry MUST record the attempt, the acting identity and
  the denial reason
- @e2e exclude validation and audit logic with no screen of its own; asserted by phpunit:Service\Task\TaskServiceTest::testADenialIsAuditedAndStillDenies

### Requirement: Priority is normalised to one scale on the way in

A task's priority SHALL be one of `low`, `normal`, `high`, `urgent`.

The system SHALL accept and normalise the fleet's other scales on write:
the three-value `low|normal|high`, the iCal integer range 0-9 used by the
CalDAV VTODO wire format, and the notification scale
`low|medium|high|critical`. Normalisation SHALL be a single published
mapping used by every caller.

A value outside every known scale SHALL be rejected naming the value, not
coerced. pipelinq's `task.priority` today declares the enum
`["low","normal","high"]` with `"default": "normaal"` — a default that is
not in its own enum; a coercing normaliser would have hidden that for as
long as it existed.

#### Scenario: An iCal integer arrives and lands on the scale

- **GIVEN** a task written with priority `1` from the VTODO wire format
- **WHEN** it is read back
- **THEN** its priority MUST be `urgent`
- @e2e exclude validation and mapping logic with no screen of its own; asserted by phpunit:Service\Task\TaskPriorityTest::testAccepted

#### Scenario: An off-scale value is refused

- **GIVEN** a task written with priority `"normaal"`
- **WHEN** the write is submitted
- **THEN** it MUST be rejected with an error naming the value
- @e2e exclude validation and mapping logic with no screen of its own; asserted by phpunit:Service\Task\TaskPriorityTest::testRefusedByName

### Requirement: A task may only be created on an object its creator may read

Creating a task that names an object SHALL require that the creating
identity may READ that object. The decision SHALL be taken through the
canonical object read path under RBAC and multitenancy, so that it cannot
disagree with what `GET /api/objects/{register}/{schema}/{id}` answers the
same caller. A separate list of rules for this one endpoint SHALL NOT exist.

The check SHALL cover the generic anchor `objectUuid` AND every
`relations[].objectUuid` in the payload, because a relation attaches the task
to an object exactly as the anchor does.

The refusal SHALL be `404` with the wording the object endpoint uses for a
missing object. An object that is absent and an object that is merely
unreadable SHALL be indistinguishable in the response, so that creating a
task cannot be used to discover which objects exist.

The check SHALL run before any part of the task is validated, written or
audited, so a refused caller leaves no trace on the record.

Administrators SHALL be exempt, on the same grounds the object read path
exempts them: they may read every object, so the check could only pass.

The trusted in-process creation path used by the engine SHALL be unaffected,
because there the acting identity is a flow's attribution rather than the
session the read path resolves against.

A task that names no object SHALL be created exactly as before.

#### Scenario: An unrelated account is refused the object it cannot read

- **GIVEN** an account that gets 404 from `GET` on a case object
- **WHEN** it posts a task naming that case as `objectUuid`
- **THEN** the create SHALL be refused with 404 and the object endpoint's
  wording, and no task row, audit entry or candidate row SHALL be written
- @e2e exclude {posting a task against an object the caller cannot read is a flow-tasks API contract for Newman, as no screen offers task creation on an unreadable object; PHPUnit TaskSubjectAccessGuardTest::testAnAccountThatCannotReadTheObjectCannotPutATaskOnIt and TaskControllerTest::testACreateOnAnUnreadableSubjectIs404}

#### Scenario: An entitled account still creates its task

- **GIVEN** an account that may read the case object
- **WHEN** it posts a task naming that case as `objectUuid`
- **THEN** the task SHALL be created as before, anchored to that object
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Task\TaskSubjectAccessGuardTest::testAnAccountThatCanReadTheObjectStillCreatesItsTask

#### Scenario: A relation is checked like the anchor

- **GIVEN** an account that may read the object it names as the anchor and
  may not read the object it names in a relation
- **WHEN** it posts the task
- **THEN** the create SHALL be refused, naming the relation's object
- @e2e exclude {task relations are only set through the flow-tasks API body, which no screen offers; PHPUnit TaskSubjectAccessGuardTest::testARelationIsCheckedLikeTheAnchor}

#### Scenario: A standalone task is unaffected

- **GIVEN** an account creating a task that names no object at all
- **WHEN** it posts the task
- **THEN** the task SHALL be created, because there is no object to be
  entitled to
- @e2e exclude {creating a task with no object is a flow-tasks API call no screen offers, since the tasks panel always anchors to its record; PHPUnit TaskSubjectAccessGuardTest::testAStandaloneTaskIsUnaffected}

### Requirement: A task says what sort of work it is, and the inbox can be asked for one sort

A task SHALL carry an OPTIONAL `kind`: a short free label naming what sort
of work it is, as its creator named it. Null SHALL be the ordinary value and
SHALL mean "work", not "unknown".

`kind` SHALL be accepted on create, SHALL be returned on every task read, and
SHALL be filterable: `GET /api/flow-tasks?kind=<value>` SHALL answer only the
tasks carrying that kind, under the same visibility rules as every other
inbox read.

No lifecycle, authorization, notification or routing rule SHALL read `kind`.
A kinded task SHALL be offered, claimed, completed, audited and notified
exactly as an unkinded one is. `kind` SHALL NOT be stored in `metadata`,
which this capability already declares carried and never interpreted.

#### Scenario: A kind travels from create to read

- **GIVEN** a caller creating a task with `kind: reminder`
- **WHEN** the task is read back
- **THEN** the row SHALL carry `kind` as `reminder`
- @e2e exclude {kind is set only in the flow-tasks API body and no screen displays it, so the round trip is an API contract for Newman; PHPUnit TaskKindTest::testTheBuilderCarriesTheKindAndDefaultsItToNull and ::testTheSerialisedRowCarriesTheKind}

#### Scenario: The inbox answers one kind

- **GIVEN** an open reminder and an open task with no kind, both visible to
  the caller
- **WHEN** the caller asks the inbox for `kind=reminder`
- **THEN** only the reminder SHALL be in the results
- @e2e exclude inbox query contract with no screen of its own; asserted by tests/Unit/Controller/TaskControllerTest.php::testIndexPassesTheKindFilterIntoTheCriteria (the request's kind reaches the criteria) and tests/Unit/Db/TaskMapperFilterPredicatesTest.php::testEachFilterAloneAddsItsPredicate (the kind filter is a SQL equality predicate) (phpunit)

#### Scenario: A kind changes nothing about the lifecycle

- **GIVEN** a task carrying a kind
- **WHEN** it is claimed and completed
- **THEN** it SHALL reach the same states, write the same audit entries and
  refuse the same callers as the identical task without one
- @e2e exclude lifecycle and authorization logic with no screen of its own; asserted by phpunit:Service\Task\TaskServiceTest::testAKindChangesNothingAboutTheLifecycle and phpunit:Service\Task\TaskAuthorizationServiceTest::testAKindRefusesTheSameCallers

### Requirement: A task's own fields can be edited by the people working it

`PATCH /api/flow-tasks/{uuid}` SHALL change the `title`, `description`, `dueAt` and `priority` it is given and nothing
else. The caller SHALL be the assignee, a member of the candidate pool or an administrator, checked before anything is
written; any other caller SHALL be refused (403 when they may read the task, 404 otherwise) with the task unchanged and
the denial audited. An unknown field, an emptied title, a due date that is not an ISO date or lies after the expiry, and
a priority on no known scale SHALL be refused with 400. A change SHALL be audited as `edit`, naming the changed fields,
in the same transaction.

#### Scenario: The assignee moves the due date

- **GIVEN** a task assigned to alice
- **WHEN** alice sends `{ "dueAt": "2026-10-28", "priority": "high" }`
- **THEN** the task has that due date and priority, and its trail has an `edit` entry naming both fields
- @e2e exclude a task service rule with no screen of its own; asserted by phpunit:Service\Task\TaskEditTest::testAnEditIsWrittenAndAudited (due date and priority written, one edit entry naming both)

#### Scenario: A stranger is refused

- **GIVEN** a task assigned to alice in the pool `reviewers`
- **WHEN** mallory, in neither, sends `{ "title": "Mine now" }`
- **THEN** nothing is written and the denial is audited
- @e2e exclude {a stranger's edit refused with an audited denial is a flow-tasks API contract with no edit screen to drive; PHPUnit TaskEditTest::testARefusedEditLeavesTheTaskUnchanged and ::testTheRequesterAWatcherAndAStrangerMayNotEdit}

### Requirement: Tasks can be found by their external key

`TaskService::findByKey` SHALL return every task carrying the key, terminal ones included, and nothing for a blank key.

#### Scenario: A task added once per case

- **GIVEN** a task with key `dossiq:once:rule:t:r:case-1`
- **WHEN** the caller asks for that key
- **THEN** it gets that task, and for a blank key it gets none
- @e2e exclude covered by tests/Unit/Service/Task/TaskServiceTest.php::testATaskAddedOncePerCaseIsFoundByItsKey (phpunit)

### Requirement: A task key is unique

The tasks table SHALL refuse a second task with a key another task carries. An upgrade that finds keys already shared
SHALL warn with their count and leave the table unchanged. Because a migration runs once, a later upgrade or
`occ maintenance:repair` SHALL add the index once no key is shared any more.

#### Scenario: Two saves add the same keyed task

- **GIVEN** a task with key `dossiq:once:rule:t:r:case-1`
- **WHEN** a second task with that key is inserted
- **THEN** the database refuses it
- @e2e exclude {database constraint, covered by the migration unit test}

#### Scenario: An instance with shared keys

- **GIVEN** two stored tasks sharing a key
- **WHEN** the upgrade runs
- **THEN** it warns with the count and adds no index
- @e2e exclude {migration path, covered by the migration unit test}

#### Scenario: The keys are made distinct after the upgrade

- **GIVEN** an instance whose upgrade left the index out because keys were shared, and those keys are now distinct
- **WHEN** the next upgrade or `occ maintenance:repair` runs
- **THEN** the unique index is added, and later runs do not inspect the table again
- @e2e exclude repair step with no screen of its own; asserted by phpunit:Repair\EnsureTaskKeyUniqueIndexTest::testTheIndexIsAddedOnceTheKeysAreDistinct and phpunit:Repair\EnsureTaskKeyUniqueIndexTest::testADoneInstanceIsNotIntrospected

### Requirement: A task may wait on another task, and waits out of sight

A task SHALL accept an OPTIONAL `blockedBy` on create: the uuid of the task
it waits on. `blockedBy` SHALL be returned on every task read.

Every task read SHALL carry `blocked`: true while the named blocker exists and
is not terminal, false otherwise. `blocked` SHALL be derived on read and SHALL
NOT be stored. A create that carries `blocked`, or a state of `blocked`, SHALL
be refused.

A create SHALL be refused when `blockedBy` names the task itself, names no
existing task, or closes a loop of blockers. A caller who is not an administrator
SHALL be refused a blocker they may not read in the words of one that does not exist,
so `blockedBy` is no way to probe for a task.

An inbox read SHALL leave out every blocked task, in its results and in its
total. A read anchored to an object or a run SHALL still list blocked tasks,
carrying `blocked` and `blockedBy`. A read with `includeBlocked=true` SHALL
list them in any scope.

The portal list of an external task SHALL leave out a blocked task, in its results
and in its total, and a portal party SHALL NOT be able to read or complete one by its
uuid: it answers like a task that does not exist, until the blocker is terminal.

When a blocker reaches a terminal state, every open task it blocked SHALL be
released with no person acting: it SHALL get an audit entry `released` naming
the blocker, it SHALL be announced again to the projections, and it SHALL
return to the inbox.

#### Scenario: A blocked task stays out of the due list

- **GIVEN** a task assigned to Anna, blocked by an open task
- **WHEN** Anna opens her inbox
- **THEN** the blocked task SHALL NOT be listed
- **AND** the total SHALL NOT count it
- @e2e exclude task read and write guards asserted in unit tests, no screen of its own; asserted by phpunit:Db\TaskBlockedByTest::testTheInboxLeavesBlockedTasksOut and Db\TaskBlockedByTest::testTheTotalLeavesBlockedTasksOut

#### Scenario: The case shows what waits and on what

- **GIVEN** the same pair, both anchored to one case
- **WHEN** the case's tasks are read
- **THEN** the blocked task SHALL be listed with `blocked` true and `blockedBy` naming the blocker
- @e2e exclude task read and write guards asserted in unit tests, no screen of its own; asserted by phpunit:Db\TaskBlockedByTest::testAnObjectAnchoredReadKeepsBlockedTasks and Db\TaskBlockedByTest::testEveryRowCarriesTheDerivedFlagFromOneLookup

#### Scenario: Closing the blocker releases the task
@e2e exclude unit; TaskBlockerReleaseListenerTest covers the release, TaskBlockedByTest the flag

- **GIVEN** the same pair
- **WHEN** the blocking task is completed
- **THEN** the blocked task SHALL get an audit entry `released`
- **AND** its next read SHALL carry `blocked` false
- **AND** it SHALL be back in Anna's inbox without anybody editing it

#### Scenario: The blocked state cannot be set by hand

- **GIVEN** a task with no blocker
- **WHEN** a create sets `blocked` to true, or its state to `blocked`
- **THEN** the create SHALL be refused
- @e2e exclude task read and write guards asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskBlockerGuardDirectTest::testTheBlockedStateCannotBeHandWritten and Service\Task\TaskBlockedByCreateTest::testTheStateBlockedIsRefusedOnCreate

#### Scenario: A task cannot wait on itself or on a loop

- **GIVEN** task A blocked by task B
- **WHEN** a task is created blocked by itself, by a uuid no task has, or as B's blocker with A's chain leading back to it
- **THEN** the create SHALL be refused
- @e2e exclude verb list and guard logic asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskBlockedByCreateTest::testATaskCannotWaitOnItself and Service\Task\TaskBlockedByCreateTest::testAnUnknownBlockerIsRefused and Service\Task\TaskBlockedByCreateTest::testALoopOfBlockersIsRefused

#### Scenario: A blocked portal task waits out of sight in the portal too
@e2e exclude unit; TaskMapperExternalTest covers the predicate, PortalTaskServiceTest the read and the completion

- **GIVEN** an external task assigned to a party, blocked by an open task
- **WHEN** the party lists their portal tasks, reads it by its uuid, or tries to complete it
- **THEN** it SHALL NOT be listed or counted, and reading or completing it SHALL answer as for a task that does not exist
- **AND** once the blocker is completed the task SHALL be listed and completable again

#### Scenario: A blocker the caller may not read is refused like a missing one

- **GIVEN** a task of another organisation that the caller may not read
- **WHEN** the caller creates a task blocked by it
- **THEN** the create SHALL be refused with the same message as for a uuid no task has
- @e2e exclude verb list and guard logic asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskBlockedByCreateTest::testABlockerTheCallerMayNotReadAnswersLikeOneThatDoesNotExist

### Requirement: A consuming app reads the tasks on its object

OpenRegister SHALL publish `ObjectTaskReaderInterface::tasksOnObject(objectUuid)`
in `OCA\OpenRegister\Contract`, answering every task on that object, open and
finished, oldest first, as `ObjectTaskRecord` values carrying the task's uuid,
title, workflow step, state, whether it is finished, its outcome, its current
assignee, who finished it, the original performer of a delegated task
(`onBehalfOf`), the mandate the delegation relied on, when it was finished
and created, its kind (null for an unkinded task), when it is due, and the
metadata its creator stored, handed back as stored (an empty list when none). The read SHALL apply no rights of its own (its caller checks the
object), and an object without tasks, or a blank uuid, SHALL answer an empty
list.

#### Scenario: An app exports a delegated approval

- **GIVEN** purchase order `po-040` whose team lead step Karin decided on behalf of Jan under the mandate "Absence of the team lead, mandate 2026-07"
- **WHEN** the app asks `tasksOnObject("po-040")`
- **THEN** the record of that step has `decidedBy` karin, `onBehalfOf` jan and that mandate, and the facility manager step decided directly by Pieter has no `onBehalfOf`
- @e2e exclude {tasksOnObject is an app-to-app PHP interface another app calls, with no screen; PHPUnit ObjectTaskReaderTest::testDecidedStepsCarryTheirDeciderAndDelegation}

#### Scenario: An open step has no decision yet

- **GIVEN** an open step held by Lars
- **THEN** its record is not terminal, names Lars as assignee and has no `decidedBy`, `decidedAt` or outcome
- @e2e exclude {tasksOnObject is an app-to-app PHP interface another app calls, with no screen; PHPUnit ObjectTaskReaderTest::testAnOpenStepHasNoDecisionYet}

#### Scenario: An app picks out one kind of work

- **GIVEN** a case with an advice task due 20 November and an unkinded task
- **WHEN** the app asks `tasksOnObject` for the case
- **THEN** the advice task's record has `kind` advice and `dueAt` 20 November, and the other has neither
- @e2e exclude {tasksOnObject is an app-to-app PHP interface another app calls, with no screen; PHPUnit ObjectTaskReaderTest::testATaskCarriesItsKindAndDueDate}

#### Scenario: An app finds its own record again

- **GIVEN** an advice task whose creator stored `legacyRef` `adviesAanvraag/a-1` and `externalParty` Welstandscommissie, and a task created without metadata
- **WHEN** the app asks `tasksOnObject` for the case
- **THEN** the advice task's record carries that metadata as stored, and the other carries an empty list
- @e2e exclude {tasksOnObject is an app-to-app PHP interface another app calls, and the creator metadata is not displayed; PHPUnit ObjectTaskReaderTest::testATaskHandsBackItsCreatorsMetadata}

### Requirement: The task subject context carries the subject's identifier

A task row's `subject` SHALL carry `identifier`, the subject object's own `identifier` property when that is a
non-empty string or number, and null otherwise. It SHALL be read in the same batch as the subject's title.

#### Scenario: A case task

- **GIVEN** a task on a case whose `identifier` is "2026-0074"
- **WHEN** the inbox lists the task
- **THEN** its `subject.identifier` is "2026-0074"
- @e2e exclude covered by tests/Unit/Service/Task/TaskInboxServiceTest.php::testSubjectContextCarriesTheSubjectsIdentifier (phpunit)

### Requirement: A single task read carries its subject context

`GET /api/flow-tasks/{uuid}` and the responses of the task verbs SHALL carry the same `subject` context as the task's
inbox row.

#### Scenario: A task page

- **GIVEN** a task on case 2026-0074
- **WHEN** the task page reads `GET /api/flow-tasks/{uuid}`
- **THEN** the response's `subject.identifier` is "2026-0074"
- @e2e exclude API read with no screen of its own; asserted by phpunit:Service\Task\TaskInboxServiceTest::testATaskPageReadsItsCasesIdentifier and phpunit:Controller\TaskControllerTest::testShowCarriesTheSubjectContext

### Requirement: The inbox can list open tasks before finished ones

`GET /api/flow-tasks` with `openFirst=true` SHALL return every open task before every finished one, each group in the
order `sort` asks. Without `openFirst` the order SHALL be as before.

#### Scenario: A month's tasks by deadline

- **GIVEN** a finished task due 6 October and an open task due 7 October
- **WHEN** the inbox is read with `sort=dueAt&openFirst=true`
- **THEN** the open task comes first
- @e2e exclude datastore ordering with no screen of its own; asserted by phpunit:Db\TaskMapperQueriesTest::testAMonthsTasksByDeadlineListTheOpenTaskFirst

### Requirement: The external performer type is portal-scoped and never pooled

The performer model SHALL additionally accept `performer_type: external`
(ADR-098 Decision 3 as amended 2026-08-31): a party outside the Nextcloud
instance, referenced by a party reference that resolves to a portal
subject, never by a Nextcloud uid, group or role.

An external task SHALL always be ASSIGNED to its stored party reference at
creation. The verbs `claim`, `unclaim` and `delegate` SHALL be refused for
external tasks with an error naming the performer type: there is no
candidate pool to claim from and no mandate model for parties outside the
instance.

An external task SHALL NOT appear in any Nextcloud user's or group's inbox
query, SHALL NOT be counted in any inbox total, and SHALL NOT be projected
by the Nextcloud-facing notification or calendar projections. Its
visibility inside the instance is through the task's subject object
(tasks anchored to a case remain readable to the case's authorized
caseworkers); its visibility outside the instance is the portal seam
specified by `flow-portal-task`.

Completion authorization for an external task SHALL compare the acting
portal subject to the stored party reference and SHALL deny when the
comparison cannot be evaluated. The audit SHALL record performer type
`external` and the acting subject reference on every verb, exactly as it
records the other performer types.

#### Scenario: An external task is absent from every Nextcloud inbox

- **GIVEN** an external task anchored to a case
- **WHEN** any Nextcloud user requests their inbox
- **THEN** the task MUST NOT appear
- **AND** it MUST NOT be counted in the total
- @e2e exclude covered by TaskInboxService unit tests over an external task

#### Scenario: Claim and delegate are refused on an external task

- **GIVEN** an external task
- **WHEN** claim or delegate is called by any caller
- **THEN** the verb MUST be refused with an error naming the performer type
- @e2e exclude verb list and guard logic asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskAuthorizationExternalTest::testPoolingAndMandateVerbsAreRefusedForEveryoneNamingTheType

#### Scenario: The caseworker still sees the ask on the case

- **GIVEN** an external task anchored to a case and a caseworker authorized
  on that case
- **WHEN** the caseworker requests the tasks anchored to that object
- **THEN** the external task MUST appear with its delivery state
- @e2e exclude {the record tasks panel lists anchored tasks but renders no delivery state, so the delivery block is an API contract for Newman; PHPUnit TaskInboxDeliveryStateTest::testTheExternalRowCarriesTheSummarisedDeliveryState and TaskMapperExternalTest::testEveryInboxShapeButTheAnchoredReadExcludesExternalTasks}

#### Scenario: The audit names the external performer

- **GIVEN** an external task completed by its matched portal subject
- **WHEN** the audit is read
- **THEN** the completion entry MUST record performer type `external` and
  the acting subject reference
- @e2e exclude audit-trail contract with no screen of its own; asserted by tests/Unit/Service/Task/TaskServicePortalWindowsTest.php::testTheCompletionAuditNamesTheExternalPerformerAndTheActingSubject (phpunit)

### Requirement: A task may name the mandate its performer needs

A task SHALL accept an optional `requiredMandate` naming one permission from
the instance's permission catalogue. Creating a task, over the API or from a
user-task node, with a verb the catalogue does not hold SHALL be refused with
the verb named.

#### Scenario: an unknown mandate verb is refused at creation

- **GIVEN** a caseworker who may create tasks on a case
- **WHEN** they call `POST /api/flow-tasks` with `requiredMandate: "decidee"`
- **THEN** the response is 400 and its message names `decidee`
- @e2e exclude an API refusal with no screen of its own; asserted by phpunit:Service\Task\TaskBuilderTest::testAnUnknownVerbIsRefusedNamingIt (the builder refuses naming the verb) and Controller\TaskControllerTest::testValidationIs400 (the refusal is a 400 carrying its message)

### Requirement: A delegate must hold the task's mandate

Delegating a task SHALL check that the delegate holds the task's
`requiredMandate` on the task's subject object, using the same per-user
permission check the object endpoints use. A task without a `requiredMandate`
SHALL require the delegate to be able to read the subject. A delegate who
fails the check SHALL be refused, the task SHALL be unchanged, and the refusal
SHALL name the verb. A successful delegation SHALL record, on the task and its
audit entry, the verb and the rule that granted it.

#### Scenario: delegation to a colleague without the mandate is refused

- **GIVEN** a task on a permit case with `requiredMandate: "decide"`, assigned to caseworker Anna
- **AND** colleague Bram who can read the case but holds no `decide` grant
- **WHEN** Anna calls `POST /api/flow-tasks/{uuid}/delegate` with `delegate: "bram"` and a mandate sentence
- **THEN** the response is 422 and its message names `decide` and `bram`
- **AND** the task is still assigned to Anna and its audit has no `delegate` entry
- @e2e exclude behaviour with no screen of its own, asserted by the unit test (TaskController maps the refusal to 422); asserted by phpunit:Service\Task\TaskServiceDelegationMandateTest::testARefusedDelegationChangesNothing

#### Scenario: delegation to a mandated colleague records the evidence

- **GIVEN** the same task and colleague Chris who holds `decide` on the permit schema until 2026-12-31
- **WHEN** Anna delegates the task to Chris
- **THEN** the response is 200, the task's assignee is `chris` and `onBehalfOf` is `anna`
- **AND** `GET /api/flow-tasks/{uuid}/audit` shows a `delegate` entry whose `mandateEvidence` names `decide`, the schema rule and `until` 2026-12-31
- @e2e exclude no screen of its own; asserted by phpunit:Service\Task\TaskServiceDelegationMandateTest::testAMandatedDelegationRecordsTheEvidence

### Requirement: A task goes to the stand-in of an absent assignee

When a task's user assignee has a Nextcloud absence in effect that names a
replacement, the task SHALL be assigned to that replacement on every path that
sets an assignee and when the absence starts, provided the replacement holds
the task's mandate. The task SHALL name the absent person in `onBehalfOf`, and
the audit SHALL carry a `substitute` entry naming the absence period. Pool
routing SHALL NOT pick a member whose absence is in effect while a present
member is available.

#### Scenario: a new task reaches the stand-in

- **GIVEN** caseworker Anna with an absence from 2026-10-05 to 2026-10-16 naming Chris as replacement, and today is 2026-10-07
- **WHEN** a flow creates a task assigned to Anna
- **THEN** the task's assignee is `chris` and `onBehalfOf` is `anna`
- **AND** the task's audit has a `substitute` entry with actor `absence:<id>` naming 2026-10-05 to 2026-10-16
- @e2e exclude covered by tests/Unit/Service/Task/TaskServiceSubstitutionTest.php::testANewTaskReachesTheStandIn (phpunit)

#### Scenario: a stand-in without the mandate is not used

- **GIVEN** the same absence and a task with `requiredMandate: "decide"` that Chris does not hold
- **WHEN** the task is assigned to Anna
- **THEN** the task stays assigned to Anna and its audit has a `substitute-refused` entry naming `decide`
- **AND** the task row in `GET /api/flow-tasks` carries `assigneeAbsent: true` and `absentUntil` 2026-10-16
- @e2e exclude routing and list fields with no screen of their own; asserted by phpunit:Service\Task\TaskSubstitutionTest::testAStandInWithoutTheMandateIsNotUsed (stays with Anna, the substitute-refused act names the decide mandate and Chris) and phpunit:Service\Task\TaskInboxAbsenceTest::testARowSaysWhenItsAssigneeIsAway (assigneeAbsent true, absentUntil 2026-10-16)

### Requirement: Untouched tasks return when the absence ends

When an absence ends, a task substituted for it that the stand-in has not acted
on SHALL return to the original assignee with a `substitute-return` audit
entry. A task the stand-in has acted on SHALL stay with the stand-in.

#### Scenario: the stand-in keeps work they started

- **GIVEN** two tasks substituted from Anna to Chris for one absence, and Chris has added a checklist tick on the first
- **WHEN** the absence ends and the substitution job runs
- **THEN** the first task stays with Chris and the second is assigned to Anna again with a `substitute-return` audit entry
- @e2e exclude substitution return logic asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskServiceSubstitutionTest::testAnUntouchedTaskReturns and Service\Task\TaskServiceSubstitutionTest::testATouchedTaskStays

### Requirement: A record's page lists and creates the flow tasks anchored on it

OpenRegister's record page SHALL have a Tasks tab that lists the flow tasks whose anchor is the record, with title, assignee, due date, state and an overdue mark, open tasks first and finished ones folded away. The tab SHALL create a task on the record with a title, an assignee that is a user or a group, an optional due date and an optional description. Each row SHALL offer exactly the verbs in that row's `can` list, and the tab SHALL show the number of open tasks as its badge.

#### Scenario: a caseworker hands a callback to a colleague

- **GIVEN** a caseworker who may read a record and a colleague `jan`
- **WHEN** the caseworker adds a task "Bel aanvrager terug" for `jan`, due Friday, on the record's Tasks tab
- **THEN** a flow task exists with that assignee, due date and the record as anchor
- **AND** it appears on the tab and in `jan`'s task inbox

#### Scenario: an overdue task stands out

- **GIVEN** an open task on the record whose due date has passed
- **WHEN** a user opens the Tasks tab
- **THEN** the task's due date is marked overdue

#### Scenario: a verb the user may not run is not offered

- **GIVEN** a task assigned to another user, which the current user may see but not complete
- **WHEN** the current user opens the Tasks tab
- **THEN** the row offers no Complete action
- @e2e exclude verb list and guard logic asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskVerbListTest::testADeniedVerbIsLeftOutAndTheCallerIsTheActor

### Requirement: The Tasks tab creates a task with the task entity's own keys

The Tasks tab SHALL create a task through `POST /api/flow-tasks` with the task entity's own flat keys: `title`, `description`, `dueAt`, `objectUuid`, `registerId`, `schemaId`, and either `assignee` (a uid) or `performerType: "group"` with `candidateGroups`. It SHALL NOT send `requester` or `state`.

#### Scenario: a task for a group is a pool

- **GIVEN** a caseworker on a record's Tasks tab
- **WHEN** the caseworker adds a task for the group `backoffice`
- **THEN** the create body carries `performerType: "group"`, `candidateGroups: ["backoffice"]`, no `assignee`, and the record's `objectUuid`, `registerId` and `schemaId`
- **AND** the task appears on the tab with no assignee, and a member of `backoffice` sees Claim on it

### Requirement: Each task row says which verbs the caller may run on it

Every row that `GET /api/flow-tasks` returns SHALL carry `can`, a list of the lifecycle verbs (`claim`, `unclaim`, `assign`, `reassign`, `delegate`, `offer`, `resolve`, `complete`, `cancel`) the caller may run on that task now. `GET /api/flow-tasks/{uuid}` SHALL carry the same list. The list SHALL NOT change what the verb endpoints decide: a listed verb the endpoint refuses SHALL still be refused.

#### Scenario: the assignee may complete

- **GIVEN** an open task assigned to `jan`, requested by `annemarie`
- **WHEN** `jan` lists `/api/flow-tasks?objectUuid=<record>`
- **THEN** the row's `can` contains `complete`, `unclaim` and `delegate` and does not contain `cancel` or `reassign`
- @e2e exclude verb list and guard logic asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskInboxServiceCanTest::testTheAssigneeMayWorkTheTaskButNotRouteIt

#### Scenario: the requester may cancel and reassign

- **GIVEN** the same task
- **WHEN** `annemarie` lists it
- **THEN** the row's `can` contains `cancel`, `reassign` and `assign` and does not contain `complete`
- @e2e exclude verb list and guard logic asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskInboxServiceCanTest::testTheRequesterMayRouteAndCancelButNotWorkIt

### Requirement: A verb is listed only when the caller and the task's state admit it

A verb SHALL be listed in a row's `can` only when `TaskAuthorizationService::assertMay` admits the caller for it and the task's state admits the verb: a terminal task SHALL list none, `claim` and `offer` SHALL require no assignee, `unclaim` and `delegate` SHALL require one.

#### Scenario: a pool member may claim

- **GIVEN** an open task with `candidateGroups: ["backoffice"]` and no assignee
- **WHEN** a member of `backoffice` lists it
- **THEN** the row's `can` is `["claim"]`
- @e2e exclude verb list and guard logic asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskInboxServiceCanTest::testAPoolMemberMayClaimAnOpenTask

#### Scenario: a finished task offers nothing

- **GIVEN** a completed task
- **WHEN** its requester or an administrator lists it
- **THEN** the row's `can` is `[]`
- @e2e exclude verb list and guard logic asserted in unit tests, no screen of its own; asserted by phpunit:Service\Task\TaskVerbListTest::testATerminalTaskOffersNothing and Service\Task\TaskInboxServiceCanTest::testATerminalTaskListsNothing

### Requirement: Who may answer a task is decided by resolving its performers

The task service SHALL decide whether a caller may answer a task by resolving
the task's performer references through the principal resolvers and asking
whether the caller is among the resulting user ids.

It SHALL NOT decide this by string comparison against the stored assignee,
and SHALL NOT decide it by group membership inferred from the assignee's
spelling. Those two rules are the whole of the current decision, and together
they mean a performer is authorised only when somebody happened to name a
group exactly right.

The five sanctioned visibility relationships are unchanged. Only the
resolution of *performer* changes: `requester`, `watcher`, administrator and
subject-anchored visibility all keep their present meaning.

A task naming no performer SHALL keep whatever behaviour it has today. This
change narrows nothing and widens nothing about unassigned tasks.

#### Scenario: A resolved performer may answer

- **GIVEN** a task assigned to `{type: 'group', id: 'behandelaars'}`
- **AND** alice is a member of that group
- **WHEN** alice completes the task
- **THEN** the completion MUST be accepted
- @e2e exclude an answer guard with no screen of its own; asserted by phpunit:Service\Flow\UserTaskResolutionEvidenceTest::testAMemberMayAnswerAndAnOutsiderMayNot

#### Scenario: A caller outside every resolution may not answer

- **GIVEN** the same task
- **AND** bob is in no group and is not the requester or a watcher
- **WHEN** bob attempts to complete it
- **THEN** the attempt MUST be refused
- @e2e exclude an answer guard with no screen of its own; asserted by phpunit:Service\Flow\UserTaskResolutionEvidenceTest::testAMemberMayAnswerAndAnOutsiderMayNot

### Requirement: A task records both the reference and the resolution that created it

A task SHALL store the performer reference as authored, and SHALL
additionally record the user ids that reference resolved to at the moment the
task was created.

The stored reference is what authorises: it is re-resolved on every answer,
so a task follows the role rather than the roster.

The recorded resolution is evidence, not authority. It answers "who was this
in front of when it was raised", which is the question an audit asks after a
committee has been re-composed and the reference alone can no longer say. It
SHALL NOT be consulted by the answer guard.

#### Scenario: The recorded resolution does not authorise a former member

- **GIVEN** a task created while alice was in `juristen`
- **AND** alice has since left that group
- **WHEN** alice attempts to answer
- **THEN** the attempt MUST be refused
- **AND** the recorded resolution MUST still show alice, as evidence of who
  was asked
- @e2e exclude an answer guard with no screen of its own; asserted by phpunit:Service\Flow\UserTaskResolutionEvidenceTest::testAFormerMemberIsRefusedWhileStillInTheRecord

### Requirement: The open tasks of one kind can be listed outside an inbox

OpenRegister SHALL answer `TaskLookupInterface::findOpenByKind(kind, limit)` with
the open (non-terminal) tasks whose `kind` equals the given kind, oldest first,
at most `limit` of them (clamped to 1..500, default 100), read through the
`(kind, is_terminal)` index. The read SHALL apply no rights of its own: the kind
is the creating app's own label, and the app revisits its own work with it (for
example to refresh the candidates of its open decisions after a role handover).
A blank kind SHALL answer an empty list without reading the table.

#### Scenario: An app revisits its open decisions

- **GIVEN** two open tasks of kind `mandate-decision`, one completed task of that kind and one open task of another kind
- **WHEN** the app asks `findOpenByKind("mandate-decision")`
- **THEN** it gets the two open `mandate-decision` tasks, oldest first, and neither the completed one nor the other kind
- @e2e exclude {findOpenByKind is an app-to-app PHP interface another app calls, with no screen; PHPUnit TaskMapperQueriesTest::testFindOpenByKindSelectsByKindAndOpennessBoundedAndOrdered}

#### Scenario: A blank kind finds nothing

- **WHEN** an app asks `findOpenByKind("  ")`
- **THEN** it gets an empty list and the table is not read
- @e2e exclude {findOpenByKind is an app-to-app PHP interface another app calls, with no screen; PHPUnit TaskServiceTest::testFindOpenByKindTrimsClampsAndSkipsABlankKind}
