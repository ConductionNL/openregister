---
kind: code
depends_on: []
---

# Proposal: text-extraction-queue-by-uuid

## Summary

Background text extraction queues and reads an object by its uuid, so two objects that share a numeric id in different register/schema tables are both extracted, each from its own table.

## Why

Numeric object ids are per magic table; only the uuid is unique across tables. The chunked extraction from openregister#4241 keyed its entries on the bare numeric id, so a second object with the same id in another table was dropped as a duplicate. The chunk job then looked the object up by that id alone, and the extraction service looked it up again twice (for the stamp and for the text), each time by id, so it could read another table's object.

## What changes

- `ObjectExtractionDeferral::deferObjectExtraction()` takes the object uuid next to its id. The entry carries both and the uuid is the dedupe key. Without a uuid, the id is both, as before.
- `ObjectChangeListener` passes the uuid it already holds.
- `TextExtractionServiceInterface::extractObject()` accepts an id or a uuid. The service finds the object once and hands the found entity on (`ObjectHandler::extractFromObject()`), so the stamp and the text are that object's own.
- `ObjectTextExtractionChunkJob` reads an entry by its uuid when it has one, by its id otherwise, so jobs queued before this change still run.

## Out of scope

The extraction index still stores an object's chunks under `source_type = 'object'` and the numeric `source_id`. Keeping each object's chunks under its own key is openregister#17398.

## Story

ConductionNL/openregister#17397 (split from openregister#17393, refined from openregister#4241).
