# Tasks: object-text-extraction-in-chunks

## 0. Deduplication check (ADR-012)

- [x] 0.1 No new batching mechanism: the listener reuses `ListenerDeferralService` for chunking and dedupe, and the chunk job reuses `ActorForwardedJob` and `TextExtractionServiceInterface::extractObject()`.

## 1. Listener and job

- [x] 1.1 `ObjectChangeListener` defers the object id through the Kernel contract `ObjectExtractionDeferralInterface` in background mode (and for an unknown mode); `listenerDeferral=inline` keeps one `ObjectTextExtractionJob` per object.
- [x] 1.2 `Service/Deferral/ObjectExtractionDeferral` (Core) implements it: chunk size from `textExtractionChunkSize` (100 when unset, unreadable or below 1), dedupe on the id, `ListenerDeferralInterface::defer()` for `JobHandles::OBJECT_TEXT_EXTRACTION_CHUNK`; bound in `CoreServiceBindings`.
- [x] 1.3 `ObjectTextExtractionChunkJob` (Core, actor-forwarded): extracts each entry, skips an entry without an id, continues after a failure, no-op when `objectExtractionMode` is `none`.
- [x] 1.4 Both new files get a Core row in `scripts/component-map.csv`, with `sigrid.components.yaml` regenerated and the two entries added to `tools/sig/deptrac/areas.yaml`; the new Kernel contract is recorded in `tools/sig/modularity-baseline.json`.

## 2. Tests

- [x] 2.1 `tests/Unit/Listener/ObjectTextExtractionInChunksTest.php`: the listener with the real `ObjectExtractionDeferral` and `ListenerDeferralService`: 250 saves → 3 chunks, configurable, invalid and unreadable chunk size, the 4,000-character limit, an object saved twice, a single save, an unknown extraction mode, the kill switch.
- [x] 2.2 `tests/Unit/BackgroundJob/ObjectTextExtractionChunkJobTest.php`: every entry extracted in order, a failure does not stop the chunk and is logged with the object id, an entry without an id, extraction off.
- [x] 2.3 The existing `ObjectChangeListener` tests (unit, gap, golden) run with the kill switch on, so they keep recording the per-object behaviour unchanged.
- [x] 2.4 `tests/Unit/Service/Deferral/ObjectExtractionDeferralTest.php`: the job class, entry, chunk size (configured, unset, zero, negative, unreadable) and dedupe key handed to the buffer; the kill switch passes through.
- [x] 2.5 `tests/Unit/Architecture/F07JobHandlesTest.php` lists `JobHandles::OBJECT_TEXT_EXTRACTION_CHUNK`.
- [x] 2.6 Rig measurement before and after (700 objects saved item by item in one process, and as one bulk save with events): queued jobs per class and the time to work through them. Done for `stable2.1` in openregister#9974; not repeated on `main`.
  - 8 Dec 2026 (live-a4), on `main`: Nextcloud 34.0.6, PHP 8.4, PostgreSQL 16 (php -S sandbox), OpenRegister main 30b341f5, extraction mode `background`, a two-property schema, 700 objects per run saved in one PHP process through `ObjectService`, then every queued extraction job run in one process.
    | run | queued extraction jobs | longest job argument | time to work through them |
    |---|---|---|---|
    | before (`listenerDeferral=inline`), 700 x `saveObject()` | 700 `ObjectTextExtractionJob` | 18 chars | 57.8 s |
    | after (default), 700 x `saveObject()` | 7 `ObjectTextExtractionChunkJob` | 1,288 chars | 52.5 s |
    | after, one `saveObjects(events: true)` of 700 | 7 `ObjectTextExtractionChunkJob` | 1,288 chars | 70.1 s |
    The acceptance holds on `main`: 700 saves queue 7 jobs, and `inline` gives the per-object jobs back. Seen in passing, the same before and after, so not this change's: in both item-by-item runs the first 263 objects of the run got no chunks (437 of 700 have them), while the bulk run chunked all 700; queued to the OpenRegister lanes as a NOTE.

## 3. Docs

- [x] 3.1 `docs/technical/text-extraction.md`: object extraction in background mode, the two settings, bulk writes without events.
- [x] 3.2 `docs/user/settings-configuration.md`: the extraction mode applies to objects, in batches of at most 100.

Acceptance:

- After a flow run that saves 700 objects, at most 7 extraction jobs are queued, not 700.
- `listenerDeferral=inline` gives the old behaviour back.
