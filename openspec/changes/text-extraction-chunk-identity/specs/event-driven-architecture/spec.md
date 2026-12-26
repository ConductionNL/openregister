## ADDED Requirements

### Requirement: A text-extraction chunk reads its objects as the system

A text-extraction chunk job MUST read and extract its objects with no session user, inside the system-operation scope, whichever actor the chunk captured, so that an object is extracted whoever wrote it. It MUST restore the session user it found, and close the scope, when the chunk ends, also after a failure. Access to the extracted text MUST still be decided when search results are read.

#### Scenario: A chunk with objects of two writers is extracted in full
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN one cron process in which flow A (run as user `a`) and then flow B (run as user `b`) write objects in background extraction mode
- AND the chunk captured user `a`, who may not read the objects flow B wrote
- WHEN the chunk job runs
- THEN every object of the chunk MUST be read with no session user, inside the system-operation scope
- AND none MUST be skipped for lack of read rights

#### Scenario: The session is restored after the chunk
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN the cron process holds a session user when the chunk job starts
- AND extracting one object of the chunk fails
- WHEN the chunk job ends
- THEN the session MUST hold that same user again
- AND the system-operation scope MUST be closed
