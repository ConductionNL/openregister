---
status: done
retrofit_extensions:
  - REQ-001
---

# Linked Entity Types

## Purpose


Unified system for linking Nextcloud entities (mail, contacts, calendar events, notes, todos, Talk conversations, Deck cards) to OpenRegister objects and entities. Provides schema-level `configuration.linkedTypes` declarations, Nc\* property types for typed field-level references, lean `_` metadata columns on both magic and entity tables, a generic API for ad-hoc linking and reverse lookups, read-time enrichment via `_extend`, and sidebar injection based on linkedTypes.

**Standards**: JSON Schema (custom type extensions), Nextcloud Mail/CardDAV/CalDAV/Talk/Deck APIs
**Cross-references**: [object-interactions](../object-interactions/spec.md), [schema-hooks](../schema-hooks/spec.md) (workflow hooks — separate concern)

## Requirements

### Requirement: Schema linkedTypes Configuration
Schemas MUST support a `linkedTypes` property in the `configuration` JSON field. The value MUST be an array of strings representing Nextcloud entity types that objects of this schema can link to. Valid values: `"files"`, `"mail"`, `"contacts"`, `"notes"`, `"todos"`, `"calendar"`, `"talk"`, `"deck"`. The `Schema::validateConfigurationArray()` method MUST validate `linkedTypes` as an array of strings matching the allowed values.

#### Scenario: Schema stores linkedTypes configuration
@e2e exclude a storage rule (configuration.linkedTypes persisted on a Schema entity) with no screen of its own; asserted by PHPUnit
- **GIVEN** a Schema entity
- **WHEN** the `configuration` is set to `{"linkedTypes": ["mail", "contacts", "files"]}`
- **THEN** the configuration MUST be accepted and persisted
- **AND** `getConfiguration()['linkedTypes']` MUST return `["mail", "contacts", "files"]`

#### Scenario: Invalid linkedType value rejected
@e2e exclude a validation rule (Schema::validateConfigurationArray() rejecting an unknown linkedType) with no screen of its own; no screen exists yet for editing linkedTypes; asserted by PHPUnit
- **GIVEN** a Schema entity
- **WHEN** the `configuration` is set to `{"linkedTypes": ["mail", "invalid-type"]}`
- **THEN** validation MUST reject the configuration with an error identifying `"invalid-type"` as not a valid linked type

#### Scenario: linkedTypes defaults to empty array
@e2e exclude a PHP default (Schema::getConfiguration() giving linkedTypes [] when absent) with no screen of its own; asserted by PHPUnit
- **GIVEN** a Schema entity with no `linkedTypes` in configuration
- **WHEN** `getConfiguration()` is called
- **THEN** `linkedTypes` MUST default to an empty array `[]`

#### Scenario: linkedTypes returned in API response
@e2e exclude an HTTP contract (configuration.linkedTypes in GET /api/schemas/{id}) with no screen of its own; asserted by Newman
- **GIVEN** a Schema with `linkedTypes: ["mail", "contacts"]`
- **WHEN** a GET request is made to `/api/schemas/{id}`
- **THEN** the response MUST include `configuration.linkedTypes` as `["mail", "contacts"]`

### Requirement: Nc\* Property Types
The system MUST support the following custom property types in JSON Schema definitions: `NcFile`, `NcMail`, `NcContact`, `NcNote`, `NcTodo`, `NcCalendarEvent`, `NcTalk`, `NcDeck`. These MUST be added to `PropertyValidatorHandler::$validTypes`. Each type stores a reference envelope in the object's data.

#### Scenario: Schema property with NcMail type
@e2e exclude a storage rule (an NcMail envelope kept in _data and its id copied to the _mail column) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with property `relatedEmail` of type `NcMail`
- **WHEN** an object is created with `relatedEmail: { "type": "NcMail", "id": "1/6", "label": "RE: Aanvraag" }`
- **THEN** the value MUST be stored in the object's `_data` as the full reference envelope
- **AND** the `id` value `"1/6"` MUST be extracted and added to the object's `_mail` metadata column

#### Scenario: Array of Nc\* type
@e2e exclude a storage rule (array-of-NcContact ids copied to the _contacts column) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with property `contacts` of type `array` with `items.type: "NcContact"`
- **WHEN** an object is created with `contacts: [{"type": "NcContact", "id": "abc-123", "label": "Jan"}, {"type": "NcContact", "id": "def-456", "label": "Piet"}]`
- **THEN** both values MUST be stored in `_data`
- **AND** both IDs `["abc-123", "def-456"]` MUST be extracted and added to the `_contacts` metadata column

#### Scenario: Invalid Nc\* reference envelope rejected
@e2e exclude a validation rule (a non-envelope NcContact value rejected on object create) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with property `contact` of type `NcContact`
- **WHEN** an object is created with `contact: "just-a-string"` (not a valid envelope)
- **THEN** validation MUST reject the value with an error indicating the expected envelope format

#### Scenario: Nc\* reference envelope with optional fields
@e2e exclude a validation rule (an Nc* envelope without a label accepted) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with property `email` of type `NcMail`
- **WHEN** an object is created with `email: { "type": "NcMail", "id": "1/6" }` (no label)
- **THEN** the value MUST be accepted — `label` is optional

### Requirement: Metadata Columns on Magic Tables
For each linked type declared in a schema's `linkedTypes`, the corresponding magic table MUST have a `_` prefixed JSON column. Column names: `_mail`, `_contacts`, `_notes`, `_todos`, `_calendar`, `_talk`, `_deck`. Columns MUST be nullable JSON, storing arrays of string IDs (e.g., `["1/6", "1/12"]`). Columns MUST be indexed for reverse lookups.

#### Scenario: Magic table created with linked type columns
@e2e exclude a pure data rule (MagicMapper::buildTableColumnsFromSchema() adding only the declared _ columns) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `linkedTypes: ["mail", "contacts"]`
- **WHEN** the magic table is created or updated via `MagicMapper::buildTableColumnsFromSchema()`
- **THEN** the table MUST include `_mail` and `_contacts` columns as nullable JSON
- **AND** the table MUST NOT include `_notes`, `_todos`, `_calendar`, `_talk`, or `_deck` columns

#### Scenario: Schema without linkedTypes has no extra columns
@e2e exclude a pure data rule (no linked-type columns on a magic table without linkedTypes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with no `linkedTypes` in configuration
- **WHEN** the magic table is created
- **THEN** only the standard metadata columns (`_files`, `_relations`, etc.) MUST be present

#### Scenario: Adding a linkedType to existing schema adds column
@e2e exclude a migration rule (ALTER TABLE adding _contacts when linkedTypes grows) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `linkedTypes: ["mail"]` and an existing magic table with `_mail` column
- **WHEN** `linkedTypes` is updated to `["mail", "contacts"]`
- **THEN** `MagicMapper` MUST add the `_contacts` column to the existing table via ALTER TABLE

### Requirement: Metadata Columns on Entity Tables
Fixed entity tables (`oc_openregister_registers`, `oc_openregister_schemas`, `oc_openregister_organisations`) MUST have all linked type columns: `_mail`, `_contacts`, `_notes`, `_todos`, `_calendar`, `_talk`, `_deck`, `_files`. All columns MUST be nullable JSON storing arrays of string IDs. A database migration MUST add these columns.

#### Scenario: Entity table has linked type columns after migration
@e2e exclude a migration rule (linked-type JSON columns on oc_openregister_registers) with no screen of its own; asserted by PHPUnit
- **GIVEN** the migration has run
- **WHEN** the `oc_openregister_registers` table is inspected
- **THEN** it MUST have `_mail`, `_contacts`, `_notes`, `_todos`, `_calendar`, `_talk`, `_deck`, and `_files` columns
- **AND** all columns MUST be nullable JSON with DEFAULT NULL

#### Scenario: Existing entity data preserved after migration
@e2e exclude a migration rule (existing register rows kept, new columns NULL) with no screen of its own; asserted by PHPUnit
- **GIVEN** existing registers in `oc_openregister_registers`
- **WHEN** the migration adds the new columns
- **THEN** all existing data MUST be preserved
- **AND** all new columns MUST contain NULL for existing rows

### Requirement: SaveObject Pipeline Extraction
The SaveObject pipeline MUST include a `LinkedEntityPropertyHandler` that runs after property validation. For each property with an Nc\* type, the handler MUST extract the `id` field from the reference envelope and append it to the corresponding `_` metadata column on the object. Duplicate IDs MUST NOT be added.

#### Scenario: Nc\* property extraction on object create
@e2e exclude a storage rule (LinkedEntityPropertyHandler filling _mail on object create) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with property `email` of type `NcMail` and `linkedTypes: ["mail"]`
- **WHEN** an object is created with `email: { "type": "NcMail", "id": "1/6", "label": "RE: Test" }`
- **THEN** the `_mail` column MUST contain `["1/6"]`

#### Scenario: Multiple Nc\* properties of same type merged
@e2e exclude a storage rule (ids of several NcMail properties merged into _mail) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with properties `primaryEmail` (type `NcMail`) and `secondaryEmails` (type `array`, items `NcMail`)
- **WHEN** an object is created with `primaryEmail: { "type": "NcMail", "id": "1/6" }` and `secondaryEmails: [{ "type": "NcMail", "id": "1/12" }]`
- **THEN** the `_mail` column MUST contain `["1/6", "1/12"]`

#### Scenario: Ad-hoc links preserved during property extraction
- **GIVEN** an object with `_mail: ["1/3"]` (ad-hoc linked via sidebar) and a property `email` of type `NcMail`
- **WHEN** the object is updated with `email: { "type": "NcMail", "id": "1/6" }`
- **THEN** the `_mail` column MUST contain `["1/3", "1/6"]` — the ad-hoc link MUST be preserved

#### Scenario: Duplicate IDs not added
@e2e exclude a storage rule (no duplicate id appended to _mail on update) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `_mail: ["1/6"]` and property `email` of type `NcMail`
- **WHEN** the object is updated with `email: { "type": "NcMail", "id": "1/6" }`
- **THEN** the `_mail` column MUST still contain `["1/6"]` — no duplicate

### Requirement: Read-Time Enrichment via \_extend
The RenderObject pipeline MUST support enrichment of linked entity IDs via `_extend` parameters: `_extend[_mail]`, `_extend[_contacts]`, `_extend[_notes]`, `_extend[_todos]`, `_extend[_calendar]`, `_extend[_talk]`, `_extend[_deck]`. When requested, the enricher MUST resolve IDs into display objects from the source Nextcloud app.

#### Scenario: Extend mail IDs to full mail objects
@e2e exclude an HTTP contract (_extend[_mail]=1 resolving _mail ids to Mail app messages) with no screen of its own; asserted by Newman
- **GIVEN** an object with `_mail: ["1/6", "1/12"]`
- **WHEN** a GET request is made with `_extend[_mail]=1`
- **THEN** the response MUST include `_mail` as an array of enriched objects with at minimum `id`, `subject`, `sender`, `date` fields
- **AND** the enriched data MUST be fetched from the Nextcloud Mail app

#### Scenario: Extend contacts IDs to full contact objects
@e2e exclude an HTTP contract (_extend[_contacts]=1 resolving _contacts ids to contacts) with no screen of its own; asserted by Newman
- **GIVEN** an object with `_contacts: ["f47ac10b-58cc"]`
- **WHEN** a GET request is made with `_extend[_contacts]=1`
- **THEN** the response MUST include `_contacts` as an array of enriched objects with at minimum `id`, `name`, `email` fields

#### Scenario: Extend without \_extend returns raw IDs
@e2e exclude an HTTP contract (_mail returned as raw ids without _extend) with no screen of its own; asserted by Newman
- **GIVEN** an object with `_mail: ["1/6"]`
- **WHEN** a GET request is made without `_extend[_mail]`
- **THEN** the response MUST include `_mail` as `["1/6"]` — raw ID array, not enriched

#### Scenario: Enrichment gracefully handles missing source entities
@e2e exclude an HTTP contract (a Not found fallback for a missing message under _extend[_mail]=1) with no screen of its own; asserted by Newman
- **GIVEN** an object with `_mail: ["1/6", "1/999"]` where message 1/999 no longer exists
- **WHEN** a GET request is made with `_extend[_mail]=1`
- **THEN** the response MUST include the enriched object for `1/6` and a fallback object for `1/999` with `id: "1/999"` and `label: "Not found"`

### Requirement: Generic Metadata API for Ad-Hoc Linking
The system MUST provide a `LinkedEntityController` with generic endpoints for adding, removing, and reverse-looking-up linked entities on objects. The controller MUST validate that the entity type is in the schema's `linkedTypes` before allowing writes.

#### Scenario: Add ad-hoc mail link to object
@e2e exclude an HTTP contract (POST /api/objects/{id}/_linked/mail appending to _mail) with no screen of its own; asserted by Newman
- **GIVEN** an object with UUID `abc-123` in a schema with `linkedTypes: ["mail"]`
- **WHEN** a POST request is sent to `/api/objects/abc-123/_linked/mail` with body `{"id": "1/6"}`
- **THEN** `"1/6"` MUST be appended to the object's `_mail` column
- **AND** the response MUST return HTTP 200 with the updated `_mail` array

#### Scenario: Remove ad-hoc mail link from object
@e2e exclude an HTTP contract (DELETE /api/objects/{id}/_linked/mail/{ref} removing from _mail) with no screen of its own; asserted by Newman
- **GIVEN** an object with `_mail: ["1/6", "1/12"]`
- **WHEN** a DELETE request is sent to `/api/objects/abc-123/_linked/mail/1%2F6`
- **THEN** `"1/6"` MUST be removed from the `_mail` column
- **AND** the response MUST return HTTP 200 with the updated `_mail` array `["1/12"]`

#### Scenario: Add link to non-allowed type rejected
@e2e exclude an HTTP contract (400 on POST /api/objects/{id}/_linked/contacts outside linkedTypes) with no screen of its own; asserted by Newman
- **GIVEN** an object in a schema with `linkedTypes: ["mail"]` (no contacts)
- **WHEN** a POST request is sent to `/api/objects/abc-123/_linked/contacts` with body `{"id": "f47ac10b"}`
- **THEN** the response MUST return HTTP 400 with an error indicating `contacts` is not in the schema's `linkedTypes`

#### Scenario: Add duplicate link is idempotent
@e2e exclude an HTTP contract (200 and no duplicate on a repeated POST /api/objects/{id}/_linked/mail) with no screen of its own; asserted by Newman
- **GIVEN** an object with `_mail: ["1/6"]`
- **WHEN** a POST request is sent to `/api/objects/abc-123/_linked/mail` with body `{"id": "1/6"}`
- **THEN** the `_mail` column MUST remain `["1/6"]`
- **AND** the response MUST return HTTP 200 (not an error)

#### Scenario: Add link to entity (register/schema)
@e2e exclude an HTTP contract (POST /api/registers/{id}/_linked/mail appending to the register _mail column) with no screen of its own; asserted by Newman
- **GIVEN** a register with UUID `reg-123`
- **WHEN** a POST request is sent to `/api/registers/reg-123/_linked/mail` with body `{"id": "1/6"}`
- **THEN** `"1/6"` MUST be appended to the register's `_mail` column
- **AND** the response MUST return HTTP 200

### Requirement: Reverse Lookup Across Tables
The system MUST provide a reverse lookup endpoint `GET /api/linked/{type}/{id}` that finds all objects and entities linked to a given Nextcloud entity. The lookup MUST scan all magic tables that have the corresponding `_` column plus all entity tables.

#### Scenario: Reverse lookup finds objects across schemas
@e2e exclude an HTTP contract (GET /api/linked/mail/{id} finding objects across schemas) with no screen of its own; asserted by Newman
- **GIVEN** two schemas each with `linkedTypes: ["mail"]`, and one object in each schema with `_mail` containing `"1/6"`
- **WHEN** a GET request is made to `/api/linked/mail/1%2F6`
- **THEN** the response MUST return both objects with their UUID, schema, register, and `_name` metadata

#### Scenario: Reverse lookup finds entities
@e2e exclude an HTTP contract (GET /api/linked/mail/{id} including typed register and schema hits) with no screen of its own; asserted by Newman
- **GIVEN** a register with `_mail: ["1/6"]`
- **WHEN** a GET request is made to `/api/linked/mail/1%2F6`
- **THEN** the response MUST include the register alongside any matching objects
- **AND** each result MUST indicate its entity type (`"object"`, `"register"`, `"schema"`, etc.)

#### Scenario: Reverse lookup returns empty for unlinked entity
@e2e exclude an HTTP contract (empty results from GET /api/linked/mail/{id} for an unlinked message) with no screen of its own; asserted by Newman
- **GIVEN** no objects or entities have `_mail` containing `"1/999"`
- **WHEN** a GET request is made to `/api/linked/mail/1%2F999`
- **THEN** the response MUST return an empty results array

### Requirement: Sidebar Injection Based on linkedTypes
OpenRegister's app script listeners (e.g., `MailAppScriptListener`) MUST check whether any schema declares the corresponding entity type in `linkedTypes` before injecting sidebar scripts. If no schema has that entity type, the sidebar script MUST NOT be injected.

#### Scenario: Mail sidebar injected when schemas have mail linkedType
- **GIVEN** at least one schema with `linkedTypes` containing `"mail"`
- **WHEN** the Mail app template is rendered
- **THEN** OpenRegister MUST inject the mail sidebar script via `Util::addScript()`

#### Scenario: Mail sidebar not injected when no schemas have mail linkedType
- **GIVEN** no schema has `"mail"` in its `linkedTypes`
- **WHEN** the Mail app template is rendered
- **THEN** OpenRegister MUST NOT inject the mail sidebar script

#### Scenario: Sidebar uses reverse lookup API
@e2e exclude an external system: the mail sidebar renders inside the Nextcloud Mail app, which the e2e rig does not install
- **GIVEN** the mail sidebar is displayed for mail message `1/6`
- **WHEN** the sidebar loads
- **THEN** it MUST call `GET /api/linked/mail/1%2F6` to find all linked objects
- **AND** display the results with object name, schema, and register information

### Requirement: Remove Email-Specific Link Infrastructure
The `oc_openregister_email_links` table, `EmailsController`, `EmailService`, `EmailLinkMapper`, and `EmailLink` entity MUST be removed. A migration MUST drop the `oc_openregister_email_links` table after migrating any existing data to the `_mail` metadata columns of the corresponding objects.

#### Scenario: Existing email links migrated to \_mail column
@e2e exclude a migration (oc_openregister_email_links rows moved into _mail and the table dropped) with no screen of its own; asserted by PHPUnit
- **GIVEN** existing rows in `oc_openregister_email_links` linking mail `1/6` to object `abc-123`
- **WHEN** the migration runs
- **THEN** `"1/6"` MUST be added to the `_mail` column of object `abc-123`
- **AND** the `oc_openregister_email_links` table MUST be dropped

#### Scenario: Email API endpoints removed
@e2e exclude an HTTP contract (404 on the removed /api/emails/* routes) with no screen of its own; asserted by Newman
- **GIVEN** the old endpoints `/api/emails/link`, `/api/emails/{accountId}/{messageId}`, `/api/emails/sender/{sender}`
- **WHEN** a request is made to any of these endpoints
- **THEN** the response MUST return HTTP 404 (routes no longer registered)

### Requirement: Specialized Services Use Metadata Columns
EmailService, ContactService, and DeckCardService MUST use the `_mail`, `_contacts`, and `_deck` metadata columns on ObjectEntity as their primary storage. They MUST NOT use dedicated link tables or link entity mappers. The services MUST load objects via `MagicMapper`, read/write the appropriate `_` column, and persist changes.

#### Scenario: EmailService links an email to an object
@e2e exclude a PHP service call (EmailService::linkEmail() writing _mail) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with UUID `abc-123` and an empty `_mail` column
- **WHEN** `EmailService::linkEmail("abc-123", 1, 6)` is called (registerId=1, accountId=1, messageId=6)
- **THEN** the object's `_mail` column MUST contain `["1/6"]`
- **AND** the object MUST be persisted via MagicMapper

#### Scenario: EmailService unlinks an email by reference
@e2e exclude a PHP service call (EmailService::unlinkEmail() removing from _mail) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `_mail: ["1/6", "1/12"]`
- **WHEN** `EmailService::unlinkEmail("abc-123", "1/6")` is called
- **THEN** the object's `_mail` column MUST contain `["1/12"]`

#### Scenario: EmailService returns enriched emails for an object
@e2e exclude a PHP service call (EmailService::getEmailsForObject() enriching from the Mail database) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `_mail: ["1/6"]`
- **WHEN** `EmailService::getEmailsForObject("abc-123")` is called
- **THEN** the response MUST include enriched email data (subject, sender, date) fetched from the Mail app database
- **AND** each result MUST include the `id` field as `"1/6"`

#### Scenario: ContactService links a contact with vCard sync
@e2e exclude a PHP service call (ContactService::linkContact() writing _contacts and the vCard) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with UUID `abc-123` and an empty `_contacts` column
- **WHEN** `ContactService::linkContact("abc-123", 1, 5, "ABC123.vcf")` is called
- **THEN** the object's `_contacts` column MUST contain the contact UID
- **AND** the contact's vCard MUST have `X-OPENREGISTER-OBJECT` property set to `abc-123`
- **AND** the object MUST be persisted via MagicMapper

#### Scenario: ContactService unlinks a contact by UID
@e2e exclude a PHP service call (ContactService::unlinkContact() clearing _contacts and the vCard) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `_contacts: ["f47ac10b-58cc", "a3b2c1d0"]`
- **WHEN** `ContactService::unlinkContact("abc-123", "f47ac10b-58cc")` is called
- **THEN** the object's `_contacts` column MUST contain `["a3b2c1d0"]`
- **AND** the contact's vCard X-OPENREGISTER-\* properties MUST be removed

#### Scenario: ContactService creates and links a new contact
@e2e exclude a PHP service call (ContactService::createAndLinkContact() via CardDAV) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with UUID `abc-123`
- **WHEN** `ContactService::createAndLinkContact("abc-123", 1, {"fullName": "Jan de Vries"})` is called
- **THEN** a new contact MUST be created via CardDAV
- **AND** the new contact's UID MUST be appended to `_contacts`
- **AND** the new contact's vCard MUST have `X-OPENREGISTER-OBJECT` set to `abc-123`

#### Scenario: DeckCardService links a card to an object
@e2e exclude a PHP service call (DeckCardService::linkOrCreateCard() writing _deck) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with UUID `abc-123` and an empty `_deck` column
- **WHEN** `DeckCardService::linkOrCreateCard("abc-123", 1, {"cardId": 42, "boardId": 3})` is called
- **THEN** the object's `_deck` column MUST contain `["3/42"]`

#### Scenario: DeckCardService unlinks a card by reference
@e2e exclude a PHP service call (DeckCardService::unlinkCard() removing from _deck) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `_deck: ["3/42", "3/43"]`
- **WHEN** `DeckCardService::unlinkCard("abc-123", "3/42")` is called
- **THEN** the object's `_deck` column MUST contain `["3/43"]`

### Requirement: Reverse Lookups Via LinkedEntityService
The specialized services MUST delegate reverse lookups to `LinkedEntityService::reverseLookup()` instead of querying their own link tables. This provides cross-table scanning with circuit breakers.

#### Scenario: Find objects linked to a contact
@e2e exclude a PHP service call (ContactService::getObjectsForContact() delegating to LinkedEntityService::reverseLookup()) with no screen of its own; asserted by PHPUnit
- **WHEN** `ContactService::getObjectsForContact("f47ac10b-58cc")` is called
- **THEN** it MUST delegate to `LinkedEntityService::reverseLookup("contacts", "f47ac10b-58cc")`
- **AND** return all matching objects across all schemas

#### Scenario: Find objects linked to a Deck board
@e2e exclude a PHP service call (DeckCardService::getObjectsForBoard() via LinkedEntityService) with no screen of its own; asserted by PHPUnit
- **WHEN** `DeckCardService::getObjectsForBoard(3)` is called
- **THEN** it MUST use `LinkedEntityService` to find all objects with `_deck` containing entries prefixed with `"3/"`

#### Scenario: Search objects by email sender
@e2e exclude a PHP service call (EmailService::searchBySender() filtering enriched _mail entries) with no screen of its own; asserted by PHPUnit
- **WHEN** `EmailService::searchBySender("jan@example.com")` is called
- **THEN** it MUST find all objects with `_mail` entries, enrich each to get the sender, and filter by matching sender

### Requirement: Remove Link Entities and Mappers
The following files MUST be removed: `EmailLink.php`, `EmailLinkMapper.php`, `ContactLink.php`, `ContactLinkMapper.php`, `DeckLink.php`, `DeckLinkMapper.php`. No code MUST reference these classes after refactoring.

#### Scenario: No references to link mappers remain
@e2e exclude a code-structure rule (no references to the removed link mappers) with no screen of its own; asserted by static analysis
- **GIVEN** the refactoring is complete
- **WHEN** the codebase is searched for `EmailLinkMapper`, `ContactLinkMapper`, `DeckLinkMapper`
- **THEN** zero references MUST be found

### Requirement: Controller API Signature Changes
Controllers MUST accept entity reference strings instead of numeric link IDs for unlink/delete operations.

#### Scenario: Delete email link via controller
@e2e exclude an HTTP contract (DELETE /api/objects/{register}/{schema}/{id}/emails/{ref}) with no screen of its own; asserted by Newman
- **GIVEN** an object with `_mail: ["1/6"]`
- **WHEN** a DELETE request is sent to `/api/objects/{register}/{schema}/{id}/emails/1%2F6`
- **THEN** `"1/6"` MUST be removed from the object's `_mail` column

#### Scenario: Delete contact link via controller
@e2e exclude an HTTP contract (DELETE /api/objects/{register}/{schema}/{id}/contacts/{uid} with vCard cleanup) with no screen of its own; asserted by Newman
- **GIVEN** an object with `_contacts: ["f47ac10b-58cc"]`
- **WHEN** a DELETE request is sent to `/api/objects/{register}/{schema}/{id}/contacts/f47ac10b-58cc`
- **THEN** `"f47ac10b-58cc"` MUST be removed from `_contacts`
- **AND** the contact's vCard X-OPENREGISTER-\* properties MUST be removed

#### Scenario: Delete deck card link via controller
@e2e exclude an HTTP contract (DELETE /api/objects/{register}/{schema}/{id}/deck/{ref}) with no screen of its own; asserted by Newman
- **GIVEN** an object with `_deck: ["3/42"]`
- **WHEN** a DELETE request is sent to `/api/objects/{register}/{schema}/{id}/deck/3%2F42`
- **THEN** `"3/42"` MUST be removed from `_deck`

### REQ-001: The system SHALL run a non-destructive repair step that warns when schema `linkedTypes` reference unregistered integrations

The system SHALL run a non-destructive repair step that warns when schema `linkedTypes` reference unregistered integrations.

> Added by retrofit-2026-05-24-2b-command-repair-middleware (archived).

`OCA\OpenRegister\Repair\LogDanglingLinkedTypes` implements `OCP\Migration\IRepairStep` and is registered via `appinfo/info.xml`. Nextcloud invokes it on every `occ app:enable` / `occ maintenance:repair` / app upgrade. The step's `getName()` returns `"Log schemas with linkedTypes referencing unregistered integrations"`, which appears in the occ output and the admin Repair UI.

`run(IOutput $output)` is the entry point. It:
1. Writes `[OpenRegister] Scanning schemas for dangling linkedTypes...` via `$output->info()`.
2. Resolves the SchemaMapper lazily through the DI `ContainerInterface` (`$this->container->get('OCA\\OpenRegister\\Db\\SchemaMapper')`). Hard-binding the mapper would create a circular dependency at app boot; lazy resolution avoids that.
3. If the mapper cannot be resolved (or `findAll()` is absent / returns non-array), `loadSchemas()` returns null. The step writes `Schema mapper unavailable — scan skipped (this is normal on first install).` and returns immediately. The throwable (if any) is logged at DEBUG via `LoggerInterface`.
4. Calls `IntegrationRegistry::listIds()` to get the set of currently-registered integration ids.
5. Calls `scan(schemas, registeredIds)` to walk every schema, pull its `linkedTypes` array via `extractLinkedTypes()`, and collect string entries not present in `registeredIds`. Each dangling row carries `slug`, `id`, `danglingType`.
6. Empty result → writes `All schemas linkedTypes are covered by registered integrations.` and returns.
7. Non-empty result → for each row writes both `LoggerInterface::warning(...)` AND `$output->warning(...)` with the message `Schema "<slug>" (id=<id>) declares linkedType "<type>" which is not registered. Add the matching IntegrationProvider before the deprecated VALID_LINKED_TYPES fallback is removed.`

`extractLinkedTypes(schema)` tolerates two accessor variants: it prefers `getLinkedTypes()` when present (must return an array), otherwise falls back to `getConfiguration()['linkedTypes']` when both the configuration array and the `linkedTypes` sub-key exist. Any accessor throwable returns `[]` for that schema (skip-and-continue).

The step is strictly informational — it never throws and never modifies data. The goal is operational visibility so admins can plan provider installation before the deprecated `VALID_LINKED_TYPES` fallback disappears.

#### Scenario: First-install run with no schemas yet
@e2e exclude a repair step (LogDanglingLinkedTypes skipping the scan on first install) run by occ with no screen of its own; asserted by PHPUnit
- **GIVEN** a fresh OpenRegister install where the database schema is being prepared and the SchemaMapper is not yet wired
- **WHEN** Nextcloud invokes `run()` as part of `occ app:enable`
- **THEN** `loadSchemas()` returns null
- **AND** the step writes `Schema mapper unavailable — scan skipped (this is normal on first install).` via `$output->info()`
- **AND** the step exits without throwing or writing any WARNING

#### Scenario: All linkedTypes are registered
@e2e exclude a repair step (LogDanglingLinkedTypes reporting every linkedType covered) run by occ with no screen of its own; asserted by PHPUnit
- **GIVEN** the schemas in the register declare `linkedTypes: ["files", "mail", "contacts"]` and the `IntegrationRegistry` lists all three ids
- **WHEN** `run()` executes the scan
- **THEN** `scan()` produces an empty dangling list
- **AND** the step writes `All schemas linkedTypes are covered by registered integrations.` via `$output->info()`
- **AND** no warnings are emitted

#### Scenario: A linkedType references an unregistered integration
@e2e exclude a repair step (LogDanglingLinkedTypes warning on an unregistered linkedType) run by occ with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` (id `42`) declares `linkedTypes: ["files", "xwiki-pages"]`
- **AND** `IntegrationRegistry::listIds()` returns `["files", "mail", "contacts"]` (no `xwiki-pages`)
- **WHEN** `run()` executes the scan
- **THEN** the dangling list contains one row: `{ slug: 'meldingen', id: '42', danglingType: 'xwiki-pages' }`
- **AND** both `LoggerInterface::warning()` and `$output->warning()` are called with `Schema "meldingen" (id=42) declares linkedType "xwiki-pages" which is not registered. Add the matching IntegrationProvider before the deprecated VALID_LINKED_TYPES fallback is removed.`
- **AND** the step exits normally — no exception is thrown

#### Scenario: A schema accessor throws
@e2e exclude a repair step (LogDanglingLinkedTypes skipping a schema whose accessor throws) run by occ with no screen of its own; asserted by PHPUnit
- **GIVEN** a malformed schema where `getLinkedTypes()` throws (e.g. JSON decode error in the configuration column)
- **WHEN** `extractLinkedTypes()` calls `$schema->getLinkedTypes()`
- **THEN** the throwable is swallowed and the loop tries `getConfiguration()` next
- **AND** if both throw, the method returns `[]` and the schema is silently skipped
- **AND** the scan continues with the next schema

#### Scenario: Non-string entries in linkedTypes are silently skipped
@e2e exclude a repair step (LogDanglingLinkedTypes skipping non-string linkedTypes entries) run by occ with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `linkedTypes` contains `["mail", 42, null]`
- **WHEN** `scan()` iterates the values
- **THEN** the non-string entries fail the `is_string($type) === false` guard and are skipped
- **AND** only `"mail"` is evaluated against the registry

### Requirement: Any object reads the records that reference it (REQ-OHC-001)

The system SHALL answer, for any object, which objects reference it,
grouped by schema, each carrying its title, its status and when it last
changed. The answer SHALL respect the caller's access, SHALL be paged per
group, and SHALL require no change to either schema.

#### Scenario: an address has a history

- **GIVEN** an address object referenced by a melding, an inspection and a permit case
- **WHEN** the address is read with its referencing records
- **THEN** the three are returned, grouped by schema, each with its status

#### Scenario: the reverse view obeys access

- **GIVEN** a caller who may read only one of the three
- **WHEN** they make the same read
- **THEN** only that one is returned

#### Scenario: only tables that mention the object are read

- **GIVEN** an instance with hundreds of magic tables, of which two hold a record whose relations mention the object
- **WHEN** a client reads the records that reference it
- **THEN** one query finds those two tables and only they are resolved, counted and read
- **AND** the answer is the same as reading every table; when that query fails, every table is read
- @e2e exclude covered by tests/Unit/Service/Hinge/ReferencedByServiceTest.php::testOnlyTheTablesTheProbeFindsAreResolvedAndCounted and tests/Unit/Service/Hinge/ReferencedByServiceTest.php::testWithoutAProbeAnswerEveryTableIsReadAsBefore (phpunit)

### Requirement: A lens property reads a referenced object's field live (REQ-OHC-002)

A property MAY declare a lens: a reference property on this schema and a
property to read through it. The value SHALL be resolved at read time,
SHALL NOT be stored, and SHALL be read-only. A write to a lens property
SHALL be refused. When the referenced object's value changes, the lens
SHALL reflect it with no write to this object.

#### Scenario: the besluit's date on the bezwaar, without a copy
@e2e exclude a read-time rule (a lens resolving the besluit date without writing the bezwaar) with no screen of its own; asserted by PHPUnit

- **GIVEN** a bezwaar referencing a besluit, with a lens onto the besluit's date
- **WHEN** the besluit's date changes
- **THEN** reading the bezwaar returns the new date, and the bezwaar was not written

#### Scenario: a lens cannot be written
@e2e exclude an HTTP contract (a write to a lens property refused, naming the property) with no screen of its own; asserted by Newman

- **GIVEN** the same lens property
- **WHEN** a client sends a value for it
- **THEN** the write is refused, naming the property

### Requirement: A lens over an unreadable object renders as withheld (REQ-OHC-003)

When the caller may not read the referenced object, the lens SHALL render
as withheld, distinguishable from absent. The referenced object's other
values SHALL NOT be disclosed.

#### Scenario: withheld is not the same as empty
@e2e exclude no screen exists yet for a lens property; withheld-versus-empty is an HTTP contract; asserted by Newman

- **GIVEN** a lens onto an object the caller may not read
- **WHEN** the object carrying the lens is read
- **THEN** the property is marked withheld rather than returned empty

### Requirement: Every schema declares its list columns and search fields (REQ-OHC-004)

A schema MAY declare the columns a list surface shows and the fields it
searches on. The generic list surface SHALL render them for any schema, so
no object type needs a list page of its own. A schema declaring none SHALL
keep the current default columns.

#### Scenario: an object type is as usable as a case list
@e2e exclude no screen exists yet for schema-declared list columns and search fields (GET /api/schemas/{id}/list-presentation has no frontend consumer); asserted by PHPUnit

- **GIVEN** a schema declaring four columns and two search fields
- **WHEN** its list surface is opened
- **THEN** the four columns render and the two fields are searchable

### Requirement: An intake source is an administered object (REQ-OHC-005)

A watched folder, a mailbox or an inbound endpoint SHALL be an object in a
register rather than a value in a settings screen. There SHALL be able to
be more than one, each SHALL be switchable off, and each SHALL carry the
access rules and audit any object carries.

#### Scenario: a second mailbox is configuration, not code

- **GIVEN** one configured mailbox source
- **WHEN** an administrator adds a second
- **THEN** both are listed and both are polled
- @e2e exclude covered by tests/Unit/Service/Hinge/IntakeSourceRegistryTest.php::testASecondMailboxIsConfigurationNotCode (phpunit)

#### Scenario: a source is switched off without being deleted

- **GIVEN** two sources
- **WHEN** one is disabled
- **THEN** it stops being polled and stays listed
- @e2e exclude covered by tests/Unit/Service/Hinge/IntakeSourceRegistryTest.php::testASourceIsSwitchedOffWithoutBeingDeleted (phpunit)

### Requirement: Geographic features are inherited with their provenance (REQ-OHC-006)

A schema MAY declare that a record collects geographic features from the
objects and parties it references. Each inherited feature SHALL name the
relation it arrived through. A feature the record holds itself SHALL
outrank an inherited one for the same purpose.

#### Scenario: the case shows the address it is about
@e2e exclude no screen exists yet for inherited geographic features; the provenance is an HTTP contract; asserted by Newman

- **GIVEN** a case referencing an address object that holds a point
- **WHEN** the case's features are read
- **THEN** the point is returned, naming the reference it came from

#### Scenario: a corrected location wins
@e2e exclude no screen exists yet for inherited geographic features; the supersession is an HTTP contract; asserted by Newman

- **GIVEN** the same case holding its own point
- **WHEN** its features are read
- **THEN** the case's own point is used and the inherited one is marked as superseded

### Requirement: Related objects MUST be found without scanning every schema

`RelationHandler::getUses()` and `getUsedBy()` SHALL first ask one
cross-table lookup which magic tables hold a match (the related UUIDs for
uses, a `_relations` reference to the object for used by), and SHALL then
read only those tables, through the same filtered query as before so access
rules apply unchanged. They SHALL NOT load every register, every schema, or
query every magic table. Registers and schemas are loaded once per request.

#### Scenario: Related on a pipelinq lead

- **GIVEN** a lead that uses two objects and is used by two objects, in an instance with 23 registers and 333 magic tables
- **WHEN** the lead page asks `/uses` and `/used`
- **THEN** each answer reads only the tables that hold a match
- **AND** returns the same objects as before
- @e2e exclude {query plan; covered by tests/Unit/Service/Object/RelationHandlerScalesWithRelationsTest.php and a live timing on :8099}
