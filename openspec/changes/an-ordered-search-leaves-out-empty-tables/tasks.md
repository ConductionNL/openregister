# Tasks: an-ordered-search-leaves-out-empty-tables

- [x] 1.1 `MagicMapper::ROW_PROBE_SAFE_KEYS` holds `_order`, `_fields`, `_unset`, `_extend` and `_content_search`.
- [x] 2.1 Unit test: `MagicMapperUnionRowProbeTest` (each of those keys keeps the probe; a property filter, `_where` and an unknown key still keep every arm).
- [x] 2.2 Measure ordered and field-limited searches on the sandbox reference stack at fleet scale, before and after, and compare the answers.
