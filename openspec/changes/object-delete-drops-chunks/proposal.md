# Proposal: object-delete-drops-chunks

## Why
No delete path removes an object's content-search chunks, and the index reconciliation only looks at file chunks. A search for a word only a deleted object held keeps finding its text.

## What changes
- A permanent object delete removes the object's chunks by its uuid (`ChunkMapperInterface::deleteByObjectUuid()`).
- A soft delete keeps them, so a restore finds the object searchable again.
- The index reconciliation reports object chunks whose object is gone.

## Impact
Capability `text-extraction`. Story ConductionNL/openregister#18780.
