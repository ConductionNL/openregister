# Tasks: text-extraction-queue-by-uuid

- [x] 1.1 `ObjectExtractionDeferral::deferObjectExtraction` takes the uuid; dedupe key is the uuid
- [x] 1.2 `ObjectChangeListener` passes it
- [x] 1.3 The extraction service extracts an object found by uuid; `ObjectTextExtractionChunkJob` uses it when the entry has a uuid, the numeric id otherwise
- [x] 1.4 Unit tests for the three scenarios (`ObjectExtractionDeferralTest`, `ObjectTextExtractionChunkJobTest`); the extract-object golden drops the two repeat lookups
