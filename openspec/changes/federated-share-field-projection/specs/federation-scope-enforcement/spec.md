## ADDED Requirements

### Requirement: A share may name the fields it serves (REQ-FSE-006)

A federated share MAY carry `fields`, a list of the target schema's property
names. A share with a field list SHALL serve only those properties and the
object's identity (`@self` and `id`), on `GET /api/federation/{shareToken}/objects/{id}`
and on the collection path alike. A share without a field list SHALL serve every
property. Only a share with `permissions: read` MAY name fields; a share that may
write and names fields SHALL be refused with `400`. A field the target schema does
not define, and a field list on a `register`-scope share, SHALL be refused when the
share is made, naming the field. The field list applies before the share's
declaration of what crosses (REQ-PCF-002).

#### Scenario: A share with a field list serves only those fields

- **GIVEN** an accepted outgoing share with `scope: object`, `permissions: read` and `fields: ["title", "status"]`
- **WHEN** the peer calls `GET /api/federation/{token}/objects/{id}` for the granted object
- **THEN** the answer MUST hold `title`, `status` and the object's `@self` identity, and no other property
- @e2e exclude {no screen: only by a federation peer calling /api/federation/{token}/objects with a share token; asserted by FederatedShareVisibilityTest::testAShareThatNamesItsFieldsServesOnlyThose and ShareFieldsTest::testAShareWithAFieldListServesOnlyThoseFieldsAndItsIdentity}

#### Scenario: The field list applies to the collection path too

- **GIVEN** a share with `scope: schema` and `fields: ["title"]`
- **WHEN** the peer lists `/api/federation/{token}/objects`
- **THEN** every object in the list MUST carry only `title` and its `@self` identity
- @e2e exclude {no screen: the list and the single read both render through FederatedShareVisibility::rendered(); asserted by FederatedShareVisibilityTest::testAShareThatNamesItsFieldsServesOnlyThose}

#### Scenario: A share without a field list is unchanged

- **GIVEN** a share with no `fields`
- **WHEN** the peer reads an object
- **THEN** the whole object MUST be served
- @e2e exclude {no screen; asserted by ShareFieldsTest::testAShareWithoutAFieldListServesTheWholeObject and FederatedShareVisibilityTest::testASchemaShareSkipsTheCreatorFilter}

#### Scenario: A field list cannot be combined with writing

- **GIVEN** a request to create a share with `permissions: read-write` and a `fields` list
- **WHEN** the share is created
- **THEN** it MUST be refused with `400` and a message saying a field list needs a read-only share
- **AND** nothing MUST be stored
- @e2e exclude {no screen; asserted by FederationShareServiceTest::testAFieldListOnAWriteShareIsRefusedAndNotStored}

#### Scenario: A field the schema does not have is refused

- **GIVEN** a request to create a share whose `fields` names a property the target schema does not define
- **WHEN** the share is created
- **THEN** it MUST be refused, naming that field
- @e2e exclude {no screen; asserted by ShareGrantorTest::testAFieldTheSchemaDoesNotDefineIsRefusedByName and ShareGrantorTest::testARegisterShareCannotNameFields}
