## MODIFIED Requirements

### Requirement: Object text extraction in background mode is deferred in chunks

With the extraction mode `background` (the default), the object change
listener MUST NOT queue one background job per created or updated object. It
MUST hand the object id to the listener deferral service, which queues
object-extraction chunk jobs of at most `textExtractionChunkSize` objects (app
config, default 100; a value below 1 MUST be read as 100), so N object events
in one process leave at most ⌈N / chunk size⌉ jobs. An entry MUST carry the
object id and, when known, the object uuid. The uuid, unique across magic
tables, MUST be the dedupe key, so an object saved twice before its chunk is
flushed is queued once, while two objects that share a numeric id in different
tables are both queued; without a uuid the id is the dedupe key. A chunk job
MUST read an entry's object by its uuid when the entry carries one, and by its
id otherwise, so a job queued before entries carried the uuid still runs. A chunk job MUST extract its objects one by one,
MUST skip an object that no longer exists, MUST continue after a failure on
one object, and MUST extract nothing when `objectManagement.objectExtractionMode`
is `none`. With `openregister/listenerDeferral` set to `inline` the listener
MUST queue one per-object extraction job per object, as before this
requirement. For this listener that overrides the kill-switch scenario of
"Deferred listener jobs MUST be chunk-level, idempotent, and stale-safe",
where an inline listener enqueues nothing: object extraction stays a
background job, one per object.

See: "Deferred listener jobs MUST be chunk-level, idempotent, and stale-safe"
and "A deferred listener chunk fits the job argument limit" in this spec.

#### Scenario: A flow run writing objects item by item leaves chunk jobs
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN extraction mode `background` and no `textExtractionChunkSize` set
- WHEN one process saves 250 objects one by one
- THEN 3 chunk jobs MUST be queued, holding objects 1–100, 101–200 and 201–250
- AND no per-object extraction job MUST be queued

#### Scenario: The chunk size is configurable
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN `textExtractionChunkSize` set to 25
- WHEN one process saves 60 objects
- THEN 3 chunk jobs MUST be queued, holding 25, 25 and 10 objects

#### Scenario: An invalid chunk size falls back to the default
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN `textExtractionChunkSize` set to 0
- WHEN one process saves 150 objects
- THEN 2 chunk jobs MUST be queued, holding 100 and 50 objects

#### Scenario: A chunk of 100 fits the smallest job argument limit
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN 100 objects with seven-digit ids saved in one process
- WHEN the buffer is flushed
- THEN one job MUST be queued
- AND its JSON argument MUST be at most 4,000 characters

#### Scenario: An object saved twice within one chunk is queued once
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN one process that creates object 7 and then updates it
- WHEN the buffer is flushed
- THEN one chunk job MUST be queued, holding object 7 once

#### Scenario: A failure on one object does not stop the chunk
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN a chunk job for objects 1, 2 and 3, where extracting object 2 fails
- WHEN the job runs
- THEN objects 1, 2 and 3 MUST each be attempted once, in that order
- AND the failure MUST be logged with the object id

#### Scenario: Object extraction switched off makes a chunk a no-op
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN `objectManagement.objectExtractionMode` set to `none`
- WHEN a chunk job runs
- THEN no object MUST be extracted

#### Scenario: The kill switch restores one job per object
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN `openregister/listenerDeferral` set to `inline`
- WHEN one process saves 5 objects
- THEN 5 per-object extraction jobs MUST be queued
- AND no chunk job MUST be queued

#### Scenario: Two objects with the same numeric id are both queued
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN two objects in different register/schema tables that share the numeric id 42
- WHEN both are saved in one process before the buffer is flushed
- THEN the chunk MUST hold both, each keyed on its uuid

#### Scenario: Each object is read by its own uuid
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN a chunk whose entries carry the uuids of those two objects
- WHEN the chunk job runs
- THEN each object MUST be looked up by its uuid, and the text extracted MUST be that object's own

#### Scenario: A job queued before the uuid was carried still runs
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN a queued chunk job whose entries carry only `id`
- WHEN it runs
- THEN each object MUST be extracted by its numeric id, as before
