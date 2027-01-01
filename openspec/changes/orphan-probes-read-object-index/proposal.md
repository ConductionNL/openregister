## Why

The `orphan-relations` and `orphan-follows` probes treat a row as orphaned when its uuid is not in `openregister_objects`. Objects live in the magic tables now, so on an instance that stores them there the probes report the relations and follows of live objects, and the repair deletes them.

## What changes

- Both probes also read `openregister_object_index`, which lists every magic-table object (soft-deleted ones too). A row counts as orphaned only when neither table lists its uuid.
- While the object index backfill is not complete, both probes report that they cannot run, instead of reporting live objects as gone.
