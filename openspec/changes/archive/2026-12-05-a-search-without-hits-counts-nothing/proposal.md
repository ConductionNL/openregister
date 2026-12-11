## Why

A text search across every readable magic table (`GET /api/objects?_search=…`,
and the unified-search provider on the same path) takes its total from the
search statement itself: the single UNION statement carries a
`COUNT(*) OVER ()` window, so no count statement runs. A window only exists on
a row, though. When the search finds nothing, the statement returns no row and
the total falls back to a second statement that counts every table again with
the same WHERE, only to answer 0. A search without hits is common (typing in
the unified search, a term in no table) and paid that statement every time
(~3-5 ms on the bundled registers; it grows with the number of tables). On the
sandbox reference stack `GET /api/objects?_search=case` (no hits) answered in
~100 ms, at the API rule's limit (ADR-124: every API request <= 100 ms).

## What Changes

- An empty first page (offset 0, a page size above 0, or no limit) of the
  single-statement UNION means nothing matched: the total is 0 and no count
  statement runs. An empty later page still counts, since rows may exist
  before the offset.
- `MagicUnionPage::totalOfShortFirstPage()` names that rule.

## Impact

- Affected specs: `upgrade-performance` (one requirement extended).
- Affected code: `lib/Db/MagicMapper.php` (`runUnionBatch`,
  `takeUnionRowTotal`), `lib/Db/MagicMapper/MagicUnionPage.php`.
- API: none; the answer is byte-identical.
