# Tasks: free-text-reads-list-properties

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 3. -->

- [x] 1.1 The operator-free path reads every property the parsed path reads, a list that declares a match type included, and casts a non-text column to text (REQ-FTL-01)
  - Test: `tests/Unit/Db/MagicMapper/MagicSearchHandlerListPropertySearchTest.php::testAnOperatorFreeTermFindsOneWholeValueInAList`
- [x] 1.2 The parsed path casts the column to text on PostgreSQL, no `COALESCE(json, '')` (REQ-FTL-01)
  - Test: `MagicSearchHandlerListPropertySearchTest::testAParsedTermCastsTheListToTextOnPostgres`
- [x] 1.3 `exact` and `prefix` on a list or object property match one quoted string value of its JSON (REQ-FTL-02)
  - Test: `MagicSearchHandlerListPropertySearchTest::testTheStructuredPatterns`
