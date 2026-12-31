# organisation-projection Specification

## Purpose
The organisation projection (`nc-organisation`) presents OpenRegister's organisations as objects on the `directory` register, so another record can `$ref` one. Reads are scoped to the caller; create and update go through the organisation lifecycle, delete is refused; an organisation an app has published is readable by anyone, with the identity facet only.

## Requirements

### Requirement: An organisation is addressable as an object (REQ-ORP-101)

An organisation MUST be readable through the object API as a virtual object on
the `directory` register, so a schema property can reference it with a `$ref`.

The object's id MUST be the organisation uuid, so a reference stored before this
change keeps naming the same record.

`find()` MUST resolve through a merge chain, so a reference stored before a
merge resolves to the surviving organisation rather than to a row that owns
nothing.

The projection MUST support create and update, and MUST refuse delete. It was
read-only, on the reasoning that a write path would be a second way to mutate a
tenant that bypasses the organisation lifecycle. That reasoning holds; the
conclusion did not. A read-only projection cannot replace the leaf-app
`organization` schemas it exists to retire, because the apps that declared them
create organisations. So the write path exists and goes THROUGH the lifecycle
rather than around it (REQ-ORP-104).

#### Scenario: An organisation is readable as an object

- **WHEN** the `nc-organisation` schema is listed by an authorised caller
- **THEN** each organisation they may see is returned as an object whose id is
  its uuid.
- @e2e exclude an object-source projection with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectSource\OrganisationObjectSourceProviderTest::testTheUuidIsTheObjectId (seen red with the numeric id projected), an anonymous caller seeing nothing by ::testAnAnonymousCallerSeesNothing

#### Scenario: A reference to a merged organisation still resolves

- **GIVEN** an organisation that was merged into another
- **WHEN** it is fetched by its own uuid
- **THEN** the surviving organisation is returned.
- @e2e exclude covered by tests/Unit/Service/ObjectSource/OrganisationProjectionScenarioTest.php::testAReferenceToAMergedOrganisationStillResolves and tests/Unit/Db/OrganisationMapperBehaviourTest.php::testFindByUuidFollowingMergeLoadsTheSuccessor (phpunit)

### Requirement: The projection carries the identity facet only (REQ-ORP-102)

The projection MUST carry name, description, summary, the legal identifiers
(OIN, TOOI, RSIN, KVK, PKI), image, type and registration status.

It MUST NOT carry quota, users, groups or authorization. Those are tenancy
administration, and this schema exists so another record can reference an
organisation rather than configure one.

An empty field MUST be omitted rather than emitted as null, so a consumer can
distinguish "this organisation has no OIN" from "this projection does not carry
OINs".

A merged-away organisation MUST NOT be listed: it owns nothing, and offering it
invites a reference to a record that is not a usable target.

#### Scenario: Tenancy administration is absent

- **WHEN** an organisation is projected
- **THEN** the object carries no quota, users, groups or authorization.
- @e2e exclude an object-source projection with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectSource\OrganisationObjectSourceProviderTest::testTenancyAdministrationIsNotProjected (seen red with the users projected)

#### Scenario: An organisation with no OIN omits the key

- **GIVEN** an organisation carrying no OIN
- **WHEN** it is projected
- **THEN** the object has no `oin` key at all.
- @e2e exclude covered by tests/Unit/Service/ObjectSource/OrganisationObjectSourceProviderTest.php::testEmptyFieldsAreOmittedRatherThanNulled (phpunit)

### Requirement: The projection is not an enumeration oracle (REQ-ORP-103)

Reads MUST be scoped to the acting user: an admin sees every organisation,
anyone else sees only the organisations they belong to.

An organisation that is absent and one the caller may not read MUST be
indistinguishable, so the projection cannot be used to discover which tenants
exist on an instance.

An anonymous caller MUST see nothing, except an organisation an app has published
(REQ-ORP-108).

#### Scenario: An anonymous caller sees no organisations

- **WHEN** an unauthenticated caller lists the schema
- **THEN** the response is empty rather than an error, and reveals no
  organisation.
- @e2e exclude no screen: the objects page needs a signed-in user, so an anonymous listing is an API call only; asserted by OrganisationObjectSourceProviderTest::testAnAnonymousCallerSeesNothing

#### Scenario: A denied organisation is reported as absent

- **GIVEN** an organisation the acting user does not belong to
- **WHEN** they fetch it by uuid
- **THEN** the result is null, the same as for a uuid that does not exist.
- @e2e exclude covered by tests/Unit/Service/ObjectSource/OrganisationProjectionScenarioTest.php::testADeniedOrganisationIsReportedAsAbsent (phpunit)

### Requirement: An organisation can be created through the projection (REQ-ORP-104)

Creating an object on the `nc-organisation` schema MUST create an organisation
through the organisation lifecycle, not through the mapper, so that slug
generation, owner assignment, the admin-user membership and the admin-group RBAC
grant all happen as they do for an organisation created anywhere else.

A create without an acting user MUST be refused. A create without a name MUST be
refused rather than defaulted: the slug is derived from the name, so an empty
name would produce a tenant whose slug the next create collides with.

The `nc-organisation` schema MUST carry `x-openregister-object-source.readOnly:
false`, and no other virtual schema may. The save dispatch reads that annotation
before it will delegate a write, so a provider that implements the write
interface while its schema still says `readOnly: true` refuses every write with
nothing naming the annotation as the reason.

That annotation MUST be reconciled on an EXISTING schema, not only set on a new
one. The seed returns early when the schema is found, so an instance that
already seeded `nc-organisation` would otherwise keep the `readOnly: true` it was
created with, and the capability would reach fresh installs only.

#### Scenario: A create goes through the lifecycle

- **WHEN** an object is created on `nc-organisation` with a name
- **THEN** an organisation exists carrying that name, a generated slug, the
  acting user as owner, and the admin-group RBAC grant.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\ObjectSource\OrganisationObjectSourceWriteTest::testACreateGoesThroughTheLifecycle

#### Scenario: A create without a name is refused

- **WHEN** an object is created on `nc-organisation` with no name, or an empty one
- **THEN** the create is refused.
- @e2e exclude covered by tests/Unit/Service/ObjectSource/OrganisationObjectSourceWriteTest.php::testACreateWithoutANameIsRefused (phpunit)

#### Scenario: An already-seeded schema is flipped, not skipped

- **GIVEN** an instance whose `nc-organisation` schema carries `readOnly: true`
- **WHEN** the directory-schema seed runs
- **THEN** the schema carries `readOnly: false`.
- @e2e exclude a repair step run on upgrade, no screen; asserted by SeedDirectoryVirtualSchemasTest::testAnAlreadySeededOrganisationSchemaIsFlippedToWritable

### Requirement: Only an organisation's administrator may write it (REQ-ORP-105)

Membership is enough to READ the projection. Writing MUST require that the
acting user administers the organisation, which is the instance admin or the
organisation's owner, decided by the same check the rest of the app uses so the
projection and the app cannot disagree about who administers an organisation.

A write on an organisation the acting user does not administer MUST be refused
with the same response as a write on one that does not exist, so the projection
stays unusable as an enumeration oracle. The distinction MUST be logged, because
an administrator reading the log needs it.

A write MUST NOT follow a merge chain, even though a read does. Following one
would silently edit the surviving organisation while the caller believes it is
editing the record it addressed. A write on a merged-away organisation MUST be
refused.

#### Scenario: A member who is not the owner cannot write

- **GIVEN** an organisation the acting user belongs to but does not own
- **WHEN** they update it through the projection
- **THEN** the write is refused.
- @e2e exclude a write refusal of the object source, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectSource\OrganisationObjectSourceWriteTest::testAMemberWhoIsNotTheAdministratorCannotWrite

#### Scenario: A write on a merged-away organisation is refused

- **GIVEN** an organisation that was merged into another
- **WHEN** it is updated by its own uuid
- **THEN** the write is refused rather than applied to the survivor.
- @e2e exclude covered by tests/Unit/Service/ObjectSource/OrganisationObjectSourceWriteTest.php::testAWriteOnAMergedAwayOrganisationIsRefused (phpunit)

### Requirement: An organisation cannot be deleted through the projection (REQ-ORP-106)

Deleting an object on `nc-organisation` MUST be refused, always.

An organisation is the tenant boundary: every object, register and schema on the
instance is scoped to one. Deleting it through the object API would orphan all
of that, from a caller that believes it is removing a reference record. Merging
is the operation that exists for retiring an organisation, and it keeps every
stored reference pointing at a record that still owns something.

The refusal MUST come from the provider, not from an accident of routing. Over
HTTP today a delete on any virtual schema is refused EARLIER, by
`ObjectsController::destroy()` resolving the uuid through `MagicMapper` and
answering 404 when the register/schema table does not exist, so `remove()` is
never reached and the message never surfaces. That is a pre-existing gap in the
virtual-schema delete path, shared with every read-only projection, and it is
not what this requirement rests on: it would stop refusing the moment that
lookup learns about virtual objects.

#### Scenario: A delete is refused

- **WHEN** the provider is asked to remove an organisation
- **THEN** the delete is refused, and the refusal names merging as the operation
  that retires an organisation.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ObjectSource\OrganisationObjectSourceWriteTest::testDeleteIsRefusedAndPointsAtMerging

#### Scenario: A delete over HTTP does not remove the organisation

- **WHEN** an object is deleted on `nc-organisation` through the object API
- **THEN** the organisation still exists afterwards.
- @e2e exclude covered by tests/Unit/Service/ObjectSource/OrganisationProjectionScenarioTest.php::testADeleteOverHttpDoesNotRemoveTheOrganisation and tests/Unit/Service/ObjectServiceDeleteOnObjectSourceTest.php::testTheOrganisationProjectionAnswersWithItsOwnRefusal (phpunit)

### Requirement: Only the identity facet is writable (REQ-ORP-107)

A write MUST apply only the projected identity properties. Quota, users, groups
and authorization are not projected and MUST NOT be reachable through a write,
which is the same boundary the read side draws.

A property outside the projection MUST be ignored rather than rejected. The
store already discards unprojected properties on the way in, so rejecting here
would fail a request over a field the caller cannot see in the first place.

#### Scenario: An unprojected property is ignored

- **WHEN** an organisation is updated with a `quota` property
- **THEN** the update succeeds and the organisation's quota is unchanged.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ObjectSource\OrganisationObjectSourceWriteTest::testAnUnprojectedPropertyIsIgnoredRatherThanWritten

### Requirement: An organisation an app has published is readable by anyone (REQ-ORP-108)

Before the projection refuses a read, it MUST ask the apps, through
`OrganisationPublicationRequestedEvent`, whether they have published the
organisation. An organisation a listener published MUST be readable by any
caller, signed in or not, with the identity facet only (REQ-ORP-102) and without
write rights.

A listener MUST only be able to publish. An answer for a uuid the question did
not ask about MUST be ignored. No listener, a listener that throws, or a failed
read of the published rows MUST publish nothing, so the projection answers as it
did without this requirement.

A listing MUST hold, for an anonymous caller, only the published organisations,
with search, limit and offset applied; for a signed-in non-administrator, their
own organisations plus the published ones, each once. An administrator's listing
is unchanged.

#### Scenario: A visitor reads a published organisation

- **GIVEN** an app that publishes organisation A
- **WHEN** an anonymous caller reads A through the projection
- **THEN** A's identity facet is returned, with update and manage false.
- @e2e exclude needs an app that publishes organisations and an anonymous reader, and OpenRegister has no anonymous page; asserted by OrganisationPublicReadTest::testAnAnonymousCallerReadsAPublishedOrganisation

#### Scenario: An unpublished organisation stays hidden

- **GIVEN** no app publishes organisation B
- **WHEN** an anonymous caller or a signed-in non-member reads B
- **THEN** nothing is returned, the same as for an absent organisation.
- @e2e exclude the anonymous half has no OpenRegister page (the signed-in non-member half is tests/e2e/ci/organisation-projection-stranger.spec.ts); asserted by OrganisationPublicReadTest::testAnUnpublishedOrganisationStaysHidden

#### Scenario: A failing listener publishes nothing

- **GIVEN** the only listener throws
- **WHEN** an anonymous caller reads or lists organisations
- **THEN** nothing is returned.
- @e2e exclude a throwing publication listener cannot be installed from a browser; asserted by OrganisationPublicReadTest::testNoDispatcherOrAFailingListenerPublishesNothing and OrganisationPublicationDirectTest::testPublishedOrganisationsFailsClosedOnAFailingQuestion

#### Scenario: A detail answer cannot be widened

- **GIVEN** a detail read of organisation A
- **WHEN** a listener publishes organisation B in its answer
- **THEN** B is not published by that answer.
- @e2e exclude needs a listener that answers outside its candidates, which no app ships; asserted by OrganisationPublicReadTest::testAnAnswerOutsideTheCandidatesIsIgnored
