# Tasks: lifecycle-import-moves-with-its-fields

- [x] 1. `moveOffTheEdgesWith()` judges the state by the object with `with` laid over it and saves `with` with the state. Verify: PHPUnit `LifecycleOffEdgeMoveTest::testAStateIsJudgedByTheCaseTypeItMovesWith` (refused without `with`, saved with it).
- [x] 2. An import passes the payload's edge-picking fields (`edges.match` properties and `edges.pin`). Verify: `ObjectWriteLifecycleImportTest::testTheFieldsThatPickTheEdgesMoveWithTheState`.
- [x] 3. Reproduced on a DB-backed scratch instance before the fix (refused when an import changes the case type); see the PR.
