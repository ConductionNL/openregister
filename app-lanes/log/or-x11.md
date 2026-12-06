# or-x11 log
- 2026-12-06T16:31:11Z run start (session-20261206T163101-ad5b5068): scope survey: OR open changes are blocked tails or leased (functional-areas ADR-119, api-client-libraries new repos, lifecycle-edge-inputs with dossiq-1, or-flow-migrate instance data); taking an unleased unit-test-coverage slice
- 2026-12-06T16:31:11Z START OVERFLOW openregister/unit-test-coverage (Db entities and mappers: uncalled lib/Db public methods) branch app-lane/or-x11/unit-test-coverage-db-uncalled (lease overflow-openregister-unit-test-coverage-db-uncalled-or-x11)
PHASE 1 BUILD
- 2026-12-06T16:36:19Z PR openregister#13393 (1df8e174) MagicMapperCarrierEntriesDirectTest 8 tests, 3/3 mutations; merge refused, MERGE PLEASE queued. Next: second batch of carrier entry points on branch app-lane/or-x11/unit-test-coverage-db-uncalled-2
- 2026-12-06T16:37:40Z PR openregister#13394 (contains #13393) second file 6 tests, 3/3 mutations; merge refused, MERGE PLEASE queued
- 2026-12-06T16:39:18Z PR openregister#13394 (8812d250) third file MagicMapperCarrierReadsAndRefusalsDirectTest 8 tests, 4/4 mutations; Db folder 2584 OK; uncalled lib/Db 24 -> 8; MERGE PLEASE updated
- 2026-12-06T16:40:40Z PR openregister#13394 (93608db1) fourth file MagicMapperCarrierLockUpdateCountDirectTest 3 tests; uncalled lib/Db 24 -> 5 (rest need a query builder); MERGE PLEASE updated
- 2026-12-06T16:44:25Z START+PR OVERFLOW openregister/unit-test-coverage lib/Files slice: openregister#13395 (branch app-lane/or-x11/unit-test-coverage-files-uncalled, lease overflow-openregister-unit-test-coverage-files-uncalled-or-x11) 20 tests, 6/6 mutations; MERGE PLEASE queued
- 2026-12-06T16:46:15Z PR openregister#13395 updated: second Files file (12 tests), lib/Files uncalled 19 -> 7; fixed UploadServiceTest red on main; tests/Unit/Files 1663 OK
- 2026-12-06T16:49:16Z PR openregister#13395 (head e6410198) lib/Files 19 -> 2 uncalled, 7 files / 43 tests, tests/Unit/Files 1670 OK; MERGE PLEASE updated
- 2026-12-06T16:51:10Z PR openregister#13394 (head efb18c22) + MagicMapperLinkedToDirectTest; lib/Db uncalled 24 -> 4; MagicMapper folder 2589 OK
- 2026-12-06T16:52:45Z PR openregister#13394 (head 453b4a42) + MagicMapperDeletedAcrossDirectTest; lib/Db uncalled 24 -> 3. Shards on main ad85315a: tests/Unit/Controller 10978 OK, Search 1810 OK, Notifications 1810 OK (only red found today: UploadServiceTest, fixed in #13395)
- 2026-12-06T16:54:28Z SHARDS on main ad85315a (every tests/Unit folder except Service and Architecture, OCP-from-vendor bootstrap): all OK except Platform RoutePostureTest (fixed in PR openregister#13396) and Files UploadServiceTest (fixed in #13395). PR #13395 + extractEntities test (lib/Files uncalled 19 -> 1)
