---
status: implemented
---

# Object Level Sharing

**OpenSpec changes**
- `object-level-sharing-and-private-scope` (archived 2026-12-26)

## Purpose

An object owner grants named people, groups or remote principals access to one object, through Nextcloud shares on the object's folder, narrowing within the schema rules and never widening them.

## Requirements

### Requirement: Access can be granted on a single object

A principal — a user, a group, or a remote federated principal — SHALL be invitable
on ONE object. A per-object grant SHALL compose with the schema's rules rather than
replace them: it narrows within what the schema and tenancy already permit, and
SHALL NOT admit anything they refuse.

Only the object's owner (and administrators) SHALL grant or revoke. A recipient
SHALL NOT be able to widen a grant, add a principal, or re-share onward.

A grant SHALL NOT cross a tenant boundary. The organisation UUID remains the only
tenant key and is evaluated independently; a group is an RBAC permission principal
only and SHALL NEVER be a tenant discriminator.

#### Scenario: An invited user reaches one object and not its siblings

- **WHEN** an owner invites a user on one private object
- **THEN** that user can read that object
- **AND** other objects of the same schema remain inaccessible to them
- @e2e exclude covered by tests/Unit/Service/Rbac/ObjectScopeInvitedReachTest.php::testAnInvitedUserReachesOneObjectAndNotItsSiblings (phpunit; the private scope's reachable-row predicate, run on three private objects of one schema with an invitation on one, returns that one and neither sibling; and tests/Unit/Service/Rbac/ObjectGrantResolverGoldenTest.php::testAnInvitedUserReachesOneObjectAndNotItsSiblings in the grant resolver, where one read share on one object folder admits that object, and the sibling objects with folders but no share for the user are refused)

#### Scenario: A recipient cannot re-share

- **WHEN** an invited principal attempts to add another principal to the object's grants
- **THEN** the request is refused
- **AND** the grants are unchanged
- @e2e exclude covered by tests/Unit/Listener/ObjectFolderReshareGuardTest.php::testAnotherUsersShareOfAnOpenRegisterFolderLosesTheShareBit (phpunit; a share another user makes of an OpenRegister folder loses the re-share bit, so a recipient cannot hand the grant on)

#### Scenario: A grant cannot cross a tenant boundary

- **WHEN** a principal outside the object's organisation is invited
- **THEN** they are still denied

#### Scenario: A grant cannot cross a tenant boundary on a cross-register read

- **WHEN** an authenticated non-admin searches across two or more register and schema pairs in one request
- **THEN** the answer contains only rows of organisations that caller may read
- **AND** a per-object grant on a row of another organisation does not add it to the answer

#### Scenario: Revocation denies immediately

- **WHEN** an owner revokes a principal's grant
- **AND** that principal next requests the object
- **THEN** the request is denied, without waiting for a cache to expire or a job to run
- @e2e exclude an access contract with no screen of its own; asserted by phpunit:Service\Rbac\ObjectGrantResolverGoldenTest::testARevokedGrantDeniesOnTheNextDecisionWithoutWaiting (after the share record is gone, a fresh request denies and so does the same request once the caller is forgotten, with no cache or job in between)

### Requirement: Share records live in Nextcloud core and are read through, never cached

Object shares SHALL be stored as Nextcloud shares via a registered share provider,
so their lifecycle — creation, expiry, password, revocation, federation — is core's.
OpenRegister SHALL read them at decision time and SHALL NOT keep an OpenRegister-side
copy of share state.

`IShare` is first-class core state that mutates outside OpenRegister, so a cached
copy would desync. A stale grant admits a principal whose share was revoked, and a
stale revocation hides an object from a principal still entitled to it — an
access-control bug in both directions.

#### Scenario: A share revoked in core takes effect immediately in OpenRegister

- **WHEN** a share is deleted through Nextcloud's own share machinery rather than through OpenRegister
- **THEN** the next OpenRegister access decision for that principal denies
- @e2e exclude an access contract with no screen of its own; asserted by phpunit:Service\Rbac\ObjectGrantResolverGoldenTest::testARevokedGrantDeniesOnTheNextDecisionWithoutWaiting (the share record is removed from the share manager, which stands for core deleting it, and the next decision denies; OpenRegister keeps no copy of the share)

#### Scenario: An expired share stops admitting

- **WHEN** a share carries an expiry date that has passed
- **THEN** the principal is no longer admitted

### Requirement: A grant carries a permission, and the verb is enforced where the action happens

A grant SHALL carry a permission. The RBAC evaluator grants VISIBILITY of the
object; any verb that is not an object RBAC action — running a flow, for example —
SHALL be enforced at the endpoint that performs it, by reading the grant.

Two enforcement points for one grant is a deliberate consequence of the object RBAC
actions being create / read / update / delete, and SHALL be tested: a principal
granted read-only who can see the object MUST still be refused the action.

#### Scenario: A read-only recipient is refused the action

- **WHEN** a principal granted only read attempts an action their grant does not cover
- **THEN** the action is refused
- **AND** they can still read the object
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Rbac\ObjectGrantResolverGoldenTest::testAReadOnlyRecipientIsRefusedTheActionButStillReads

### Requirement: A caller can list what was shared with them

`GET /api/shared-with-me/objects` SHALL list the objects other people granted to the caller, across every register, newest change first, each with its register and schema so a consumer can open the object's own page. Every listed object SHALL be read again as the caller with RBAC and the organisation boundary on, so the list SHALL NOT show an object the caller could not open directly. The `shared-with-me` dashboard widget SHALL read this list.

#### Scenario: A grant in another organisation is not listed

- **WHEN** a caller holds grants on one object in their own organisation and one in another
- **THEN** the list answers only the object in their own organisation
- **AND** `total` counts only that object
- @e2e exclude covered by tests/Unit/Controller/ObjectsSharedWithMeControllerTest.php::testAGrantNeverCrossesTheOrganisationBoundary (phpunit)

#### Scenario: The widget shows a few, the total counts all

- **WHEN** a caller holding two grants asks with `_limit=1`
- **THEN** one row comes back, the newest
- **AND** `total` is 2
- @e2e exclude covered by tests/Unit/Controller/ObjectsSharedWithMeControllerTest.php::testTheLimitCutsTheRowsNotTheTotal (phpunit)
### Requirement: A remote principal reads the object it was granted

A `remote` grant (an OCM share of the object's folder to a user on another Nextcloud) SHALL let that remote principal read the OBJECT, not only its folder. The origin SHALL serve `GET /api/federated/grants/object` to the caller that presents the grant's OCM share token in the `X-OpenRegister-Share-Token` header: core hands that token only to the receiving instance, which already uses it to mount the folder. The origin SHALL serve the object only when the token names a live `remote` or `remote_group` share that carries read and sits on the folder stored for its object, and SHALL then serve the projection a reader without an account gets (a remote principal is in none of the origin's groups, so a group-authorised property stays out and an explicit-reveal value stays masked). Every refusal (unknown, revoked or expired token, a link or mail share token, no read, another folder, a deleted object) SHALL be the same 404, counted against the brute-force throttle.

The receiving instance SHALL list, at `GET /api/shared-with-me/remote-objects` (and one at `/{shareId}`), the accepted incoming shares of the signed-in user whose folder name is an object uuid, each read from its origin with that share's token, so the origin decides every read. An origin that refuses, does not answer, or answers for another object than the folder names SHALL drop the row.

#### Scenario: A remote grant admits the remote principal to the object

- **WHEN** alice on instance A grants read on a private object to bob on instance B and bob accepts the share
- **THEN** `GET /api/shared-with-me/remote-objects` on B, as bob, lists the object with its name, the origin and alice as owner
- **AND** the row carries the object's published properties, read from A
- @e2e exclude covered by tests/Unit/Service/Rbac/RemoteSharedObjectsTest.php::testEachObjectIsAskedOfItsOriginWithTheShareToken and tests/Unit/Controller/RemoteObjectGrantControllerTest.php::testTheListIsTheCallersRemoteObjects and tests/Unit/Service/Rbac/RemoteGrantObjectReaderTest.php::testTheGrantedObjectIsServedWithTheAccountlessProjection (phpunit)

#### Scenario: Revoking the remote grant denies the read

- **WHEN** alice revokes bob's remote grant
- **THEN** A answers the share's token with 404
- **AND** the object is no longer in bob's list on B
- @e2e exclude covered by tests/Unit/Service/Rbac/RemoteGrantObjectReaderTest.php::testAnUnknownTokenIsRefused and tests/Unit/Controller/RemoteObjectGrantControllerTest.php::testARefusedTokenIsAThrottled404 and tests/Unit/Service/Rbac/RemoteSharedObjectsTest.php::testARevokedGrantDropsOut (phpunit)

#### Scenario: A link share token does not open the object

- **WHEN** the token of a public link share on the same folder is presented to `GET /api/federated/grants/object`
- **THEN** the answer is 404
- @e2e exclude covered by tests/Unit/Service/Rbac/RemoteGrantObjectReaderTest.php::testALinkShareTokenNeverOpensAnObjectHere and tests/Unit/Controller/RemoteObjectGrantControllerTest.php::testARefusedTokenIsAThrottled404 (phpunit)

### Requirement: One sharing primitive across the fleet

Consumers SHALL use this primitive rather than a per-schema copy. The bespoke
per-object share list previously added to brokered credentials and flows SHALL be
superseded by it, and the credential broker's share admit branch SHALL consume the
shared primitive rather than its own copy of the shape.

#### Scenario: The broker admits through the shared primitive

- **WHEN** a credential is shared through the object-sharing primitive and a recipient drives a brokered call
- **THEN** the call is admitted by the broker's access guard
- **AND** the broker reads the shared primitive rather than a per-schema property
- @e2e exclude covered by tests/Unit/Service/Credential/CredentialBrokerObjectGrantTest.php::testAGrantCarryingUseAdmitsAnotherUsersCredential (phpunit)

### Requirement: A credential's share list moves onto object grants

An operator SHALL be able to turn every entry of every brokered credential's
`sharedWith[]` list into the object grant that admits the same principal: a share
on the credential's folder with read and the extension verb `use`, made as the
credential's owner and carrying a fixed note that marks it as migrated. The run
SHALL be a dry run unless the operator asks it to write, SHALL write nothing a
second time, and SHALL be reversible: a rollback revokes only the grants carrying
that note, never a grant a person made. The broker reads both the list and the
grants, so the run changes no verdict.

#### Scenario: A dry run reports and writes nothing

- **GIVEN** credential C owned by bob lists `user:alice` and `group:finance`
- **WHEN** the operator runs `occ openregister:credentials:shares-to-grants`
- **THEN** it prints `would grant use` for both principals and the counts
- **AND** no share is created
- @e2e exclude covered by tests/Unit/Service/Sharing/CredentialShareGrantMigrationTest.php::testDryRunGrantsNothingAndSaysWhatItWould (phpunit)

#### Scenario: Apply writes the use grants once

- **WHEN** the operator runs it with `--apply`
- **THEN** alice and the finance group each hold a grant on C carrying `use`, made by bob
- **AND** a second run with `--apply` reports both as present and creates nothing
- @e2e exclude covered by tests/Unit/Service/Sharing/CredentialShareGrantMigrationTest.php::testApplyGrantsUseWithTheMigrationNoteAsTheOwner and tests/Unit/Service/Sharing/CredentialShareGrantMigrationTest.php::testASecondRunWritesNothing (phpunit)

#### Scenario: The owner and malformed entries get no grant

- **WHEN** C's list also names `user:bob` and an entry of an unknown type
- **THEN** bob's entry is reported as skipped and the unknown entry is dropped
- @e2e exclude covered by tests/Unit/Service/Sharing/CredentialShareGrantMigrationTest.php::testTheOwnerAndMalformedEntriesGetNoGrant (phpunit)

#### Scenario: Rollback takes back only what the migration made

- **GIVEN** C carries a migrated grant to alice and a grant to carol that bob made by hand
- **WHEN** the operator runs it with `--rollback --apply`
- **THEN** alice's grant is revoked and carol's stays
- @e2e exclude covered by tests/Unit/Service/Sharing/CredentialShareGrantMigrationTest.php::testRollbackRevokesOnlyTheGrantsTheMigrationMade (phpunit)
