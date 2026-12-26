# Tasks: text-extraction-object-chunk-key

- [x] 1. Decide the key and write it in the change's design (D-1: the object's uuid)
- [ ] 2. Migration for existing object chunks (D-3): `source_uuid` column and index, backfill from metadata, re-queue chunks without a uuid
- [ ] 3. Extraction writes, replaces and deletes object chunks by that key (D-4)
- [ ] 4. The content-search chunk arm resolves owners by that key (D-4)
- [ ] 5. Unit tests for the three scenarios
