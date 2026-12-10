## Why

A text search across every readable magic table (`GET /api/objects?_search=…`,
the OpenRegister search page, the unified-search provider on the same path)
runs as UNION ALL statements of up to 50 arms. Every arm projected the whole
property superset of its batch, each foreign column as `NULL AS …`, so on a
fleet install (dossiq: 28 registers, 238 schemas, 228 magic tables, about 800
property columns per batch) the first statement was 1.2 MB of SQL: 57 ms in
MariaDB and about 60 ms of PHP to build, for a page of 20 rows. A search over
more than one batch also counted its total in a second pass over every table.
On the sandbox reference stack `GET /api/objects?_search=aan&_limit=20`
answered in ~248 ms and an ordered search in ~456 ms, against the API rule of
100 ms (ADR-124).

## What Changes

- The UNION arms project the metadata columns, the property columns the
  search is ordered on, and the score: enough to pick the page. The WHERE and
  the score are built as before, over every column the table has.
- The page's rows are then read once more, one statement per table of the
  page, narrowed to the page's ids, projecting the columns that table has. Each
  row is rebuilt with its batch's whole superset in the union's column order (a
  column the table lacks as null) and the score it was ordered on, so the
  conversion and the answer are unchanged. A batch over the column budget
  already projected metadata only and is not read again.
- Which tables exist is read for every searched table in one
  `information_schema.tables` query (cheap: no table is opened); the column
  catalogue (`information_schema.columns`, which opens each table) is read
  after the row probe, only for the tables that get an arm.
- A search over several batches takes its total from the first statement of
  each batch (a window count) and sums them; the separate count pass runs only
  when a batch cannot tell its own total.

## Impact

- Affected specs: `upgrade-performance` (one requirement added).
- Affected code: `lib/Db/MagicMapper.php` (`runUnionBatch`, `unionBatchRows`,
  `searchAcrossMultipleTablesWithUnion`, `unionPropertySelect`,
  `buildUnionSelectPart`, new `unionPageInFull`, `unionRowsById`,
  `unionRowInFull`, `unionOrderColumns`, `unionBatchTotal`,
  `tableColumnSet`, `primeTableExistenceForPairs`), `lib/Db/MagicMapper/MagicUnionArm.php`.
- API: none; the answer is byte-identical.
