# Design: text-extraction-object-chunk-key

## D-1 The key is the object's uuid

Options considered:

| Key | For | Against |
|---|---|---|
| uuid (chosen) | Unique across every magic table; already in chunk metadata; the content-search arm already loads owners by uuid (`MagicMapper::find($uuid)`) | A new column |
| register, schema and id | Matches the table layout | Three columns to match on every write and read; breaks again if an object moves table |
| a composite string in `source_id` | No schema change | `source_id` is an integer; mixing formats in one column is a trap for every reader |

An object keeps its uuid when it moves between tables, so the uuid is also the only key that survives a move.

## D-2 Storage

`openregister_chunks` gets `source_uuid` (string 36, nullable) and an index on (`source_type`, `source_uuid`). Object
chunks set it; file chunks leave it null and keep using `source_id`. `source_id` stays filled on object chunks for
readers that only display it, but nothing matches on it for objects any more.

## D-3 Migration

1. Add the column and index.
2. For every object source id with chunks still without `source_uuid`, read the uuid from that id's metadata
   chunk. A chunk row has no metadata column of its own: every extraction writes one metadata chunk
   (`chunk_index = -1`) whose text is a JSON summary with the object's uuid in `file_metadata.uuid`. When the id's
   metadata chunks name exactly one uuid, every chunk of that id gets it (`ObjectChunkUuidPlan`).
3. An id whose metadata chunks name no uuid, or more than one (two objects in different tables sharing the id),
   cannot be told apart: its chunks are deleted, and the id goes to the extraction queue, so the next extraction
   writes them under the new key. The migration logs how many it dropped.

The migration is idempotent: a chunk that already has `source_uuid` is skipped.

## D-4 Readers and writers

- `ChunkMapper` gains `findByObjectUuid()`, `deleteByObjectUuid()` and `getLatestUpdatedTimestampForObject()`. The
  numeric variants stay for files.
- `TextExtractionService::indexObjectPayload()`, the freshness check and the entity pass use the uuid.
- `ContentSearchHandler` groups chunk hits by `source_uuid`.
