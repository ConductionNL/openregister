# delegated-identity Specification

## Purpose
How a piece of work acquires the identity it executes as: the primitive that
establishes an acting user for the duration of one operation, where a run's
identity comes from, and when that identity is re-resolved rather than trusted.

This capability separates two questions that a single field has been answering:
who *caused* work to happen (provenance, immutable) and whose rights it *executes
with* (authorization, re-evaluated). Implements ADR-099.

## Requirements

### Requirement: An acting identity MUST NOT outlive the operation that established it

Establishing an acting user for a scoped operation MUST NOT write that identity
into the session. The identity MUST be restored to whatever preceded it when the
operation ends, including when it ends by throwing.

Restoring the *previous* identity rather than clearing it is required so that
nested scopes compose: an inner scope returning control to an outer one MUST
leave the outer scope's identity in force.

#### Scenario: The identity is released when the operation returns

- **WHEN** an operation runs under an established acting identity and returns
  normally
- **THEN** the identity in force afterwards is the one that preceded the
  operation
- @e2e exclude {no screen: NamedUserScope::run and ObjectService::runAs swap the volatile session user inside PHP and restore it in a finally, nothing in src/ drives or shows that swap; asserted by NamedUserScopeTest::testTheCallableRunsAsTheNamedUserAndThePreviousUserIsRestored and ObjectServiceRunAsTest::testThePreviousSubjectIsRestored}

#### Scenario: The identity is released when the operation throws

- **WHEN** an operation running under an established acting identity throws
- **THEN** the throw propagates unchanged
- **AND** the identity in force afterwards is the one that preceded the operation
- @e2e exclude {no screen: the restore on a throw is the finally in NamedUserScope::run and ObjectService::runAs, a PHP-internal exception path no page can trigger; asserted by NamedUserScopeTest::testThePreviousUserIsRestoredWhenTheCallableThrows and ObjectServiceRunAsTest::testTheSubjectIsRestoredWhenTheCallableThrows}

#### Scenario: The identity is not persisted to the session

- **WHEN** an acting identity is established during a request that carries a
  session
- **THEN** the session's own recorded user is unchanged, both during and after
  the operation
- **AND** a subsequent request on that session acts as the session's user, not as
  the established identity
- @e2e exclude {no screen: whether ObjectService::runAs calls setVolatileActiveUser rather than IUserSession::setUser is invisible to a browser, which only ever sees its own login; asserted by ObjectServiceRunAsTest::testTheActingIdentityIsNeverWrittenToTheSession and NamedUserScopeTest::testTheCallableRunsAsTheNamedUserAndThePreviousUserIsRestored}

#### Scenario: Nested scopes restore to their immediate caller

- **WHEN** an operation acting as user A establishes a nested scope acting as
  user B, and the nested scope ends
- **THEN** the identity in force is A, not the identity that preceded A
- @e2e exclude {no screen: nested runAs scopes compose only inside PHP service calls (NamedUserScope::run within NamedUserScope::run), no page opens one scope inside another; asserted by NamedUserScopeTest::testNestedScopesReturnToTheirCaller and ObjectServiceRunAsTest::testNestedScopesCompose}

### Requirement: An acting identity narrows and MUST NOT widen

Establishing an acting identity MUST NOT grant any access the named user does not
already hold. A row the named user cannot read MUST remain unreadable inside the
scope, and an action the named user cannot perform MUST remain refused.

#### Scenario: A scope cannot read what its identity cannot read

- **WHEN** an operation runs as a user who lacks read access to a given object
- **THEN** the operation does not receive that object, regardless of the access
  held by the identity in force before the scope was established
- @e2e exclude no screen: the scope is a PHP service call; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectServiceRunAsTest::testANamedScopeDoesNotKeepTheAccessOfTheScopeAroundIt (inside a system scope, ObjectService::runAs reads as the named user with the system bypass lifted, and the outer scope is back afterwards; the RBAC and organisation predicates read that session subject, see ObjectService::runAs)

### Requirement: Work that has no user to act for MUST be code-initiated

A trusted operation that runs without any acting user MUST be reachable only from
code shipped with the application — installation, migration, repair, and seeding
of the application's own data.

It MUST NOT be reachable from a flow node, from a tool invoked by an agent, or
from the handling of an inbound request. Where a grant is absent, the correct
outcome is a refusal; escalating to a userless trusted operation instead MUST NOT
be possible from those paths.

#### Scenario: A flow step cannot escalate to a userless operation

- **WHEN** a flow step's identity cannot be resolved
- **THEN** the step is refused with a reason naming the missing identity
- **AND** the step does not execute as a trusted userless operation
- @e2e exclude covered by tests/Unit/Service/Flow/RegistryStepDispatcherRunAsTest.php::testAnUnresolvableIdentityRefusesLoudly (phpunit; a step run as the unresolvable 'ghost' is refused naming it and never executes)

#### Scenario: An inbound request cannot escalate to a userless operation

- **WHEN** an authenticated inbound request resolves to no acting user
- **THEN** the request is refused
- **AND** it does not execute as a trusted userless operation
- @e2e exclude {no screen: the refusal is AuthorizationService and ActingHumanGuard rejecting a machine API credential that resolves to no account, a token-authenticated API call no page in src/ makes; asserted by AuthorizationServiceHardeningTest::testAJwtOfAMissingAccountIsRefused and ActingHumanGuardTest::testAMachineWriteWithoutAHumanIsRefused}

### Requirement: A unit of work MUST record its acting identity separately from its provenance

A record of work MUST carry two distinct values: who caused it, and whose rights
it executes with. The provenance value MUST NOT be consulted to decide access.

The two MUST be allowed to differ. A run started on a schedule has a cause that
is not a person and an acting identity that is.

#### Scenario: Provenance and authorization are recorded separately

- **WHEN** a unit of work is recorded
- **THEN** it carries both a provenance value and an acting identity
- **AND** an access decision made during that work consults only the acting
  identity
- @e2e exclude {no screen: FlowRunRow stamps triggered_by and run_as from one attribution value, so every run a browser can start shows the same user under Started by and Ran as, and no page can show an access decision ignoring provenance; asserted by FlowRunRowTest::testTheRowCarriesTheDispatchTheAttributionAndThePin and ObjectReadAccessGoldenTest::testAccessOutcomeMatchesTheRecording}

#### Scenario: Existing records keep their meaning

- **WHEN** a record created before this capability existed is read
- **THEN** its acting identity is its recorded provenance value
- **AND** no such record is left with an absent acting identity
- @e2e exclude {no screen: the backfill is migration Version1Date20260824120000 copying triggered_by into run_as at upgrade, and a browser cannot create a pre-migration flow-run row to read back; asserted by Version1Date20260824120000Test::testTheBackfillCopiesTheColumnNotItsName and Version1Date20260824120000Test::testACleanInstanceReportsThatEveryRunIsAttributed}

### Requirement: An acting identity MUST be re-resolved at the moment work runs

The identity a unit of work executes as MUST be resolved when that work runs —
at each scheduled firing, and again on each resumption after a suspension — not
captured once when the work was defined or queued.

An identity that no longer resolves to an enabled user MUST fail the work closed.
It MUST NOT fall back to the identity of whoever defined the work, to an
administrator, or to no identity at all.

<!-- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Flow\Nodes\ObjectWriteResumedIdentityTest::testAnIdentityDisabledWhileSuspendedIsRefusedOnResume and ::testEveryWriteAppliesTheCurrentRights -->
#### Scenario: A resumed unit of work re-resolves its identity

- **WHEN** work suspended earlier resumes
- **THEN** its acting identity is resolved again before any step runs
- **AND** the rights applied are those the identity holds at resumption, not
  those it held when the work was suspended
- @e2e exclude a resumed flow run has no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes\ObjectWriteResumedIdentityTest::testAnIdentityDisabledWhileSuspendedIsRefusedOnResume and ::testEveryWriteAppliesTheCurrentRights

#### Scenario: A departed identity fails the work closed

- **WHEN** work resumes or fires and its recorded acting identity no longer
  resolves to an enabled user
- **THEN** the work fails with a reason naming the unresolvable identity
- **AND** no step of it executes
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Flow\Nodes\ObjectWriteNodeTest::testADisabledActingIdentityFailsClosed

#### Scenario: A dead identity under a registered schedule is surfaced, not skipped

- **WHEN** a registered schedule's acting identity no longer resolves to an
  enabled user
- **THEN** the schedule is disabled
- **AND** the owner of the schedule's definition is notified
- **AND** the schedule does not silently continue to be skipped while remaining
  enabled

### Requirement: An identity a principal does not hold MUST be authorized before it is used

`delegated-identity` establishes that a scope narrows to a named user and never
widens. It does not say who may name that user. This adds that half.

Establishing an acting identity that is not the principal's own MUST consult the
delegation grant store first, and MUST refuse when no live grant covers it. The
narrowing guarantee is unchanged — a grant permits a principal to act as somebody,
it never grants that somebody more than they already hold.

A scope where principal and acting identity are the same MUST NOT consult the
store at all.

#### Scenario: A grant permits, it does not amplify

- **GIVEN** a principal holding a grant to act as a user
- **WHEN** work runs under that grant and reaches something the acted-as user may
  not do
- **THEN** it is refused
- **AND** the grant does not raise what the acted-as user may do

#### Scenario: An ungranted scope is refused before the work runs

- **WHEN** a scope names an identity the principal holds no grant for
- **THEN** the callable does not execute
- **AND** the refusal names the principal and the identity, not a permission
- @e2e exclude {no screen: a run-time delegation refusal happens in FlowDelegationCheck before any run row exists and is recorded only as the flow's statusMessage, which no view in src/views/flows renders; asserted by DelegationServiceTest::testARefusalThrowsAndTheOperationNeverRuns and DelegationRefusedTest::testCarriesPartiesAndVerdict}

### Requirement: Widening MUST be checked against the caller, never declared by the callee

Where an invocation chain carries an identity, a callee that declares a different
one MUST NOT thereby acquire it. The grant consulted MUST be the CALLER's.

This is what makes ADR-099's narrowing invariant enforceable rather than merely
stated: without it, a definition anyone may edit can name an identity and be
believed.

#### Scenario: A callee's declared identity does not override its caller's

- **GIVEN** work invoked with one acting identity that invokes a step declaring
  another
- **WHEN** the caller holds no grant for the declared identity
- **THEN** the step runs with the caller's identity, or is refused
- **AND** the declared identity is not adopted
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Flow\DelegatedIdentityCalleeDeclarationTest::testADeclaredIdentityWithoutAGrantIsNotAdopted
