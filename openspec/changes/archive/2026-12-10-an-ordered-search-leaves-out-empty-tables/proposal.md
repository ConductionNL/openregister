## Why

A text search across many magic tables leaves out the tables without rows
(one `LIMIT 1` probe per table), but only for a query whose keys are those of
a plain text search. A search that is ordered (`_order`), or asks for some
fields only (`_fields`, `_unset`), more extends (`_extend`) or content
matches too (`_content_search`), kept an arm for every table. None of these
keys is read by an arm's WHERE: the order is refused for an encrypted
property over every schema before the union is built and orders the union,
not an arm; the others shape the rendering or widen the page after the
union. On a fleet install (dossiq: 228 magic tables, 58 holding rows) an
ordered search therefore built and ran four times the arms it needed:
`GET /api/objects?_search=aan&_order[_relevance]=desc` ~435 ms against ~240
for the same search unordered, over the API rule of 100 ms (ADR-124).

## What Changes

- `_order`, `_fields`, `_unset`, `_extend` and `_content_search` join the keys
  under which the probe runs. A property filter, `_where`, a lens or any
  unknown key still keeps every arm.

## Impact

- Affected specs: `upgrade-performance` (one requirement modified).
- Affected code: `lib/Db/MagicMapper.php` (`ROW_PROBE_SAFE_KEYS`).
- API: none; the answer is byte-identical.
