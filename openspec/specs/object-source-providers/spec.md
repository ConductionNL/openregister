# object-source-providers Specification

## Purpose
A schema's objects can be read live from a source outside OpenRegister, such as a CalDAV collection, through a read-only provider. The objects are built in memory and never copied into OpenRegister storage.

## Requirements

### Requirement: Pluggable object-source provider interface
The system SHALL define a read-only `ObjectSourceProvider` interface exposing `getId()`,
`isEnabled()`, `find(register, schema, id)`, `findAll(register, schema, query)`, and
`count(register, schema, query)`, returning `ObjectEntity` instances built in memory and never
persisted to OpenRegister storage. The interface MUST NOT expose create/update/delete operations.

#### Scenario: Provider returns a virtual object
- **GIVEN** a registered, enabled `ObjectSourceProvider` for a source holding one record
- **WHEN** `find(register, schema, id)` is called for that record
- **THEN** it returns an `ObjectEntity` carrying the record's data with `register`/`schema`/`@self` set
- **AND** no row is written to any OpenRegister magic table.
- @e2e exclude the provider contract has no screen of its own; asserted by phpunit:Service\ObjectSource\DbalObjectSourceProviderTest::testAFoundRecordIsAnObjectOfItsRegisterAndSchema (register, schema and @self set, no magic-table id) and phpunit:Service\Object\GetObjectFindGoldenTest::testFindRoutes (a sourced find asks the provider and never the magic table)

#### Scenario: Provider returns null for a missing record
- **GIVEN** a registered, enabled provider whose source does not hold record `x`
- **WHEN** `find(register, schema, 'x')` is called
- **THEN** it returns `null` (the read path translates this to a uniform 404).
- `@e2e exclude` Backend contract; unit-tested.

### Requirement: Object-source provider registry
The system SHALL provide an `ObjectSourceRegistry` that discovers providers via a dependency-injection
tag at bootstrap, keyed by `getId()`, and resolves a provider by id. Duplicate ids MUST follow a
first-wins policy in production and MUST throw in development.

#### Scenario: Resolve a registered provider by id
- **GIVEN** a provider tagged for discovery with `getId()` returning `caldav-vtodo`
- **WHEN** the registry is queried for `caldav-vtodo`
- **THEN** it returns that provider instance.
- `@e2e exclude` Backend registry; unit-tested.

#### Scenario: Duplicate id throws in development
- **GIVEN** two providers both returning the same `getId()`
- **WHEN** the registry is built in a development environment
- **THEN** it throws, surfacing the collision.
- `@e2e exclude` Backend registry; unit-tested.

### Requirement: x-openregister-object-source schema key
The system SHALL accept an `x-openregister-object-source` key on a schema declaring `{ provider,
readOnly, config }`, where `provider` is a non-empty string naming a registered provider. A schema
carrying this key SHALL have its objects served by the named provider instead of the magic table.

#### Scenario: Schema with an object source validates
- **GIVEN** a schema declaring `x-openregister-object-source` with `provider: caldav-vtodo`
- **WHEN** the schema is validated
- **THEN** validation passes and the parsed source is exposed via the schema entity.
- `@e2e exclude` Backend schema validation; unit-tested.

### Requirement: Read path delegates to the provider when an object source is present
For a schema declaring `x-openregister-object-source`, the system SHALL delegate
`find`/`findAll`/`count` to the named provider when it is enabled, and SHALL NOT read from the magic
table. For a schema WITHOUT the key, the system SHALL read from the magic table exactly as before
(no behavioural change). If the named provider is missing or disabled, the read SHALL return an
empty result and log a warning rather than erroring or falling back to the database.

#### Scenario: Sourced schema reads from the provider, not the database
- **GIVEN** a schema bound to an enabled `caldav-vtodo` provider
- **WHEN** `ObjectService::findAll()` is called for that schema
- **THEN** the results come from the provider
- **AND** the magic table for that schema is not queried.
- `@e2e exclude` Backend read-path delegation; integration-tested.

#### Scenario: Non-sourced schema is unaffected
- **GIVEN** an ordinary schema with no `x-openregister-object-source`
- **WHEN** its objects are read
- **THEN** the read goes through MagicMapper exactly as before this change.
- @e2e exclude a routing rule with no screen of its own; asserted by phpunit:Service\Object\GetObjectFindGoldenTest::testFindRoutes (a schema without an object source is read from the magic table)

#### Scenario: Missing provider degrades to empty, not error
- **GIVEN** a schema referencing an object-source provider id that is not registered
- **WHEN** its objects are read
- **THEN** an empty result is returned and a warning is logged (no 500, no DB read).
- `@e2e exclude` Backend degradation; unit-tested.

### Requirement: Object-source reads enforce RBAC and fail closed
Provider-served reads SHALL apply the schema's object-level read authorization for the acting user
and SHALL return a uniform 404 (or omit the object from a list) when the object is absent or access
is denied, without distinguishing the two.

#### Scenario: Denied access is indistinguishable from absent
- **GIVEN** a virtual object the acting user is not authorized to read
- **WHEN** `find` is called for it
- **THEN** the response is a 404 identical to the response for a non-existent id.
- `@e2e exclude` Backend authorization/anti-oracle; unit-tested.

### Requirement: Writes to a sourced schema are rejected
The system SHALL reject create/update/delete on a schema declaring `x-openregister-object-source`
with a clear error before any persistence, keeping the external source authoritative.

#### Scenario: Saving a virtual-sourced object is rejected
- **GIVEN** a schema bound to a read-only object-source provider
- **WHEN** `ObjectService::saveObject()` is called for that schema
- **THEN** it throws a clear read-only-projection error and writes nothing.
- `@e2e exclude` Backend write-guard; unit-tested.

### Requirement: CalDAV-VTODO reference object-source provider
The system SHALL provide a `caldav-vtodo` `ObjectSourceProvider` that reads VTODOs from the acting
user's calendars and maps VTODO properties (`SUMMARY`, `DESCRIPTION`, `ATTENDEE`, `DUE`, `STATUS`,
and `X-OPENREGISTER-*` link properties) onto the schema's fields, returning them as virtual objects.
It SHALL report `isEnabled()` based on Tasks/Calendar availability and SHALL never write to OR
storage.

#### Scenario: VTODOs surface as virtual objects
- **GIVEN** the acting user has VTODOs in a calendar selected by the provider config
- **WHEN** `findAll()` runs for a schema bound to `caldav-vtodo`
- **THEN** each VTODO appears as a virtual object with title/assignee/dueDate/status mapped from the VTODO.
- @e2e exclude a provider read with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectSource\CalDavVtodoObjectSourceProviderTest::testFindAllMapsVtodos (title, status and dueDate mapped from the VTODO, the uid as uuid) and ::testNonCoreFieldsRoundTrip (the assignee read back from the VTODO)

#### Scenario: Provider disabled when Tasks/Calendar absent
- **GIVEN** the Calendar/Tasks capability is unavailable
- **WHEN** `isEnabled()` is checked
- **THEN** it returns false and reads of a bound schema degrade to empty + warning.
- `@e2e exclude` Backend capability gating; unit-tested.

### Requirement: A person's own notes on objects as a read-only source
The system SHALL provide a `notes-source` `ObjectSourceProvider`, bound to the `nc-note` schema of
the app-gated `notes` register (application `comments`), that lists the acting user's OWN notes on
OpenRegister objects (Nextcloud comments with objectType `openregister`, actor the acting user,
verb `comment`), newest first, capped at 200. Each note is a virtual object with `id` (comment id),
`message`, `objectId`, `objectTitle`, `registerId`, `schemaId` and `created` (ISO-8601), so a
dashboard can show a person's notes back. It SHALL never write, and SHALL read nobody else's notes.

#### Scenario: A note put on a case from a mail shows in the writer's notes
- **GIVEN** a user wrote a note on a case (for example from the Mail sidebar's connected item)
- **WHEN** `findAll()` runs for `notes/nc-note` as that user
- **THEN** the note appears first, with its text and the case's title as `objectTitle`.

#### Scenario: Another person's notes are absent
- **GIVEN** a colleague wrote notes on the same case
- **WHEN** `findAll()` runs for `notes/nc-note` as the first user
- **THEN** only the first user's own notes are returned; nobody signed in reads an empty list.
- `@e2e exclude` Backend scoping; unit-tested.

### Requirement: A generic HTTP object-source provider maps a configured source

The system SHALL ship an object-source provider `openconnector-http` that
reads a schema's objects from a named OpenConnector source through the
integration router, mapping the response with a declared mapping in
`x-openregister-object-source.config`, answering `find()` by key and
`findAll()` by the declared query parameters, read-only, RBAC-scoped and
degrading to an explained empty result when the source is unavailable.

#### Scenario: a BAG address is served as an object

- **GIVEN** the seeded `bag-adres` schema bound to a configured BAG source
- **WHEN** `GET /api/objects/{register}/bag-adres/0363200000006110` is called
- **THEN** the mapped address is returned as a non-persisted object
- @e2e exclude a provider read with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectSource\OpenConnectorHttpProviderTest::testFindAsksTheSourceByKeyAndServesTheRecord (the BAG source is asked for /adressen/0363200000006110 and the record is served under that key, read-only) and ::testADeclaredMappingShapesTheRecord (the declared bag-adres mapping shapes it)

#### Scenario: a missing source degrades

- **GIVEN** the same schema and no configured source
- **WHEN** the object is requested
- **THEN** the response is an explained unavailable result, not a 500
- @e2e exclude {an answer shape with no screen of its own; asserted by phpunit:Service\Integration\ExternalRegisterLookupTest::testAStateThatChangesWhenSomebodyActsIsNotCached (bag-adres with no configured source answers state not-configured, uncached) and phpunit:Controller\ExternalRegisterControllerTest::testAnAnswerIsA200CachedForItsState (every lookup state is answered 200 with its explanation, never a 500)}

### Requirement: An external register record renders on another object

The system SHALL offer an `external-register` leaf with `widget` and `tab`
surfaces whose placement names a sourced schema, the host property holding
the key and the fields to display. The surface SHALL read the record
through the object source read path, SHALL show when and from where it was
fetched, SHALL offer a refresh, SHALL never copy the record into the host
object, and SHALL render an explained empty state when the provider is
absent or the key is empty.

#### Scenario: a case shows its BAG address

- **GIVEN** a case with `address.identifier` set and a widget placement on `bag-adres` keyed by it
- **WHEN** a handler opens the case
- **THEN** the widget shows the address fields and the fetch time
- @e2e tests/e2e/ci/external-register-leaf.spec.ts

#### Scenario: an empty key shows nothing and explains

- **GIVEN** a case without `address.identifier`
- **WHEN** the widget renders
- **THEN** it shows an empty state naming the missing property
