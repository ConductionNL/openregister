---
status: implemented
---
# AVG Verwerkingsregister

## Purpose

Implement GDPR Article 30 processing activity registration integrated with OpenRegister's existing person and organisation entity system. Processing activities link to schemas that contain personal data, and data subject rights (access, rectification, erasure, portability) operate through the existing ObjectService CRUD operations, filtered by the person/organisation identifiers already tracked via the MultiTenancyTrait. The verwerkingsregister itself is modeled as an OpenRegister register and schema — not a separate system — leveraging the same RBAC, audit trail, and multi-tenancy infrastructure used by all other registers. PII detection builds on the existing EntityRecognitionHandler and GdprEntity infrastructure. Retention enforcement integrates with the existing ObjectRetentionHandler and archival metadata. The system MUST maintain a structured register of verwerkingsactiviteiten with mandatory fields (purpose limitation, legal basis, data categories, data subjects, retention periods, security measures, and processor information), enforce purpose-bound access control (doelbinding) on schemas containing personal data, and provide end-to-end workflows for data subject rights including inzageverzoeken (Art 15), rectificatie (Art 16), recht op vergetelheid (Art 17), and dataportabiliteit (Art 20). Additionally, the system MUST support Data Protection Impact Assessments (DPIA, Art 35), automated PII detection and anonymization, consent tracking for processing activities, and structured export of the complete Art 30 register for the Autoriteit Persoonsgegevens (AP).

**Tender demand**: 58% of analyzed government tenders require AVG processing register capabilities. Cross-referencing with archivering-vernietiging (77%), audit-trail-immutable (56%), and auth-system (67%) shows that GDPR compliance is a prerequisite capability for nearly all Dutch government tender participation.

## Relationship to Existing Implementation
This spec integrates with and extends multiple existing OpenRegister subsystems:

- **PII detection (partially implemented)**: `EntityRecognitionHandler` already detects personal data entities using regex, Presidio, OpenAnonymiser, LLM, or hybrid methods. `GdprEntity`/`GdprEntityMapper` already store detected PII with categories and metadata. This spec extends this from detection-only to compliance-driving (linking detected PII to verwerkingsactiviteiten and triggering compliance alerts).
- **Audit trail (partially implemented)**: `AuditTrail` entity already provides immutable hash-chained entries with organisation field and confidentiality level. This spec extends audit entries with `verwerkingsactiviteit_id`, `doelbinding`, and `grondslag` fields for legally required processing evidence.
- **Access logging (partially implemented)**: `SearchTrail`/`SearchTrailMapper` already track access patterns with organisation context. This spec adds purpose-binding context to these logs.
- **Retention management (partially implemented)**: `ObjectRetentionHandler` manages retention configuration, `ObjectEntity.retention` stores archival metadata (archiefnominatie, archiefactiedatum, bewaartermijn). This spec links retention enforcement to verwerkingsactiviteit bewaartermijnen.
- **Organisation/multi-tenancy (fully implemented)**: `MagicMapper` with `MultiTenancyTrait` already enforces organisation-scoped RBAC. The verwerkingsregister inherits this isolation automatically.
- **RBAC (fully implemented)**: `PermissionHandler`, `PropertyRbacHandler`, and `MagicRbacHandler` already control who can access which data. Purpose-binding extends this with "why" in addition to "who".
- **Anonymization (partially implemented)**: `FileTextController::anonymizeDocument()` and DocuDesk anonymization pipeline provide PII replacement patterns that can be leveraged for erasure-by-anonymization.
- **What this spec adds**: Verwerkingsactiviteiten register schema, purpose-bound access control middleware, DataSubjectSearchService for cross-schema BSN search, data subject rights workflows (inzage/rectificatie/vergetelheid/portabiliteit), DPIA tracking, consent management, verwerker registration, and Art 30 register export.

## Requirements

### Requirement: The system MUST maintain a verwerkingsactiviteiten register as an OpenRegister schema
A central register of all processing activities (verwerkingsactiviteiten) MUST be maintained as a dedicated OpenRegister register and schema, conforming to GDPR Article 30(1) for controllers and Article 30(2) for processors. Each processing activity record MUST contain all fields mandated by the Autoriteit Persoonsgegevens model verwerkingsregister and the VNG model verwerkingsregister for gemeenten. Field names throughout this requirement use the English identifiers introduced by the `verwerkingsregister-i18n` change (`name`, `purpose`, `legalBasis`, `dataSubjectCategories`, `personalDataCategories`, `recipients`, `retentionPeriod`, `technicalMeasures`/`organisationalMeasures`) — the Dutch labels these fields previously used were the same rename target as the shipped `Verwerkingsactiviteit` entity's columns.

#### Scenario: Create a processing activity with all Art 30 mandatory fields
- **GIVEN** an administrator or privacy officer (FG/DPO) accesses the verwerkingsregister
- **WHEN** they create a new verwerkingsactiviteit with:
  - `name`: `Behandeling bezwaarschrift`
  - `purpose`: `Uitvoering wettelijke taak bezwaarschriftprocedure conform Algemene wet bestuursrecht`
  - `legalBasis` (per Art 6): `legal_obligation` (Art 6 lid 1 sub c AVG — Awb art. 7:1)
  - `dataSubjectCategories`: `["bezwaarmaker", "belanghebbenden", "gemachtigden"]`
  - `personalDataCategories`: `["NAW-gegevens", "BSN", "contactgegevens", "zaakinhoud", "financiele gegevens"]`
  - `recipients`: `["behandelend ambtenaar", "bezwaarschriftencommissie", "rechtbank (bij beroep)"]`
  - `retentionPeriod`: `P10Y` (ISO 8601 duration, 10 years after case closure)
  - `technicalMeasures`/`organisationalMeasures` (security measures per Art 32): `["versleuteling in rust en transit", "toegangscontrole op basis van rollen", "audit logging", "pseudonimisering waar mogelijk"]`
  - `controller` (processor/verwerkingsverantwoordelijke): `Eigen organisatie`
  - `dpiaVereist` (DPIA required — not part of this rename, unbuilt DPIA linkage): `false`
  - `status`: `published`
- **THEN** the processing activity MUST be stored as an object in the verwerkingsactiviteiten schema
- **AND** a UUID MUST be generated for cross-referencing from audit trail entries
- **AND** the `created` and `updated` timestamps MUST be set automatically
- @e2e exclude covered in part by VerwerkingsactiviteitMapperMigratedTest::testAnActivityWithAllArticle30FieldsIsStoredWhole (phpunit): an activity with the scenario's purpose, data subject and personal data categories, recipients, retention period and technical measures is stored and read back whole, with a generated uuid and both timestamps set. Not asserted here: the legal basis note, organisational measures, controller and dpiaVereist fields, and creation through the API by an administrator or privacy officer

#### Scenario: Reject processing activity without mandatory fields
- **GIVEN** an administrator attempts to create a verwerkingsactiviteit
- **WHEN** the `purpose`, `legalBasis`, or `dataSubjectCategories` fields are missing
- **THEN** the system MUST reject the creation with HTTP 400
- **AND** the response MUST list which mandatory Art 30 fields are missing
- **AND** the error message MUST reference the specific GDPR article (e.g., "Art 30 lid 1 sub b vereist het doel van de verwerking")
- @e2e exclude covered in part by VerwerkingsactiviteitMapperMigratedTest::testAMissingNameOrPurposeIsRefusedNamingTheArt30Subparagraph (phpunit): a missing name or purpose is refused with the Art 30 sub-paragraph named and nothing stored. Not built: refusal of missing `dataSubjectCategories`, the HTTP 400 and the list of all missing fields

#### Scenario: List all processing activities with filtering
- **GIVEN** 25 verwerkingsactiviteiten exist across multiple organisational units
- **WHEN** a privacy officer queries `GET /api/objects/{register}/{schema}?legalBasis=legal_obligation`
- **THEN** the system MUST return only activities with the matching legal basis
- **AND** results MUST include pagination metadata
- **AND** the query itself MUST NOT be logged as a processing activity on personal data (it queries the register, not personal data)

#### Scenario: Version processing activity changes
- **GIVEN** verwerkingsactiviteit `Behandeling bezwaarschrift` exists with `retentionPeriod: P10Y`
- **WHEN** the privacy officer updates the retention period to `P7Y` following a new selectielijst
- **THEN** the system MUST create an audit trail entry recording the change via the immutable audit trail (see `audit-trail-immutable` spec)
- **AND** the previous version MUST remain retrievable for compliance evidence
- **AND** the `updated` timestamp MUST reflect the modification date

#### Scenario: Deactivate a processing activity
- **GIVEN** verwerkingsactiviteit `Papieren correspondentie archivering` is no longer performed
- **WHEN** the privacy officer sets its `status` to `archived`
- **THEN** the activity MUST remain in the register with status `archived` (MUST NOT be deleted per Art 30 accountability principle)
- **AND** schemas linked to this activity MUST display a warning that the processing activity is inactive
- **AND** the deactivation MUST be recorded in the audit trail
- @e2e exclude covered in part by VerwerkingsactiviteitMapperMigratedTest::testAnArchivedActivityStaysInTheRegister (phpunit): after the status is set to `archived` the activity is still found by id and in the listing, and only under the archived filter; and by VerwerkingsactiviteitenDeactivateScenarioTest::testSettingTheStatusToArchivedKeepsTheActivity and ::testADeleteRequestArchivesInsteadOfDeleting (phpunit): setting `archived` saves the activity without deleting it, and a delete request archives instead of deleting. Not built or not asserted here: the warning on linked schemas and the audit trail entry

### Requirement: Processing activities MUST be linked to schemas containing personal data
Each schema in OpenRegister that contains personal data MUST be linked to one or more verwerkingsactiviteiten, establishing the legal basis and purpose for all operations on objects in that schema. This link enforces the purpose limitation principle (doelbinding) of Art 5(1)(b) AVG.

#### Scenario: Link a schema to a processing activity
- **GIVEN** schema `inwoners` exists and verwerkingsactiviteit `Basisregistratie Personen (BRP) bijhouding` exists
- **WHEN** the administrator links schema `inwoners` to this verwerkingsactiviteit
- **THEN** the schema's configuration MUST store the verwerkingsactiviteit UUID reference
- **AND** all subsequent CRUD operations on `inwoners` objects MUST be logged with this verwerkingsactiviteit reference in the audit trail
- **AND** the schema MUST be marked as `containsPersonalData: true`

#### Scenario: Schema linked to multiple processing activities
- **GIVEN** schema `klantcontacten` is linked to both `Klachtenafhandeling` and `Dienstverlening front-office`
- **WHEN** a user accesses a klantcontact object
- **THEN** the user's role MUST be associated with at least one of the linked verwerkingsactiviteiten
- **AND** the audit trail entry MUST record which specific verwerkingsactiviteit justified the access
- @e2e exclude covered by tests/Unit/Service/ProcessingLogMultipleActivitiesScenarioTest.php::testEachActionIsLoggedUnderTheActivityTheSchemaNamesForIt (phpunit)

#### Scenario: Warn on schema without processing activity link
- **GIVEN** schema `sollicitanten` is marked as `containsPersonalData: true`
- **AND** no verwerkingsactiviteit is linked to it
- **WHEN** the admin views the schema configuration
- **THEN** the system MUST display a compliance warning: "Schema bevat persoonsgegevens maar heeft geen gekoppelde verwerkingsactiviteit (Art 30 AVG)"
- **AND** data access MUST still be permitted (warning, not blocking) to avoid disrupting operations

#### Scenario: Automatic PII detection suggests schema should be marked as personal data
- **GIVEN** schema `projecten` is NOT marked as containing personal data
- **AND** the `EntityRecognitionHandler` detects PII entities (names, emails, BSNs) in objects within this schema
- **WHEN** the PII detection confidence exceeds the configured threshold
- **THEN** the system MUST generate a notification to the privacy officer: "Schema 'projecten' bevat mogelijk persoonsgegevens — overweeg koppeling aan verwerkingsactiviteit"
- **AND** the detected entity types and counts MUST be included in the notification

### Requirement: All access to personal data MUST be logged with processing purpose
Every read, write, update, or delete operation on objects in schemas marked as containing personal data MUST produce an immutable processing log entry that records the verwerkingsactiviteit, the user, the action, and the timestamp. This implements the accountability principle (verantwoordingsplicht) of Art 5(2) AVG and aligns with the VNG Verwerkingenlogging API standard.

#### Scenario: Log data access with verwerkingsactiviteit reference
- **GIVEN** schema `inwoners` is marked as containing personal data
- **AND** it is linked to verwerkingsactiviteit `Uitvoering Wmo-aanvraag`
- **WHEN** user `medewerker-1` reads object `inwoner-123`
- **THEN** a processing log entry MUST be created in the immutable audit trail with:
  - `timestamp`: server-side UTC timestamp
  - `user`: `medewerker-1`
  - `action`: `read`
  - `objectUuid`: UUID of `inwoner-123`
  - `schemaUuid`: UUID of `inwoners` schema
  - `verwerkingsactiviteitId`: UUID of `Uitvoering Wmo-aanvraag`
  - `doelbinding`: the purpose text from the linked activity
  - `vertrouwelijkheid`: the confidentiality level of the accessed object
- **AND** the log entry MUST be hash-chained per the `audit-trail-immutable` spec
- @e2e exclude in part: behaviour with no screen of its own; the user, action, object, schema and activity are asserted by phpunit:Service\ProcessingLogReadReferenceScenarioTest::testAReadIsLoggedWithTheActivityTheSchemaIsLinkedTo (the purpose text, confidentiality and hash chain are not asserted there)

#### Scenario: Log bulk data operations
- **GIVEN** an API consumer performs a list query on schema `inwoners` returning 50 objects
- **WHEN** the query is executed
- **THEN** a single processing log entry MUST be created recording the bulk access
- **AND** the entry MUST include `objectCount: 50` and the query parameters used
- **AND** individual object UUIDs MUST be recorded if the result set is 100 or fewer objects
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ProcessingLogServiceTest::testALargeListReadNamesNoIndividualObjects and OCA\OpenRegister\Tests\Unit\Service\ProcessingLogServiceTest::testListReadCollapsesToOneEntry

#### Scenario: Reject access without valid processing purpose (purpose-bound access control)
- **GIVEN** schema `inwoners` has `requirePurposeBinding: true` enabled
- **AND** user `medewerker-2` has no role linked to any verwerkingsactiviteit for `inwoners`
- **WHEN** `medewerker-2` attempts to read `inwoner-123`
- **THEN** the system MUST return HTTP 403 with body containing: `{"error": "Geen geldige verwerkingsgrondslag voor toegang tot schema 'inwoners'"}`
- **AND** the denied access attempt MUST be logged in the audit trail with action `access_denied_no_purpose`

#### Scenario: Purpose binding enforced across all access methods
- **GIVEN** schema `zaken-sociaal-domein` has `requirePurposeBinding: true`
- **WHEN** access is attempted via REST API, GraphQL, MCP, or public endpoints
- **THEN** the `PurposeBindingMiddleware` MUST intercept all access methods consistently
- **AND** the enforcement MUST occur before any data is returned to the caller

#### Scenario: Logging aligns with VNG Verwerkingenlogging API standard
> **Carve-out — stays Dutch by design.** The VNG "Verwerkingenlogging" API is an external standard
> that mandates these exact field names on the wire. Future implementers of this not-yet-built
> export endpoint MUST NOT "fix" this by translating it — doing so would break interoperability
> with the standard `verwerkingsregister-i18n` deliberately did not touch this scenario's field
> names for that reason.

- **GIVEN** the municipality uses the VNG Verwerkingenlogging API standard for cross-system logging
- **WHEN** processing log entries are created
- **THEN** the entries MUST be exportable in the VNG Verwerkingenlogging format including:
  - `actie_id` (action identifier), `verwerking_id` (processing ID), `verwerkingsactiviteit_id`
  - `vertrouwelijkheid` (confidentiality), `bewaartermijn` (retention)
  - `tijdstip`, `tijdstip_registratie`, `verwerkende_organisatie`
- **AND** a REST endpoint `GET /api/verwerkingslog/export` MUST provide this format

### Requirement: The system MUST support data subject access requests (inzageverzoek, Art 15 AVG)
A data subject MUST be able to request a complete overview of all personal data stored about them and all processing activities involving their data. The system MUST respond within the legally mandated period of one month (Art 12(3) AVG) and support identification via BSN, email, or other configured identifiers.

#### Scenario: Generate data subject access report by BSN
- **GIVEN** person with BSN `123456789` has data in schemas `inwoners`, `bezwaarschriften`, and `meldingen`
- **WHEN** an authorized user (privacy officer or the data subject via a verified portal) initiates a data subject access request for BSN `123456789`
- **THEN** the `DataSubjectSearchService` MUST search all schemas marked as `containsPersonalData: true`
- **AND** the search MUST check all string-type properties in each schema for BSN matches
- **AND** the system MUST return a report listing:
  - All objects containing references to BSN `123456789`, grouped by schema
  - The verwerkingsactiviteit and doelbinding for each schema
  - All processing log entries for those objects (who accessed what, when, why)
  - Retention periods and calculated deletion dates per object
  - Any third-party recipients (ontvangers) the data has been shared with

#### Scenario: Cross-schema search with performance safeguards
- **GIVEN** OpenRegister contains 15 schemas marked as containing personal data with a combined 500,000 objects
- **WHEN** a data subject access request is initiated for BSN `987654321`
- **THEN** the search MUST use database indexes on BSN fields where available
- **AND** the search MUST complete within 30 seconds for initial results
- **AND** if full results require longer, the system MUST return a task ID for asynchronous retrieval
- **AND** the data subject MUST be notified (via Nextcloud notification) when the report is ready

#### Scenario: Export access report as PDF and machine-readable format
- **GIVEN** a data subject access report has been generated for BSN `123456789`
- **WHEN** the user exports the report
- **THEN** the system MUST generate both:
  - A PDF document using DocuDesk PDF generation (if available), containing all processing details in human-readable Dutch
  - A JSON export conforming to the GDPR data portability format
- **AND** the export itself MUST be logged as a processing activity with doelbinding `Inzageverzoek betrokkene Art 15 AVG`
- **AND** the PDF MUST include the organisation name, date of generation, and privacy officer contact details

#### Scenario: Track inzageverzoek deadline compliance
- **GIVEN** a data subject access request was filed on 2026-01-15
- **WHEN** the one-month deadline of 2026-02-15 approaches
- **THEN** the system MUST send a reminder notification to the privacy officer 7 days before the deadline
- **AND** if the deadline passes without the request being marked as fulfilled, the system MUST escalate the notification
- **AND** the request status, filing date, and completion date MUST be tracked in the verwerkingsregister

### Requirement: The system MUST support the right to rectification (recht op rectificatie, Art 16 AVG)
Data subjects MUST be able to request correction of inaccurate personal data. The system MUST support a structured rectification workflow with before/after evidence.

#### Scenario: Process a rectification request
- **GIVEN** data subject with BSN `123456789` reports that their address in schema `inwoners` is incorrect
- **WHEN** an authorized user processes the rectification request
- **THEN** the system MUST update the address field on the matching object
- **AND** the audit trail MUST record the change with:
  - `action`: `rectification`
  - `grondslag`: `Art 16 AVG — recht op rectificatie`
  - `changed`: the old and new values
  - `requestReference`: the rectification request identifier
- **AND** the data subject MUST be notified that the rectification is complete

#### Scenario: Rectification propagation to linked systems
- **GIVEN** the rectified data in schema `inwoners` is referenced by objects in schemas `bezwaarschriften` and `meldingen` (via `$ref` or BSN lookup)
- **WHEN** the rectification is processed
- **THEN** the system MUST identify all objects referencing the corrected data
- **AND** generate a report listing which related objects may need updating
- **AND** the privacy officer MUST be notified of potential cascade rectification needs

#### Scenario: Reject rectification of factual records
- **GIVEN** a data subject requests rectification of a medical assessment conclusion in schema `keuringen`
- **WHEN** the assessment is a professional judgment, not a factual data error
- **THEN** the system MUST allow the privacy officer to reject the rectification with reason
- **AND** record the rejection with the legal basis in the audit trail
- **AND** allow the data subject's objection statement to be attached to the record

### Requirement: The system MUST support the right to erasure (recht op vergetelheid, Art 17 AVG)
Data subjects MUST be able to request deletion of their personal data, subject to legal retention obligations. The system MUST evaluate each object against its retention schedule and legal basis before erasure, and provide anonymization as an alternative where full deletion conflicts with archival obligations.

#### Scenario: Process erasure request with no retention conflict
- **GIVEN** person with BSN `123456789` requests erasure
- **AND** objects referencing this BSN in schema `meldingen` have no legal retention requirement or the retention period has expired
- **WHEN** the erasure request is processed
- **THEN** all objects in `meldingen` referencing BSN `123456789` MUST be deleted or anonymized
- **AND** an immutable audit trail entry MUST record the erasure with:
  - `action`: `erasure`
  - `grondslag`: `Art 17 AVG — recht op vergetelheid`
  - `objectCount`: number of objects affected
  - `method`: `deletion` or `anonymization`

#### Scenario: Process erasure request with retention conflict (Archiefwet)
- **GIVEN** person with BSN `123456789` requests erasure
- **AND** objects in schema `bezwaarschriften` have a 10-year legal retention period under Archiefwet/selectielijst that has not yet expired
- **WHEN** the erasure request is evaluated
- **THEN** the system MUST flag these objects as retention-blocked
- **AND** the report MUST explain which legal basis prevents erasure: "Archiefwet 1995 — selectielijst categorie 1.1, bewaartermijn tot [date]"
- **AND** processing of the retained data MUST be restricted to the archival purpose only (opslagbeperking)
- **AND** the data subject MUST be informed of the retention reason and expected deletion date

#### Scenario: Anonymization as alternative to deletion
- **GIVEN** an erasure request targets objects that must be retained for statistical purposes but no longer require identification
- **WHEN** the privacy officer chooses anonymization over deletion
- **THEN** the system MUST replace all PII fields (detected via `EntityRecognitionHandler` or manually marked) with anonymized placeholders
- **AND** the anonymized object MUST remain in the register for statistical/archival purposes
- **AND** the anonymization MUST be irreversible (no mapping table retained)
- **AND** the audit trail MUST record which fields were anonymized

#### Scenario: Erasure propagation to third-party processors
- **GIVEN** the verwerkingsactiviteit for the erased data lists a third-party verwerker `Extern ICT-bedrijf`
- **WHEN** the erasure is completed in OpenRegister
- **THEN** the system MUST generate a notification to the privacy officer listing third parties that must be informed of the erasure per Art 17(2) AVG
- **AND** the notification MUST include the verwerker name, contact details from the verwerkersovereenkomst, and the specific data that was erased

### Requirement: The system MUST support the right to data portability (recht op dataportabiliteit, Art 20 AVG)
Data subjects MUST be able to receive their personal data in a structured, commonly used, and machine-readable format, and have the right to transmit that data to another controller.

#### Scenario: Export personal data in machine-readable format
- **GIVEN** person with BSN `123456789` requests data portability
- **WHEN** the export is generated
- **THEN** the system MUST produce a JSON file containing all personal data across all schemas
- **AND** the JSON MUST use a standardized structure with schema names as keys and object arrays as values
- **AND** only data processed on the basis of consent (Art 6(1)(a)) or contract (Art 6(1)(b)) MUST be included (not data processed under legal obligation)
- **AND** the export MUST be downloadable as a ZIP archive

#### Scenario: Direct transfer to another controller
- **GIVEN** a data portability export has been generated
- **WHEN** the data subject requests transfer to another controller's system
- **THEN** the system MUST support export via API (POST to a specified endpoint) where technically feasible
- **AND** the transfer MUST be logged in the audit trail with the receiving controller's identity

#### Scenario: Exclude derived and aggregated data from portability export
- **GIVEN** schema `risicoprofielen` contains algorithmically derived risk scores based on the data subject's personal data
- **WHEN** a data portability request is processed
- **THEN** the derived risk scores MUST NOT be included in the export (Art 20 applies to data "provided by" the data subject)
- **AND** the export report MUST note which schemas were excluded and why

### Requirement: The system MUST support Data Protection Impact Assessments (DPIA, Art 35 AVG)
For processing activities that pose a high risk to data subjects' rights and freedoms, the system MUST support DPIA documentation, track DPIA status per verwerkingsactiviteit, and enforce DPIA completion before processing begins when required by Art 35 criteria or the AP's DPIA-verplichtingenlijst.

#### Scenario: Flag processing activity as DPIA-required
- **GIVEN** verwerkingsactiviteit `Geautomatiseerde besluitvorming bijstandsaanvragen` involves automated decision-making (Art 22) and processes special category data (Art 9)
- **WHEN** the privacy officer evaluates the activity
- **THEN** the system MUST flag `dpiaVereist: true` based on Art 35(3) criteria
- **AND** the system MUST prevent the verwerkingsactiviteit status from being set to `actief` until a DPIA is completed and linked

#### Scenario: Document DPIA within the verwerkingsregister
- **GIVEN** verwerkingsactiviteit `Cameratoezicht openbare ruimte` requires a DPIA
- **WHEN** the privacy officer completes the DPIA
- **THEN** the DPIA record MUST be stored as a linked object containing:
  - `beschrijving`: systematic description of processing operations
  - `noodzakelijkheid`: assessment of necessity and proportionality
  - `risicobeoordeling`: risk assessment for data subjects
  - `maatregelen`: planned mitigating measures
  - `adviesFG`: DPO advice and whether it was followed
  - `consultatieDatum`: date of AP consultation (if applicable, per Art 36)
  - `status`: `concept`, `afgerond`, `herzien_nodig`
- **AND** the DPIA MUST be linked to the verwerkingsactiviteit

#### Scenario: DPIA review trigger on significant change
- **GIVEN** verwerkingsactiviteit `Fraudedetectie` has a completed DPIA
- **WHEN** the data categories are expanded to include `strafrechtelijke gegevens` (Art 10 AVG)
- **THEN** the system MUST set the DPIA status to `herzien_nodig`
- **AND** notify the privacy officer that the DPIA must be reviewed due to a material change
- **AND** the verwerkingsactiviteit MUST display a warning until the DPIA review is completed

### Requirement: The system MUST track consent as a legal basis for processing (Art 6(1)(a) and Art 7 AVG)
When processing is based on consent, the system MUST record, manage, and prove consent per data subject, per processing purpose, with the ability to withdraw consent at any time.

#### Scenario: Record consent for a specific processing activity
- **GIVEN** verwerkingsactiviteit `Nieuwsbriefverzending` has `grondslag: Toestemming (Art 6 lid 1 sub a AVG)`
- **WHEN** data subject with BSN `123456789` gives consent via an intake form
- **THEN** a consent record MUST be created linking:
  - `betrokkene`: BSN `123456789`
  - `verwerkingsactiviteitId`: UUID of `Nieuwsbriefverzending`
  - `consentDatum`: timestamp of consent
  - `consentMethode`: `digitaal formulier` (with reference to the form submission)
  - `status`: `verleend`
- **AND** the consent record MUST be stored in a dedicated consent schema

#### Scenario: Withdraw consent and cease processing
- **GIVEN** data subject with BSN `123456789` withdraws consent for `Nieuwsbriefverzending`
- **WHEN** the withdrawal is processed
- **THEN** the consent record status MUST be updated to `ingetrokken` with the withdrawal timestamp
- **AND** all future processing under this verwerkingsactiviteit for this data subject MUST be blocked
- **AND** existing data processed under the withdrawn consent MUST be evaluated for deletion (unless another legal basis applies)
- **AND** the withdrawal MUST be as easy as giving consent (Art 7(3) AVG)

#### Scenario: Prove consent for AP audit
- **GIVEN** the Autoriteit Persoonsgegevens requests proof of consent for verwerkingsactiviteit `Klanttevredenheidsonderzoek`
- **WHEN** the privacy officer queries consent records for this activity
- **THEN** the system MUST return all consent records with:
  - Who consented (betrokkene identifier)
  - When they consented (timestamp)
  - What they consented to (verwerkingsactiviteit details)
  - How consent was obtained (methode and evidence)
  - Current status (verleend/ingetrokken)
- **AND** the consent records MUST be immutable (withdrawal creates a new record, does not modify the original)

### Requirement: Third-party processors (verwerkers) MUST be registered with verwerkersovereenkomst tracking
All third parties that process personal data on behalf of the organisation MUST be registered in the verwerkingsregister with their processor agreement details, conforming to Art 28 AVG. The `avg-bundle.json` `verwerker` schema was renamed to `processor` by the `verwerkingsregister-i18n` change; its property names below use the renamed English keys.

#### Scenario: Register a third-party processor
- **GIVEN** the organisation uses `CloudHosting B.V.` for document storage
- **WHEN** the privacy officer registers the processor
- **THEN** the processor record MUST include:
  - `name`: `CloudHosting B.V.`
  - `chamberOfCommerceNumber`: `12345678`
  - `contactPerson`: `privacy@cloudhosting.nl`
  - `agreementDate`: `2025-03-01`
  - `agreementExpiresAt`: `2027-03-01`
  - `subProcessors`: `["AWS EU-West", "Backup B.V."]`
  - `internationalTransferDetails`: `Servers in EU, geen doorgifte buiten EER`
  - `securityCertifications`: `ISO 27001, SOC 2 Type II`

#### Scenario: Alert on expiring processor agreement
- **GIVEN** processor `CloudHosting B.V.` has an `agreementExpiresAt` of `2027-03-01`
- **WHEN** the current date is within 90 days of expiration
- **THEN** the system MUST send a notification to the privacy officer
- **AND** the processor record MUST display a warning indicator in the UI

#### Scenario: Link processor to processing activities
- **GIVEN** processor `CloudHosting B.V.` is registered
- **WHEN** verwerkingsactiviteit `Documentopslag en -verwerking` lists this processor
- **THEN** the Art 30 export MUST include the processor details alongside the processing activity
- **AND** if the processor is deactivated, all linked verwerkingsactiviteiten MUST display a compliance warning

### Requirement: The Art 30 register MUST be exportable for the Autoriteit Persoonsgegevens
The complete verwerkingsregister MUST be exportable in formats suitable for AP supervision, internal audit, and FG/DPO reporting. The export MUST conform to the VNG model verwerkingsregister template structure.

#### Scenario: Export complete Art 30 register as structured document
> **Carve-out — the PDF's column labels stay Dutch by design.** This is human-readable display text
> for a citizen-facing/AP-facing compliance document mandated by the VNG model verwerkingsregister
> template, not a code identifier — `verwerkingsregister-i18n` explicitly did not translate it.

- **GIVEN** 25 verwerkingsactiviteiten are defined with linked schemas, processors, and DPIAs
- **WHEN** the privacy officer triggers `GET /api/verwerkingsregister/export?format=pdf`
- **THEN** the system MUST generate a PDF document (via DocuDesk if available) listing all activities with:
  - Naam, doel (doelbinding), grondslag, categorieën persoonsgegevens, categorieën betrokkenen
  - Ontvangers, bewaartermijn, beveiligingsmaatregelen, verwerkerinformatie
  - DPIA status per activity, doorgifte details
  - Date of generation, organisation name, FG/DPO contact details
- **AND** the format MUST follow the VNG model verwerkingsregister structure

#### Scenario: Export as machine-readable JSON
- **GIVEN** the privacy officer requests `GET /api/verwerkingsregister/export?format=json`
- **THEN** the system MUST return a JSON document conforming to a documented JSON Schema
- **AND** each verwerkingsactiviteit MUST include all Art 30 mandatory fields plus linked schema UUIDs
- **AND** the JSON MUST be importable back into OpenRegister for migration or backup purposes

#### Scenario: Export as CSV for spreadsheet analysis
- **GIVEN** the privacy officer requests `GET /api/verwerkingsregister/export?format=csv`
- **THEN** the system MUST return a CSV file with one row per verwerkingsactiviteit
- **AND** multi-value fields (categorieën, ontvangers) MUST be semicolon-separated within their columns
- **AND** the CSV MUST use UTF-8 encoding with BOM for Excel compatibility

#### Scenario: Incremental export since last AP report
- **GIVEN** the previous AP export was generated on 2025-06-01
- **WHEN** the privacy officer requests an incremental export with `?since=2025-06-01`
- **THEN** the export MUST include only verwerkingsactiviteiten that were created or modified after that date
- **AND** the export MUST clearly mark which activities are new vs. modified

### Requirement: Automated PII detection MUST flag unregistered personal data processing
The system MUST leverage the existing `EntityRecognitionHandler` and `GdprEntity` infrastructure to automatically detect personal data in schemas not yet marked as containing personal data, and generate compliance alerts.

#### Scenario: Scheduled PII scan across all schemas
- **GIVEN** the administrator has configured a weekly PII detection scan
- **WHEN** the scan runs across all schemas
- **THEN** the `EntityRecognitionHandler` MUST analyze a sample of objects from each schema (configurable sample size, default 100 objects)
- **AND** for each schema where PII is detected but `containsPersonalData` is `false`, a compliance alert MUST be generated
- **AND** the alert MUST include: schema name, detected entity types (BSN, email, phone, name, address, IBAN), confidence scores, and sample count

#### Scenario: Real-time PII detection on object creation
- **GIVEN** schema `projectnotities` is NOT marked as containing personal data
- **WHEN** a new object is created containing text `Overleg met Jan de Vries (BSN 123456789) over zijn WMO-aanvraag`
- **THEN** the `EntityRecognitionHandler` MUST detect PII entities: `PERSON: Jan de Vries`, `BSN: 123456789`
- **AND** the detected entities MUST be stored as `GdprEntity` records linked to the object
- **AND** a notification MUST be sent to the privacy officer suggesting the schema be linked to a verwerkingsactiviteit

#### Scenario: PII detection respects detection method configuration
- **GIVEN** the file settings configure `entityRecognitionMethod: hybrid` (combining regex + OpenAnonymiser)
- **WHEN** PII detection runs
- **THEN** both regex patterns (fast, local) and the OpenAnonymiser API (Dutch-focused, higher accuracy) MUST be used
- **AND** results MUST be deduplicated across methods
- **AND** the detection method MUST be recorded on each `GdprEntity` record for audit purposes

### Requirement: Retention enforcement MUST automatically trigger deletion or anonymization
When an object's retention period expires and its archivering status permits destruction, the system MUST automatically initiate deletion or anonymization workflows, integrating with the `archivering-vernietiging` spec's retention infrastructure.

#### Scenario: Automatic deletion on retention expiry
- **GIVEN** objects in schema `meldingen` have `bewaartermijn: P5Y` configured via the linked verwerkingsactiviteit
- **AND** object `melding-001` was created on 2020-01-15 and has `archiefnominatie: vernietigen`
- **WHEN** the retention enforcement job runs after 2025-01-15
- **THEN** the system MUST queue `melding-001` for destruction per the `archivering-vernietiging` spec's multi-step approval workflow
- **AND** if auto-approval is configured, the object MUST be deleted with an audit trail entry recording the legal basis

#### Scenario: Retention conflict between AVG and Archiefwet
- **GIVEN** verwerkingsactiviteit specifies `bewaartermijn: P2Y` for data minimization
- **AND** the schema's archival configuration specifies `bewaartermijn: P10Y` per selectielijst
- **WHEN** the 2-year AVG retention expires
- **THEN** the system MUST NOT delete the object (Archiefwet takes precedence)
- **AND** the system MUST restrict processing to archival purposes only
- **AND** the object MUST be flagged as `avgRetentionExpired: true, archiefRetentionActive: true`
- **AND** access MUST be limited to users with archival roles
- @e2e exclude in part: behaviour with no screen of its own; that the object is kept and the conflict reported under RETENTION_CLOCKS_DISAGREE is asserted by phpunit:Service\AvgRetentionClockDisagreementScenarioTest::testAnObjectWhoseArchivalClockStillRunsIsKeptAndTheConflictReported (the `avgRetentionExpired` and `archiefRetentionActive` flags and the archival-role access limit are not asserted there)

#### Scenario: Pseudonymization on partial retention expiry
- **GIVEN** verwerkingsactiviteit `Statistisch onderzoek` requires data retention for 20 years but PII retention for only 2 years
- **WHEN** the PII retention period expires
- **THEN** the system MUST pseudonymize identifying fields while retaining non-identifying data
- **AND** the pseudonymization mapping MUST be stored separately with its own shorter retention period
- **AND** the audit trail MUST record the pseudonymization event

### Requirement: Multi-tenant privacy isolation MUST prevent cross-organisation data access
In multi-tenant deployments, personal data and the verwerkingsregister MUST be strictly isolated between organisations. One organisation's privacy officer MUST NOT be able to access another organisation's processing register or personal data.

#### Scenario: Organisation-scoped verwerkingsregister
- **GIVEN** organisations `Gemeente Utrecht` and `Gemeente Amersfoort` share an OpenRegister instance
- **WHEN** the privacy officer of `Gemeente Utrecht` queries the verwerkingsregister
- **THEN** only verwerkingsactiviteiten belonging to `Gemeente Utrecht` MUST be returned
- **AND** the MagicMapper's organisation filter (existing RBAC) MUST enforce this isolation at the query level
- **AND** cross-organisation data access attempts MUST be logged as security events
- @e2e exclude covered in part by Controller\VerwerkingsactiviteitenControllerA24GoldenTest::testIndexIsTenantScoped and Controller\ProcessingActivitiesScopeTest::testANonAdminListsTheActivitiesOfTheirActiveOrganisationOnly (a privacy officer in two organisations with one active lists only the active one's activities) (phpunit: a member of one organisation lists only that organisation's activities, a caller without an organisation lists none, an administrator lists all). Not asserted: the filter running in the MagicMapper query (the controller filters the activities it read through the visibility service), and a security event for a cross-organisation attempt, which is not logged

#### Scenario: Data subject request scoped to organisation
- **GIVEN** person with BSN `123456789` has data in both `Gemeente Utrecht` and `Gemeente Amersfoort`
- **WHEN** `Gemeente Utrecht` processes a data subject access request
- **THEN** the report MUST only include data within `Gemeente Utrecht`'s schemas
- **AND** the system MUST NOT reveal that the data subject also has data in another organisation's schemas
- @e2e exclude {in part: an API answer with no screen of its own; asserted by phpunit:Controller\ProcessingLogControllerA24GoldenTest::testTheExtractWithinRange (an FG of org-a asks the per-subject extract, which reads with org-a as its scope and answers only subject, period, count and reads, so nothing names another organisation) and phpunit:Db\ProcessingLogMapperScopeGoldenTest::testAScopedReadRefusesOtherTenantsAndConfidentialEntries (the subject read carries the organisation_id predicate); the extract covers the processing log, a full access report across the organisation's schemas is not built}

#### Scenario: Art 30 export scoped to organisation
- **GIVEN** the AP requests the verwerkingsregister from `Gemeente Amersfoort`
- **WHEN** the export is generated
- **THEN** the export MUST contain only `Gemeente Amersfoort`'s processing activities
- **AND** no data, schema references, or processor information from other organisations MUST be included
- @e2e exclude covered by Controller\VerwerkingsactiviteitenControllerA24GoldenTest::testTheAccountabilityReportIsTenantScoped (phpunit)

### Requirement: An audit trail specifically for privacy operations MUST be maintained
All privacy-specific operations (data subject requests, consent changes, DPIA actions, erasure operations) MUST be tracked in a dedicated privacy audit trail that is separate from the general object audit trail, ensuring privacy operations cannot be obscured in high-volume general logs.

#### Scenario: Privacy operation creates dedicated audit entry
- **GIVEN** a data subject access request is filed for BSN `123456789`
- **WHEN** the request is processed and completed
- **THEN** the privacy audit trail MUST contain entries for:
  - `inzageverzoek_ontvangen`: filing date, data subject identifier, requesting channel
  - `inzageverzoek_verwerkt`: search scope, schemas searched, objects found
  - `inzageverzoek_afgerond`: completion date, report generated, delivery method
- **AND** each entry MUST include the processing officer's identity and timestamp

#### Scenario: Privacy audit trail is immutable and exportable
- **GIVEN** 200 privacy operations have been recorded over the past year
- **WHEN** the privacy officer exports the privacy audit trail
- **THEN** the export MUST include all operations with timestamps, actors, and outcomes
- **AND** the entries MUST be hash-chained (per `audit-trail-immutable` spec) for tamper evidence
- **AND** the export MUST be available in both PDF and JSON formats

#### Scenario: Privacy audit trail retention
- **GIVEN** privacy audit trail entries exist
- **WHEN** the retention period for the general audit trail expires
- **THEN** privacy audit trail entries MUST be retained for at least the accountability period (typically the statute of limitations for AP enforcement, 5 years under UAVG)
- **AND** privacy audit trail entries MUST NOT be automatically deleted with general audit trail cleanup

### Requirement: The system MUST surface schemas with detected PII but no processing-activity annotation

The system MUST provide a compliance check that lists every `(register, schema)` pair where personal-data entities have been recorded in the GDPR entity store but neither the schema nor its enclosing register carries the `x-openregister-processing-activity` annotation key in its `configuration` column. Each row returned MUST be operator-actionable: annotate the schema or register with a processing-activity reference, remove the personal data, or document a rationale for the gap.

`AvgComplianceService::findUnannotatedSchemasWithPii()` aggregates `oc_openregister_entities` joined against `oc_openregister_entity_relations` by `(register_id, schema_id)`, counts the distinct PII rows per pair, then filters out any pair where the schema OR the register carries a non-empty string value under the `x-openregister-processing-activity` key in its configuration. The check is also exposed via `AvgComplianceService::runAllChecks()` for a compliance-dashboard envelope.

#### Scenario: Schema and register both lack the annotation, PII present
- **GIVEN** schema `inwoners` and its enclosing register `brp` exist
- **AND** 12 `GdprEntity` rows are linked via `entity_relations` to objects in `(brp, inwoners)`
- **AND** neither `inwoners.configuration['x-openregister-processing-activity']` nor `brp.configuration['x-openregister-processing-activity']` is set to a non-empty string
- **WHEN** `findUnannotatedSchemasWithPii()` is called
- **THEN** the result MUST contain one envelope for `(brp, inwoners)` with `piiCount: 12`, `registerHasAnnotation: false`, `schemaHasAnnotation: false`, and `schemaTitle` populated from `SchemaMapper::find()` (or empty string on lookup failure)
- @e2e exclude covered by tests/Unit/Service/AvgComplianceServiceGoldenTest.php::testOnlyRowsWithoutAnyAttributionAreReported (phpunit)

#### Scenario: Schema carries the annotation
- **GIVEN** PII is detected for `(brp, inwoners)`
- **AND** `inwoners.configuration['x-openregister-processing-activity']` equals `"verwerkings-act-uuid-abc"`
- **WHEN** the check runs
- **THEN** the `(brp, inwoners)` pair MUST be omitted from the result
- @e2e exclude covered by tests/Unit/Service/AvgComplianceServiceGoldenTest.php::testASchemaCarryingTheAnnotationIsLeftOut (phpunit)

#### Scenario: Register carries the annotation (schema inherits)
- **GIVEN** PII is detected for `(brp, inwoners)`
- **AND** `inwoners.configuration` has no annotation key but `brp.configuration['x-openregister-processing-activity']` equals `"verwerkings-act-uuid-xyz"`
- **WHEN** the check runs
- **THEN** the `(brp, inwoners)` pair MUST be omitted (register-level annotation satisfies the check for all schemas in that register)
- @e2e exclude covered by tests/Unit/Service/AvgComplianceServiceGoldenTest.php::testOnlyRowsWithoutAnyAttributionAreReported (phpunit)

#### Scenario: Legacy entity_relations row without register_id or schema_id
- **GIVEN** an `entity_relations` row predates the disambiguation migration and has empty `register_id` or empty `schema_id`
- **WHEN** the aggregation result is iterated
- **THEN** the row MUST be skipped (it cannot be attributed to a `(register, schema)` pair) and MUST NOT contribute to the issues list
- @e2e exclude covered by tests/Unit/Service/AvgComplianceServiceGoldenTest.php::testOnlyRowsWithoutAnyAttributionAreReported (phpunit)

#### Scenario: Aggregation query failure degrades gracefully
- **GIVEN** the underlying database join throws (e.g., schema migration mid-flight)
- **WHEN** `findUnannotatedSchemasWithPii()` is called
- **THEN** the method MUST log a warning with message `[AVG compliance] Failed to aggregate PII by schema` and the exception message in context
- **AND** the method MUST return an empty array (the dashboard treats this as "no issues this run")
- @e2e exclude covered by tests/Unit/Service/AvgComplianceServiceGoldenTest.php::testFailingOrEmptyAggregationReportsNothing (phpunit)

#### Scenario: Register or schema lookup failure during annotation check
- **GIVEN** a `(register_id, schema_id)` pair appears in the aggregation result
- **AND** `RegisterMapper::find()` throws `DoesNotExistException` or any other Throwable for that `register_id`
- **WHEN** `registerHasAnnotation()` evaluates the register
- **THEN** the method MUST treat the register as not annotated (return `false`) rather than propagating the exception
- **AND** the same fallback MUST apply to `schemaHasAnnotation()` when `SchemaMapper::find()` throws
- **AND** `resolveSchemaTitle()` MUST return an empty string on any lookup failure (best-effort title resolution)
- @e2e exclude covered by tests/Unit/Service/AvgComplianceServiceGoldenTest.php::testOnlyRowsWithoutAnyAttributionAreReported (phpunit)

#### Notes
- Both annotation checks call the mapper with `_rbac: false, _multitenancy: false` — the compliance scan deliberately bypasses tenant filtering so an organisation-scoped privacy officer sees gaps across all registers visible to the scan. The caller is responsible for restricting visibility of the result to authorised users.
- The annotation key is exposed as the public constant `AvgComplianceService::ANNOTATION_KEY` so other services may reuse the same key when writing the annotation. The value is expected to be a non-empty string (e.g., a verwerkingsactiviteit UUID); empty strings or non-string values do NOT satisfy the check.

### Requirement: The system MUST expose the data-subject rights as an admin-gated DSAR HTTP surface

> **Scope correction.** This requirement describes real, shipped code — `DsarController` — not
> aspirational functionality. It was originally left out of this change's delta on the mistaken
> assumption that nothing here was built yet; `verwerkingsregister-i18n` renames these methods and
> routes in the same PR as the `Verwerkingsactiviteit` entity fields.

`DsarController` MUST provide the shipped HTTP slice of the AVG data-subject rights as a thin wrapper over `DsarService` and `AvgComplianceService`. Every endpoint MUST require membership of the Nextcloud `admin` group, returning HTTP 403 before doing any work otherwise, because DSAR operations span the whole register surface and bypass per-schema RBAC.

- `access` (renamed from `inzage`, Art 15) MUST accept `subject` (required), optional `type`, and optional `mode` (`exact` default or `ilike`), delegate to `DsarService::findObjectsForSubject()`, and return `{subject, type, count, results}`. A missing `subject` MUST return HTTP 422.
- `portability` (renamed from `portabiliteit`, Art 20) MUST use the same lookup but reduce the envelope to the machine-readable export shape `{subject, generated, count, objects}` (object payloads only, no match annotations).
- `erasure` (renamed from `vergetelheid`, Art 17) MUST accept `subject` (required), optional `type`, and a `dryRun` boolean; when `dryRun` is true it MUST return the matches without erasing. It MUST delegate to `DsarService::eraseObjectsForSubject()` and return the service summary.
- `rectification` (renamed from `rectificatie`, Art 16) MUST require `objectId` (non-zero int) and a non-empty `changes` object, returning HTTP 422 when either is missing, HTTP 404 when the object is not found / the update fails, and delegate to `DsarService::rectifyObjectForSubject()`.
- `compliance` (unchanged, already English) MUST return `AvgComplianceService::runAllChecks()`.

Routes move accordingly: `/api/avg/inzage` → `/api/avg/access`, `/api/avg/portabiliteit` → `/api/avg/portability`, `/api/avg/vergetelheid` → `/api/avg/erasure`, `/api/avg/rectificatie` → `/api/avg/rectification`.

#### Scenario: DSAR endpoints are admin-gated
- **GIVEN** a non-admin authenticated user
- **WHEN** they call any of `access`, `portability`, `erasure`, `rectification`, or `compliance`
- **THEN** the response MUST be HTTP 403 with `{error}` and no DSAR work MUST be performed
- @e2e exclude an admin API with no screen of its own; asserted by phpunit:Controller\DsarControllerBehaviourTest::testANonAdminIsRefused and Controller\DsarControllerBehaviourTest::testAGuestIsRefused

#### Scenario: Inzage requires a subject
- **GIVEN** an admin calls `access` (renamed from `inzage`) with no `subject`
- **THEN** the response MUST be HTTP 422 with `{error: "`subject` query parameter is required"}`
- **AND** a valid call MUST return `{subject, type, count, results}` from `DsarService::findObjectsForSubject()`
- @e2e exclude an admin API with no screen of its own; asserted by phpunit:Controller\DsarControllerBehaviourTest::testASubjectIsRequired and Controller\DsarControllerBehaviourTest::testAccessDefaultsToExactModeWithoutAType

#### Scenario: Erasure supports dry-run
- **GIVEN** an admin calls `erasure` with `dryRun=true` for a subject with matches
- **WHEN** the request is processed
- **THEN** the matches MUST be returned without any object being erased
- @e2e exclude covered by tests/Unit/Service/DsarServiceGoldenTest.php::testDsarMatchesGolden (data set "erase dry run") (phpunit)

#### Scenario: Rectification validates input
- **GIVEN** an admin calls `rectification` with `objectId=0` or empty `changes`
- **THEN** the response MUST be HTTP 422
- **AND** a valid call against a non-existent object MUST return HTTP 404 with `{error, objectId}`
- @e2e exclude an admin API with no screen of its own; asserted by phpunit:Controller\DsarControllerBehaviourTest::testRectificationNeedsAnObjectId, Controller\DsarControllerBehaviourTest::testRectificationNeedsNonEmptyChanges and Controller\DsarControllerBehaviourTest::testRectificationReportsAMissingObject

### Requirement: The system MUST provide a detected-PII entity registry API

`GdprEntitiesController` MUST expose a read + delete API over the `openregister_entities` / `openregister_entity_relations` tables holding PII detected by the entity-recognition pipeline. `index` MUST support `limit`/`offset` pagination and `search` (iLike on value), `type`, and `category` filters, returning `{success, data, count, limit, offset}` where each entity carries its `relationCount`. `show` MUST return the entity plus its relations, or HTTP 404 when absent. `getTypes` and `getCategories` MUST return the distinct sorted type / category values. `getStats` MUST return `{totalEntities, totalRelations, byType, byCategory}`. `destroy` MUST delete a single entity by id, returning HTTP 404 when absent. All operational failures MUST be logged and surfaced as HTTP 500 with `{success: false, message}`.

#### Scenario: List detected entities with filters and pagination
- **GIVEN** detected entities of multiple types exist
- **WHEN** `index` is called with `type=BSN&limit=25&offset=0`
- **THEN** the response MUST be `{success: true, data, count, limit: 25, offset: 0}`
- **AND** `count` MUST be the total matching the filters (not the page size)
- **AND** each entity MUST include its `relationCount`
- @e2e exclude covered by tests/Unit/Controller/GdprEntitiesControllerTest.php::testATypeFilteredPageReportsTheFilteredTotalAndRelationCounts (phpunit)

#### Scenario: Entity statistics
- **WHEN** `getStats` is called
- **THEN** the response data MUST include `totalEntities`, `totalRelations`, `byType`, and `byCategory`
- @e2e exclude covered by tests/Unit/Controller/GdprEntitiesControllerTest.php::testGetStatsSuccess (phpunit)

#### Scenario: Delete a detected entity
- **GIVEN** an entity with a given id exists
- **WHEN** `destroy` is called for that id
- **THEN** the entity MUST be deleted and the response MUST be `{success: true}`
- **AND** a non-existent id MUST return HTTP 404
- @e2e exclude covered by tests/Unit/Controller/GdprEntitiesControllerTest.php::testDestroySuccess and ::testDestroyNotFound (phpunit)

### Requirement: The system MUST locate and erase a data subject's objects across PII-indexed entities

`DsarService` MUST find every object that references a data subject by matching
the subject value against the `GdprEntity` index (`openregister_entities`) joined
to `openregister_entity_relations`, deduplicating by object uuid (preferred) or
legacy int id, and returning an inzage envelope of `{object, gdprEntities}` per
matched object (Art 15). It MUST support an erase flow (Art 17 vergetelheid) that
soft-deletes each matched object — recording `deletedBy`, `deletedAt`, a
`reason` of `avg-vergetelheid`, and the subject — with a `dryRun` mode that
returns the match set without erasing. The subject value MUST be escaped for SQL
`LIKE` wildcards before matching, so an admin cannot pass `%` or `_` to match (and
in the erase path, delete) every PII row.

#### Scenario: Find returns one envelope per matched object
- **GIVEN** a subject email `jan@example.nl` referenced by GdprEntity rows on two objects
- **WHEN** `findObjectsForSubject('jan@example.nl')` is called
- **THEN** the result MUST contain two envelopes, each with the object's `jsonSerialize()` payload and the matching `gdprEntities`
- **AND** entity hits for the same object MUST be grouped into a single envelope
- @e2e exclude covered by tests/Unit/Service/DsarServiceGoldenTest.php::testDsarMatchesGolden (data set "find exact") (phpunit)

#### Scenario: LIKE wildcards in the subject are escaped
- **GIVEN** an admin calls the erase flow with subject `%@%`
- **WHEN** `eraseObjectsForSubject('%@%')` matches entities
- **THEN** the `%` characters MUST be escaped before the `LIKE` comparison so they match literally, not as wildcards
- **AND** the call MUST NOT erase every PII-referencing object
- @e2e exclude covered by tests/Unit/Service/DsarServiceGoldenTest.php::testDsarMatchesGolden (data set "erase wildcard subject") (phpunit)

#### Scenario: Dry-run erase returns matches without writing
- **GIVEN** three objects reference a subject
- **WHEN** `eraseObjectsForSubject($subject, dryRun: true)` is called
- **THEN** the summary MUST report `matchedCount: 3` and an empty `erased` list
- **AND** no object MUST be soft-deleted
- @e2e exclude a service result with no screen of its own; asserted by phpunit:Service\DsarServiceGoldenTest::testDsarMatchesGolden (case 'erase dry run')

#### Scenario: Erase soft-deletes with vergetelheid metadata
- **GIVEN** an object referencing the subject and a non-dry-run erase
- **WHEN** `eraseObjectsForSubject($subject)` runs
- **THEN** each erased object MUST have its `deleted` metadata set with `reason: avg-vergetelheid` and the subject recorded
- **AND** the erased entry MUST report the object's uuid, register, and schema
- @e2e exclude a service result with no screen of its own; asserted by phpunit:Service\DsarServiceGoldenTest::testDsarMatchesGolden (case 'erase all')

### Requirement: DSAR write operations MUST attribute the audit trail to the configured processing activity

`DsarService` MUST tag every DSAR write (erasure and rectificatie) with the
operator-configured DSAR processing-activity uuid by calling
`ObjectEntity::setProcessingActivityId()` before persisting, so the existing
audit-trail hook records the legal basis. The activity reference MUST be read
from app-config key `dsar_processing_activity`, falling back to the
`dsar` activity code, and resolved through
`VerwerkingsactiviteitMapper::resolveReference()`; when neither resolves the
write MUST still proceed, falling back to the schema/register annotation.
`rectifyObjectForSubject()` MUST merge the requested field changes into the
object payload and persist them under this attribution (Art 16 rectificatie).

#### Scenario: Rectification merges changes and attributes the activity
- **GIVEN** the app-config key resolves to a DSAR verwerkingsactiviteit uuid
- **WHEN** `rectifyObjectForSubject($objectId, ['adres' => 'Nieuwstraat 1'])` is called
- **THEN** the object payload MUST be merged with the new `adres` value (other fields preserved)
- **AND** `setProcessingActivityId()` MUST be called with the resolved DSAR activity uuid before `update()`
- @e2e exclude a service result with no screen of its own; asserted by phpunit:Service\DsarServiceGoldenTest::testDsarMatchesGolden (case 'rectify')

#### Scenario: Unresolved activity does not block the write
- **GIVEN** no `dsar_processing_activity` is configured and no `dsar`-coded activity exists
- **WHEN** a DSAR erase or rectification runs
- **THEN** `getDsarProcessingActivityUuid()` MUST return `null`
- **AND** the write MUST still proceed (audit falls back to the schema/register annotation)
- @e2e exclude a service result with no screen of its own; asserted by phpunit:Service\DsarServiceGoldenTest::testDsarMatchesGolden (cases 'erase no activity' and 'erase activity unresolved')

#### Scenario: A missing object yields a null result, not an error
- **GIVEN** an object id that does not exist
- **WHEN** `rectifyObjectForSubject($missingId, $changes)` is called
- **THEN** the method MUST return `null` rather than throwing
- @e2e exclude a service result with no screen of its own; asserted by phpunit:Service\DsarServiceGoldenTest::testDsarMatchesGolden (case 'rectify missing')

### Requirement: Processing activities MUST be Art. 30(1)-complete, lifecycle-governed, and versioned via the audit trail (OR-PA-1)

The platform `Verwerkingsactiviteit` entity MUST carry every AVG
Art. 30(1) mandatory element: name, purpose (doelbinding), legal basis
(`rechtsgrond`) constrained to the six Art. 6(1) grounds (`consent` |
`contract` | `legal-obligation` | `vital-interests` | `public-task` |
`legitimate-interest`) with a statutory reference, a
`legitimateInterestAssessment` required when the basis is
`legitimate-interest`, a `specialCategories` flag with a mandatory
Art. 9 `specialCategoriesBasis` when set, categories of data subjects
and of personal data, (categories of) recipients, third-country
transfers with safeguards, retention period (ISO 8601 duration), and
security measures — plus a `confidential` flag (entries of the activity
are FG-only), `flagged` (fallback marker), owner and review-cycle
fields (`ownerUserId`, `reviewIntervalMonths`, `nextReviewAt`), and a
lifecycle `draft → active → retired`. Saves violating these constraints
MUST be rejected with HTTP 422 and a structured error naming the field.
Every mutation of an `active` activity MUST produce an immutable
audit-trail entry (per `audit-trail-immutable`) with prior versions
retrievable; `retired` activities MUST remain resolvable from existing
log and audit entries but MUST NOT accept new attribution.

#### Scenario: Legal basis outside the Art. 6 grounds is rejected
- **GIVEN** an activity being saved with `rechtsgrond: "because-we-want-to"`
- **WHEN** the save is processed
- **THEN** the response MUST be HTTP 422 with a structured error naming `rechtsgrond` and listing the six permitted grounds
- @e2e exclude a register save refusal with no screen of its own (the field is stored as legalBasis); asserted by phpunit:Db\VerwerkingsactiviteitMapperMigratedTest::testALegalBasisOutsideArticleSixIsRefusedListingTheSixGrounds and Controller\VerwerkingsactiviteitenControllerA24GoldenTest::testAnInvalidArgumentIsRefusedWith422AndOtherFailuresPropagate (a refusal is a 422 carrying its message)

#### Scenario: Special-category processing requires an Art. 9 basis
- **GIVEN** an activity being saved with `specialCategories: true` and an empty `specialCategoriesBasis`
- **WHEN** the save is processed
- **THEN** the save MUST be rejected with HTTP 422 naming the missing Art. 9 basis
- @e2e exclude a register save refusal with no screen of its own; asserted by phpunit:Db\VerwerkingsactiviteitMapperMigratedTest::testBasisDocumentsAreRequiredAndStored and Controller\VerwerkingsactiviteitenControllerA24GoldenTest::testAnInvalidArgumentIsRefusedWith422AndOtherFailuresPropagate (a refusal is a 422 carrying its message)

#### Scenario: Legitimate interest requires an assessment
- **GIVEN** an activity being saved with `rechtsgrond: legitimate-interest` and no `legitimateInterestAssessment`
- **WHEN** the save is processed
- **THEN** the save MUST be rejected with HTTP 422
- @e2e exclude a register save refusal with no screen of its own; asserted by phpunit:Db\VerwerkingsactiviteitMapperMigratedTest::testBasisDocumentsAreRequiredAndStored and Controller\VerwerkingsactiviteitenControllerA24GoldenTest::testAnInvalidArgumentIsRefusedWith422AndOtherFailuresPropagate (a refusal is a 422 carrying its message)

#### Scenario: Mutating an active activity leaves a retrievable version trail
- **GIVEN** an `active` activity with `bewaartermijn: P5Y`
- **WHEN** a privacy officer changes it to `P7Y`
- **THEN** an immutable audit-trail entry MUST record the before/after values, actor, and timestamp
- **AND** the previous version MUST remain retrievable for compliance evidence

#### Scenario: Retiring an activity preserves history and blocks new attribution
- **GIVEN** an `active` activity referenced by existing processing-log entries
- **WHEN** it is transitioned to `retired`
- **THEN** existing log and audit entries referencing it MUST remain intact and resolvable
- **AND** new processing MUST NOT be attributed to it (attribution resolution treats it as unresolvable, falling back per OR-PA-4)
- @e2e exclude attribution resolution has no screen; asserted by phpunit:Service\ProcessingAttributionTest::testARetiredActivityFallsBackToTheExistingFallback

#### Scenario: Review-due notification to the owner
- **GIVEN** an `active` activity with `ownerUserId: fg-user` and `nextReviewAt` within the configured review window
- **WHEN** the daily review sweep runs
- **THEN** `fg-user` MUST receive a Nextcloud notification (nl/en) linking to the activity

### Requirement: Apps MUST contribute processing activities and attribution declaratively via `x-openregister-processing` (OR-PA-2)

The system MUST treat the register- or schema-level annotation
`configuration['x-openregister-processing']` as the declarative source
of an app's processing contribution, with three blocks: `activities`
(a catalogue of the app's own processing activities, full Art. 30(1)
field set, keyed by `code`), `attribution` (a `default` activity
reference plus optional per-operation overrides for `read`, `create`,
`update`, `delete`, `export`), and `logReads` (boolean read-logging
opt-in, default `false`). On register import, catalogue entries MUST be
upserted by `code` within the organisation: created in lifecycle
`draft` when absent, and never overwriting fields of an existing
activity. Schema-level annotation inherits from register-level.
Attribution references MUST resolve via code or uuid. The legacy string
annotation `x-openregister-processing-activity` MUST remain valid as
shorthand for `attribution.default`; when both are present at the same
level the new dialect wins. Saving a schema or register with a
malformed annotation (unknown keys, catalogue entry violating OR-PA-1
constraints, non-boolean `logReads`, unresolvable-by-shape attribution)
MUST fail with HTTP 422 and a structured error, mirroring the
`x-openregister-notifications` validation contract. The imperative path
(`VerwerkingsactiviteitenController` CRUD,
`ObjectEntity::setProcessingActivityId()`) MUST remain available as
fallback for dynamic attribution.

#### Scenario: Register import seeds the app's catalogue as drafts
- **GIVEN** an app register whose `x-openregister-processing.activities` declares "Behandelen omgevingsvergunning" with purpose, `rechtsgrond: public-task`, betrokkenen, ontvangers, and `bewaartermijn`
- **WHEN** the register import runs on a fresh organisation
- **THEN** the activity MUST exist in the platform verwerkingsregister in lifecycle `draft`, organisation-scoped
- **AND** activation MUST require an explicit lifecycle transition by an authorised user
- @e2e exclude a backend import path with no screen of its own; asserted by phpunit:Service\Gdpr\ProcessingCatalogueSeederTest::testASchemaBlockWithACodeIsSeededAsADraft and Service\Gdpr\ProcessingCatalogueSeederTest::testEveryCodeIsWrittenOnceFromEveryPlaceItCanBeDeclared

#### Scenario: Re-import never overwrites privacy-officer edits
- **GIVEN** a seeded activity whose `doelbinding` was amended and which was activated by the privacy officer
- **WHEN** the app's register import runs again with the original catalogue text
- **THEN** the existing activity MUST be left unmodified (matched by `code`, no field overwritten, no duplicate created)
- @e2e exclude a backend import path with no screen of its own; asserted by phpunit:Service\Gdpr\ProcessingCatalogueSeederTest::testAnExistingActivityIsKeptAsItIs

#### Scenario: Malformed annotation rejected at save time
- **GIVEN** a schema annotation whose catalogue entry has `rechtsgrond: "marketing"`, or whose `logReads` is the string `"yes"`
- **WHEN** the schema is saved
- **THEN** the save MUST fail with HTTP 422 and a structured error naming the offending block and field
- @e2e exclude a schema save refusal with no screen of its own; asserted by phpunit:Db\SchemaProcessingAnnotationRefusalTest::testAnUnknownLegalBasisFailsTheSaveAndNamesTheField and Db\SchemaProcessingAnnotationRefusalTest::testALogReadsThatIsNotABooleanFailsTheSave

#### Scenario: Legacy string annotation keeps working
- **GIVEN** a schema carrying only the legacy `x-openregister-processing-activity: "<uuid>"`
- **WHEN** the schema is saved
- **THEN** the save MUST succeed as before
- @e2e exclude a schema save with no screen of its own; asserted by phpunit:Db\SchemaProcessingAnnotationRefusalTest::testAValidLegacyOrAbsentAnnotationSaves

#### Scenario: Schema attribution stamps write audit entries
- **GIVEN** a schema whose annotation sets `attribution.default` to a resolvable activity
- **WHEN** an object in that schema is updated
- **THEN** the audit-trail entry's `processingActivityId` MUST reference that activity
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Db\AuditTrailMapperSchemaAttributionTest::testASchemaAnnotationStampsTheUpdateRow and ::testTheSchemaActivityWinsOverTheRegisterActivity

#### Scenario: Per-operation attribution override
- **GIVEN** a schema with `attribution.default: "act-a"` and `attribution.export: "act-b"`
- **WHEN** an object is read and then exported
- **THEN** the read's processing-log entry MUST reference `act-a`
- **AND** the export's entry MUST reference `act-b`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ProcessingLogServiceTest::testReadOnOptedInSchemaIsBuffered and Service\ProcessingLogServiceTest::testPerOperationExportAttribution

#### Scenario: Malformed annotation rejected at save time
- **GIVEN** a schema annotation whose catalogue entry has `rechtsgrond: "marketing"` or whose `logReads` is the string `"yes"`
- **WHEN** the schema is saved
- **THEN** the save MUST fail with HTTP 422 and a structured error naming the offending block and field
- @e2e exclude covered in part by tests/Unit/Db/SchemaProcessingAnnotationRefusalTest.php::testAnUnknownLegalBasisFailsTheSaveAndNamesTheField and ::testALogReadsThatIsNotABooleanFailsTheSave (phpunit): both malformed shapes refuse the save and name the block and field; the HTTP 422 status is not asserted there

#### Scenario: Legacy string annotation keeps working
- **GIVEN** a schema carrying only the legacy `x-openregister-processing-activity: "<uuid>"`
- **WHEN** objects in that schema are mutated
- **THEN** attribution MUST resolve exactly as before this change
- **AND** the compliance check (`findUnannotatedSchemasWithPii`) MUST accept either annotation form as satisfying the attribution requirement
- @e2e exclude {attribution with no screen of its own; asserted by phpunit:Db\AuditTrailMapperReadPathGoldenTest::testOutcomesMatchGolden (the write audit row of a mutation resolves the schema's, then the register's, legacy `x-openregister-processing-activity` to the activity uuid), Service\Gdpr\ProcessingAnnotationReaderTest::testTheLegacyShorthandAndItsPrecedence (the legacy key reads as attribution.default) and Service\AvgComplianceServiceGoldenTest::testASchemaCarryingTheAnnotationIsLeftOut plus testOnlyRowsWithoutAnyAttributionAreReported (the compliance check accepts the legacy key and the dialect's attribution.default alike)}

### Requirement: Reads of objects on opted-in schemas MUST produce processing-log entries (OR-PA-3)

The system MUST record a processing-log entry for every read or export
of an object whose schema (or register) opts in via `logReads: true`,
capturing: action (`read` | `export`), the attributed processing
activity, actor (NC user id, or the API-client identifier for
token-authenticated access), channel (`ui` | `api` | `graphql` | `mcp`
| `public` | `background`), register/schema/object references,
timestamp, and the processed data-subject identifiers (idType +
idValue, e.g. BSN) where the schema declares them. Purpose and legal
basis MUST be resolvable per entry through the referenced activity.
Mutations MUST NOT be duplicated into the processing log — the
hash-chained audit trail (which already carries
`processingActivityId`) remains the write-side record, and per-subject
reporting joins the two. A list/search response MUST produce a single
entry carrying `objectCount` (with per-object identifiers only when the
result set is 100 objects or fewer), never one entry per scanned row.
Schemas without the opt-in MUST produce no read entries.

#### Scenario: Reading a BSN-bearing object is logged
- **GIVEN** a schema with `logReads: true`, attribution to "Behandelen omgevingsvergunning", and a BSN subject-identifier field
- **WHEN** handler `jan` opens an object's detail via the UI
- **THEN** a processing-log entry MUST be recorded with `action: read`, `actor: jan`, `channel: ui`, the object reference, and subject identifier `{idType: BSN, idValue: <bsn>}`
- **AND** the entry MUST resolve to the activity's doelbinding and rechtsgrond
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ProcessingLogBsnReadScenarioTest::testReadingABsnBearingObjectIsLoggedAgainstTheAttributedActivity

#### Scenario: No read logging without the opt-in
- **GIVEN** a schema without `logReads`
- **WHEN** objects in it are read and updated
- **THEN** no processing-log entry MUST be created for the read
- **AND** the update MUST still produce its attributed audit-trail entry
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ProcessingLogServiceTest::testNoLoggingWithoutOptIn (logReads false with an attribution: no entry is buffered or flushed) and Db\AuditTrailMapperAttributionTailTest::testAResolvedProcessingActivityIsStampedOnTheRow (the write's audit row carries the resolved processing activity)

#### Scenario: Bulk list collapses to one entry
- **GIVEN** an opted-in schema and a list query returning 50 objects
- **WHEN** the query executes
- **THEN** exactly one processing-log entry MUST be recorded with `objectCount: 50` and the per-object subject identifiers (result set ≤ 100)
- @e2e exclude no screen of its own; asserted by phpunit:Service\ProcessingLogServiceTest::testListReadCollapsesToOneEntry

#### Scenario: API-client access is logged with the client identity
- **GIVEN** an external system reading an opted-in object with a bearer token
- **WHEN** the read executes
- **THEN** the entry MUST carry `channel: api` and `actor` set to the client identifier, not a Nextcloud user
- @e2e exclude covered by ProcessingLogApiClientScenarioTest::testAnApiClientReadIsLoggedWithTheClientIdentity (phpunit)

#### Scenario: Export is a distinct logged action
- **WHEN** a user exports objects from an opted-in schema
- **THEN** a processing-log entry with `action: export` MUST be recorded under the schema's export attribution
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ProcessingLogServiceTest::testPerOperationExportAttribution

### Requirement: Unattributed processing on logged schemas MUST fall back to a flagged fallback activity (OR-PA-4)

The platform MUST seed, per organisation, a fallback activity
(`code: niet-geclassificeerde-verwerking`, `flagged: true`). When a
processing-log entry must be written but attribution does not resolve —
no annotation, a dangling reference, or a `retired`/`draft` target —
the entry MUST be attributed to the fallback activity rather than being
dropped or written without an activity. The compliance surface
(`AvgComplianceService`) MUST expose the fallback entry count per
register/schema so the gap is visible and fixable. Nothing on an
opted-in schema is ever silently unlogged.

#### Scenario: Unmapped read hits the flagged fallback
- **GIVEN** a schema with `logReads: true` and no resolvable attribution
- **WHEN** a user reads an object in it
- **THEN** the processing-log entry MUST reference the seeded fallback activity
- **AND** the entry MUST NOT be dropped
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ProcessingLogServiceTest::testUnresolvedAttributionFallsBackAndIsNotDropped

#### Scenario: The compliance surface shows the unclassified gap
- **GIVEN** 17 fallback-attributed entries exist for register `procest`
- **WHEN** the FG opens the compliance check (or `runAllChecks()` is invoked)
- **THEN** the result MUST report the unclassified count per register/schema so the mapping gap can be fixed

@e2e exclude covered in part by tests/Unit/Service/AvgComplianceServiceTest.php::testRunAllChecksReportsIssuesAndTotals (phpunit: runAllChecks reports the count of fallback-attributed processing entries under totals.unclassifiedProcessing, passed through from UnclassifiedProcessing; the count itself is asserted in tests/Unit/Service/UnclassifiedProcessingTest.php::testCountsEntriesOfTheFallbackActivityOnly). Not asserted: a count per register or schema, which the service does not split out

### Requirement: Processing-log emission MUST be batched, asynchronous, and never block the primary action (OR-PA-5)

Processing-log entries MUST be buffered in-request and flushed after
the response as batched inserts; the primary read/export MUST complete
normally regardless of log-backend state. On flush failure the batch
MUST be spooled and retried by a background job; a persistent failure
MUST raise an administrator warning. Entries MUST NOT be silently
dropped, and log emission MUST NOT add a per-row synchronous write to
list rendering.

#### Scenario: Log backend outage does not block reads
- **GIVEN** the processing-log flush backend is temporarily unavailable
- **WHEN** a handler opens an opted-in object
- **THEN** the object MUST load normally
- **AND** the pending entries MUST be spooled and flushed when the backend recovers
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ProcessingLogServiceTest::testFlushIsFailSoft

#### Scenario: Persistent flush failure is surfaced, not swallowed
- **GIVEN** the spool retry has failed beyond the configured threshold
- **WHEN** the retry job gives up the attempt
- **THEN** an administrator warning MUST be raised naming the spooled batch
- **AND** the spooled entries MUST be retained for the next retry

#### Scenario: One request flushes as one batch
- **GIVEN** a request that triggers entries for a detail read and two relation reads on opted-in schemas
- **WHEN** the response has been sent
- **THEN** the entries MUST be persisted in a single batched flush, not one synchronous insert per entry during rendering
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ProcessingLogBatchFlushTest::testOneRequestFlushesAsOneBatch (three reads are one batched insert) and ::testNothingIsInsertedWhileTheRequestRenders (no insert before the flush)

### Requirement: The processing log MUST be append-only with enforced retention and confidentiality (OR-PA-6)

Processing-log entries MUST be immutable through the application: no
update or delete endpoint exists for them on any surface (REST,
GraphQL, MCP). Entries MUST be retained for a configurable period
(default 3 years, per the VNG Logging Verwerkingen norm) and
hard-deleted by a background prune job after retention; the prune run
MUST itself be recorded. Entries attributed to a `confidential`
activity MUST be excluded from every non-FG query, export, and API
result, including the per-subject extract.

#### Scenario: Entries cannot be modified or deleted via the app
- **WHEN** any user, including an administrator, attempts to update or delete a processing-log entry through any API surface
- **THEN** the request MUST be rejected (no such route / RBAC denial)
- @e2e exclude the absence of a write route, no screen of its own; asserted by phpunit:Architecture\ProcessingLogIsReadOnlyOverHttpTest::testEveryProcessingLogRouteOnlyReads and Architecture\ProcessingLogIsReadOnlyOverHttpTest::testTheControllerHasNoWritingAction

#### Scenario: Retention prune removes expired entries and logs its run
- **GIVEN** retention configured at 3 years and entries older than that
- **WHEN** the prune job runs
- **THEN** the expired entries MUST be permanently removed
- **AND** a record of the purge (period, count) MUST be produced
- @e2e exclude {a background job with no screen of its own; asserted by phpunit:BackgroundJob\ProcessingLogRetentionJobTest::testTheDefaultKeepsThreeYears (cutoff three years back), BackgroundJob\ProcessingLogRetentionJobTest::testAPurgeIsRecordedWithPeriodAndCount (the purge record carries retention P3Y, cutoff and count 42) and Db\ProcessingLogMapperWritesAndCountsTest::testDeleteCreatedBeforeUsesAStrictCutoff (a hard delete on created < cutoff)}

#### Scenario: Confidential-activity entries are FG-only
- **GIVEN** entries attributed to an activity flagged `confidential` (e.g. fraud investigation)
- **WHEN** a non-FG administrator queries the log or generates a per-subject extract
- **THEN** those entries MUST be excluded from the results
- **AND** an FG-role user running the same query MUST see them

@e2e exclude covered in part by tests/Unit/Db/ProcessingLogMapperScopeGoldenTest.php::testAScopedReadRefusesOtherTenantsAndConfidentialEntries (phpunit: a log read or per-subject extract built without confidential access filters confidential entries out in the query, and ::testAnUnscopedConfidentialReadIsNotNarrowed shows a read with access is not narrowed; tests/Unit/Controller/ProcessingLogControllerA24GoldenTest.php::testAPrivacyOfficerIsScopedToTheirFirstOrganisation shows an FG caller reads with confidential access). Not asserted: the exclusion for an administrator outside the FG group, because the access resolver gives an administrator confidential access too (ProcessingLogAccess returns isFg or isAdmin), which differs from the scenario's wording

### Requirement: The register MUST support org-level Art. 30 export and a per-subject extract, scoped and PII-safe (OR-PA-7)

The system MUST export the verwerkingsregister (all `active` activities
with the full Art. 30(1) column set) as JSON, CSV (UTF-8 with BOM, one
row per activity), and PDF, every format carrying a header with the
controller identity (verwerkingsverantwoordelijke name/contact, FG
contact, from the register's identity fields), the scope, and the
generation timestamp; an optional register/app filter MUST narrow the
export to that slice. The system MUST additionally produce a
per-subject (betrokkene) extract — filtered by subject identifier
(idType + idValue) and period — joining processing-log entries AND the
subject's write-side audit-trail entries, each with timestamp, action,
actor, channel, and the attributed activity's name, purpose, and legal
basis, to support an Art. 15 inzageverzoek. Aggregate exports (Art. 30,
counts) MUST be structurally incapable of carrying literal personal
data: their data model contains only counts, category/base/activity
identifiers and display names, and configured identity strings — never
entity values, document text, or file names. Every export generation
MUST itself produce a processing-log entry. An unknown `format` yields
HTTP 400; a period exceeding `processing_export_max_range_days`
(default 366) yields HTTP 422.

#### Scenario: Art. 30 export with controller-identity header
- **GIVEN** active activities and configured controller identity "Gemeente Voorbeeld" / FG "fg@voorbeeld.nl"
- **WHEN** the privacy officer exports the register as PDF
- **THEN** the document MUST list every active activity with the Art. 30(1) columns
- **AND** the header MUST show the controller name, FG contact, scope, and generation timestamp

#### Scenario: Per-app slice of the Art. 30 export
- **GIVEN** activities contributed by procest and scholiq in one organisation
- **WHEN** the export is requested filtered to the procest register
- **THEN** only activities attributed to that register's slice MUST appear
- **AND** the header MUST name the scope

#### Scenario: Per-subject extract joins reads and writes
- **GIVEN** processing-log read entries and audit-trail update entries exist for objects carrying BSN `123456789`
- **WHEN** an FG-role user generates the extract for that BSN over January–June 2026
- **THEN** the extract MUST contain both the reads and the writes in the period, each with timestamp, action, actor, channel, and the activity's name, purpose, and legal basis
- **AND** the extract generation MUST produce a processing-log entry with `action: export`

#### Scenario: Aggregate export carries no literal PII
- **GIVEN** in-scope processing of an object containing the value "Pieter Jansen" from a file named `bezwaar-jansen.pdf`
- **WHEN** the Art. 30 export is generated in each format
- **THEN** no output byte stream may contain "Pieter Jansen" or the file name

#### Scenario: Range and format validation
- **WHEN** an export is requested with `format=docx`, or a per-subject extract spans 500 days against a 366-day maximum
- **THEN** the responses MUST be HTTP 400 (unknown format) and HTTP 422 (range, naming the configured maximum) respectively
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Controller\VerwerkingsactiviteitenControllerA24GoldenTest::testTheAccountabilityReportRefusesAnUnknownOrUnbuiltFormat (docx 400) and Controller\ProcessingLogControllerA24GoldenTest::testTheExtractRefusesATooWideRangeWith422 (422 naming maxDays)

### Requirement: Register, log, and export surfaces MUST be admin-only by default with FG delegation and tenant isolation (OR-PA-8)

The system MUST require the Nextcloud `admin` group by default on all
verwerkingsregister management (creating, updating and archiving
activities), processing-log inquiry, and per-subject export surfaces (no
`#[NoAdminRequired]`; NC SecurityMiddleware default posture), with
delegation of the inquiry and export surfaces to a configurable
privacy-officer (FG) group. The read of the activity catalog itself (the
activity list, one activity, and the Art 30 §4 accountability report) is
the exception: it describes processing and holds no data of a data
subject, so it MUST be answered to any authenticated user within their
active organisation, exactly as `verwerkingsregister-api` states, and to
nobody outside it. Activities, log entries, exports, and API
results MUST be organisation-scoped: one organisation's privacy officer
MUST NOT see another organisation's register or log. Every list surface
MUST accept a register filter so an app's FG view can present only its
own slice.

#### Scenario: Non-privileged user is denied
- **GIVEN** an authenticated user in neither `admin` nor the privacy-officer group
- **WHEN** they call a register write, the log-inquiry, or the per-subject export endpoint
- **THEN** the request MUST be rejected with no data disclosed
- @e2e exclude {an access rule with no screen of its own; asserted by phpunit:Controller\VerwerkingsactiviteitenControllerA24GoldenTest::testAnonymousAndNonAdminWritesAreRefusedWith403 (create, update and destroy answer 403 and nothing is written) and Controller\ProcessingLogControllerA24GoldenTest::testNeitherAdminNorPrivacyOfficerIsRefusedWith403 (the log inquiry and the per-subject extract answer 403 and the log is never read)}

#### Scenario: Non-privileged user reads their organisation's activity catalog only
- **GIVEN** an authenticated user in neither `admin` nor the privacy-officer group, whose active organisation is `A`
- **WHEN** they list the processing activities, read one, or request the accountability report
- **THEN** only the activities whose `organisationId` is `A` MUST be returned, with no log entry and no data of a data subject
- **AND** without an active organisation they MUST be given an empty list and HTTP 404 on a single read
- @e2e exclude {tenant scoping with no screen of its own; asserted by phpunit:Controller\ProcessingActivitiesScopeTest::testANonAdminListsTheActivitiesOfTheirActiveOrganisationOnly, Controller\ProcessingActivitiesScopeTest::testANonAdminReadsAnActivityOfTheirActiveOrganisation, Controller\ProcessingActivitiesScopeTest::testANonAdminWithoutAnActiveOrganisationIsGivenNothing (empty list, 404 on a read) and Controller\VerwerkingsactiviteitenControllerA24GoldenTest::testTheAccountabilityReportIsTenantScoped (the report for a member holds only their organisation's activity)}

#### Scenario: Privacy-officer delegation
- **GIVEN** a user in the configured privacy-officer group who is not an admin
- **WHEN** they open the log inquiry and generate a per-subject extract
- **THEN** both MUST succeed
- @e2e exclude {an access rule with no screen of its own; asserted by phpunit:Controller\ProcessingLogControllerA24GoldenTest::testAPrivacyOfficerIsScopedToTheirFirstOrganisation (a non-admin in the FG group gets the log inquiry) and Controller\ProcessingLogControllerA24GoldenTest::testTheExtractWithinRange (the same user gets the per-subject extract, 200)}

#### Scenario: App slice via register filter
- **GIVEN** log entries from the procest and scholiq registers in one organisation
- **WHEN** the inquiry is called with the procest register filter
- **THEN** only entries from that register MUST be returned
- @e2e exclude {a query filter with no screen of its own; asserted by phpunit:Controller\ProcessingLogControllerA24GoldenTest::testAPrivacyOfficerIsScopedToTheirFirstOrganisation (the register parameter reaches the mapper as the register_id filter) and Db\ProcessingLogMapperScopeGoldenTest::testEveryReadBuildsThePinnedQuery (a register_id filter is the eq(register_id) predicate of the query)}

#### Scenario: Organisations are isolated
- **GIVEN** two organisations sharing an instance
- **WHEN** organisation A's privacy officer lists activities or log entries
- **THEN** only organisation A's records MUST be returned, with no indication of organisation B's data
- @e2e exclude {tenant scoping with no screen of its own; asserted by phpunit:Controller\ProcessingLogControllerA24GoldenTest::testAPrivacyOfficerIsScopedToTheirFirstOrganisation (the inquiry is scoped to the officer's organisation), Db\ProcessingLogMapperScopeGoldenTest::testAScopedReadRefusesOtherTenantsAndConfidentialEntries (the query carries organisation_id = that organisation) and Controller\ProcessingActivitiesScopeTest::testANonAdminListsTheActivitiesOfTheirActiveOrganisationOnly plus testANonAdminCannotReadAnActivityOfAnotherOrganisationTheyBelongTo (activities of another organisation are neither listed nor readable, 404)}

### Requirement: A bearer-gated VNG Logging Verwerkingen-shaped API MUST be exposed (OR-PA-9)

The platform MUST expose REST endpoints shaped after the VNG Logging
Verwerkingen API standard for listing and filtering verwerkingsacties
(by betrokkene idType + idValue, period, activity, actor) and
processing activities, paginated, authenticated by bearer tokens
carrying a `verwerkingenlogging` scope and optionally restricted to a
register set. Confidential-activity entries MUST be excluded unless the
token carries the FG scope. Unauthenticated or out-of-scope requests
MUST receive 401/403 without disclosing log content.

#### Scenario: External audit tool lists verwerkingsacties
- **GIVEN** an external tool holding a bearer token with the `verwerkingenlogging` scope
- **WHEN** it requests verwerkingsacties filtered by period and betrokkene identifier
- **THEN** it MUST receive the matching entries in the standard's resource shape, paginated
- **AND** confidential-activity entries MUST be excluded (no FG scope on the token)

#### Scenario: Register-scoped token sees only its slice
- **GIVEN** a token restricted to the procest register
- **WHEN** it lists verwerkingsacties without filters
- **THEN** only entries from the procest register MUST be returned

#### Scenario: Unauthenticated access is rejected
- **WHEN** a verwerkingen endpoint is called without a valid bearer token
- **THEN** the response MUST be 401 and no log content may be disclosed
- @e2e exclude covered by tests/Unit/Controller/ProcessingLogControllerTest.php::testAnonymousIsUnauthorized (phpunit)

### Requirement: Reads of personal data are registered through the one read registration

A read of an object whose schema opts in with `x-openregister-processing.logReads` SHALL be registered through `ReadHistoryService::registerProcessingRead()`, which SHALL delegate to `ProcessingLogService` unchanged. The processing log SHALL keep its own storage (`openregister_processing_log`), its own opt-in and attribution, its own retention (`ProcessingLogMapper::deleteCreatedBefore()`) and its own readers (admin or FG group through `ProcessingLogController`). It SHALL be written regardless of the instance audit setting and regardless of a per-call `_audit: false`. The processing log SHALL NOT be read to drive a convenience feature such as the `_recent` lens (doelbinding, AVG art. 5(1)(b)).

#### Scenario: the audit trail is off and personal data is read

- **GIVEN** `retention.auditTrailsEnabled` is `false`
- **AND** schema `inwoners` declares `x-openregister-processing` with `logReads: true`
- **WHEN** user `medewerker-1` reads object `inwoner-123`
- **THEN** a processing-log entry with action `read` and actor `medewerker-1` MUST be written
- **AND** no audit `read` row is written
- @e2e exclude {a read registration with no screen of its own; asserted by phpunit:Service\Interaction\ReadHistoryServiceTest::testAProcessingReadIsLoggedEvenWithAuditOff (audit off: the read is recorded and flushed to the processing log, no audit read row deferred) and Service\ProcessingLogServiceTest::testReadOnOptedInSchemaIsBuffered (the opted-in read becomes an entry with action read and the reading user as actor)}

#### Scenario: the recent lens never reads the processing log

- **GIVEN** a user whose reads are recorded only in the processing log because the audit trail is off
- **WHEN** the user queries `_recent=true`
- **THEN** the page is empty and `@self.lenses.recent.reason` is `audit-trail-disabled`
- @e2e exclude {a query lens with no screen of its own; asserted by phpunit:Service\Interaction\ReadHistoryServiceTest::testAuditOffIsAnEmptyLensWithAReason (audit off: empty lens with reason audit-trail-disabled, neither the audit history nor the processing log touched) and Service\Object\SearchQueryHandlerPersonalLensesTest::testRecentLensWithAuditOffIsEmptyAndSaysWhy (the page is empty and carries the reason)}

### Requirement: A register import seeds every processing activity its schemas declare (REQ-PCS-001)

On register import the system SHALL write to the record of processing every activity the configuration declares in `x-openregister-processing` on a register or a schema, at the top level or under `configuration`: each entry of an `activities` list, and the block itself when it carries a non-empty `code`. Each code SHALL be written once, in status `concept`, with the declared name, purpose, legal basis, data categories, data subjects, recipients and retention (Dutch or English field names). An activity whose code the record already holds SHALL NOT be changed. A legal basis outside the record's vocabulary SHALL be left empty. A failure to write one activity SHALL be reported in the import result and SHALL NOT stop the import.

#### Scenario: An app's declared activities reach the record as drafts

- **GIVEN** an app register whose 85 schemas attribute their processing to 23 activity codes, each block carrying `code`, `naam`, `doelbinding` and `rechtsgrond`
- **WHEN** the register is imported
- **THEN** the record of processing holds the 23 activities, each in status `concept`
- **AND** the import result reports 23 created
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Gdpr\ProcessingCatalogueSeederTest::testASchemaBlockWithACodeIsSeededAsADraft and phpunit:Service\Gdpr\ProcessingCatalogueSeederTest::testEveryCodeIsWrittenOnceFromEveryPlaceItCanBeDeclared and phpunit:Service\Configuration\ImportHandlerProcessingCatalogueTest::testTheDeclaredActivitiesReachTheSeederAndItsCountsTheResult

#### Scenario: A re-import leaves a privacy officer's edits alone

- **GIVEN** a seeded activity the privacy officer renamed and published
- **WHEN** the same register is imported again
- **THEN** the activity keeps the officer's name and status, no duplicate is made, and the result reports it kept
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Gdpr\ProcessingCatalogueSeederTest::testAnExistingActivityIsKeptAsItIs

### Requirement: Processing-log entries MUST NOT be erased on request and MUST stay available to subject access until retention ends (OR-PA-10)

A processing-log entry MUST stay stored until the retention period of
OR-PA-6 ends (default 3 years), also when the data subject asks for
erasure, because the accountability duty takes precedence over the
request. No erasure flow MUST delete, anonymise or reduce a
processing-log entry, and the retention prune is the only way an entry
leaves the log. Erasing the object the entry is about MUST leave the
entry in place. Subject access MUST keep working: the per-subject
extract of OR-PA-7 MUST return the entries of that subject for as long
as they are stored.

**Note:** this rests on a product decision, not yet on legal advice.
Legal MUST confirm it before this change is archived.

#### Scenario: An erasure request leaves the processing log unchanged
- **GIVEN** processing-log entries exist for a data subject and their retention period has not ended
- **WHEN** an erasure request for that subject is carried out
- **THEN** those entries MUST stay stored, unchanged
- @e2e exclude {a structural guarantee with no screen of its own; asserted by phpunit:Architecture\ProcessingLogLeavesOnlyByRetentionTest::testTheStoreRemovesEntriesByAgeOnly (the store offers no update and no per-subject removal) and Architecture\ProcessingLogLeavesOnlyByRetentionTest::testOnlyTheRetentionJobRemovesEntries (only the retention job removes entries; no other code touches the table)}

#### Scenario: Subject access still returns the entries after an erasure request
- **GIVEN** an erasure request for a data subject has been carried out and their entries are within retention
- **WHEN** an FG-role user generates the per-subject extract for that subject
- **THEN** the extract MUST contain those entries
- @e2e exclude covered by Db\ProcessingLogMapperWritesAndCountsTest::testASubjectReadHasNoConditionOnAnErasure and Architecture\ProcessingLogLeavesOnlyByRetentionTest::testTheStoreRemovesEntriesByAgeOnly (phpunit): the subject read has no erasure condition, and no erasure flow can remove or change an entry

#### Scenario: Entries of an erased subject leave at the end of retention
- **GIVEN** an entry of a data subject whose erasure request was carried out earlier
- **WHEN** the retention prune job runs after the retention period of that entry has ended
- **THEN** the entry MUST be permanently removed, like any other expired entry
- @e2e exclude {a background job with no screen of its own; asserted by phpunit:Architecture\ProcessingLogLeavesOnlyByRetentionTest::testTheStoreRemovesEntriesByAgeOnly (the one removal takes a cutoff only), Db\ProcessingLogMapperWritesAndCountsTest::testDeleteCreatedBeforeUsesAStrictCutoff (the delete has no subject condition, so an erased subject's entry goes like any other) and BackgroundJob\ProcessingLogRetentionJobTest::testTheDefaultKeepsThreeYears}

## Current Implementation Status
- **Partial foundations:**
  - `GdprEntity` (`lib/Db/GdprEntity.php`) exists with fields: uuid, type, value, category, belongsToEntityId, metadata, owner, organisation, detectedAt, updatedAt — represents detected personal data entities with categories `pii` and `sensitive_pii`
  - `GdprEntityMapper` (`lib/Db/GdprEntityMapper.php`) provides CRUD operations for GDPR entities stored in `openregister_entities` table
  - `GdprEntitiesController` (`lib/Controller/GdprEntitiesController.php`) exposes API endpoints for managing GDPR entities (list, get, types, categories, stats, delete)
  - `EntityRecognitionHandler` (`lib/Service/TextExtraction/EntityRecognitionHandler.php`) detects personal data entities in text using regex, Presidio, OpenAnonymiser, LLM, or hybrid methods — supports `CATEGORY_PERSONAL_DATA` and `CATEGORY_SENSITIVE_PII`
  - `SearchTrail` entity (`lib/Db/SearchTrail.php`) and `SearchTrailMapper` track access patterns with organisation context
  - `AuditTrail` (`lib/Db/AuditTrail.php`) supports hash-chained immutable entries with organisation field
  - `ObjectRetentionHandler` (`lib/Service/Settings/ObjectRetentionHandler.php`) manages retention configuration
  - `ObjectEntity.retention` field stores archival metadata (archiefnominatie, archiefactiedatum, bewaartermijn)
  - `MagicMapper` already prevents PII exposure for unauthenticated users and enforces organisation-scoped RBAC
  - `FileTextController::anonymizeDocument()` creates anonymized copies with PII replaced by placeholders
  - DocuDesk `consent-management` spec provides GDPR consent tracking for publication (WOO context)
  - DocuDesk `anonymization` spec provides a full anonymization pipeline with PII detection and replacement
  - **Per-access READ logging (2026-06-14, processing-activity-register delta):** `ProcessingLogEntry` + append-only `ProcessingLogMapper` (`oc_openregister_processing_log`); `ProcessingLogService` records a fail-soft, buffered, batched log entry for every read of an object whose schema (or register) opts in via the `x-openregister-processing` annotation (`logReads: true`), attributing it to the resolved processing activity (per-operation `read`/`export` overrides, schema→register inheritance, new-dialect + legacy-string back-compat) or to the seeded flagged fallback activity `niet-geclassificeerde-verwerking` when attribution does not resolve (never dropped, never activity-less); hooked into `ObjectService::find()`. `ProcessingLogController` exposes the access-guarded read-only inquiry (`GET /api/avg/verwerkingen`) and per-subject inzage extract (`GET /api/avg/verwerkingen/betrokkene`): admin-default + privacy-officer (FG) delegation, organisation-scoped (no cross-tenant IDOR), confidential entries FG-gated, range-bounded (422), fails closed; append-only by surface (no update/delete route). `AvgComplianceService.runAllChecks()` surfaces the unclassified-processing (fallback) count. This implements the read-side of OR-PA-3/4/5, the append-only-by-surface part of OR-PA-6, the per-subject extract of OR-PA-7, and the access model of OR-PA-8. (Writes remain on the hash-chained audit trail, already stamped with `processingActivityId`.)
- **NOT implemented:**
  - Verwerkingsactiviteiten register — no entity/schema for defining processing activities with Art 30 mandatory fields
  - Purpose-bound access control (doelbinding) — no `PurposeBindingMiddleware` or mechanism to require/validate processing purpose before data access
  - Schema-to-verwerkingsactiviteit linking — schemas have no `verwerkingsactiviteitId` or `containsPersonalData` configuration
  - Data subject access request (inzageverzoek) workflow — no `DataSubjectSearchService` for cross-schema BSN search
  - Right to rectification workflow — no structured rectification request handling
  - Right to erasure (recht op vergetelheid) workflow — no `ErasureRequestHandler` with retention conflict detection
  - Right to data portability — no personal data export per data subject
  - DPIA documentation and tracking — no DPIA entity or linking to verwerkingsactiviteiten
  - Consent tracking per processing activity — consent management exists in DocuDesk but only for WOO publication, not for general processing consent
  - Third-party processor (verwerker) registration — no verwerker entity or verwerkersovereenkomst tracking
  - Art 30 register export — no structured export endpoint
  - VNG Verwerkingenlogging API compliance — processing log entries do not include verwerkingsactiviteit references
  - Privacy-specific audit trail — no separation between general and privacy audit entries
  - Automated retention enforcement linked to verwerkingsactiviteit bewaartermijn
- **Partial:**
  - GdprEntity tracks detected personal data but does not implement the full processing register
  - AuditTrail provides immutable logging but not with purpose/legal basis/verwerkingsactiviteit context
  - SearchTrail provides access logging but not with doelbinding
  - MagicMapper enforces organisation isolation but not purpose-binding
  - DocuDesk anonymization pipeline can be leveraged for erasure-by-anonymization

## Standards & References
- **GDPR (AVG) Article 5** — Principles: lawfulness, purpose limitation (doelbinding), data minimization, accuracy, storage limitation, integrity, accountability
- **GDPR (AVG) Article 6** — Lawfulness of processing (legal bases: consent, contract, legal obligation, vital interests, public task, legitimate interest)
- **GDPR (AVG) Article 7** — Conditions for consent
- **GDPR (AVG) Article 9** — Special categories of personal data (bijzondere persoonsgegevens)
- **GDPR (AVG) Article 10** — Processing of criminal conviction data (strafrechtelijke gegevens)
- **GDPR (AVG) Article 12-14** — Transparency and information obligations
- **GDPR (AVG) Article 15** — Right of access (inzageverzoek)
- **GDPR (AVG) Article 16** — Right to rectification
- **GDPR (AVG) Article 17** — Right to erasure (recht op vergetelheid)
- **GDPR (AVG) Article 18** — Right to restriction of processing (opslagbeperking)
- **GDPR (AVG) Article 20** — Right to data portability
- **GDPR (AVG) Article 22** — Automated individual decision-making
- **GDPR (AVG) Article 25** — Data protection by design and by default
- **GDPR (AVG) Article 28** — Processor requirements (verwerkersovereenkomst)
- **GDPR (AVG) Article 30** — Records of processing activities (verwerkingsregister)
- **GDPR (AVG) Article 32** — Security of processing (beveiligingsmaatregelen)
- **GDPR (AVG) Article 35** — Data Protection Impact Assessment (DPIA/GEB)
- **GDPR (AVG) Article 36** — Prior consultation with supervisory authority
- **Uitvoeringswet AVG (UAVG)** — Dutch GDPR implementation act
- **Autoriteit Persoonsgegevens guidelines** — Dutch DPA model verwerkingsregister and DPIA-verplichtingenlijst
- **VNG Model Verwerkingsregister** — Template for municipal processing registers
- **VNG Verwerkingenlogging API** — Standard API for processing activity logging in Dutch government (v1.0)
- **BIO (Baseline Informatiebeveiliging Overheid)** — Information security baseline, personal data protection requirements
- **Archiefwet 1995** — Archival law governing retention that may override AVG deletion rights
- **Selectielijsten** — Category-based retention schedules that interact with AVG bewaartermijnen

## Cross-References
- **`archivering-vernietiging`** — Retention schedules, destruction workflows, and legal holds that interact with AVG bewaartermijnen and recht op vergetelheid. Archiefwet retention may override AVG deletion rights.
- **`audit-trail-immutable`** — Foundation for tamper-evident logging of all processing activities. Processing log entries MUST extend audit trail entries with verwerkingsactiviteit references.
- **`auth-system`** — Consumer entities, RBAC, and identity resolution that determine who can access personal data and which verwerkingsactiviteit justifies the access. Purpose-binding middleware integrates with the auth middleware chain.
- **`row-field-level-security`** — Field-level security can enforce PII field visibility rules, complementing purpose-bound access control.
- **`deletion-audit-trail`** — Records of deleted objects provide evidence for erasure request compliance.
- **`content-versioning`** — Version history must be considered in data subject access requests and erasure (all versions must be included/erased).
- **DocuDesk `anonymization`** — Provides the anonymization pipeline (PII detection + replacement) that can be leveraged for erasure-by-anonymization.
- **DocuDesk `consent-management`** — Provides consent tracking patterns (for WOO publication) that can inform the general processing consent model.

## Nextcloud Integration Analysis

**Status**: Not yet implemented as a formal processing register. `GdprEntity` exists for PII detection and `SearchTrail` tracks access patterns, but no processing activities register, purpose-bound access control, data subject access requests, or Art 30 export exist.

**Nextcloud Core Interfaces**:
- `INotifier` / `INotification`: Send notifications for data subject access requests (inzageverzoeken) — notify the privacy officer when a request is filed, notify when the deadline approaches, and notify the requester when the report is ready. Also notify when retention periods trigger erasure eligibility, verwerkersovereenkomsten approach expiration, and DPIA reviews are needed.
- `IEventDispatcher`: Fire `PersonalDataAccessedEvent` on every read/write to schemas marked as containing personal data. This event carries the user, object UUID, action type, linked verwerkingsactiviteit, and doelbinding. Listeners log these events to the processing log. Fire `DataSubjectRequestEvent` for inzageverzoek/rectificatie/vergetelheid workflows. Fire `ConsentChangedEvent` when consent is granted or withdrawn.
- `Middleware`: Implement a `PurposeBindingMiddleware` that intercepts requests to schemas flagged as containing personal data with `requirePurposeBinding: true`. The middleware checks whether the requesting user's role is linked to a valid verwerkingsactiviteit for the target schema. If no valid purpose exists, return HTTP 403.
- `AuditTrail` (OpenRegister's `AuditTrailMapper`): Extend audit trail entries to include `verwerkingsactiviteit_id`, `doelbinding`, and `grondslag` fields, providing the legally required processing evidence for GDPR Art 30 and Art 5(2) accountability.
- `IJobList` / `TimedJob`: Schedule automated retention enforcement, DPIA review reminders, verwerkersovereenkomst expiration checks, and periodic PII detection scans as Nextcloud background jobs.

**Implementation Approach**:
- Model verwerkingsactiviteiten as a dedicated OpenRegister register and schema. Each processing activity object stores all Art 30 mandatory fields. This register IS the Art 30 register — querying it produces the Art 30 overview. Use a pre-installed register (similar to DocuDesk's consent register pattern) created via a repair step.
- Model verwerkers (processors) as a separate schema in the same register, linked to verwerkingsactiviteiten via object references.
- Model DPIA records as a third schema in the register, linked to verwerkingsactiviteiten.
- Model consent records as a fourth schema, linking data subjects to verwerkingsactiviteiten with consent lifecycle tracking.
- Link processing activities to data schemas via a `privacy` configuration property on the Schema entity containing: `containsPersonalData`, `verwerkingsactiviteitIds[]`, `requirePurposeBinding`, `piiFields[]`.
- For data subject access requests, implement a `DataSubjectSearchService` that queries all schemas where `containsPersonalData: true`, searching for objects matching a BSN or other personal identifier across all string-type properties. Use existing search infrastructure (Solr/Elasticsearch if configured) for performance.
- For the right to erasure, implement an `ErasureRequestHandler` that evaluates each matching object against both the verwerkingsactiviteit's bewaartermijn and the schema's archival retention period (from `archivering-vernietiging`). Objects with expired retention are deleted/anonymized; objects with active retention are flagged with restricted processing.
- Art 30 register export: Create an `Art30ExportService` that generates PDF (via DocuDesk), JSON, and CSV exports. The PDF follows the VNG model verwerkingsregister template layout.
- Purpose-binding middleware: Implement as Nextcloud middleware that runs after authentication (from `auth-system`) but before controller execution. It checks the resolved user's groups against the verwerkingsactiviteit's linked roles for the target schema.

**Dependencies on Existing OpenRegister Features**:
- `GdprEntity` / `GdprEntityMapper` — existing PII detection entities, referenced for automated PII flagging of unregistered schemas.
- `EntityRecognitionHandler` — detects personal data entities using regex, Presidio, OpenAnonymiser, or hybrid methods. Drives automatic PII detection for compliance alerts.
- `SearchTrail` / `SearchTrailMapper` — existing access logging with organisation scope, provides partial processing evidence foundation.
- `AuditTrail` / `AuditTrailMapper` — immutable hash-chained audit entries, MUST be extended with verwerkingsactiviteit references.
- `ObjectRetentionHandler` — existing retention configuration infrastructure, used for AVG bewaartermijn enforcement.
- `ObjectEntity.retention` — existing retention metadata field on objects, used for archival status tracking.
- `ObjectService` — CRUD operations where processing logging hooks and purpose-binding checks are inserted.
- `MagicMapper` — existing organisation-scoped RBAC and PII exposure prevention, extended with purpose-binding enforcement.
- `Schema.archive` — existing archival configuration, extended with `privacy` configuration block.
- DocuDesk `ConsentService` — pattern for consent record management via OpenRegister objects.
- DocuDesk `FileService::anonymizeDocument()` — pattern for PII replacement in document anonymization.
