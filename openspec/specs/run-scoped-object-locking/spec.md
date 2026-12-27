# run-scoped-object-locking Specification

## Purpose

A lock that a flow run can hold, that actually refuses a write, and that is
always released. Locks were writable and readable before this change and
blocked nothing on the service write path; ownership was keyed on the user
alone, so two runs under one identity could not conflict with each other.

## Requirements

### Requirement: A lock records whether a run or a person holds it

The lock payload SHALL carry a `kind` of either `run` or `user`, and a
`runUuid` when and only when `kind` is `run`. A payload with no `kind` SHALL
be read as a user lock, so records written before this capability keep their
meaning with no migration and no back-fill.

The payload SHALL keep populating `user` in both cases: the person for a user
lock, and the run's `runAs` identity for a run lock. `user` SHALL NOT be the
authority on ownership.

A payload whose `kind` is `run` but which carries no `runUuid` SHALL be
treated as held against every caller, including the caller that would
otherwise match. A malformed lock fails closed.

#### Scenario: A record written before this change is a user lock
- **GIVEN** a stored lock payload carrying `user` and `expiration` and no `kind`
- **WHEN** ownership is evaluated for that same user
- **THEN** the lock MUST be held by that user, and no migration MUST be required
- @e2e exclude covered by tests/Unit/Db/ObjectEntityRunLockTest.php::testALegacyPayloadWithNoKindIsAUserLock (phpunit)

#### Scenario: A malformed run lock admits nobody
- **GIVEN** a lock payload with `kind` of `run` and no `runUuid`
- **WHEN** any caller, run or person, is evaluated against it
- **THEN** the lock MUST be held against that caller
- @e2e exclude covered by tests/Unit/Db/ObjectEntityRunLockTest.php::testAMalformedRunLockAdmitsNobody (phpunit)

### Requirement: Ownership is decided by one predicate

The system SHALL expose a single predicate that answers whether a live lock
is held against a given caller, identified by a user id and an optional run
uuid. Every write guard, every unlock authorization and every node SHALL call
it. No caller SHALL restate the comparison.

A user lock SHALL be held against every caller whose user id differs from the
recorded one. A run lock SHALL be held against every caller whose run uuid
differs from the recorded one, **including a caller presenting the run's own
`runAs` user id and no run uuid**. An expired lock SHALL be held against
nobody.

A run and the person it executes as are DIFFERENT HOLDERS, in both
directions: a user lock SHALL be held against a caller presenting a run uuid,
**including a run executing as the person who took it**. Without that, a run
walking over a person's locked object did not merely pass the guard — it took
the extend branch, rewrote the payload as its own run lock, and released it
when the run ended, destroying a lock a person was relying on with no error
and no audited displacement.

#### Scenario: Two runs under one user conflict
- **GIVEN** an object locked by run A executing as `alice`
- **WHEN** run B, also executing as `alice`, evaluates the lock
- **THEN** the lock MUST be held against run B, and run B MUST NOT extend it
- @e2e exclude engine-internal, covered by the two-run real-engine test

#### Scenario: A run's own runAs user is still refused
- **GIVEN** an object locked by run A executing as `alice`
- **WHEN** `alice` evaluates the lock as a person, with no run uuid
- **THEN** the lock MUST be held against her
- @e2e exclude {no screen: the ownership predicate is evaluated inside the lock service and a flow run's write guard; no page shows or drives a run-versus-person evaluation; asserted by ObjectEntityRunLockTest::testARunLockRefusesItsOwnRunAsUser and SaveObjectTest::testFindAndValidateExistingObjectRefusesAPersonWhileARunHoldsTheLock}
- @e2e tests/e2e/api-direct/flow-object-locking.spec.ts — a person's write is refused with 423 while a run holds the lock, the run's own runAs user included

#### Scenario: A run may extend its own lock
- **GIVEN** an object locked by run A
- **WHEN** run A locks it again
- **THEN** the lock MUST be extended rather than refused
- @e2e exclude {no screen: only inside a flow run, when the run's own lock step locks an object it already holds; no page shows or drives it; asserted by ObjectEntityRunLockTest::testARunMayExtendItsOwnLock}

#### Scenario: A person's lock survives a run passing over the object
- **GIVEN** an object locked by `alice` as a person
- **WHEN** a run executing as `alice` locks the same object
- **THEN** the run MUST be refused, the payload MUST be unchanged, and the
  lock MUST still be a user lock when the run ends
- @e2e exclude {no screen: the run's lock attempt happens only inside a flow run on the flow engine; no page shows or drives it; asserted by ObjectEntityRunLockTest::testAPersonsLockSurvivesARunPassingOverTheObject and SaveObjectTest::testARunIsRefusedByAPersonsLockEvenWhenItRunsAsThatPerson}
- @e2e tests/e2e/api-direct/flow-object-locking.spec.ts — a person's own lock survives a run passing over the object, and the run takes it once she releases

### Requirement: A lock refuses a write and names its holder

While a live lock is held against the caller, the system SHALL refuse to
update, patch, revert or delete that object, and the refusal SHALL name the
holder. When a run holds the lock the message SHALL name the run. A delete is
refused on the single and the bulk path, and for a cascade that reaches the
object. The retention machinery destroying the object on its date is not
refused.

The refusal SHALL apply on the service write path, not only at the HTTP
controller: a lock that only the controller enforces is not a lock.

Every refusal guard SHALL identify the caller by BOTH its user id and, when a
flow run is executing, that run's uuid. The run identity is ambient — a write
made for a run is routinely several calls deep inside code that has never
heard of flows — and a guard that omits it refuses the run that took the
lock, which makes the lock step unusable by the flow that used it. A guard
that decides a RELEASE rather than a refusal SHALL NOT ask as the run: a run's
lock is meant to outlive every write the run makes.

#### Scenario: A person is refused while a run holds the lock
- **GIVEN** an object locked by a flow run
- **WHEN** a person updates it over the API
- **THEN** the write MUST be refused, and the message MUST name the holding run
- @e2e tests/e2e/api-direct/flow-object-locking.spec.ts — a person's write is refused with 423 while a run holds the lock, the run's own runAs user included
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\SaveObjectTest::testFindAndValidateExistingObjectRefusesAPersonWhileARunHoldsTheLock

#### Scenario: A locked object is not deleted
- **GIVEN** an object locked by a person
- **WHEN** another person deletes it, alone, in a bulk delete, or through a cascade from its parent
- **THEN** the delete MUST be refused, the message MUST name the holder, and a cascade MUST delete nothing
- @e2e exclude guard-internal, covered by ObjectStateDeleteGuardListenerTest

#### Scenario: The holder writes freely
- **GIVEN** an object locked by a person
- **WHEN** that same person updates it
- **THEN** the write MUST succeed
- @e2e tests/e2e/api-direct/flow-object-locking.spec.ts — a person's own lock survives a run passing over the object, and the run takes it once she releases
- @e2e exclude the api-direct spec above is not run in CI; the save guard is asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjectTest::testFindAndValidateExistingObjectAllowsLockOwner

#### Scenario: The holding run writes to the object it locked
- **GIVEN** an object locked by run A
- **WHEN** a step of run A updates it
- **THEN** the write MUST succeed, while the same write made for run B or by a
  person MUST be refused
- @e2e exclude engine-internal, covered by SaveObjectTest and the rig walk

#### Scenario: A successful write releases only the writer's own lock
- **GIVEN** an object carrying a lock the writer does not hold
- **WHEN** a write to that object completes
- **THEN** the lock MUST survive the write
- @e2e exclude controller-internal, covered by ObjectsControllerTest

### Requirement: An administrator may break a lock, and the break is recorded

An administrator SHALL be able to release a lock held by anyone, so a wedged
run cannot hold a case hostage. The break SHALL be written to the audit trail
with an action distinguishing it from an ordinary unlock, naming the holder
that was displaced.

No other caller SHALL release a run's lock. The existing holder, object-owner
and schema-manage routes to unlocking SHALL continue to apply to **user**
locks only.

#### Scenario: An administrator breaks a run's lock
- **GIVEN** an object locked by a flow run
- **WHEN** an administrator breaks the lock
- **THEN** the lock MUST be released and an audit entry MUST record the break and the displaced run
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\LockHandlerRunLockTest::testAnAdministratorBreaksARunLockAndItIsAudited

#### Scenario: The object owner cannot break a run's lock
- **GIVEN** an object locked by a flow run
- **WHEN** its owner, who is not an administrator, tries to unlock it
- **THEN** the unlock MUST be refused
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\LockHandlerRunLockTest::testTheObjectOwnerCannotUnlockARunsLock

#### Scenario: The break has its own administrator-only route, and the record page uses it
- **GIVEN** an object locked by another user or by a flow run
- **WHEN** an administrator chooses Unlock on the record page
- **THEN** the page MUST call `POST /api/objects/{register}/{schema}/{id}/lock/break`, which writes `lock.broken` naming the displaced holder and run
- **AND** a non-administrator calling that route MUST be refused with 403 and break nothing
- **AND** releasing one's own lock MUST keep using plain `/unlock`, which writes no break

### Requirement: A lock step takes a lock, or parks the run and retries

The system SHALL provide a step node type `openregister.lock-object` that
takes a run-scoped lock on a target object, and
`openregister.unlock-object` that releases one.

The target SHALL default to the object the item carries and SHALL be
overridable by configuration. Both nodes SHALL accept a duration; the lock
step SHALL accept a wait budget.

When the lock is held by another holder, the lock step SHALL suspend the run
with a non-null resume time and retry on re-entry, rather than failing
immediately or proceeding without the lock. It SHALL keep its wait deadline
and attempt count in its own resume slot, stamping the deadline once, and it
SHALL NOT restart the budget across re-entries.

When the wait budget expires the step SHALL fail, naming the holding run. It
SHALL NOT break the lock and SHALL NOT proceed without it.

An empty firing SHALL take no lock and SHALL NOT suspend the run.

#### Scenario: A contended lock parks the run
- **GIVEN** an object already locked by another run
- **WHEN** a lock step runs against it
- **THEN** the run MUST suspend with a non-null resume time
- @e2e exclude node-internal, covered by LockObjectNodeTest

#### Scenario: The wait budget is not restarted by a retry
- **GIVEN** a lock step that has already parked once and recorded its deadline
- **WHEN** it re-enters and the object is still locked
- **THEN** it MUST keep the original deadline
- @e2e exclude node-internal, covered by LockObjectNodeTest

#### Scenario: An exhausted budget fails and names the holder
- **GIVEN** a lock step whose recorded deadline has passed and whose target is still locked
- **WHEN** it re-enters
- **THEN** it MUST fail with a message naming the holding run, and MUST NOT take or break the lock
- @e2e tests/e2e/api-direct/flow-object-locking.spec.ts — a second run bounces off the lock: it parks, then fails naming the holding run
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\LockObjectNodeTest::testAnExhaustedBudgetFailsAndNamesTheHolder

#### Scenario: An empty firing does not suspend
- **GIVEN** a lock step reached with no items
- **WHEN** it runs
- **THEN** it MUST return no items and MUST NOT suspend the run
- @e2e exclude {no screen: only inside a flow run, by the openregister.lock-object step on the flow engine; no page shows or drives it; asserted by LockObjectNodeTest::testAnEmptyFiringDoesNotSuspend}

#### Scenario: Configuration is validated before the flow is published
- **GIVEN** a lock step whose wait budget is not a positive number
- **WHEN** its configuration is validated
- **THEN** validation MUST be refused with a message saying what to correct
- @e2e exclude flow-step validation with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes\LockObjectNodeTest::testANonPositiveWaitBudgetIsRefused (seen red with the wait-budget check removed)

### Requirement: Every lock a run holds is released when the run ends

The engine SHALL release every lock a run holds on **any** terminal outcome:
`completed`, `stopped`, `failed` and `dead_letter`. The release SHALL NOT
depend on a node running, so a run that crashed or failed still releases.

A run that has NOT ended SHALL keep every lock it holds. The status a run's
commit path derives mid-pass is part of that guarantee: a run whose stored
status is `suspended`, `queued` or `running` MUST NOT have been announced as
terminal on the way there, because the announcement is what releases the
locks — and a case that cannot stay locked while its flow works has no lock
at all.

The release SHALL be idempotent, since terminality can be observed more than
once, and SHALL NOT propagate a failure into the run's own terminal write.

The system SHALL additionally sweep locks whose holding run is terminal or no
longer exists, for the case where a release did not happen. The sweep SHALL
NOT require reading every object table.

The existing lock expiry SHALL remain in force as the final backstop.

#### Scenario: A parked run keeps its locks
- **GIVEN** a run that has taken a lock and reached a step that waits
- **WHEN** the run is stored as `suspended`
- **THEN** no terminal event MUST have been announced for it, and the lock MUST
  still be held by that run
- @e2e exclude {no screen: the release happens only inside the flow engine when a run's stored status changes; no page shows or drives it; asserted by RunLockReleaseTerminalityTest::testAParkedRunKeepsItsLocks and TaskSideMappersTest::testFlowRunMapperAnnouncesTerminalityFromTheOneChokePoint}
- @e2e tests/e2e/api-direct/flow-object-locking.spec.ts — an object is locked by its run, stays locked while the run is PARKED, and is released when the run ends

#### Scenario: A completed run releases its locks
- **GIVEN** a run holding a lock
- **WHEN** the run completes
- **THEN** the lock MUST be released
- @e2e exclude {no screen: the release happens only inside the flow engine when a run's stored status changes; no page shows or drives it; asserted by RunLockReleaseTerminalityTest::testEveryTerminalOutcomeReleasesTheLocks and FlowRunLockReleaseListenerTest::testEveryTerminalStatusReleasesTheRunsLocks and RunLockRegistryTest::testReleaseRunLocksReleasesWhatTheRunHolds}
- @e2e tests/e2e/api-direct/flow-object-locking.spec.ts — an object is locked by its run, stays locked while the run is PARKED, and is released when the run ends

#### Scenario: A failed run releases its locks
- **GIVEN** a run holding a lock
- **WHEN** the run fails
- **THEN** the lock MUST be released
- @e2e exclude {no screen: the release happens only inside the flow engine when a run's stored status changes; no page shows or drives it; asserted by RunLockReleaseTerminalityTest::testEveryTerminalOutcomeReleasesTheLocks and FlowRunLockReleaseListenerTest::testEveryTerminalStatusReleasesTheRunsLocks}

#### Scenario: A stopped run releases its locks
- **GIVEN** a run holding a lock
- **WHEN** the run stops
- **THEN** the lock MUST be released
- @e2e exclude {no screen: the release happens only inside the flow engine when a run's stored status changes; no page shows or drives it; asserted by RunLockReleaseTerminalityTest::testEveryTerminalOutcomeReleasesTheLocks and FlowRunLockReleaseListenerTest::testEveryTerminalStatusReleasesTheRunsLocks}

#### Scenario: A dead-lettered run releases its locks
- **GIVEN** a run holding a lock
- **WHEN** the run is dead-lettered
- **THEN** the lock MUST be released
- @e2e exclude {no screen: the release happens only inside the flow engine when a run's stored status changes; no page shows or drives it; asserted by RunLockReleaseTerminalityTest::testEveryTerminalOutcomeReleasesTheLocks and FlowRunLockReleaseListenerTest::testEveryTerminalStatusReleasesTheRunsLocks}

#### Scenario: The sweep releases a lock whose run is gone
- **GIVEN** a lock held by a run whose row no longer exists
- **WHEN** the sweep runs
- **THEN** the lock MUST be released
- @e2e exclude {no screen: only by the orphaned run-lock sweep background job; no page shows or drives it; asserted by RunLockRegistryTest::testTheSweepReleasesALockWhoseHolderIsGone and RunObjectLockMapperBehaviourTest::testFindOrphanedMergesBothSweepsWithoutDuplicates}

#### Scenario: The sweep leaves a live run's lock alone
- **GIVEN** a lock held by a run that is still suspended
- **WHEN** the sweep runs
- **THEN** the lock MUST survive
- @e2e exclude {no screen: only by the orphaned run-lock sweep background job; no page shows or drives it; asserted by RunLockRegistryTest::testTheSweepLeavesALiveRunsLockAlone}

#### Scenario: An expired lock blocks nobody
- **GIVEN** a run lock whose expiry has passed and whose run never released it
- **WHEN** any caller evaluates it
- **THEN** the lock MUST be held against nobody
- @e2e exclude {no screen: an expired run lock is left behind only by a flow run that never released it, and is read by the ownership predicate in the lock service; no page drives it; asserted by ObjectEntityRunLockTest::testAnExpiredRunLockBlocksNobody}

### Requirement: A node the engine registers is offered in the palette

Every node type the engine can execute SHALL appear in the node catalogue the
editor reads. A node SHALL NOT be dropped from the catalogue because its icon
does not resolve: `IURLGenerator::imagePath()` throws for an image the server
does not ship, Nextcloud's core icon set is not a stable API, and a node that
is missing from the catalogue cannot be added to a flow at all — a total
failure produced by a cosmetic cause. A node whose icon cannot be resolved
SHALL be served with the app's own icon, and the failure SHALL be logged as an
error naming the node.

#### Scenario: The lock and unlock nodes can be added to a flow
- **GIVEN** an instance running any supported Nextcloud
- **WHEN** the editor reads the node catalogue
- **THEN** `openregister.lock-object` and `openregister.unlock-object` MUST both
  be present, each with an icon that resolves
- @e2e tests/e2e/ci/flow-lock-nodes.spec.ts — the node catalogue serves both lock steps, each with an icon that resolves
- @e2e tests/e2e/ci/flow-lock-nodes.spec.ts — both lock steps are offered in the editor palette and reach the canvas

#### Scenario: A node with an unresolvable icon is reported, not deleted
- **GIVEN** a registered node whose `getIcon()` names an image the server does not ship
- **WHEN** the catalogue is built
- **THEN** the node MUST still be listed, with the app icon, and an error naming
  the node MUST be logged
- @e2e exclude {a catalogue build with no screen of its own; asserted by phpunit:Service\Flow\FlowNodePaletteIconsTest::testANodeWithAnUnresolvableIconIsReportedNotDropped (the node stays listed with the app icon and an error naming test.probe is logged)}

### Requirement: A lock is released through its own endpoint, and a release says whether there was one

The lock a caller holds SHALL be releasable by `POST` to the object's
`/unlock` path and by `DELETE` on its `/lock` path, both reaching one
implementation. A release that actually freed a lock SHALL answer 200. A
release on an object carrying no live lock SHALL answer 404 naming that fact,
and SHALL NOT be treated as an error: nothing was refused and nothing threw.

#### Scenario: A held lock is released, and says so
- **GIVEN** an object locked by the caller
- **WHEN** they release it
- **THEN** the answer MUST be 200 and MUST report that a lock was released
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\ObjectsControllerUnlockTest::testAReleasedLockAnswersOkAndSaysSo

#### Scenario: Releasing a lock that is not there answers 404, not success
- **GIVEN** an object carrying no live lock
- **WHEN** a caller releases it
- **THEN** the answer MUST be 404 naming that the object was not locked
- **AND** the caller MUST NOT be refused and nothing MUST throw
- @e2e exclude covered by tests/Unit/Controller/ObjectsControllerUnlockTest.php::testReleasingALockThatIsNotThereAnswers404 (phpunit)

#### Scenario: DELETE on the lock reaches the same release
- **GIVEN** a client that releases a lock by deleting it
- **WHEN** `DELETE` is sent to the object's `/lock` path
- **THEN** the route MUST resolve to the same controller method as `POST /unlock`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\LockRoutesTest::testDeleteOnTheLockIsDeclared

### Requirement: A lock records what it was taken for

`LockHandler::lock()` has accepted a `process` argument since it shipped and
never forwarded it; `MagicMapper` wrote the literal `MagicMapper lock` in its
place. The caller's `process` SHALL reach the stored payload.

#### Scenario: A caller's process tag survives
- **GIVEN** a caller locking an object with a process tag
- **WHEN** the lock payload is read back
- **THEN** it MUST carry that tag
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Db\ObjectEntityRunLockTest::testTheProcessTagSurvives

#### Scenario: A lock without a process names none
- **GIVEN** a caller locking an object without a process tag
- **WHEN** the lock payload is read back
- **THEN** its `process` MUST be null, not an internal tag
- **AND** the record page MUST read "This object is locked by {user}" without a process
- @e2e exclude {a lock payload and its notice text; asserted by phpunit:Db\MagicMapper\MagicMapperLockAndBatchDeleteGoldenTest::testALockWithoutAProcessStoresNone (process is null) and jest:src/views/object/ObjectDetails.lock.spec.js 'leaves out the until part for a lock taken without a duration' (a lock without process reads 'This object is locked by {user}')}
