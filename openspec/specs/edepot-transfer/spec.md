---
status: done
---

# e-Depot Transfer

## Purpose

Define how OpenRegister exports objects to a Dutch e-Depot for permanent archival storage. The capability MUST package selected objects as OAIS-compliant SIP archives with MDTO-compliant XML metadata, deliver them via SFTP, REST, or OpenConnector, track per-object transfer status, and enforce read-only state on transferred objects so the e-Depot remains the authoritative copy. This satisfies Archiefwet 1995 obligations for transferring permanent records to the receiving archival institution.

## Requirements

### Requirement: The system MUST generate MDTO-compliant XML metadata per object
Each object selected for e-Depot transfer MUST have its metadata exported as XML that validates against MDTO-XML 1.0.1, the Nationaal Archief's schema, vendored at `lib/Resources/mdto/MDTO-XML1.0.1.xsd`. How that is held true is the requirement "Generated MDTO documents MUST validate against the vendored MDTO-XML 1.0.1 XSD" below.

#### Scenario: Generate MDTO XML for a single object
@e2e exclude a pure data rule (MDTO XML generated for one record and validated against the XSD) with no screen of its own; asserted by PHPUnit
- **WHEN** object `zaak-123` with complete archival metadata is selected for MDTO export
- **THEN** the system MUST produce an XML document with root element `mdto:MDTO` in namespace `https://www.nationaalarchief.nl/mdto`, holding exactly one `mdto:informatieobject`
- **AND** the informatieobject MUST include `identificatie` (object UUID, with the organisation identifier as `identificatieBron`), `naam` (object title, else its UUID), `waardering` (from `archiefnominatie`, as a term of the closed Waarderingen list), `archiefvormer` (the organisation from app settings) and `beperkingGebruik`
- **AND** it MUST include `bewaartermijn` as a `termijnGegevens` when the record has a retention period, which MDTO makes optional
- **AND** the document MUST validate against the vendored MDTO XSD

#### Scenario: MDTO XML includes file references
@e2e exclude a pure data rule (per-file MDTO bestand documents linked by heeftRepresentatie) with no screen of its own; asserted by PHPUnit
- **WHEN** object `zaak-123` has 2 associated files (original.docx and rendition.pdf)
- **THEN** the informatieobject document MUST reference each file with a `heeftRepresentatie`, and MUST NOT embed them
- **AND** each file MUST get its own MDTO document with root `mdto:MDTO` holding one `mdto:bestand`, carrying `identificatie`, `naam`, `omvang` (bytes), `bestandsformaat` (the IANA media type), `checksum` (SHA-256 with `checksumDatum`) and `isRepresentatieVan` pointing back at the informatieobject
- **AND** each file document MUST validate against the vendored MDTO XSD

#### Scenario: MDTO XML handles missing optional fields gracefully
@e2e exclude a pure data rule (optional MDTO elements omitted, missing inputs refused) with no screen of its own; asserted by PHPUnit
- **WHEN** an object lacks optional MDTO values (e.g., no `toelichting`, no `classification`)
- **THEN** the XML MUST omit those elements (`omschrijving`, `informatiecategorie`) rather than including empty elements or placeholders
- **AND** the XML MUST still validate against the MDTO XSD
- **AND** required inputs that are missing or malformed MUST cause the export to fail with a descriptive error

### Requirement: The system MUST assemble SIP packages for e-Depot transfer
Objects approved for transfer MUST be packaged into a SIP (Submission Information Package) conforming to the OAIS reference model (ISO 14721). Each SIP MUST be a self-contained ZIP archive containing all metadata and content files needed for archival ingest.

#### Scenario: Assemble a SIP package for 5 objects
@e2e exclude a pure data rule (SIP ZIP layout with mets.xml, premis.xml and sip-manifest.json) with no screen of its own; asserted by PHPUnit
- **WHEN** a transfer list with 5 approved objects is ready for packaging
- **THEN** the system MUST generate a ZIP archive named `sip-{transferId}.zip` containing:
  - A `mets.xml` file describing the structural map of the package (file groups, div structure per object)
  - A `premis.xml` file with preservation events (creation, packaging) and SHA-256 fixity for every content file
  - A `sip-manifest.json` listing all files in the package with their relative paths, SHA-256 checksums, and sizes
  - One directory per object under `objects/{uuid}/` containing `mdto.xml`, `metadata.json` (object data snapshot), and a `content/` directory with associated files, each accompanied by its own MDTO document named `<bestandsnaam>.bestand.MDTO.xml`, as the MDTO SIP specification prescribes
- **AND** the total package MUST be integrity-verifiable by recomputing checksums from the manifest

#### Scenario: SIP package includes PDF/A renditions when available
@e2e exclude a pure data rule (original and PDF/A rendition file groups in the SIP) with no screen of its own; asserted by PHPUnit
- **WHEN** object `doc-001` has both an original file (report.docx) and a PDF/A rendition (report.pdf)
- **THEN** the SIP MUST include both files in `objects/{uuid}/content/`
- **AND** the `mets.xml` MUST distinguish between the original file group and the rendition file group

#### Scenario: SIP package handles objects without files
@e2e exclude a pure data rule (SIP object directory without a content/ folder) with no screen of its own; asserted by PHPUnit
- **WHEN** object `record-001` has metadata but no associated files
- **THEN** the SIP MUST still include the object directory with `mdto.xml` and `metadata.json`
- **AND** the `content/` directory MUST be omitted
- **AND** the `mets.xml` MUST reflect that this object has no content files

#### Scenario: SIP package size limit triggers splitting
@e2e exclude a pure data rule (SIP split at the maximum package size, with sip-sequence.json) with no screen of its own; asserted by PHPUnit
- **WHEN** a transfer list contains objects whose combined file size exceeds the configured maximum package size (default: 2 GB)
- **THEN** the system MUST split the transfer into multiple SIP packages
- **AND** each package MUST be independently valid with its own `mets.xml`, `premis.xml`, and `sip-manifest.json`
- **AND** a `sip-sequence.json` MUST be included in each package indicating its position (e.g., 1 of 3) and the parent transfer list UUID

### Requirement: The system MUST support transfer list management
Transfer lists MUST track which objects are pending, approved, or completed for e-Depot transfer. Transfer lists follow the same review-approve pattern as destruction lists.

#### Scenario: Automatically generate a transfer list via background job
@e2e exclude a background job (TransferCheckJob drawing up a transfer list and notifying archivists) with no screen of its own; asserted by PHPUnit
- **WHEN** the `TransferCheckJob` runs and finds 8 objects with `archiefnominatie` = `bewaren`, `archiefactiedatum` <= today, and `archiefstatus` = `nog_te_archiveren`
- **THEN** the system MUST create a transfer list object containing references to all 8 objects
- **AND** the transfer list MUST have status `in_review`
- **AND** an `INotification` MUST be sent to users with the archivist role
- **AND** objects already on an existing transfer list with status `in_review` or `approved` MUST be excluded

#### Scenario: Archivist approves a transfer list
@e2e exclude the queued TransferExecutionJob and the audit entry are server-side effects with no screen of their own; asserted by PHPUnit (TransferControllerApprovalTest)
- **WHEN** an archivist with the `archivaris` role approves a transfer list containing 8 objects
- **THEN** the transfer list status MUST change to `approved`
- **AND** the system MUST queue a `TransferExecutionJob` to build the SIP and transmit it
- **AND** an audit trail entry MUST be created with action `archival.transfer_approved`

#### Scenario: Archivist partially excludes objects from transfer list
@e2e exclude no screen exists yet for removing individual records from a transfer list with an exclusion reason; asserted by PHPUnit
- **WHEN** the archivist removes 2 objects from a transfer list of 8 and approves the remaining 6
- **THEN** only the 6 approved objects MUST be included in the SIP package
- **AND** the 2 excluded objects MUST have their exclusion reason recorded
- **AND** the excluded objects MUST remain eligible for future transfer lists

#### Scenario: Reject a transfer list
- **WHEN** the archivist rejects an entire transfer list
- **THEN** no SIP package MUST be generated
- **AND** the transfer list status MUST change to `rejected`
- **AND** the archivist MUST provide a reason for rejection
- **AND** all objects on the list MUST remain eligible for future transfer lists
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Edepot\TransferListServiceTest::testRejectTransferList

### Requirement: The system MUST support configurable e-Depot endpoint settings
Administrators MUST be able to configure the target e-Depot system, transport protocol, authentication, and SIP profile through the admin settings API.

#### Scenario: Configure e-Depot endpoint via API
@e2e exclude an HTTP contract (PUT /api/settings/edepot with a connection test); no screen exists yet for the e-Depot endpoint settings, only the SFTP host key
- **WHEN** an admin sends `PUT /api/settings/edepot` with endpoint URL, authentication type (`api_key`, `certificate`, or `oauth2`), target archive identifier, and SIP profile name
- **THEN** the system MUST validate the configuration by performing a test connection
- **AND** the configuration MUST be stored in `IAppConfig` with sensitive values encrypted
- **AND** the response MUST confirm the connection test result

#### Scenario: Test e-Depot connection
@e2e exclude an HTTP contract (POST /api/settings/edepot/test); no screen exists yet for the e-Depot connection test
- **WHEN** an admin sends `POST /api/settings/edepot/test` with the current or proposed configuration
- **THEN** the system MUST attempt to connect to the endpoint using the specified protocol
- **AND** the response MUST report success or failure with a descriptive error message

#### Scenario: Configure SIP profile
@e2e exclude a validation rule (sipProfile set via PUT /api/settings/edepot, unknown profiles refused); no screen exists yet for the SIP profile
- **WHEN** an admin sets `sipProfile` to `nationaal-archief-v2`
- **THEN** the SIP package builder MUST use the corresponding profile's directory structure, naming conventions, and metadata requirements
- **AND** unknown profile names MUST be rejected with a validation error listing available profiles

### Requirement: The system MUST support multiple transport protocols for SIP delivery
SIP packages MUST be transmittable to e-Depot systems via SFTP, REST API, or OpenConnector source integration. The transport protocol MUST be configurable per e-Depot endpoint.

#### Scenario: Transfer SIP via SFTP
@e2e exclude an external system (SFTP upload to the e-Depot with remote size check) with no screen of its own; asserted by PHPUnit
- **WHEN** the e-Depot is configured with transport `sftp` and the SIP package is ready
- **THEN** the system MUST upload the ZIP file to the configured SFTP path using `phpseclib`
- **AND** the system MUST verify the upload by checking remote file size matches local file size
- **AND** on success the transfer status MUST be updated to `completed`

#### Scenario: Transfer SIP via REST API
@e2e exclude an external system (multipart POST of the SIP to the e-Depot REST endpoint) with no screen of its own; asserted by PHPUnit
- **WHEN** the e-Depot is configured with transport `rest_api`
- **THEN** the system MUST POST the SIP as a multipart upload to the configured endpoint URL
- **AND** the system MUST include authentication headers as configured (API key or OAuth2 bearer token)
- **AND** the system MUST parse the response to determine acceptance or rejection per object

#### Scenario: Transfer SIP via OpenConnector
@e2e exclude an external system (OpenConnector synchronization job carrying the SIP) with no screen of its own; asserted by PHPUnit
- **WHEN** the e-Depot is configured with transport `openconnector` and a source ID is specified
- **THEN** the system MUST create a synchronization job in OpenConnector with the SIP file as payload
- **AND** the transfer status MUST be tracked via OpenConnector's call log

#### Scenario: Transport failure with retry
@e2e exclude a background job (transport retry with exponential backoff and failure notification) with no screen of its own; asserted by PHPUnit
- **WHEN** a SIP transfer fails due to a transient error (network timeout, connection refused)
- **THEN** the system MUST retry up to 3 times with exponential backoff (30s, 120s, 480s)
- **AND** if all retries fail, the transfer list status MUST change to `failed`
- **AND** the failure details MUST be stored in the transfer list and per-object `retention.transferErrors[]`
- **AND** an `INotification` MUST be sent to the archivist

### Requirement: The system MUST track transfer status per object
Each object involved in an e-Depot transfer MUST have its transfer status tracked in the `retention` field, enabling status queries and preventing duplicate transfers.

#### Scenario: Successful transfer updates object status
@e2e exclude a pure data rule (retention.archiefstatus, eDepotReferentie and transferDate set on e-Depot acceptance) with no screen of its own; asserted by PHPUnit
- **WHEN** the e-Depot confirms acceptance of object `zaak-123`
- **THEN** `retention.archiefstatus` MUST be set to `overgebracht`
- **AND** `retention.eDepotReferentie` MUST store the e-Depot's reference identifier for this object
- **AND** `retention.transferDate` MUST store the ISO 8601 timestamp of the transfer
- **AND** an audit trail entry MUST be created with action `archival.transferred`

#### Scenario: Partial transfer failure tracks per-object errors
@e2e exclude an external system (e-Depot accepting some records and rejecting others, per-record transferErrors) with no screen of its own; asserted by PHPUnit
- **WHEN** a SIP containing 5 objects is sent and the e-Depot accepts 3 but rejects 2
- **THEN** the 3 accepted objects MUST be marked as `overgebracht` with their e-Depot references
- **AND** the 2 rejected objects MUST remain in status `nog_te_archiveren`
- **AND** each rejected object MUST have the rejection reason stored in `retention.transferErrors[]` with timestamp and error message
- **AND** an `INotification` MUST be sent to the archivist detailing the partial failure

#### Scenario: Query objects by transfer status
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}?retention.archiefstatus=overgebracht) with no screen of its own; asserted by PHPUnit
- **WHEN** a user queries `GET /api/objects/{register}/{schema}?retention.archiefstatus=overgebracht`
- **THEN** the system MUST return only objects that have been successfully transferred
- **AND** the response MUST include the `eDepotReferentie` in the retention field

### Requirement: Transferred objects MUST be read-only
Objects with `archiefstatus` set to `overgebracht` MUST NOT be modifiable. The authoritative copy now resides in the e-Depot.

#### Scenario: Reject update to transferred object
@e2e exclude an HTTP contract (409 OBJECT_TRANSFERRED on update of a transferred object) with no screen of its own; asserted by PHPUnit
- **WHEN** a user attempts to update object `zaak-123` which has `archiefstatus` = `overgebracht`
- **THEN** the system MUST reject the request with HTTP 409 Conflict
- **AND** the response body MUST include error code `OBJECT_TRANSFERRED` and a message indicating the object has been transferred to the e-Depot

#### Scenario: Reject deletion of transferred object
@e2e exclude an HTTP contract (409 on DELETE of a transferred object) with no screen of its own; asserted by PHPUnit
- **WHEN** a user attempts to delete object `zaak-123` which has `archiefstatus` = `overgebracht`
- **THEN** the system MUST reject the request with HTTP 409 Conflict
- **AND** the response MUST indicate that transferred objects cannot be deleted from the source system

#### Scenario: Read access to transferred objects is preserved
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/{id} of a transferred object keeps its retention fields) with no screen of its own; asserted by PHPUnit
- **WHEN** a user requests `GET /api/objects/{register}/{schema}/{id}` for a transferred object
- **THEN** the system MUST return the object with all its metadata
- **AND** the response MUST include `retention.archiefstatus` = `overgebracht` and `retention.eDepotReferentie`

### Requirement: The system MUST log all transfer actions in the audit trail
Every transfer lifecycle event MUST produce an immutable audit trail entry for legal accountability and traceability.

#### Scenario: Audit trail for transfer initiation
@e2e exclude a storage rule (audit trail entry archival.transfer_initiated) with no screen of its own; asserted by PHPUnit
- **WHEN** an archivist approves a transfer list and the transfer is initiated
- **THEN** an audit trail entry MUST be created with action `archival.transfer_initiated` containing the transfer list UUID, archivist user ID, number of objects, and target e-Depot identifier

#### Scenario: Audit trail for successful transfer
@e2e exclude a storage rule (audit trail entry archival.transferred per record) with no screen of its own; asserted by PHPUnit
- **WHEN** an object is successfully transferred to the e-Depot
- **THEN** an audit trail entry MUST be created with action `archival.transferred` containing the object UUID, transfer list UUID, e-Depot reference, and timestamp

#### Scenario: Audit trail for transfer failure
@e2e exclude a storage rule (audit trail entry archival.transfer_failed) with no screen of its own; asserted by PHPUnit
- **WHEN** a transfer fails (partially or completely)
- **THEN** an audit trail entry MUST be created with action `archival.transfer_failed` containing the transfer list UUID, error details, number of failed objects, and transport protocol used

### Requirement: The MDTO generator MUST report the limits of its own validation

`MdtoXmlGenerator` MUST NOT present its pre-generation check as an MDTO
validity check. The check MUST be named and documented for what it is (the
inputs the generator needs, refused in any form the XSD would reject), and
the generator MUST separately report which MDTO-required elements carry the
standard's "not recorded" term rather than a value the object supplied.
Validity against the schema is established by the XSD test, not by this
check.

The required-element list is taken from two authoritative sources published by
the Nationaal Archief: the MDTO metagegevensschema
(`github.com/NationaalArchief/MDTO-Metagegevensschema`, `markdown/attributenKlassen.md`)
and the XML syntax `MDTO-XML1.0.1.xsd`
(`nationaalarchief.nl/sites/default/mdto/MDTO-XML1.0.1.xsd`). Against those:

- `identificatie` is `minOccurs="1"` on `objectType`, and both
  `identificatieKenmerk` and `identificatieBron` are `minOccurs="1"` on
  `identificatieGegevens`. The schema states for `identificatie`:
  "Verplicht | Ja".
- `naam` is `minOccurs="1"` on `objectType`. The schema states:
  "Verplicht | Ja".
- `waardering` is `minOccurs="1"` on `informatieobjectType`. The schema
  states: "Verplicht | Ja".
- `archiefvormer` is `minOccurs="1" maxOccurs="unbounded"`. The schema states:
  "Verplicht | Ja".
- `beperkingGebruik` is `minOccurs="1" maxOccurs="unbounded"`. The schema
  states: "Verplicht | Ja". The XSD carries a dated comment recording the
  change: "20230109 ONDERWERP: aanpassing schema. WAT: maxOccurs bij attribuut
  archiefvormer aangepast naar 'unbounded', minOccurs bij attribuut
  beperkingGebruik aangepast naar '1'."
- On `bestandType`: `omvang`, `bestandsformaat`, `checksum` and
  `isRepresentatieVan` are all `minOccurs="1"`, and `checksumGegevens`
  requires `checksumAlgoritme`, `checksumWaarde` and `checksumDatum`.
- `bewaartermijn` is `minOccurs="0"` and the schema states "Verplicht | Ja,
  indien bekend", so an export without one is valid and the element is simply
  omitted. openregister's refusal to TRANSFER a record whose retention period
  is unknown is a LOCAL policy, stated below as its own precondition, and MUST
  NOT be attributed to MDTO or enforced while merely serialising: the
  `tmlo-export` endpoint serialises records that have no retention period yet.

#### Scenario: A generator input is missing
@e2e exclude a pure data rule (MDTO generation refused on a missing generator input) with no screen of its own; asserted by PHPUnit
- **WHEN** an object has no `retention.archiefnominatie`, or a file entry has no `checksum`
- **THEN** generation MUST fail with an error naming the missing input
- **AND** the error MUST state that the check covers generator inputs only and is not an MDTO validity check

#### Scenario: A generator input is malformed
@e2e exclude a pure data rule (MDTO generation refused on a malformed waardering, duration or checksum) with no screen of its own; asserted by PHPUnit
- **WHEN** `archiefnominatie` is outside the closed Waarderingen list, `bewaartermijn` is not an `xsd:duration` (for example `P2W`), or a file's checksum is not a SHA-256 or its `checksumDate` is not an `xsd:dateTime`
- **THEN** generation MUST fail naming the input, rather than write a document the XSD rejects or a label the list does not contain

#### Scenario: A required MDTO element cannot be sourced
@e2e exclude a pure data rule (beperkingGebruik defaulting to Nader te bepalen and reported as a default) with no screen of its own; asserted by PHPUnit
- **WHEN** an object declares no use restriction and carries no active legal hold
- **THEN** generation MUST still succeed, with `beperkingGebruik` carrying the BeperkingGebruikTypeLijst term `Nader te bepalen`
- **AND** the generator MUST report `beperkingGebruik` as carrying that default, so it is never read as a recorded fact

### Requirement: The system MUST emit MDTO aggregatieniveau beperkingGebruik and dekkingInTijd from their declared sources

`aggregatieniveau` and `dekkingInTijd` MUST be emitted when the object
carries a value for them, and MUST be omitted entirely when it does not. A
placeholder or a derived guess MUST NOT be written.

`beperkingGebruik` is the exception, because the XSD requires it
(`minOccurs="1"`). When no source supplies one it MUST carry the
BeperkingGebruikTypeLijst term `Nader te bepalen`, defined by the standard as
"Er is mogelijk een beperking, maar de aard daarvan is niet vastgelegd als
type beperking en niet vastgelegd in de metagegevens". That term states the
absence of a recorded restriction; it is not a guess at one.

Sources, in order: the abstract English key on the `retention` block
(`aggregationLevel`, `useRestriction`, `temporalCoverage`), then the Dutch key
on the `tmlo` block (`aggregatieniveau`, `beperkingGebruik`, `dekkingInTijd`).
For `beperkingGebruik` only, an ACTIVE `retention.legalHold` is a further
source and is reported with the `BeperkingGebruikTypeLijst` term "Overig",
which the standard defines as "Niet nader gespecificeerde beperking. Deze
waarde wordt gebruikt als er geen ander geschikt type gedefinieerd is en er in
de documentatie wel een beperking is omschreven."

`aggregatieniveau` values MUST come from the `Aggregatieniveaus`
begrippenlijst, whose terms are Archief, Serie, Dossier and Archiefstuk.

`dekkingInTijd` MUST be emitted only when the declared entry supplies both a
type and a start date, because `dekkingInTijdType` and
`dekkingInTijdBegindatum` are both `minOccurs="1"`. Both dates MUST be an
`xsd:gYear`, `xsd:gYearMonth` or `xsd:date`, the union the XSD declares. The record's own `created`
timestamp MUST NOT be used: MDTO defines dekkingInTijd as "Datum waar de
inhoud van het informatieobject betrekking op heeft".

#### Scenario: Declared aggregation level is exported
@e2e exclude a pure data rule (retention.aggregationLevel exported as mdto:aggregatieniveau) with no screen of its own; asserted by PHPUnit
- **WHEN** an object carries `retention.aggregationLevel` = `Dossier`
- **THEN** the XML MUST contain `mdto:aggregatieniveau` with `begripLabel` `Dossier` and `begripBegrippenlijst/verwijzingNaam` `Aggregatieniveaus`

#### Scenario: An unsourced element is omitted
@e2e exclude a pure data rule (mdto:aggregatieniveau omitted when unsourced) with no screen of its own; asserted by PHPUnit
- **WHEN** an object carries no aggregation level in either the retention or the tmlo block
- **THEN** the XML MUST NOT contain an `mdto:aggregatieniveau` element at all, empty or otherwise

#### Scenario: An active legal hold is exported as a use restriction
@e2e exclude a pure data rule (active legal hold exported as beperkingGebruik Overig) with no screen of its own; asserted by PHPUnit
- **WHEN** an object carries `retention.legalHold` with `active` true and a reason
- **THEN** the XML MUST contain `mdto:beperkingGebruik` with `beperkingGebruikType/begripLabel` `Overig` and the reason in `beperkingGebruikNadereBeschrijving`

#### Scenario: No known restriction is stated as not recorded
@e2e exclude a pure data rule (released legal hold exported as beperkingGebruik Nader te bepalen) with no screen of its own; asserted by PHPUnit
- **WHEN** an object declares no restriction and any legal hold has been released
- **THEN** the XML MUST contain `mdto:beperkingGebruik` with `beperkingGebruikType/begripLabel` `Nader te bepalen`, and MUST NOT carry `Overig`

### Requirement: The system MUST derive MDTO event entries from the audit trail

MDTO `event` entries MUST be derived from `openregister_audit_trails` rather
than from a separate store. The audit trail records action, actor, timestamp
and a hash chain, which is the event history MDTO asks for.

The trail is not itself an archival event log, so the derivation MUST be
bounded on three axes:

- An ALLOW-LIST of audit actions, so an action nobody has mapped cannot start
  appearing in an export: `create`, `update`, `archival.transferred`,
  `archival.destroyed` and `archival.legal_hold_placed`.
- Labels drawn only from MDTO's `EventTypeLijst`, mapping to `Creatie`,
  `Wijziging`, `Overbrenging`, `Vernietigen` and `Bevriezing` respectively.
- A hard cap on the number of events emitted for one object, applied in the
  database query, with the record's creation event kept when the cap truncates.

`read`, `list`, `search` and `delete` MUST NOT become events. `delete` in
particular is written for a reversible trash operation as well as a purge,
while MDTO defines `Vernietigen` as "het blijvend ontoegankelijk maken van die
informatie".

`eventResultaat` MUST NOT be populated from the audit hash chain: the hash
attests to the integrity of the audit row, not to an outcome of the event.

#### Scenario: Create and update rows become events
@e2e exclude a pure data rule (create and update audit rows mapped to mdto:event elements) with no screen of its own; asserted by PHPUnit
- **WHEN** an object's audit trail holds one `create` row and two `update` rows
- **THEN** the XML MUST contain three `mdto:event` elements with `eventType/begripLabel` `Creatie`, `Wijziging` and `Wijziging`, oldest first

#### Scenario: Reads are not events
@e2e exclude a pure data rule (read and list audit rows produce no mdto:event) with no screen of its own; asserted by PHPUnit
- **WHEN** an object's audit trail holds `read` and `list` rows
- **THEN** those rows MUST NOT produce `mdto:event` elements

#### Scenario: The event list is bounded
@e2e exclude a pure data rule (mdto:event list capped, Creatie event kept) with no screen of its own; asserted by PHPUnit
- **WHEN** an object's audit trail holds more qualifying rows than the cap
- **THEN** the XML MUST contain at most the capped number of `mdto:event` elements
- **AND** the record's `Creatie` event MUST be among them

### Requirement: Generated MDTO documents MUST validate against the vendored MDTO-XML 1.0.1 XSD

Every document `MdtoXmlGenerator` produces, the informatieobject document and
each file's bestand document, MUST validate against
`lib/Resources/mdto/MDTO-XML1.0.1.xsd`. That file MUST be a verbatim copy of
the Nationaal Archief's schema, with its source, version, checksum and licence
recorded beside it in `version.json`. The licence is CC BY-SA: "Het Nationaal
Archief hanteert de licentie CC BY SA voor al diens kennisproducten en dus ook
voor MDTO" (Forum Standaardisatie, Intakeadvies MDTO, FS-20241002.3C).

`MdtoXmlGeneratorXsdTest` MUST hold this true by validating documents for
representative objects, with and without files and with and without the
optional elements, and MUST name libxml's own error lines when a document
fails.

Validation MUST work under Nextcloud's XXE protection, which sets libxml's
external-entity loader to return null. `DOMDocument::schemaValidate($path)`
cannot read the schema from disk under that loader, so validation MUST read
the schema's contents and use `schemaValidateSource()`. That suffices because
the vendored XSD imports and includes nothing; the loader MUST NOT be
loosened to make validation work. The test MUST install that null loader for
its own duration, because CI runs it inside a booted Nextcloud and a local run
does not, and a test that only passes without the loader passes for the wrong
reason. It MUST include a
negative control (a document the schema rejects, where the rejection must be
the schema naming the missing element and not a failure to load the schema)
and a positive control (the Nationaal Archief's own example documents), so
neither a schema that failed to load nor a validator that accepts anything
can make it pass. The vendored
schema's checksum MUST be pinned, so the file the export is held to cannot
change unnoticed.

Where MDTO makes a value a term from a begrippenlijst, the XSD sees only a
string. Those rules are enforced by the generator instead: `waardering` MUST
be a term of the CLOSED Waarderingen list (`B` Blijvend te bewaren, `V`
Tijdelijk te bewaren, `N` Nader te bepalen), onto which the four
`archiefnominatie` values the codebase writes map, and any other value MUST be
refused.

`checksumDatum`, defined by MDTO as "Datum waarop de checksum is gemaakt",
MUST be the moment the checksum was computed. Because a stored checksum
carries no date, the transfer service MUST hash every file at packaging and
date that moment, and MUST refuse a file whose stored SHA-256 does not match
its bytes rather than replace the stale value silently.

#### Scenario: Representative documents validate
@e2e exclude a pure data rule (representative MDTO documents validate against the vendored XSD) with no screen of its own; asserted by PHPUnit
- **WHEN** documents are generated for a minimal object, an object with files, and an object carrying every optional element
- **THEN** every informatieobject document and every bestand document MUST validate against the vendored XSD

#### Scenario: A deviation from the schema is caught and named
@e2e exclude a test-suite property (MdtoXmlGeneratorXsdTest quoting the libxml error) with no screen of its own
- **WHEN** the generator emits a document the schema rejects
- **THEN** `MdtoXmlGeneratorXsdTest` MUST fail, and its message MUST quote libxml's error naming the offending element

#### Scenario: A record with no retention period is not transferred
@e2e exclude a pure data rule (packaging refuses a record without a retention period, MDTO export still succeeds) with no screen of its own; asserted by PHPUnit
- **WHEN** a record whose retention period is unknown is packaged for an e-Depot
- **THEN** the packaging path MUST refuse it, through a precondition separate from serialising
- **AND** exporting that same record as MDTO MUST still succeed, without a `bewaartermijn` element

#### Scenario: Every MDTO document the package ships is listed in mets.xml
@e2e exclude a pure data rule (mets.xml METADATA file group listing every shipped MDTO document) with no screen of its own; asserted by PHPUnit
- **WHEN** a SIP is built for an object with one file
- **THEN** `mets.xml` MUST list the object's `mdto.xml` and the file's `<bestandsnaam>.bestand.MDTO.xml` in a METADATA file group, with size and checksum
- **AND** the object's div MUST point at them

#### Scenario: A stored checksum no longer matches the file
@e2e exclude a pure data rule (SHA-256 fixity mismatch excludes the record from the transfer) with no screen of its own; asserted by PHPUnit
- **WHEN** a file reference carries a SHA-256 that differs from the SHA-256 of the file's bytes
- **THEN** the file MUST be refused as a fixity failure, and the object excluded from that transfer with a logged reason

**RESOLVED: there is one MDTO exporter.** `TmloService::generateMdtoXml()`,
behind `GET /api/tmlo/{register}/{schema}/{id}/export`, used to be a second
implementation and did not validate. It now delegates to `MdtoXmlGenerator`,
so both exports are the same format and the same test holds them. See
`tmlo-export`, whose requirement no longer asks for TMLO field names in MDTO
output.

### Requirement: The MDTO export carries the parties and the containment between records

The MDTO XML for a record SHALL include a `betrokkene` element for each party the schema names as involved, and SHALL include `isOnderdeelVan` and `bevatOnderdeel` when the schema declares which relation expresses containment. A schema that declares neither SHALL get exactly the export it gets today.

#### Scenario: A record with a declared party names it in the export
@e2e exclude a pure data rule (schema-declared party exported as betrokkene) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose archival block names `aanvrager` as the party property
- **AND** a record whose `aanvrager` is the organisation `Gemeente Zuiddrecht`
- **WHEN** the record is exported as MDTO XML
- **THEN** the document holds one `betrokkene` naming `Gemeente Zuiddrecht`
- **AND** the document validates against the vendored MDTO-XML 1.0.1 schema

#### Scenario: A parent and its children point at each other
@e2e exclude a pure data rule (containment relation exported as bevatOnderdeel and isOnderdeelVan) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose archival block names `onderdelen` as the containment relation
- **AND** a parent record with two child records in `onderdelen`
- **WHEN** the three records are exported
- **THEN** the parent's document lists both children under `bevatOnderdeel`
- **AND** each child's document names the parent under `isOnderdeelVan`

#### Scenario: A schema without the declarations keeps today's export
@e2e exclude a pure data rule (schema without party or containment declarations exports neither) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose archival block names no party and no containment relation
- **WHEN** a record of it is exported
- **THEN** the document holds no `betrokkene`, `isOnderdeelVan` or `bevatOnderdeel` element

### Requirement: An app may add XSD-valid elements to a record's MDTO document

Some MDTO facts belong to the app that owns the record, not to openregister:
a filing app knows the language of a document, the restriction on its use or
the parties involved. `MdtoXmlGenerator` SHALL dispatch
`MdtoInformatieobjectSupplementEvent` once per informatieobject document,
after writing every element openregister sources itself, and SHALL write the
elements listeners add. An app MAY add `aggregatieniveau`, `trefwoord`,
`omschrijving`, `raadpleeglocatie`, `dekkingInTijd`, `dekkingInRuimte`,
`taal`, `aanvullendeMetagegevens`, `gerelateerdInformatieobject`,
`betrokkene`, `activiteit` and `beperkingGebruik`. Every other element is
openregister's own fact (identity, appraisal, retention, containment,
representations, archive creator) and the event SHALL refuse it.

Each supplement SHALL be placed where the XSD's informatieobject sequence puts
it, whatever order it was added in. An element the XSD allows once
(`aggregatieniveau`, `activiteit`) that the record already carries SHALL keep
the record's value. After each supplement the document SHALL be validated
against the vendored XSD; a supplement that makes it invalid SHALL be removed
again and logged as a warning naming the element and the app that added it, so
one app's mistake never costs the record its export or another app's
elements.

#### Scenario: Supplements land in sequence and the document validates
@e2e exclude a listener contract (MDTO supplement event elements placed in XSD sequence) with no screen of its own; asserted by PHPUnit
- **GIVEN** a listener that adds `beperkingGebruik`, `taal`, `trefwoord`, `dekkingInTijd` and `betrokkene`, in that order
- **WHEN** the record is exported as MDTO XML
- **THEN** each element appears where the XSD sequence puts it
- **AND** the document validates against the vendored MDTO-XML 1.0.1 schema

#### Scenario: An invalid supplement is dropped, the rest kept
@e2e exclude a listener contract (invalid MDTO supplement dropped with a warning) with no screen of its own; asserted by PHPUnit
- **GIVEN** a listener that adds a `beperkingGebruik` without its required `beperkingGebruikType`, and a valid `omschrijving`
- **WHEN** the record is exported
- **THEN** the document holds the `omschrijving` and not the broken `beperkingGebruik`
- **AND** a warning names `beperkingGebruik` and the app that added it
- **AND** the document validates

#### Scenario: openregister's own elements are not open to supplements
@e2e exclude a listener contract (supplement event refusing openregister-owned elements such as waardering) with no screen of its own; asserted by PHPUnit
- **WHEN** a listener adds `waardering`
- **THEN** the event refuses it with an InvalidArgumentException

### Requirement: A connector on the same instance gets the SIP package in process

When the connector transport has no `baseUrl`, the connector is the one on this
Nextcloud instance, and the system SHALL hand the SIP package to it in process
through the typed event `EdepotSipHandoverEvent` (source id plus the package
path, name and size), never through an HTTP call to its own server (#1262). The
first listener answer wins: `accept(reference)` makes the transfer succeed with
that reference, `refuse(reason)` makes it fail with the connector's reason, and
no answer makes it fail with a message that names both ways out (install the
connector, or set `baseUrl`). A connection test on such a transport SHALL ask
the same event as a probe (no package) and push nothing. A `baseUrl` names a
connector on another instance, which the transport SHALL keep reaching over
HTTP as before; the transport SHALL NOT guess a local base URL.

#### Scenario: the connector on this instance takes the package
- **GIVEN** a connector transport configured with `sourceId` `s-1` and no `baseUrl`
- **AND** a listener that accepts the handover with reference `call-log-9`
- **WHEN** a SIP package is sent
- **THEN** the transfer succeeds with reference `call-log-9`
- **AND** no HTTP request is made
- @e2e exclude {needs integriq's listener on the same instance; covered by OpenConnectorTransportInProcessTest}

#### Scenario: nobody on this instance takes it
@e2e exclude an in-process event (connector handover with no listener fails naming the way out) with no screen of its own; asserted by PHPUnit
- **GIVEN** a connector transport with no `baseUrl` and no listener that answers
- **WHEN** a SIP package is sent
- **THEN** the transfer fails, and the message names installing the connector or setting `baseUrl`
