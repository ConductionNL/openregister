# Object chunks are keyed by the object's uuid

## Why

Objects live in one magic table per register and schema, and each table numbers its rows from 1. The extraction index
stores an object's chunks under `source_type = 'object'` and that numeric `source_id`. Two objects in different tables
that share id 42 therefore share one key. Re-extracting one replaces the other's chunks, and a content search that finds
a chunk cannot tell which of the two owns it. The chunk metadata already carries the uuid, register and schema, so the
right key is at hand. Source: openregister#4241, story openregister#17398 (slice 2 of openregister#17393).

## What changes

- An object's chunks are written, replaced and deleted by the object's uuid, stored in a new `source_uuid` column.
  File chunks keep `source_id`, because a file id is unique across the instance.
- A migration fills `source_uuid` for existing object chunks from their metadata. A chunk without a uuid in its
  metadata is dropped and its object is queued for extraction again, so nothing stays keyed the old way.
- The content-search chunk arm resolves a chunk's owner by `source_uuid`, not by the numeric id.

## Impact

- `openregister_chunks`: one nullable column and one index.
- `TextExtractionService`, `ObjectHandler`, `ChunkMapper`, `ContentSearchHandler` and the entity pass over an object's
  chunks.
- No API change. Search results stay the same, except that the shadowing described above is gone.

## Depends on

openregister#17397 (PR #17401), which queues and reads an object for extraction by its uuid. The code tasks here start
from main once that PR merges, so the writers already hold the uuid.
