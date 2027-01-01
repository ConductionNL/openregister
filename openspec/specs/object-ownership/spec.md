# object-ownership Specification

## Purpose
One named owner per object, taken over by a colleague without an administrator, reassigned in bulk by an administrator, with the previous owner notified of every handover.

## Requirements

### Requirement: A record has one named owner, and the owner is admitted unconditionally (REQ-OWN-001)

Every record SHALL carry a named owner. The owner SHALL be admitted to read and
edit their own record whatever the schema's group rules say, so an owner cannot be
locked out of a record they are answerable for. A record declared `private` SHALL
answer to its owner, its owning group, administrators and invited principals only.

#### Scenario: the owner edits their own private record

- **GIVEN** a record declaring the `private` scope, owned by `alice`
- **WHEN** `alice` updates it
- **THEN** the update succeeds
- @e2e exclude a permission decision with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerDenyOverGrantChainTest::testAStrangerCannotUpdateAPrivateRecordItsOwnerCan (owner `alice`, in no group the schema names, may update her private record)

#### Scenario: a stranger cannot edit a private record

- **GIVEN** a record declaring the `private` scope, owned by `alice`
- **WHEN** `mallory`, who is neither owner nor administrator nor invited, updates it
- **THEN** the update is refused
- @e2e exclude a permission decision with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerDenyOverGrantChainTest::testAStrangerCannotUpdateAPrivateRecordItsOwnerCan (`mallory`, whose group the schema gives `update`, is refused on the private record `alice` owns)

### Requirement: Ownership is derived from the authenticated actor and is never claimable (REQ-OWN-002)

The owner SHALL be derived from the authenticated actor at creation. A write that
names an owner other than the acting user SHALL be REFUSED with HTTP 403, and the
refusal SHALL name the endpoint that does change an owner. A value equal to the
acting user, a value equal to the stored owner, a rendered owner object and a write
with no session user SHALL NOT be refused, because each is a round trip or a
restore rather than a claim.

#### Scenario: a create naming somebody else as owner is refused

- **WHEN** a signed-in caller creates a record with `@self.owner` set to another user
- **THEN** the create is refused with HTTP 403
- **AND** no record is stored
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\SaveObjectOwnerClaimRefusalTest::testCreateNamingAnotherOwnerIsRefused

#### Scenario: an update naming somebody else as owner is refused

- **WHEN** a signed-in caller updates a record with `@self.owner` set to a third user
- **THEN** the update is refused with HTTP 403
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\SaveObjectOwnerClaimRefusalTest::testUpdateNamingAnotherOwnerIsRefused

#### Scenario: echoing the stored owner back is accepted

- **GIVEN** a read that emitted `@self.owner`
- **WHEN** the caller sends the same body back unchanged
- **THEN** the write proceeds and the owner is unchanged
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\SaveObjectOwnerClaimRefusalTest::testEchoingTheStoredOwnerIsNotRefused

#### Scenario: a background write still restores an owner

- **WHEN** an import or a job with no session user writes a record carrying an owner
- **THEN** the owner is stored as given
- @e2e exclude {no session user to drive from a browser}

### Requirement: A group can own a record (REQ-OWN-003)

A record MAY name one owning group in its authorization block. Every member of that
group SHALL be admitted exactly as the named owner is, on every enforcement path:
the single-object verdict and both list emitters. Only the owner or an
administrator SHALL name the owning group, and a group that does not exist SHALL be
refused.

#### Scenario: a colleague in the owning group edits the record

- **GIVEN** a private record owned by `alice` whose owning group is `redactie`
- **WHEN** `bob`, a member of `redactie`, updates it
- **THEN** the update succeeds
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Rbac\ObjectScopeResolverOwnerGroupTest::testAMemberOfTheOwningGroupIsAdmitted

#### Scenario: the record stays in the colleague's list

- **GIVEN** a private record owned by `alice` whose owning group is `redactie`
- **WHEN** `bob`, a member of `redactie`, lists the schema's records
- **THEN** the record is present
- @e2e exclude {list predicate asserted as SQL; a browser pass cannot tell it from the verdict}

#### Scenario: a group that does not exist is refused

- **WHEN** an owner names an owning group no instance group answers to
- **THEN** the request is refused with HTTP 400
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Rbac\ObjectOwnershipServiceTest::testAnUnknownOwningGroupIsRefused

### Requirement: A second person takes ownership themselves, and the handover is recorded and announced (REQ-OWN-004)

Anybody the rules admit to UPDATE a record SHALL be able to take ownership of it
without an administrator. The new owner SHALL be the acting user and SHALL NOT be
read from the request. Every handover SHALL write one audit entry whose action is
`ownership_handover` and which names the previous and the new owner. The previous
owner SHALL be notified, naming who took the record.

#### Scenario: a colleague takes a record over

- **GIVEN** a record owned by `alice` that `bob` may edit
- **WHEN** `bob` claims ownership
- **THEN** `bob` is the owner
- **AND** one audit entry with action `ownership_handover` names `alice` and `bob`
- **AND** `alice` is notified
- @e2e exclude {asserted at the service, which is the only path that writes an owner}

#### Scenario: somebody who may not edit cannot take the record

- **GIVEN** a record owned by `alice` that `mallory` may not edit
- **WHEN** `mallory` claims ownership
- **THEN** the request is refused with HTTP 403
- **AND** the owner is unchanged and no audit entry is written
- @e2e exclude {refusal asserted at the service, including that nothing was written}

#### Scenario: taking a record you already own changes nothing

- **WHEN** the owner claims their own record
- **THEN** the response reports no change
- **AND** no audit entry and no notification are produced
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Rbac\ObjectOwnershipServiceTest::testTakingARecordYouAlreadyOwnWritesNothing

### Requirement: An owner is reassigned across many records in one action, and each is logged (REQ-OWN-005)

An administrator SHALL be able to assign one record, or many records in one
request, to a named owner. The named owner SHALL exist. One audit entry SHALL be
written PER RECORD. A record that cannot be moved SHALL be reported without
stopping the rest.

#### Scenario: an administrator reassigns a departing colleague's records

- **WHEN** an administrator reassigns three records to `carol` in one request
- **THEN** all three change hands
- **AND** three audit entries are written, one per record
- @e2e exclude {bulk path asserted at the service, where the per-record count is observable}

#### Scenario: a record that cannot be resolved does not lose the batch

- **WHEN** one of the named records does not exist
- **THEN** it is reported in `failed` and the others still change hands
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Rbac\ObjectOwnershipServiceTest::testOneFailureDoesNotLoseTheRestOfTheBatch

#### Scenario: an ordinary caller cannot give a record away

- **WHEN** a non-administrator assigns a record to another user
- **THEN** the request is refused with HTTP 403
- @e2e exclude {refusal asserted at the service, including that nothing was written}

### Requirement: An owner change carries to child records (REQ-OWN-006)

A handover MAY carry to the record's children, where a child is a record that
references it. A child SHALL be moved only when its owner is the previous owner of
the parent. The cascade SHALL be off unless the request asks for it, and SHALL
terminate on a cyclic relation graph.

#### Scenario: a child that shared the owner moves with the parent

- **GIVEN** a record owned by `alice` with a child record also owned by `alice`
- **WHEN** the record is reassigned to `carol` with the cascade asked for
- **THEN** both records are owned by `carol`
- **AND** each has its own audit entry
- @e2e exclude {cascade asserted at the service against the relation lookup}

#### Scenario: a child somebody else owns is left alone

- **GIVEN** a record owned by `alice` with a child record owned by `dave`
- **WHEN** the record is reassigned with the cascade asked for
- **THEN** the child is untouched
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Rbac\ObjectOwnershipServiceTest::testAChildOwnedBySomebodyElseIsLeftAlone

#### Scenario: the cascade is off unless asked for

- **WHEN** a handover is requested without the cascade
- **THEN** no child is read and none is moved
- @e2e exclude covered by tests/Unit/Service/Rbac/ObjectOwnershipServiceTest.php::testTheCascadeIsOffUnlessAskedFor (phpunit)

### Requirement: A group can hold the special right to manage a record's grants without owning the record (REQ-OWN-007)

An organisation's authorization block SHALL carry a special right `grant_manage`
beside its other special rights. A caller in a group that holds it on a record
MUST be able to list the record's grants, add a grant, revoke a grant and name
or remove the record's owning group, on a record the caller does not own.

The right MUST be read from the organisation the record belongs to. A record
that names no organisation MUST be read against the instance's default
organisation.

An entry under the right is either a group id, which holds the right on every
record of the organisation, or an object naming a `group` and narrowing it with
a `register` and a list of `schemas`, each named by slug, uuid or id. A narrowed
entry MUST hold only on records of the register and schemas it names.

The right MUST NOT open anything else. A holder MUST NOT thereby read or change
the record's contents, change its scope, create a public link or send an e-mail
invitation. A holder admitted by the special right alone MUST NOT add a grant
for its own account or for a group it is in, and MUST NOT name a group it is in
as the owning group.

Reading the right MUST fail closed: an organisation, register or schema that
cannot be loaded, a value that is not a list, an entry of neither shape, and the
wildcard `*` admit nobody.

Every grant, every revoke and every change of the owning group on a record MUST
write an audit-trail entry on the hash-chained trail, of its own typed action
(`grant_added`, `grant_revoked`, `owner_group_changed`): who acted (the caller),
the record, the principal and permissions of the grant (or the owning group
before and after), and whether the caller was admitted as owner or as holder of
the right. A refused request writes none. Failing to write the entry MUST be
logged at error level and MUST NOT undo the change that was stored.

#### Scenario: A service account writes a grant on a record it does not own
- **GIVEN** a private record owned by a handler, of schema `private-note` in register `records`
- **AND** the record's organisation lists `{"group": "records-service", "register": "records", "schemas": ["private-note"]}` under `grant_manage`
- **WHEN** a caller in group `records-service` adds a read grant for user `reviewer`
- **THEN** the grant is stored, in the name of the account that owns the record's folder, and its audit row names the caller as the one who acted

A holder is not admitted to the record, so its own read of a private record
cannot be the ceiling of its grant: that read is what the grant opens for
somebody else. A grant made by a holder admitted by the special right alone
MUST carry no more than the schema's rules give the holder, asked without the
record (read opens read; update opens update and create; delete opens delete;
no read, no grant). The holder MUST NOT get a view of the record's folder to
make it: the share is made in the name of the account that owns the folder.
- @e2e exclude no screen: the special right serves a service account through the sharing API, and its holder is not admitted to the record, so no page of theirs shows it; asserted by GrantManageSpecialRightTest::testAHolderWritesListsAndRevokesAGrantOnARecordItDoesNotOwn and ::testAHolderIsAnsweredCreatedThroughTheController

#### Scenario: A holder may grant what the schema's rules give it, on a private record it cannot read
- **GIVEN** the same entry, and schema `private-note`'s rules give `records-service` read and update
- **WHEN** a caller in group `records-service` adds a read-and-update grant for user `reviewer` on a private record it is not otherwise admitted to
- **THEN** the grant is stored and the caller is given no share of the record's folder
- @e2e exclude no screen: the special right serves a service account through the sharing API, and its holder is not admitted to the record, so no page of theirs shows it; asserted by GrantManageSpecialRightTest::testAHolderMayGrantWhatTheSchemasRulesGiveItOnAPrivateRecordItCannotRead and ::testTheRightOpensNeitherTheScopeNorALinkNorAnInvitation

#### Scenario: A holder's grant cannot carry more than the schema's rules give it
- **GIVEN** the same entry, and schema `private-note`'s rules give `records-service` no delete
- **WHEN** a caller in group `records-service` adds a grant carrying delete
- **THEN** the request is refused and nothing is written
- @e2e exclude no screen: the special right serves a service account through the sharing API, and its holder is not admitted to the record, so no page of theirs shows it; asserted by GrantManageSpecialRightTest::testAHoldersGrantCannotCarryAVerbTheSchemasRulesDoNotGiveIt and ::testWithoutACeilingAHolderGrantIsRefused

#### Scenario: The right does not reach a schema it does not name
- **GIVEN** the same entry
- **WHEN** the caller adds a grant on a record of schema `case`
- **THEN** the request is refused
- @e2e exclude no screen: the special right serves a service account through the sharing API, and its holder is not admitted to the record, so no page of theirs shows it; asserted by GrantManageSpecialRightTest::testTheRightDoesNotReachARecordOfASchemaItDoesNotName

#### Scenario: A caller without the right is refused
- **GIVEN** a caller who is not the owner, not in the owning group, not an administrator and in no group that holds `grant_manage`
- **WHEN** the caller lists, adds or revokes a grant through the sharing API
- **THEN** each answer is HTTP 403 and nothing is written
- @e2e exclude no screen: the special right serves a service account through the sharing API, and its holder is not admitted to the record, so no page of theirs shows it; asserted by GrantManageSpecialRightTest::testANonHolderIsRefusedWithAForbiddenStatus and ::testARefusedGrantLeavesNoAuditRow

#### Scenario: A grant and its revoke are on the trail
- **GIVEN** the holder of the right adds a read grant for user `reviewer` and then revokes it
- **THEN** a `grant_added` and a `grant_revoked` entry name the record, `reviewer` and `admittedAs: special-right`
- @e2e exclude no screen: the special right serves a service account through the sharing API, and its holder is not admitted to the record, so no page of theirs shows it; asserted by GrantManageSpecialRightTest::testEveryGrantAndRevokeLeavesAnAuditRowNamingHowTheCallerWasAdmitted

#### Scenario: A holder cannot let itself in
- **WHEN** a holder adds a grant for its own account, or for a group it is in, or names a group it is in as the owning group
- **THEN** the request is refused and nothing is written
- @e2e exclude no screen: the special right serves a service account through the sharing API, and its holder is not admitted to the record, so no page of theirs shows it; asserted by GrantManageSpecialRightTest::testAHolderMayNotGrantToItself and ::testAHolderMayNotNameItsOwnGroupAsTheOwner, and GrantManageGuardGoldenTest::testLetsItselfInPinsEveryOutcome

#### Scenario: A holder is not admitted to the record
- **GIVEN** a holder with no grant on the record and no rule that admits it
- **WHEN** the holder reads or changes the record
- **THEN** the record's own rules decide, and the special right is not consulted
- @e2e exclude no screen: the special right serves a service account through the sharing API, and its holder is not admitted to the record, so no page of theirs shows it; asserted by GrantManageSpecialRightTest::testAHolderIsNotAdmittedToTheRecordItself and ::testTheReadSideDoesNotKnowTheSpecialRight

#### Scenario: An owner and an administrator are unaffected
- **WHEN** the record's owner or an administrator manages its grants
- **THEN** it works as before, including a grant to themselves
- @e2e exclude a grant by the owner or an administrator is a sharing-API outcome with no screen of its own; asserted by phpunit:Service\Rbac\GrantManageSpecialRightTest::testTheOwnerAndAnAdministratorManageGrantsAsBefore (an owner and an administrator outside the special-right group each grant, including to themselves, and both shares are created)

### Requirement: Only an administrator or the organisation's owner decides who holds `grant_manage` (REQ-OWN-008)

A change to the list under `grant_manage` through the organisation API MUST be
refused with HTTP 403 unless the caller is an administrator or the owner of the
organisation. Replacing the authorization block with one that leaves the key
out counts as a change. A member MUST still be able to change the rest of the
block when the list under `grant_manage` is sent unchanged.

Code shipped with an app MAY give a group the right in process. One entry is
kept per group: giving it again replaces the group's entry.

#### Scenario: A member adds their own group
- **GIVEN** a member of the organisation who is neither its owner nor an administrator
- **WHEN** they send an authorization block that adds a group to `grant_manage`
- **THEN** the answer is HTTP 403 and the stored list is unchanged
- @e2e exclude no screen: the Special rights tab is read-only for a member (EditOrganisation canChangeSpecialRights), so the refused write can only be sent over the API; asserted by OrganisationGrantManageGuardTest::testAMemberMayNotChangeWhoHoldsTheRight and OrganisationSpecialRightsEditTest::testAMemberIsRefusedWith403

#### Scenario: A member drops the key
- **WHEN** the same member sends an authorization block without `grant_manage` while the stored list is not empty
- **THEN** the answer is HTTP 403 and the stored list is unchanged
- @e2e exclude no screen: the Special rights tab is read-only for a member (EditOrganisation canChangeSpecialRights), so the refused write can only be sent over the API; asserted by OrganisationGrantManageGuardTest::testAMemberMayNotChangeWhoHoldsTheRight and ::testARefusedChangeRecordsNothing

#### Scenario: A change of the list is on the trail
- **WHEN** an administrator or the owner changes the list under `grant_manage`
- **THEN** a `settings.updated` entry names the organisation, the list before and the list after, and the acting user
- **AND** a save that leaves the list as it was writes none
- @e2e exclude covered by tests/Unit/Controller/OrganisationGrantManageGuardTest.php::testAChangeOfWhoHoldsTheRightIsRecordedOnTheTrail, tests/Unit/Service/Rbac/GrantChangeAuditorTest.php::testAChangeOfTheSpecialRightListIsASettingsChangeOnTheSameChain and tests/Unit/Controller/OrganisationGrantManageGuardTest.php::testASaveThatLeavesTheListAloneRecordsNothing (phpunit)

#### Scenario: An app narrows what its service group holds
- **GIVEN** an organisation where group `records-service` holds the right on schema `old`
- **WHEN** the app gives the group the right on schemas `private-note` and `review`
- **THEN** the group has one entry, naming those two schemas
- @e2e exclude code shipped with an app, not reachable over HTTP or from a screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Rbac\OrganisationSpecialRightsTest::testGiveStoresOneEntryPerGroupAndKeepsTheOthers (the group's entry on schema old is replaced by one entry naming the two new schemas, and another group's entry stays)
