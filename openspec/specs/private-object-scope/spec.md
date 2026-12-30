---
status: implemented
---

# Private Object Scope

**OpenSpec changes**
- `object-level-sharing-and-private-scope` (archived 2026-12-26)

## Purpose

An object can be scoped `private`: it is then hidden from the organisation, reachable by its owner, administrators and the principals it invites, with the same verdict on the find and the list paths.

## Requirements

### Requirement: `private` is an RBAC principal that admits only the owner and administrators

An object MAY declare a `private` scope. When it does, access SHALL be granted to
its owner, to Nextcloud administrators, and to principals explicitly invited on
that object — and to nobody else. The schema's group rules SHALL be suppressed for
that object; suppressing them is the purpose of the scope.

`private` SHALL be opt-in. An object that does not declare it SHALL be decided
exactly as it is today, so no existing object changes visibility when this ships.

`private` SHALL only ever narrow access. It SHALL NOT admit a principal the
schema would refuse, so it can never be used to widen.

#### Scenario: A private object is hidden from the organisation

- **WHEN** an object declares the `private` scope and a member of its organisation who is neither its owner nor invited requests it
- **THEN** the request is denied
- **AND** the object is absent from that user's list results
- @e2e exclude {an access contract with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerDenyOverGrantChainTest::testAPrivateObjectRefusesACallerTheSchemaAdmits (a member the schema admits is refused the private object without a grant) and Service\Rbac\ObjectScopeReachableRowGoldenTest::testWithoutGrantsTheNotPrivateTermStandsAlone (the list predicate admits only rows that are not private when the caller holds no grant)}

#### Scenario: The owner always reaches their own private object

- **WHEN** the owner of a private object requests it
- **THEN** it is returned, whatever the schema's group rules say
- @e2e exclude covered by tests/Unit/Service/Object/PermissionHandlerEvaluatePermissionTest.php::testChainGivesTheRecordedVerdict (phpunit; case "private admits owner": the schema rules leave the owner out and the owner is still admitted)

#### Scenario: An administrator always reaches a private object

- **WHEN** a Nextcloud administrator requests a private object
- **THEN** it is returned
- @e2e exclude covered by tests/Unit/Service/Rbac/ObjectScopeResolverTest.php::testAdminIsAdmittedUnconditionally (phpunit; PermissionHandler::privateObjectAdmits delegates to it)

#### Scenario: An absent scope changes nothing

- **WHEN** an object does not declare the `private` scope
- **THEN** the schema's authorization rules decide exactly as they did before this capability existed
- @e2e exclude a scope rule of the access resolver with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Rbac\ObjectScopeResolverTest::testAbsentEverywhereIsOrganisation (seen red with the default scope made private)

#### Scenario: `private` cannot widen access

- **WHEN** a schema's rules would refuse a user an action, and a private object of that schema invites them for it
- **THEN** the request is still denied
- @e2e exclude covered by tests/Unit/Service/Object/PermissionHandlerEvaluatePermissionTest.php::testChainGivesTheRecordedVerdict (phpunit; case "private admits invited": the schema grants read to nobody, the object invites the caller, the verdict stays false)

#### Scenario: a read grant admits the object on its own

- **WHEN** a user holds a per-object grant carrying `read` on an object, and the schema's read rules do not admit them
- **THEN** the user may read that object, in a list and on its own
- **AND** a deny that reaches the user still refuses it, the tenant edge, classification and confidentiality still narrow it, and a draft stays with its owner
- **AND** a grant for any other action (update, delete) still admits only within the schema's rules
- @e2e exclude covered by tests/Unit/Service/Object/PermissionHandlerReadGrantAdmitsTest.php::testAReadGrantAdmitsTheObjectOnItsOwn, ::testADenyBeatsAReadGrant and ::testAnUpdateGrantStaysWithinTheSchemaRules (phpunit; a read grant admits an object the schema rules refuse, a deny still refuses, an update grant admits only within the rules)

### Requirement: Owner and administrator admits are evaluated first and unconditionally

The owner and administrator admit paths SHALL be evaluated BEFORE any scope or
rule evaluation, and SHALL NOT be conditional on the scope, the schema block, or a
match clause. An owner SHALL NOT be able to lock themselves out of their own
object by making it private.

#### Scenario: A private object with no invitations is still reachable by its owner

- **WHEN** an owner makes an object private and invites nobody
- **THEN** the owner can still read, update and delete it
- @e2e exclude the owner rule of the access resolver, evaluated before any scope or rule and for every action, with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Rbac\ObjectScopeResolverTest::testOwnerIsAdmittedUnconditionally (seen red with the owner check removed)

#### Scenario: A malformed scope value does not lock the owner out

- **WHEN** an object's scope value is unrecognised
- **THEN** the owner and administrators are still admitted
- **AND** no other principal is admitted
- @e2e exclude covered by tests/Unit/Service/Rbac/ObjectScopeResolverTest.php::testUnrecognisedValueIsPrivate and tests/Unit/Service/Rbac/ObjectScopeResolverTest.php::testOwnerIsAdmittedUnconditionally and tests/Unit/Service/Rbac/ObjectScopeResolverTest.php::testAdminIsAdmittedUnconditionally and tests/Unit/Service/Rbac/ObjectScopeResolverTest.php::testEverybodyElseIsRefused (phpunit)

### Requirement: The `private` principal is honoured identically on every enforcement path

`private` SHALL be resolved by the single-object verdict, the relation-path
verdict, and BOTH list-emitting paths, yielding identical verdicts for the same
object and caller. A principal honoured on one path and not another is an
access-control defect: it presents as an empty page when over-filtering, and as a
leak when under-filtering.

#### Scenario: The same verdict on find and on list

- **WHEN** a caller who is not admitted requests a private object directly and then lists objects of its schema
- **THEN** the direct request is denied
- **AND** the object is absent from the list result
- @e2e exclude an access contract with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerDenyOverGrantChainTest::testAPrivateObjectRefusesACallerTheSchemaAdmits (the direct read of a private object is refused for a caller the schema admits and no grant opens) and Service\Rbac\ObjectScopeReachableRowGoldenTest::testAGrantedPrivateRowPredicateIsPinned and ::testWithoutGrantsTheNotPrivateTermStandsAlone (the list predicate admits only `organisation`-scope rows, plus granted uuids, so an ungranted private row is not listed); seen red with the private check inverted and with the organisation term of the predicate changed

#### Scenario: An invited principal sees it on both paths

- **WHEN** an invited principal requests a private object directly and then lists objects of its schema
- **THEN** the direct request succeeds
- **AND** the object is present in the list result
- @e2e exclude {an access contract with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerDenyOverGrantChainTest::testAPerObjectGrantOpensAPrivateObject (the direct read is admitted) and Service\Rbac\ObjectScopeReachableRowGoldenTest::testGrantsAreOrEdBesideTheNotPrivateTerm (the list predicate ORs the granted uuids beside the not-private term, so the object is listed)}
