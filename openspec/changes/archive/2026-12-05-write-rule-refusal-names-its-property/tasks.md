# Tasks: write-rule-refusal-names-its-property

- [x] 1 `lib/Exception/WriteRuleRefusedException.php`, thrown by `enforceReadOnlyOnUpdate()` with one violation per property and rule.
- [x] 2 `ObjectServiceReadOnlySystemOperationTest::testTheRefusalNamesEachPropertyAndItsRule`.
- [x] 3 Live: a second `supersededBy` on a dossiq beschikking reaches the app as `WriteRuleRefusedException` naming `supersededBy` and `immutable`; the object API still answers 400 with the same message.
