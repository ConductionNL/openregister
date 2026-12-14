# Tasks: a-search-without-hits-counts-nothing

- [x] 1.1 `MagicUnionPage::totalOfShortFirstPage()`: the total a page tells on its own (a first page shorter than its size holds every match), else null.
- [x] 1.2 `MagicMapper::takeUnionRowTotal()`: an empty first page records total 0, so the caller runs no count statement; an empty later page leaves the total unknown.
- [x] 2.1 Unit tests: `MagicUnionPageTotalTest`, `MagicMapperUnionBatchGoldenTest` (empty first page 0, empty later page null).
- [x] 2.2 Measure `GET /api/objects?_search=<no hits>` and the unified-search provider on the sandbox reference stack, before and after.
