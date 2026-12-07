# F1-slugs — stable2.1 → main

Family: object slugs unique per register and schema and frozen once set, the
`occ openregister:backfill-slugs` command, `@schema.name` as slug source, 409 for an
ambiguous identifier, and the #4774 review.

Result: **57 commits: 51 present, 0 ported, 6 obsolete, 0 undecided.** No forward-port
PR was needed.

## How "present" was proven

54 of the 57 commits are the commits of PR #4774
(`9760f21622..1843620aed`, merged into beta as `7b7ee426c8`). Main took that PR as
one squashed commit, `9656246d0f` ("feat(slugs): make object slugs configurable and
unique per register and schema", 2026-11-02, "Carries the work of #4774 onto current
development as one commit"). It was then split into smaller units by `ca06c35fe4`
("Behaviour is unchanged").

- Every file #4774 touched was compared between the PR tip `1843620aed` and
  `9656246d0f`. 40 of 70 files are byte-identical, among them
  `ObjectSlugHandler`, `ObjectSlugSource`, `ObjectSlugBatch`, `ObjectSlugLog`,
  `ObjectSlugClientValue`, `ObjectSlugBackfillService`, `ObjectSlugBackfillWriter`,
  `BackfillObjectSlugsCommand`, `MagicBulkUpsertSql`, `SlugBackfillWriteException`
  and every new test file.
- For the other 30 files, the added and removed lines of the PR (`9760f21622..1843620aed`)
  were compared with those of `9656246d0f`. Only `lib/Db/Schema.php` and
  `lib/Service/Object/MigrationHandler.php` differ, and both differ only in how they
  fit main's code: main's `autoShare` key and main's `MigrationRun` target in place of
  locals.
- So the final state of every #4774 commit reached main. An intermediate state that a
  later commit in the same PR replaced is reported as obsolete, below.
- Current main was then checked against each behaviour: proof lines below, at
  `origin/main` `8cf75fd98`. Each test listed below was run on that commit, and all
  pass:
  `BackfillObjectSlugsCommandTest`, `BackfillObjectSlugsCommandBehaviourTest`,
  `AuditTrailControllerTest`, `AuditTrailObjectHistoryForReadersTest`,
  `AuditTrailObjectApiLogsTest`, `FilesControllerFileActionsTest`,
  `FilesControllerObjectAccessTest`, `ObjectsControllerAmbiguousSlugTest`,
  `RelationsControllerTest`, `AuditTrailMapperSlugBackfillSummaryTest`,
  `MagicBulkHandlerObjectSlugTest`, `MagicMapperDeletedRestoreTest`,
  `MagicMapperIdentifierFetchTest`, `MagicMapperIdentifierPrecedenceTest`,
  `SchemaObjectSlugConfigurationTest`, `ImportHandlerSeedMetadataKeysTest`,
  `LogServiceTest`, `LogServiceAccessGoldenTest`, `MigrationHandlerSlugTest`,
  `MoveObjectTest`, `ObjectSlugBackfillServiceTest`, `ObjectSlugBackfillWriterTest`,
  `RelationHandlerTest`, `ObjectSlugHandlerTest`, `ObjectSlugSourceDirectTest`,
  `SaveObjectTest`, `SaveObjectsObjectSlugTest`.
- The tests #4774 added that main later removed were traced one by one:
  - The `--reslug` tests went with `035cd12e` (the option was dropped).
  - The zero-padded-id tests were replaced by `9b3d4121` ("007" is a slug, not id 7).
  - The as-sent client slug test was replaced by `cd30ba8c`/`02068f91` (a client slug
    is slugified).
  - The `slugDecided` pipeline tests went with `ca06c35fe4`, where an update decides
    its slug once in `SaveObject::decideSlug()`.
  - The object-logs 409 test moved to `AuditTrailObjectApiLogsTest`, with the logs
    route (`b406a1c585`).

The three commits outside #4774 were checked on their own:

- `cc3b17c9`: the schema editor fields.
- `0bfd7f22`: the spec sync, on main as `614c9bf83f`.
- `cd7601db`: a uuid wins over an id.

Main checks at `8cf75fd98`:

- `vendor/bin/phpunit --no-coverage tests/Unit/Architecture/ComponentDependencyRulesTest.php`
  passes: 5 tests, 21 assertions.
- The modularity check (`--check`) is **already red on main** itself. It flags
  `lib/Db/Register/RegisterSchemaIds.php` and `lib/Db/Schema/PropertySourceConfigShape.php`,
  neither slug code. This lane changes no code, so it was reported and left alone.

## Commits

One line per commit, in ledger order: `<commit> | decision | proof or PR`.

```
674170f6331d8d39e28e198765967651e5f382ee | present | openspec change carried in 9656246d0f and archived on main as openspec/changes/archive/2026-11-05-object-slugs-configurable-and-unique/; requirements synced into openspec/specs/object-lifecycle/spec.md:2706-3146
62d2564b0e1c7bc3d43f160b40bc4065dc1eb1bb | present | unique per register+schema and frozen once set: lib/Service/Object/SaveObject/ObjectSlugHandler.php:169 applyOnSave, :278 keepFrozen, :294 decideAgainstStore; SaveObject.php:4141 decideSlug; bulk: lib/Db/MagicMapper/MagicBulkUpsertSql.php:147/150; tests ObjectSlugHandlerTest:151,160,262, MagicBulkHandlerObjectSlugTest:130,138
2fa3fee78094aa17ea42e89835115947e9c3afd4 | present | lib/Command/BackfillObjectSlugsCommand.php (registered in appinfo/info.xml), lib/Service/Object/ObjectSlugBackfillService.php; tests BackfillObjectSlugsCommandTest, ObjectSlugBackfillServiceTest:190,246
7c77f6b2ace8a1d946bdf529d3576b9168d39847 | present | tests and docs identical on main (9656246d0f): ObjectSlugHandlerTest, SchemaObjectSlugConfigurationTest, MagicBulkHandlerObjectSlugTest, ObjectsControllerAmbiguousSlugTest, ObjectSlugBackfillServiceTest; docs/technical/schemas.md, docs/features/object-slugs.md; its reslug tests went with 035cd12e
906263568af9b0421760fe49e0cbde288dda73f0 | present | tasks.md tick, in the archived change's tasks.md on main
ca4dc0388c485a1f9b0651bf5443cce3b18d7523 | present | review fixes in the identical ObjectSlugHandler/SaveObjects slug code; test SaveObjectsObjectSlugTest (3 tests) on main; its reslug-suffix test went with 035cd12e
29fee351a79ef91795a24ebc25f4ddac0338bd2e | present | @spec tags on the slug methods: ObjectSlugHandler.php (17 @spec object-lifecycle tags), BackfillObjectSlugsCommand.php (4), ObjectSlugBackfillService.php (3)
e943c4cd445276d37ff87f2e13c7668991187349 | present | style only; files carried byte-identical in 9656246d0f, since split further by ca06c35fe4
018f847802af7da2037653b9df69312fade24619 | present | test cleanup only; the test files carry no such headers on main (tests/Service/BulkAndHandlersIntegrationTest.php identical to PR tip in 9656246d0f)
423fdca18003354c91bc08c2efc120e70a8ec103 | obsolete | documents --reslug; the option was dropped later in the same PR by 035cd12e (stable2.1 has no --reslug either)
8cbb62b79540fc6b84a0e046509e64039fdaa720 | present | the unused helpers are absent from main's SaveObject.php and MetadataHydrationHandler.php (MetadataHydrationHandler.php identical to PR tip in 9656246d0f)
722441ee988dc47b66c5a0f5df0c5b1a5c492c26 | obsolete | documents --reslug collisions; --reslug dropped by 035cd12e
6d2779cb8f026b04c67ab48f3d5c8e58f562cd4d | present | the audit-each-run part: lib/Db/AuditTrailMapper.php:3908 recordSlugBackfill, ObjectSlugBackfillLedger.php:138 record; test ObjectSlugBackfillServiceTest:275. The --reslug collision part went with 035cd12e
85244a6f6f60b5444a40051d2a9378a28c6f1b36 | present | tests/Unit/Command/BackfillObjectSlugsCommandTest.php (7 tests incl. :206 dry run), ObjectSlugBackfillServiceTest:246 second run changes nothing; the reslug print test went with 035cd12e
3f81682154a5de38c99eb1877cef9344f65824d9 | present | restore: lib/Db/MagicMapper.php:11144 -> ObjectSlugHandler.php:320 slugForRestore; seed: ImportHandler.php:5590 applyOnSeed -> ObjectSlugHandler.php:198; tests MagicMapperDeletedRestoreTest:797,820,847, ImportHandlerSeedMetadataKeysTest:213,227
81b03c184a650959e9f8c018be4abdd12913a038 | present | freeze through the update pipeline: SaveObject.php:3406/3835 -> :4141 decideSlug (decided once, per ca06c35fe4); tests SaveObjectTest testUpdatingAnObjectKeepsItsSlugWhenTheSourceFieldChanges, testAClientSlugOnAFrozenObjectIsIgnored, testAnEmptyClientSlugOnAFrozenObjectKeepsTheSlug; its slugDecided-flag tests went with that flag in ca06c35fe4
dbedaa89273c52fd74ebbc3f70ac632acf9a4cc3 | present | 409 on identifier routes: lib/Controller/ObjectsController.php:4118 ambiguousIdentifierResponse, used at :3318,:3661,:4148,:5037,:5467,:5635,:5718,:5851,:5911,:5941,:6027,:6887,:7792; id/uuid before slug: lib/Db/MagicMapper.php:4837 rowForIdentifier; tests ObjectsControllerAmbiguousSlugTest:164,199, MagicMapperIdentifierPrecedenceTest:50,58
d85bcc62b050fddc787648dd5e24f1ea28bea0be | present | case-insensitive bulk compare: lib/Service/Object/SaveObject/ObjectSlugBatch.php:248 (mb_strtolower), ObjectSlugHandler.php:374 foldKey; split helpers ObjectSlugBatch/ObjectSlugLog/ObjectSlugBackfillWriter on main; tests ObjectSlugHandlerTest:369,380,390
61cb81e4227d1f8a06c04b0d875aef0c05b2b252 | present | lib/Db/MagicMapper/MagicBulkUpsertSql.php:147 (PostgreSQL) and :150 (MySQL) keep a stored _slug; tests MagicBulkHandlerObjectSlugTest:130,138,146
70338304bb7dfe879b1992c760d708d14cab8b18 | present | style/doc only; the ImportHandler slug handler is documented at lib/Service/Configuration/ImportHandler.php:282/530
cd30ba8cd2c7af0af8156af7310233a2da71eda0 | present | lib/Service/Object/SaveObject/ObjectSlugClientValue.php:87 differsFromStored (normalised compare), via ObjectSlugHandler.php:152; tests ObjectSlugHandlerTest:287,297,307,317
02068f91785e7d43d2d732f20f03df355abff4b0 | present | doc text in docs/technical/schemas.md and the archived change (identical in 9656246d0f); behaviour ObjectSlugSource.php:134 normaliseClient, test ObjectSlugHandlerTest:327
349562f7e07e1a1720de8d0c81ddab4afa186774 | present | uuid-less seed looked up by its normalised slug: ImportHandler.php seed lookup through ObjectSlugHandler::clientCandidate (ObjectSlugHandler.php:114); test ImportHandlerSeedMetadataKeysTest:328
0a09d5a8bd6427e67e9bad9789a1b8b1aec2d39e | present | lib/Service/Object/SaveObject/ObjectSlugLog.php:75-76 restore/seed collision lines, ObjectSlugHandler.php:456 saySuffixed; tests ImportHandlerSeedMetadataKeysTest:240, MagicMapperDeletedRestoreTest:820
7532eccb8bf880e00076cf76334a15073fb33ba9 | present | lib/Service/Object/ObjectSlugBackfillWriter.php:95-101 (skipped counter recorded with the applied set); test ObjectSlugBackfillServiceTest:329
0b442bc825c083ba71b5fba95e081bfa9cb4fe8f | present | ObjectSlugBackfillWriter.php:100 (no entry when nothing applied); test ObjectSlugBackfillServiceTest:313
375adc792dec81e48f3bd41a752b5ab63c7999a5 | present | ObjectSlugBackfillWriter.php:90-106 (audit + evict after a failed chunk, SlugBackfillWriteException); BackfillObjectSlugsCommand.php:223; tests ObjectSlugBackfillWriterTest:120,205, BackfillObjectSlugsCommandTest:172
0e1da5512959b8e982b83b0e4aa1bf53c5a795f7 | present | lib/Db/AuditTrailMapperInterface.php:57 SLUG_BACKFILL_MAX_CHANGES, AuditTrailMapper.php:3928-3942, ObjectSlugBackfillLedger.php:207 logLargeRun; tests AuditTrailMapperSlugBackfillSummaryTest, ObjectSlugBackfillWriterTest:173
2dfce0a86d3cb12c1363ea64f91aba115fc7b146 | obsolete | write order for a reslug that moves slugs; a fill-only backfill never vacates a slug, and --reslug was dropped by 035cd12e
d9a6c6e48ed71102067e1b7403adc78f1209093d | obsolete | spec text for the reslug write order; removed with --reslug by 035cd12e
272aa99c814f1c67a152c7a0f170fdb1ac4ceb84 | obsolete | performance of the reslug walk; the walk was removed by 035cd12e
f52a24d40c6cf73a5076a01cb3cce03eabfceb8b | present | key matches first and capped: lib/Db/MagicMapper.php:4837 rowForIdentifier; tests MagicMapperIdentifierFetchTest:252,262,271. The "007 is id 7" half was reversed by 9b3d4121 (test :279)
7bec5578fee9bf3dd2249b87a22a7d9c4419f70c | present | ObjectsController.php ambiguousIdentifierResponse call sites listed under dbedaa89; test ObjectsControllerAmbiguousSlugTest:199 (data provider over every identifier route)
e80191a826fdd63693935e8fdb5d613df6fbcebb | present | the client slug rule split out: lib/Service/Object/SaveObject/ObjectSlugClientValue.php. The ObjectSlugPlanOrder/ObjectSlugReslugWalk half went with 035cd12e
92ccd908cffcd8e349688dc549ff4fc30df013c2 | present | @spec tags on ObjectSlugClientValue.php:31,58,85 and ObjectSlugHandler.php; the tags on ObjectSlugPlanOrder/ObjectSlugReslugWalk went with those classes in 035cd12e
161574fd20b99d96e2ef94ed1ae601d114475a9e | obsolete | reslug cycle handling; removed with --reslug by 035cd12e
9b3d4121a172b0854dcf17566a5b91a2187ac8e6 | present | lib/Db/MagicMapper.php:4814-4816 identifierAsId (only a canonical integer); tests MagicMapperIdentifierFetchTest:279,290, MagicMapperIdentifierPrecedenceTest:66
684e2e87bf17f8212abe1b5e1f453feebff685ee | present | lib/Controller/ObjectsController.php:6736-6741 presenceDepart catches MultipleObjectsReturnedException and stays 200; test ObjectsControllerAmbiguousSlugTest:154
e89d4e0a9cb1abb42f04abf013f23ad08d4cdb48 | present | lib/Service/Configuration/ImportHandler.php:5625-5626 (findSlugsByPrefix + isSuffixOf), lib/Db/MagicMapper.php:5012; tests ImportHandlerSeedMetadataKeysTest:259,276,294,312
035cd12e4651b3f0dc3fe1828e3987b35b6404ed | present | lib/Command/BackfillObjectSlugsCommand.php:98 only --dry-run, no --reslug; test BackfillObjectSlugsCommandTest:229 testTheCommandHasNoRewriteOption
ee9c75136ae26a2b68bae06ec2694a218edc6b23 | present | lib/Controller/RelationsController.php:287 and :337 ambiguousIdentifier; test RelationsControllerTest (on main since 9656246d0f)
3af28b18367534c6532252153d4e0f34a14c2a50 | present | lib/Service/LogService.php:185-188 logsOf resolves within register and schema (:295 findObjectInScope); tests LogServiceTest:132,150, AuditTrailControllerTest:213
bfd2c0afc0399b72d2b1c51fd33c6121cb570d21 | present | files within this schema: lib/Files/Controller/FilesController.php:1004 objectInScope; ambiguous relation lookup propagates: lib/Service/Object/RelationHandler.php:698; tests FilesControllerObjectAccessTest, RelationHandlerTest:555,569
002b32dc437bf943561ac0054d816714df4035a3 | present | lib/Service/Object/SaveObject/ObjectSlugSource.php:259 schemaNamePath, :280 schemaPart; lib/Db/Schema.php objectSlugField doc; tests ObjectSlugHandlerTest:207,220,229
7b4d7b906fd9e6a78610fac5e2b1a3e404c4697f | present | ledger ON_MAIN; tests/Unit/Controller/ObjectsControllerAmbiguousSlugTest.php identical to PR tip in 9656246d0f
692c764e309a59f34a45b6854a39c9d05c07ddf0 | present | @spec on ObjectSlugSource's client-slug methods: ObjectSlugSource.php (7 object-lifecycle @spec tags)
7e80d4c99f90cec495f9291e3580cf1d51e4eab3 | present | ObjectSlugSource.php:172-175 (empty nameSlug gives no slug), :207 nameSlug; test ObjectSlugHandlerTest:239
e6f9f6e0083bff67cc6453a25ed0f4289ae5c1a7 | present | lib/Files/Controller/FilesController.php:1004 objectInScope (anonymous listing within register+schema, ambiguous answered 404); tests FilesControllerFileActionsTest:781,803
6c911d2496afc5d19b8bc49841fcf62c83381180 | present | lib/Service/LogService.php:303 catches only DoesNotExistException; test LogServiceTest:122 testGetLogsKeepsTheScopeWhenTheRegisterLookupFailsOtherwise
12fad8e090be5f3421dd7361fe175820646239f9 | present | lib/Controller/AuditTrailController.php:946/993/1112/1265 -> :962 ambiguousIdentifier; test AuditTrailObjectHistoryForReadersTest:306
bea91e12f1e64cdf0d74675885f810300d38a562 | present | the object logs route is on AuditTrailController since b406a1c585 (409 at :1112/:1265); test AuditTrailObjectApiLogsTest:179 testAnAmbiguousSlugIs409ForAReader
e600b32070cd48b192245c86c377f61fcbf4fa63 | present | lib/Files/Controller/FilesController.php:1031-1033 objectWithoutChecks reads with ObjectFindOptions(audit: false)
691a9a486f31293fd4ea6c5f70556cc05606a3ba | present | move/migrate re-check: lib/Service/Object/MoveObject.php:505-509 (migrate goes through it, MigrationHandler.php:303), ObjectSlugHandler.php:342; PATCH: ObjectsController.php:4143 findReadableForPatch; history: LogServiceTest:172,194; backfill fold: ObjectSlugBackfillService.php:216,257,279; tests ObjectSlugHandlerTest:432-464, MigrationHandlerSlugTest, ObjectsControllerAmbiguousSlugTest:237, ObjectSlugBackfillServiceTest:206
573b2d7f5e7ec886dd649716f397808f7479ef76 | present | @spec on ObjectSlugBatch.php:245 and ObjectSlugHandler.php foldKey
cc3b17c9b36cfe174400ac9e65183c9eb1b7f3ae | present | package.json:105 @conduction/nextcloud-vue ^2.312.0-dev.66 (>= 2.175.0); src/entities/schema/schema.ts:24-25,77-78; src/entities/schema/schema.types.ts:20-21; src/store/modules/schema.js:478-479; test src/store/modules/schemaRequests.spec.js:155
0bfd7f22e7d29ef016142b6b1dc1a7e230d93cd5 | present | on main as 614c9bf83f (same subject): openspec/specs/object-lifecycle/spec.md:2706-3146, archive dir 2026-11-05-object-slugs-configurable-and-unique, docs/features/object-slugs.md; lib @spec paths point at openspec/specs/object-lifecycle/spec.md
cd7601db5e31ead141e1420faab8f7e9b6d424d3 | present | lib/Db/MagicMapper.php:4843-4862 rowForIdentifier prefers the single uuid match, :4877 rowHasId; tests MagicMapperIdentifierPrecedenceTest:86 testANumericUuidWinsOverTheObjectWithThatId, :103
```
