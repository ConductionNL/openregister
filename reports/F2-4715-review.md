# F2-4715-review: the review fixes of #4715

29 commits. 3 present, 21 ported, 5 obsolete, 0 undecided. All line references are on `origin/main` at 8cf75fd98.

Port PRs, all against `main`:

- #13973 `port/s21-F2-mixed-schema-gate`: a mixed-schema bulk row without `@self.schema` no longer skips the manage gate. **Security.**
- #13980 `port/s21-F2-destruction-list-authorization`: the destruction-list register ships with authorization, and upgrades receive it. **Security.**
- #13986 `port/s21-F2-task-key-repair`: a repair step adds the task-key unique index the migration had to skip.
- #13991 `port/s21-F2-factory-wiring`: the hand-built factories supply every optional dependency, and a guard keeps it so.
- #13993 `port/s21-F2-example-set-refresh`: a refresh no longer re-grants what an admin removed, and a set names no sub-admins of a group it did not make.
- #13997 `port/s21-F2-dry-run-errors`: the dry-run endpoint answers any unexpected failure with a generic 500.
- #13998 `port/s21-F2-release-tarball`: `.mailmap` and `ARCHITECTURE.md` stay out of the app tarball.
- #13999 `port/s21-F2-demo-destruction-lists`: three demo destruction lists for the mock register.
- #14000 `port/s21-F2-spec-and-schema-docs`: the GraphQL schema is per caller and never cached; two flow-state methods name their spec.

Every PR ran its checks: `php -l`, phpstan on the changed lib files, the touched and new tests, `ComponentDependencyRulesTest` (OK on every PR) and `modularity_check.py --check`. **The modularity check fails on main itself**, on two entries no PR touches: `lib/Db/Register/RegisterSchemaIds.php` is newly exposed, and `lib/Db/Schema/PropertySourceConfigShape.php` is new in Kernel. Each PR's output equals main's. One related test already fails on main and is unrelated to this family: `ConfigurationControllerTest::testPublishToGitHubNotFound` (404 vs 500).

| commit | decision | proof or PR |
| --- | --- | --- |
| b2974c499b1ab5827480724d295b1a02978be0b3 | present | Different design. SchemaMapper no longer takes the validator. The `DECLARED_ACTIONS` slot of `lib/Listener/SchemaDeclarationChecksListener.php:104-107` builds `DeclaredActionCheck` with a lazy `ObjectActionValidatorInterface` closure, which breaks the same cycle. Pinned by `tests/Unit/Db/MapperRegistrarSchemaActionsTest.php:159` `testANonAdministratorsElevateIsRefused`. |
| 8373e2c0b23992b548ee45ae087b6ea634e013d7 | ported | #13991. `IntegrationsMapperRegistrar::webhookMapper()` passes `interceptionCache`. The guard is in `IntegrationsMapperRegistrarWebhookTest`. |
| a3a18af1160c42030ad4005499e3932f99ac75f9 | ported | #13991. `tests/Unit/AppHost/FactoryWiringAssertions.php`, extended to descend into parameter objects, which main uses. Applied to the MapperWiring factories in `WiringFactoriesBuildTest`. |
| 405d5992c69823520dacab5f201726cafdc5d56b | obsolete | Superseded by main's design and spec. Main re-derives up to `SYNC_LIMIT=200` children inline within the save (`lib/Service/Calculation/ReferencedCalculationRefresher.php:68`, listener `lib/Listener/ReferencedCalculationListener.php:74`). Above that limit it queues one deduped, recorded recompute run (`queueRecompute()`, `CalculationRecomputeQueue`). This is REQ-RRD-002 in `openspec/specs/computed-fields/spec.md:1481-1483`, pinned by `tests/Integration/ParentChangeRecomputesChildrenTest.php:156`. Deferring every refresh to a job would break that spec. |
| d8e424927c1b08e1a863a17d2868f5546c81a79b | present | `tests/Unit/Listener/ListenerOrderTest.php:50` `testEveryEventHasThePinnedListenersInOrder` compares every event's listeners exactly against `tests/Unit/Listener/fixtures/listener-order.json`, so a dropped listener fails. |
| 1051e5bca9c6bc9b7b62a90520a882687c3ef168 | ported | #13998. Both release jobs pass `extra-rsync-excludes` with `/.mailmap`. |
| 7b27ce06d28ee59f25ef6fae68b28ae0d773104b | ported | #13998, in part. `/ARCHITECTURE.md` is excluded. The two code-analysis scope YAML files at the repository root are not excluded by this lane and are left to a separate change. |
| 6a66f1cb5370294a83f5a191499b033e308e20c6 | ported | #13980. Security. The register and schema authorization blocks are archivaris and admin. The descriptor and import step are at 1.1.0. `DestructionListAuthorizationTest` fails against the 1.0.0 descriptor. |
| 26d1df1bed58b2e8534e40cfdb6815683ec56383 | ported | #13986. `lib/Repair/EnsureTaskKeyUniqueIndex.php` uses a targeted schema change, not `createSchema()`. Added as an info.xml post-migration step. The migration warning names `occ maintenance:repair`. |
| 1138bc3f1f00cd934e32ddcf5571a5d5d1456709 | ported | #13997. `FlowDryRunController` catches `Throwable`, logs it, and answers 500 without the message. Object and payload runs are tested. |
| 24cd7238ba128a84758003a881bfb0afa058ea44 | ported | #13973. Security. `SchemaManageGateInterface::NO_SCHEMA` leads to a 400 from `BulkController::refusedRowSchemas()`, which every mixed-schema write path (atomic, stream, partial) goes through. |
| 4cdeb5273238f7547f0f8b3f02cb7788449604c0 | ported | #13991, the CacheHandler `CacheNameScopeSources` groupManager/appConfig half. The TaskInboxService half is already on main: `lib/Service/Flow/FlowWiring.php:494`, pinned by `FlowWiringTaskServicesTest.php:123`. |
| bf2de1db6cd8dc45dc1d160600e14dfcd929dbd0 | ported | #13991, the shape-validator half (`SchemaImportSteps::checkingShape()`). The `appManager` half is obsolete: main's `ImportHandler` has no such parameter and no seed-data dependency check. |
| fb0ba2c1ed8f24e69eb6008b88d6f905951e2b97 | ported | #13991. The guard runs on every `ServiceRegistrar` and `ConfigurationServiceRegistrar` factory, with a reason for each deliberate omission. It also found `ConfigurationSeedService::$providers` unwired on main, which is now wired. |
| 10164530249bd08d535b7117e5218c69c7517c8c | ported | #13993. A refresh skips `people->install()`. What is gone is reported under `missing`. |
| 198a6cd303c9bc5e78976f5d85c10978370ed31b | present | Security. Different design. `lib/Search/Service/GraphQL/SchemaGenerator.php:77` requires a non-null `PropertyRbacHandlerInterface` and hands it to every `ObjectTypes` via `SchemaCaller` (`:147`). The only `new TypeMapperHandler` in lib (`SchemaGenerator/ObjectTypes.php:184`) passes it, and `TypeMapperHandler.php:146` requires it. No path builds the mapper without it. Pinned by `tests/Unit/Service/GraphQL/GovernedPropertyDescriptionTest.php`, which checks per-caller filter, input and object types. |
| 039a5297b4085500ea8fa0530dc6dc5191c78e48 | obsolete | Main dropped the `?LeafBundle` parameter. `lib/Service/Integration/LeafRegistry.php:88-99` always builds it, and its comment already says so. |
| 324781fb70356be44f8802104d0d6fed39253cda | ported | #13993, as net effect with 101645302. Only sub-admins on a pre-existing foreign group are refused; members may join. The spec rules are in `openspec/specs/example-sets/spec.md`. |
| f793d34dd4c68b9dbf0b1c355e01db56bc1f0e3a | ported | #13980. In `DivergenceComparator::identical()`, an empty array equals an absent part. The `GuardedDescriptorMergeTest` upgrade case fails without it. |
| 41085ed88e7446cdf90f03fd0a827c7548f2f1fe | ported | #13991. The `ServiceRegistrar` comments and the guard's allow-list give the true reason OrganisationService runs without SettingsService. |
| 5fb8ad4e8a9ef0f8c1cdef2031064be4ff61c876 | ported | #14000. The comments now say the schema is per caller and never cached. The behaviour was already on main (`GraphQLService::getSchema()` generates per request) and is now pinned by `testOneGeneratorNeverCarriesASchemaAcrossCallers`. |
| 402ac2c0355b79a8c91f6d4369d0fdf97a129100 | obsolete | A phpmd chore for stable's development merge. Main carries its own suppressions on these classes, for example `lib/Service/ExampleSet/ExampleSetInstaller.php:50-51`, and its own phpmd baseline. |
| e078c5887641aa97e3b763d73f2536fbe74da2b5 | ported | #13991. With 41085ed88: wiring SettingsService would write both default-organisation keys and read the nested one. |
| 26ffc70bf8c645a4c8c91c5b9dfc729007050191 | obsolete | Main has no per-entry refresh job to dedupe or re-actor. Main's queued run is deduped per parent (`ReferencedCalculationRefresherBranchesTest.php:321` `testRunsAreDedupedPerParent`) and carries no actor. Inline re-saves run in the caller's request as the system. |
| 66a2a929c0421fa99ef988c2875bf74088b3cc58 | ported | #13986. Notes added to the archived `openspec/changes/archive/2026-10-30-task-key-unique/proposal.md`, plus a scenario in `openspec/specs/flow-tasks/spec.md`. |
| 1eb89b4044cbb959bae8747dcf78417ea5cdc16d | obsolete | It fixes stable's deferred-entry actor and depth keys, which do not exist on main. Main's queued run has no actor and runs as the system (`lib/Service/Calculation/CalculationRematerialiser.php:233`). Depth is per request (`ReferencedCalculationRefresher::$depth`). |
| 2246c14a7395287d440780a8b215425219427cac | ported | #13980. The empty-array-is-absent rule and its scenario are in `openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md`. |
| 2155770fe945492e7897587894c5a4a6d50c121e | ported | #14000 for the FlowStateHandle `set()`/`writtenKeys()` `@spec` (now `openspec/specs/flow-runs/spec.md`). The other hunks need nothing more: `sharedKeys()` lives on in `lib/Migration/Version1Date20261024120000.php`, which names its spec, and `ReferencedCalculationRefresher::depth()` does not exist on main. |
| 98ec0ca82a6d041485a1623030dcb3cccc63ef23 | ported | #13999. It applies cleanly, and the objects validate against the shipped `destructionList` schema. |

## Follow-ups noticed, not changed

- The factory-wiring guard is applied only to the mapper wiring among the `*Wiring` classes. A dry run over the others reports these candidates to review:
  - `RegistryStepDispatcher::$guard` (FlowWiring);
  - `CospendProvider::$container` (IntegrationWiring);
  - property-name mismatches in `TaskService`, `SharesProvider` and `ShareLinkService`.
- More repository-only root files still ship in the tarball. Examples: `AGENTS.md`, `Dockerfile`, `.env.example`, `.gitleaks.toml`, `charts/`, `llms.txt`.
- kvk.json names a sub-admin of a group called `controllers`. With #13993, an instance where such a group already exists outside the set refuses kvk. This is intended, but it is worth knowing.
