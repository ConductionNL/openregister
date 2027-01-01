---
status: done
---

# text-extraction Specification

## Purpose

TBD - created by archiving change retrofit-2026-05-25-bw-svc-mid2. Update Purpose after archive.

## Requirements

### Requirement: Source handlers MUST implement a common extraction contract (REQ-001)
The system MUST expose a `TextExtractionHandlerInterface` that every
source-type handler implements, so the orchestrating service can extract text
from any registered source type without knowing its concrete type. The
interface MUST declare at minimum `extractText(int $sourceId, array
$sourceMeta, bool $force): array` and `getSourceMetadata(int $sourceId):
array`. The `extractText` return array MUST carry a stable, normalised shape
across all handlers, including the keys `source_type`, `source_id`, `text`,
`length`, `checksum`, `method`, `owner`, `organisation`, `language`,
`language_level`, `language_confidence`, `detection_method`, and `metadata`.
`getSourceMetadata` MUST throw `DoesNotExistException` when the source cannot
be resolved.

#### Scenario: Handler conforms to the interface contract
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a concrete handler such as `FileHandler` or `ObjectHandler`
- **WHEN** it is registered with the orchestrating `TextExtractionService`
- **THEN** it MUST implement `TextExtractionHandlerInterface`
- **AND** `extractText()` MUST return an array containing every normalised key
  (`source_type`, `source_id`, `text`, `length`, `checksum`, `method`,
  `owner`, `organisation`, `language`, `language_level`,
  `language_confidence`, `detection_method`, `metadata`)

#### Scenario: Missing source metadata raises a typed exception
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a source ID that does not resolve to a stored source
- **WHEN** `getSourceMetadata($sourceId)` is called
- **THEN** the handler MUST throw `DoesNotExistException`

### Requirement: Handlers MUST extract normalised text and a stable checksum from their source (REQ-002)
Each handler's `extractText()` MUST load the source by ID, derive a plain-text
projection of its content, and return the normalised result array. The `text`
field MUST be a non-empty string — when no text can be derived the handler MUST
throw rather than return an empty result. The `checksum` field MUST be a
SHA-256 hash of the extracted text so callers can detect unchanged content. The
`metadata` field MUST carry source-specific identifying detail (e.g. file path
/ name / MIME type / size for files; uuid / schema_id / register_id / version
for objects). Object extraction MUST recursively flatten nested object data
into `key: value` lines with a bounded recursion depth.

#### Scenario: File extraction returns normalised result with checksum
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a Nextcloud file resolvable by ID with extractable text content
- **WHEN** `FileHandler::extractText($fileId, $meta, false)` is called
- **THEN** the result `source_type` MUST be `"file"` and `method` MUST be
  `"file_extraction"`
- **AND** `checksum` MUST equal `hash('sha256', $text)`
- **AND** `metadata` MUST include `file_path`, `file_name`, `mime_type`, and
  `file_size`

#### Scenario: Object extraction flattens nested data within a depth bound
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a register object whose `object` payload contains nested arrays
- **WHEN** `ObjectHandler::extractText($objectId, $meta, false)` is called
- **THEN** the `text` MUST include the object UUID, resolved schema/register
  titles, and flattened `key: value` lines from the object data
- **AND** recursion into nested arrays MUST stop beyond a fixed depth bound

#### Scenario: No extractable text throws rather than returning empty
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a source from which no text can be derived
- **WHEN** `extractText()` is called
- **THEN** the handler MUST throw an exception naming the source ID rather than
  returning an empty `text`

### Requirement: Handlers MUST gate re-extraction on source freshness (REQ-003)
Each handler MUST expose `needsExtraction(int $sourceId, int $sourceTimestamp,
bool $force): bool` and `getSourceTimestamp(int $sourceId): int` so the
orchestrator can skip work when previously-produced chunks are still
up-to-date. `needsExtraction` MUST return `true` when `force` is set, `true`
when no chunks exist yet for the source, and otherwise `true` only when the
latest chunk timestamp predates the supplied source timestamp.
`getSourceTimestamp` MUST return the source's last-modified Unix timestamp,
falling back to the current time when the source cannot be resolved.

#### Scenario: Force always triggers re-extraction
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** any source with up-to-date chunks
- **WHEN** `needsExtraction($sourceId, $ts, true)` is called
- **THEN** it MUST return `true`

#### Scenario: Stale chunks trigger re-extraction
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a source whose latest chunk timestamp is older than the source's
  current modification timestamp
- **WHEN** `needsExtraction($sourceId, $sourceTimestamp, false)` is called
- **THEN** it MUST return `true`

#### Scenario: Up-to-date chunks skip re-extraction
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a source whose latest chunk timestamp is at or after the source's
  modification timestamp
- **WHEN** `needsExtraction($sourceId, $sourceTimestamp, false)` is called
- **THEN** it MUST return `false`

#### Scenario: Timestamp falls back to now on unresolved source
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a source ID that does not resolve
- **WHEN** `getSourceTimestamp($sourceId)` is called
- **THEN** it MUST return the current Unix timestamp instead of throwing

### Requirement: File and Object Chunk-Extraction Lifecycle
The system MUST extract a file or object into stored chunks, MUST skip re-extraction when the source is unchanged unless re-extraction is forced, MUST be able to discover never-extracted (untracked) files, drain a bounded pending-extraction queue, retry previously failed extractions, chunk raw text into bounded segments, and report extraction statistics.

`TextExtractionService::extractFile()` MUST resolve the NC file, determine whether stored chunks are up to date relative to the source modification time, and skip extraction when up to date and not forced; a missing file MUST raise `NotFoundException`. `extractObject()` MUST extract an object's content the same way. `chunkDocument()` MUST split raw text into bounded chunks per the supplied options. `discoverUntrackedFiles()`, `extractPendingFiles()`, and `retryFailedExtractions()` MUST each operate over a bounded batch (`limit`) and return a per-run summary. `getStats()` MUST report aggregate extraction state (e.g. tracked / pending / failed counts).

#### Scenario: Unchanged file skips re-extraction
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a file whose stored chunks are current relative to its modification time
- **WHEN** `extractFile()` is called without forcing re-extraction
- **THEN** extraction MUST be skipped and the existing chunks left intact

#### Scenario: Forced re-extraction overrides up-to-date chunks
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a file whose chunks are current
- **WHEN** `extractFile()` is called with re-extraction forced
- **THEN** the file MUST be re-extracted regardless of the modification time

#### Scenario: Pending queue drains within the batch limit
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** more pending files than the requested batch limit
- **WHEN** `extractPendingFiles($limit)` runs
- **THEN** at most `$limit` files MUST be processed and a per-run summary returned

### Requirement: Per-format text extraction is delegated to dedicated handlers

Text extraction SHALL delegate per-format parsing to dedicated single-
responsibility handlers rather than implementing every format inline in one
service. The orchestrating service coordinates; each format (PDF, Word,
spreadsheet, EML) and the chunking algorithm live in their own class, mirroring
the handler decomposition already used under `lib/Service/File/`.

#### Scenario: Extraction routes to a format handler
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** a file of a supported type is extracted
- **THEN** the orchestrating service dispatches to the handler for that format
- **AND** the extraction output is unchanged from the pre-refactor behaviour

#### Scenario: Behaviour is preserved across the refactor
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** the same file is extracted before and after the handler split
- **THEN** the extracted text and chunk boundaries are identical

### Requirement: Another app MAY hand in text it read from a file (REQ-004)

`TextExtractionService::extractFromProvidedText($fileId, $text, $entityTypes, $method)` SHALL index text that another app extracted itself, such as OCR of a scan, for an existing Nextcloud file. The text MUST take the same path as extracted text: sanitised, chunked, stored for the file (replacing its chunks), then entity recognition and the risk level when entity recognition is on. The file content MUST NOT be read. The metadata chunk MUST record the method as `extraction_method` (`ocr` by default, `llphant` for text this service extracted), so a reader can tell provided text from extracted text. Source: issue #2033 (filinq ocr-trigger-surface).

#### Scenario: Provided text is indexed for the file without reading it
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an existing file and text another app read from it by OCR
- **WHEN** `extractFromProvidedText()` is called
- **THEN** the text MUST be stored as the file's chunks, the file content MUST NOT be read, and the metadata chunk MUST carry `extraction_method` `ocr`

#### Scenario: Text for a missing file is refused
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a file id that does not resolve
- **WHEN** `extractFromProvidedText()` is called
- **THEN** it MUST raise `NotFoundException` and store nothing

### Requirement: Asynchronous file text extraction MUST run as a queued background job

When file text extraction is enabled, the system MUST extract text from uploaded files asynchronously via a one-time `QueuedJob` (`FileTextExtractionJob`) rather than blocking the user request that created or modified the file. The job MUST be a no-op when extraction is disabled in configuration, MUST validate that a `file_id` argument is present, and MUST delegate the actual extraction to `TextExtractionService::extractFile()`. Failures MUST be logged and MUST NOT propagate as uncaught exceptions out of the job.

#### Scenario: Extraction is skipped when disabled
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the `fileManagement` app-config either has no value or declares `extractionScope === 'none'`
- **WHEN** `FileTextExtractionJob::run()` executes
- **THEN** the job MUST log an info message that extraction is disabled
- **AND** it MUST return without calling `TextExtractionService`

#### Scenario: Missing file_id is rejected
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the job is queued without a `file_id` argument
- **WHEN** `run()` executes
- **THEN** it MUST log an error naming the missing argument
- **AND** it MUST return without attempting extraction

#### Scenario: Text is extracted for a valid file id
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** extraction is enabled and the job argument carries a valid `file_id`
- **WHEN** `run()` executes
- **THEN** it MUST call `TextExtractionService::extractFile(fileId: <id>, forceReExtract: false)`
- **AND** it MUST log start and successful-completion entries including a processing-time metric

#### Scenario: Extraction failure is contained
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** `TextExtractionService::extractFile()` throws an exception
- **WHEN** `run()` executes
- **THEN** the exception MUST be caught and logged at error level with the file id and the error message
- **AND** the job MUST NOT re-throw (the failure does not crash the cron worker)

#### Notes
- The job is queued from the file create/modify path so extraction never blocks the user request. Extracted text is persisted in the chunks table; it is not pushed to any external search index.

### Requirement: File Text Extraction HTTP Surface

The system MUST expose an HTTP surface for the file text-extraction pipeline so
administrators and the Files UI can extract text from files, inspect extraction
statistics, search over file contents, and anonymise detected PII. Extracted
chunks stay in the database; there is no endpoint that pushes chunks into an
external search backend, and no file-collection field discovery, index warmup
or file (re)indexing endpoint.

Text extraction MUST support per-file (re-)extraction and a bounded bulk
extraction over pending files, and MUST return HTTP `501` when file management
or extraction is disabled in configuration. The surface MUST expose extraction
statistics. File search MUST support semantic (vector-similarity) and hybrid
(keyword + vector) modes over the `file` entity type, each returning a
`{success, query, total, results, search_type}` envelope and rejecting an empty
`query` with HTTP `400`. The Files-sidebar endpoints MUST return the
OpenRegister objects referencing a given Nextcloud file id and that file's
extraction status. File administration MUST expose read/update of file
settings, file-extraction statistics, and connection tests for the configured
extraction and anonymisation backends (Dolphin / Presidio / OpenAnonymiser).
Anonymisation MUST create a new anonymised copy of a file from previously
detected entities, leaving the original unchanged, and MUST reject files that
are already anonymised or have no detected entities.

#### Scenario: Force per-file text extraction
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file management is enabled with an extraction scope other than `none`
- **WHEN** a POST request is sent to extract text for a file id
- **THEN** the controller MUST force re-extraction via the extraction service and return success

#### Scenario: Extraction disabled yields 501
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** file management is absent or its `extractionScope` is `none`
- **WHEN** per-file extraction is requested
- **THEN** the response MUST be HTTP `501` with `{success:false, message:"Text extraction disabled"}`

#### Scenario: Bulk extraction is bounded
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a bulk-extract request with a `limit` above the cap
- **WHEN** the controller invokes the extraction service
- **THEN** the processed batch MUST be capped (at most 500 files) and the response MUST report `processed`/`failed`/`total`

#### Scenario: No chunk-indexing endpoint is routed
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** extracted file chunks in the database
- **WHEN** a client calls a former chunk process-and-index endpoint
- **THEN** the response MUST be HTTP 404
- **AND** the chunks MUST remain searchable through the file search endpoints

#### Scenario: Semantic file search rejects empty query
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a semantic-search request with an empty `query`
- **WHEN** the endpoint is invoked
- **THEN** the response MUST be HTTP `400` with `{success:false, message:"Query parameter is required"}`

#### Scenario: Anonymisation guards already-anonymised files
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a file whose name already contains `_anonymized`
- **WHEN** the anonymise endpoint is invoked
- **THEN** the response MUST be HTTP `400` and no new anonymised copy MUST be created

### Requirement: A caller can read the extracted text of a file they can open

`GET /api/files/{fileId}/text` SHALL return the text OpenRegister extracted
from the file, assembled from its stored chunks in order, with the chunk count
and the extraction time, when the caller can open the file. A file the caller
cannot open and a file with no extracted text SHALL both answer 404, each with
its own fixed sentence.

#### Scenario: a maker hands a PDF to buildiq's assistant

- **GIVEN** a maker who uploaded `eisen.pdf`, from which OpenRegister extracted text
- **WHEN** buildiq calls `GET /index.php/apps/openregister/api/files/{fileId}/text` as that maker
- **THEN** the answer is 200 with the text of the PDF in reading order and its chunk count
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: another user's file stays closed
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a file owned by another user and not shared with the maker
- **WHEN** buildiq asks for its text as the maker
- **THEN** the answer is 404 "File not found." and no text

### Requirement: Other apps read a file's text on demand through a published facade, as the person

OpenRegister SHALL publish `OCA\OpenRegister\Files\Service\FileTextFacade` with
`isAvailable(): bool` and `extractText(int $fileId, string $userId): ?string`.
`extractText()` SHALL resolve the file in that user's own folder and answer
null when the user cannot open it, when it is not a file, when its type has no
reader, or when reading fails. It SHALL read plain text, PDF, Word,
spreadsheet and mail files with the extraction readers and SHALL write
nothing: no chunk, index, entity or mail header row.

#### Scenario: hermiq hands an attached PDF to a model without PDF support
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a person who attached `offerte-2026.pdf` from their own Files
- **WHEN** hermiq calls `extractText(<fileId>, <their uid>)`
- **THEN** the answer is the PDF's text, and no chunk of that file is stored

#### Scenario: Another users file stays closed to the facade
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a file owned by another user and not shared with the person
- **WHEN** hermiq calls `extractText(<that fileId>, <their uid>)`
- **THEN** the answer is null

### Requirement: The text of an attached PDF, Word or mail file is extracted

When a PDF, a Word document (DOCX or ODT) or a mail file (EML, `message/rfc822`) is attached
to a record, the register MUST extract its plain text. The text MUST be stored with the file, so
search and the extraction tab can read it. A file whose text cannot be read MUST report that,
not an empty text.

#### Scenario: A PDF attachment is read
- **GIVEN** a record with an attached PDF whose first page reads "Aanvraag kapvergunning"
- **WHEN** the file's text is extracted
- **THEN** the extracted text contains "Aanvraag kapvergunning"
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Files\Service\TextExtraction\FileTextReaderTest::testAPdfIsReadByThePdfReader

#### Scenario: A Word attachment is read
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a record with an attached DOCX whose body reads "Besluit op bezwaar"
- **WHEN** the file's text is extracted
- **THEN** the extracted text contains "Besluit op bezwaar"

#### Scenario: A mail attachment is read
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a record with an attached EML whose subject is "Vraag over mijn melding" and whose body reads "Wanneer komt u langs?"
- **WHEN** the file's text is extracted
- **THEN** the extracted text contains the subject and the body

### Requirement: Archive members are enumerated under stated bounds (REQ-AMS-001)

`ArchiveMemberEnumerator::enumerate(File $file): ArchiveListing` SHALL list the members of a zip archive and of zip archives nested one level inside it, each with `path`, `size`, `compressedSize` and detected MIME type. It SHALL stop and report when a bound is exceeded: `archive.maxMembers` (default 2,000), `archive.maxTotalBytes` (default 1 GiB uncompressed), `archive.maxRatio` (default 100 to 1 per member) and a nesting depth of 2. A member path with `..` or an absolute path SHALL be listed as refused and never resolved against the file system. An encrypted member SHALL be listed as encrypted. The bounds SHALL be returned by `GET /api/settings/files`.

#### Scenario: a zip bomb is refused, not exploded
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a zip whose single member expands at more than 100 to 1
- **WHEN** it is enumerated
- **THEN** enumeration stops at that member and the listing reports the ratio bound

#### Scenario: a traversal path is never followed
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a zip with a member named `../../config/config.php`
- **WHEN** it is enumerated
- **THEN** the member is listed as refused and nothing is read or written outside the archive

### Requirement: Each member is extracted and searchable on its own (REQ-AMS-002)

For a zip file, text extraction SHALL extract every listed member whose type has an extractor (PDF, office, e-mail, plain text), store its chunks under the archive file with `positionReference.member` set to the member path, and run entity detection on each member when detection is on. The file search API and the unified search provider SHALL return a member hit with the archive file id, the member path and the owning object, applying the archive file's read rights.

#### Scenario: an officer finds a letter inside a zip
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** an object with a zip attachment holding `brieven/bezwaar-2024.pdf` containing "kapvergunning Lindelaan"
- **WHEN** the officer searches for "kapvergunning Lindelaan"
- **THEN** the hit names the zip, the member path `brieven/bezwaar-2024.pdf` and the owning object

#### Scenario: a reader without rights does not see the member
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** the same zip on an object the caller may not read
- **WHEN** the caller searches the same words
- **THEN** no hit is returned

### Requirement: What could not be opened is reported (REQ-AMS-003)

The file's extraction status SHALL be `partial` when any member was refused, encrypted, over a bound or of an unsupported type, and `GET /api/files/{fileId}/extraction-status` (`FileSidebarController::getExtractionStatus`) SHALL list those members with the reason. An unsupported archive type (tar, 7z, rar) SHALL be reported as such and remain findable by its metadata.

#### Scenario: an encrypted member is named
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a zip with one readable and one encrypted member
- **WHEN** it is extracted
- **THEN** the status is `partial` and the encrypted member is listed with the reason `encrypted`

### Requirement: A consuming app reads one file's text without storing anything (REQ-005)

OpenRegister SHALL publish `OCA\OpenRegister\Contract\FileTextReaderInterface`,
whose `readFileText()` answers the text of a Nextcloud file node the caller
already opened as its user: PDF, Word (docx, and legacy doc where an office
server converts it), OpenDocument text and plain-text types. It SHALL answer
null for a type it has no reader for or a file without text, and SHALL store
no chunk, no extraction status and dispatch no event.

#### Scenario: Buildiq reads a Word brief
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a maker's file `brief.docx` that Buildiq opened through the maker's user folder
- **WHEN** Buildiq calls `readFileText()` with that file
- **THEN** it receives the document's text
- **AND** no chunk or extraction row exists for the file afterwards

#### Scenario: An image has no text
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a file `logo.png`
- **WHEN** a consuming app calls `readFileText()` with it
- **THEN** it receives null

### Requirement: An object's chunks are keyed by the object's uuid (REQ-006)

The extraction index MUST store, replace and delete an object's chunks by the object's uuid, and the content search
MUST resolve a chunk's owner by that uuid. Two objects in different register/schema tables that share a numeric id
MUST never replace or shadow each other's chunks. File chunks keep their file id.

#### Scenario: Two objects with the same numeric id keep their own chunks
@e2e exclude {extraction index behaviour with no screen or route of its own; asserted by phpunit:Integration\ObjectChunkUuidMigrationTest::testReplacingOneObjectsChunksLeavesAnotherUnderTheSameId (real database), Files\Service\TextExtractionServiceTest::testAnObjectsChunksAreReplacedAndStoredByItsUuid and Service\Archival\AnonymisationDerivedCopiesTest::testWhatTheProfileKeptAndOtherRecordsAreLeftAlone}
- GIVEN objects A and B in different register/schema tables that share the numeric id 42, both extracted
- WHEN A is extracted again after a change
- THEN only A's chunks are replaced, and B's chunks are unchanged

#### Scenario: Search finds each by its own text
@e2e exclude {content-search resolution with no screen or route of its own; asserted by phpunit:Service\Object\ContentSearchHandlerTest::testAnObjectHitResolvesByItsUuidNotItsSharedId and Db\ChunkMapperKeywordSearchTest::testAnObjectHitCarriesTheObjectsUuid}
- GIVEN A and B extracted with different words
- WHEN a user who may read both searches for a word only B has
- THEN B is found and A is not

#### Scenario: Existing chunks keep working
@e2e exclude {an upgrade migration with no screen of its own; asserted by phpunit:Integration\ObjectChunkUuidMigrationTest::testExistingObjectChunksAreKeyedByUuidAndUnnamedOnesRequeued (real database) and Files\Db\ObjectChunkUuidPlanTest}
- GIVEN chunks extracted before this change
- WHEN the migration has run
- THEN they are keyed the new way and search still finds their objects
