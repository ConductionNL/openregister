# Tasks: text-extraction-chunk-identity

- [x] 1.1 `ObjectTextExtractionChunkJob` reads its chunk with no session user inside the system-operation scope, and restores both afterwards
- [x] 1.2 Unit tests: every object read as the system under a captured actor; session and scope restored after a failing chunk (`tests/Unit/BackgroundJob/ObjectTextExtractionChunkJobIdentityTest.php`)
- [x] 1.3 Existing chunk job tests pass the scope
