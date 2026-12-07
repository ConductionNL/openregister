# F4-security-review: stable2.1 → main

45 commits, family `F4-security-review` (the #7908 review and the or-a-*/or-b-*/oc-* findings). Main was checked at 8cf75fd983fec7d7e8a8f4ab53e3ba4c5f4453be. Each "present" verdict comes from reading the guard on main and the call paths that reach it, not from grep alone. Each "ported" commit is carried by a PR against `main`. Every such PR has a test that fails without its fix, and that failure was reproduced by reverting `lib/` to main.

The modularity check (`modularity_check.py --check`) is red on main itself. It reports 2 lines: "newly exposed to another area: lib/Db/Register/RegisterSchemaIds.php" and "new in Kernel: lib/Db/Schema/PropertySourceConfigShape.php". No PR adds a line, and none fixes main's red. These tests also fail on main, and no PR touches them:
- `tests/Unit/Service/Object/SaveObjectSelfFolderGoldenTest.php` (9 errors)
- `ListenerOrderTest::testEveryEventHasThePinnedListenersInOrder`
- `ComplianceListenerRegistrarTest::testTheAuditSlotKeepsItsOrder`
- `ConfigurationControllerTest::testPublishToGitHubNotFound`

## PRs

| PR | Branch | Carries |
| --- | --- | --- |
| #13976 | port/s21-F4-docs-default-closed | 24016b09 |
| #13984 | port/s21-F4-disabled-credentials | 09cfb9fb, b6a442d0, 1c9cc437 (docs) |
| #13985 | port/s21-F4-webhook-address-pin | 75824208, 4836e802 |
| #13987 | port/s21-F4-search-posture | b602101a, 6f1d3b7a |
| #13988 | port/s21-F4-files-zip-and-stats | 0a4f39d7, 051d5597, c020cc60 |
| #13989 | port/s21-F4-config-audit-log | cfe9d540, 1c9cc437 (logging sentence) |
| #13990 | port/s21-F4-share-org-pin | 419aaad8 (fed-f3) |
| #13992 | port/s21-F4-login-second-factor | a233d05f, 0603521b, a08f4a6d, 3bc44246 |
| #13994 | port/s21-F4-flow-mail-authoring | a5819ac8, 910c675f, 6b8ec2e2, 5b47bfa7 |
| #13995 | port/s21-F4-bundle-manage-guard | db79c320 (manage-guard part), 61233715, 359bc688, 99a4ee8e, 6e1bae2f, b7b3c8a6 |

## Per commit

785f819a3596f1c0b4462b607efbf5c9dc45de6f | obsolete | Style-only line-count trim of stable's `MagicBulkHandler`; main's `lib/Db/MagicMapper/MagicBulkHandler.php` is a different file under its own phpmd configuration, and the `managedSlug` @param is already one line (:277)
1df1a60d6e8237c6f33d084bc616636958ba5f1e | present | Main has no `listener-registrations.txt`; both listeners are registered (`lib/Listener/ListenerRegistrar.php:626` FrozenObjectDeleteGuardListener, `lib/Listener/Registrar/ComplianceListenerRegistrar.php:124` RelatedRetentionRecalculationListener) and pinned in `tests/Unit/Listener/fixtures/listener-order.json:135,181`; behaviour in `tests/Unit/Listener/A29DeleteGuardsGoldenTest.php`
e1e369e2a1f39b509ef24e8efd487af723ac4a9f | present | `lib/Mcp/BuiltIn/RegistersToolProvider.php:180` (create admin-only), :264 `manageableRegister()`; `lib/Mcp/BuiltIn/SchemasToolProvider.php:182`, :305 `manageableSchema()`, :370 open-ended external grant refused; tests `tests/Unit/Mcp/BuiltIn/RegistersToolProviderTest.php`, `SchemasToolProviderTest.php`, `tests/Unit/Service/Rbac/DefinitionWriteRightsTest.php`
76c1f6774cf05922448a44938d1d2f96a142aad2 | present | `lib/Service/FederationShareService.php:166` → `lib/Service/Federation/ShareGrantor.php:91-139` (register share needs mayManageRegister, object read share needs caller's read, other shares need mayManage); revoke `changeRefusal()` :202; creator re-checked on serve (`ShareCreatorCheck.php:67`); tests `tests/Unit/Service/FederationShareServiceTest.php`, `tests/Unit/Controller/FederationControllerShareRightsTest.php`, `tests/Unit/Service/Federation/ShareGrantorTest.php`
0051e7673d8ee36f8af97ee418f99281fc9ff5a5 | present | `lib/Controller/FederationController.php:772-800` `reachableEntity()` for read :445, update :553, delete :600 (via `writableTarget()` :702), scope/query/own-ids/visibility checks :816-1095, cascaded deletes re-checked :608; tests `FederationControllerWriteScopeTest.php`, `FederationControllerQueryIdsTest.php`, `FederationControllerScopeTest.php`
db79c320fc395c5e233f494c0f5bb9d260aa8175 | ported | Present part: empty installGroups = admins only (`lib/Service/Config/FederatedConfigAccess.php:111`), trusted key or allowUnverifiedBundles required (`FederatedConfigService.php:262`); manage-guard part: #13995
f6da34b924080ddc81265d0064e032189706c5e2 | present | Main guards each caller of the root-wide lookup instead: download/digest `lib/Files/Controller/FilesController.php:2216,2241` `refusesUnmanagedFile()`; anonymise `lib/Files/Controller/FileTextController.php:446` → `lib/Files/Service/File/CallerFileAccess.php:64`; rendered file properties `lib/Service/Object/RenderObject.php:1751` `isOwnFileId`; tests `tests/Unit/Controller/FilesControllerObjectAccessTest.php:356`, `tests/Unit/Controller/FileAccessGuardGoldenTest.php:76`
5840141bd3c4ff1271baef9bbc43adae7a03f01a | present | `lib/Files/Controller/FileExtractionController.php:227,309` (list filtered by file access), :431 (detail 404), :649 (stats admin-only); anonymise :447 of FileTextController; tests `tests/Unit/Files/Controller/FileExtractionControllerTest.php:1266,1298,1307`
296e20723a158785d09fde0f106b58c750e601ea | present | `lib/BackgroundJob/RelatedRetentionRecalculationJob.php:220-236` `storeFollowed()` re-reads and updates the stored row; test `tests/Unit/BackgroundJob/RelatedRetentionRecalculationJobTest.php:210`
ea21eaec751edf08c4ab3fece7f7ac0b45fb0fee | present | `lib/Service/Edepot/Transport/SftpTransport.php:195,218-244` checks the configured SHA256 fingerprint before login, and refuses when none is configured (stricter than stable); tests `tests/Unit/Service/Edepot/SftpTransportGoldenTest.php:205,219,233`
b602101abe1e4e477b0012c71c473545832d4054 | ported | #13987
6f1d3b7a793a39a6d577888c691271c2a5d3d416 | ported | #13987
a233d05f519c564eda75e15652e49e74407f9a57 | ported | #13992 (the enabled-factor refusal was already on main; enforced factor, session regeneration, brute-force protection and failed-attempt record ported)
1708745277e679fbbff6b20e44a56b4c1c28a6cd | present | Different design on main: `lib/Service/Object/ExtendTargetReads.php` filters related objects by read rights in `RenderObject::loadReadableObject` :379, preloads `cacheExtendTargets` :2783, inverse relations `readableInverseObjects` :2810; tests `tests/Unit/Service/Object/ExtendTargetReadsTest.php`, `RenderObjectInverseReadCheckTest.php:251-334`
a5819ac84128acab54270d30bd2bda0802fdb5cf | ported | #13994 (REST paths covered on main by `FlowNodeRightsGuard`, which is stricter; MCP/FlowService paths ported)
0a4f39d733b0853bda778d78b2698ab4beca221e | ported | #13988
24016b09e17dbfe9c46080dab0b5c3c26c0d2d4c | ported | #13976
87d13479d0e8257f7a3aa119afdf6086b29176e1 | present | `lib/Controller/BulkController.php:294` `wholeTableDeleteRefusal()` applied at :889, :1027, :1096; `lib/Controller/SchemasController.php:2573`; tests `tests/Unit/Controller/BulkControllerWholeTableDeleteTest.php`, `SchemasDestroySafetyTest.php:606`
89951103d7009d0e11ebab33893ea1ed14ae764f | obsolete | ADR-055 `rbac-bypass` markers are not used on main (no marker lint); main documents the same bypasses in docblocks (`FederationController.php:419,528,575,614,781,832`)
61233715fc37540b8d5c271ccbabe841a3bc6187 | ported | #13995
419aaad8b7da9ac0c59892b19946e9c84923e984 | ported | #13990 (fed-f3). The fed-f5 marker half is obsolete for the same reason as 89951103
df7b33a3d379f6e5146059ed9c8fbf91cac503b9 | obsolete | The paragraph it corrects is not on main; #13976 ports the section in its corrected wording
fc6549e46daa49b597900c934610bab83ca50833 | present | `lib/Service/ExportService.php:1167-1172` keeps multitenancy on unless an admin lifts it (stricter: system work without a user does not widen); tests `tests/Unit/Service/ExportServiceTest.php:984,1017`
910c675f35e2a10238e398dafea8ff4d09febfbc | ported | #13994
051d5597e946a3ae44363ba6726c36278cf504c2 | ported | #13988
c020cc60dd33c5ee591ee9345858f16121f7f2c9 | ported | #13988
3bc4424689f78d3885acac73a3f286dca69add43 | ported | #13992
f620acf24be676edcade91f84b64c7f29b8b14c4 | present | `lib/Service/Object/RenderObject.php:2727` `applyReadRule()` at depth 0 (:2260) and pages (:5279); `ExtendTargetReads::readable()` follows the rbac/multitenancy posture, skip at :2767; tests `ExtendTargetReadsTest.php:58,78,101`, `RenderObjectInverseReadCheckTest.php:295-323`
758242080522f792c706cc70b4588efe46bfb13b | ported | #13985
09cfb9fbdfacce9e3fa7d2660879798664da1b73 | ported | #13984
4b8f8434da0a9be98089ba0e86db63398c6bd938 | present | `lib/Controller/FederatedConfigController.php:446` `setTrust()` carries no `#[NoCSRFRequired]`; pinned by `tests/Unit/Architecture/WriteRoutesRequireRequestTokenTest.php` (federatedConfig#setTrust not in the exempt list)
cfe9d5408f0898afcd102b61d06b5be7fd53a46e | ported | #13989
f13e81818db3db5bdfcdedcbe8e82780eff70a43 | obsolete | Goldens for stable's positional `saveObject` argument; main uses `ObjectSaveOptions`, and #13990 adds its own golden case
359bc688ab6c2f275ce162cc1c7d53facb57e4ea | ported | #13995
6b8ec2e2ba4c294f64f44076b8e7041c9b30a1d2 | ported | #13994
a08f4a6d180978dfd2c0046622dddf97713988ec | ported | #13992
1c9cc43785a84aff937c4f5b6d77fa359019dc0f | ported | Code present: `FederatedConfigController::install()` :191 has no `#[NoCSRFRequired]`, pinned by `WriteRoutesRequireRequestTokenTest`. Docs ported in #13984 (OCS-APIRequest) and #13989 (logging sentence)
b6a442d0a1ef6794ad61c0996f1107ef1b5c8b30 | ported | #13984
4836e802d4c4c0a2b07521571fd52613e2d0fc28 | ported | #13985
99a4ee8e7523aa451f281f039a79dc163f19c7b4 | ported | #13995
6e1bae2f7820a85d4c752e1ef42fdf035d44d13c | ported | #13995
5b47bfa752a2269d4d6663ccb19bf227294bd9f6 | ported | #13994
b7b3c8a6294c3ded268ca4913be940c3538e152e | ported | Present part: `docs/federated-configuration.md:69-88` (empty installGroups = admins only); install-group limits: #13995
a944e01c337014a03fe7b046c27cd9081517e6d6 | obsolete | Main records each share's creator (`FederationShareService.php:231`) and refuses to serve a share without one (`lib/Service/Federation/ShareCreatorCheck.php:68-71`, test `tests/Unit/Service/Federation/ShareCreatorCheckTest.php:122`), so shares created before the upgrade need no manual review step
0603521b04ffe47806ad70d0229db7a5e3bab7bb | ported | #13992

## Counts

| Verdict | Commits |
| --- | --- |
| present | 13 |
| ported | 27 (10 PRs) |
| obsolete | 5 |
| undecided | 0 |
| **total** | **45** |

## Notes for reviewers

- **#13992 changes a documented behaviour.** The REQ-PPC-004 scenario in `openspec/specs/platform-provided-capabilities/spec.md` said the login names the missing second factor. It now answers like a wrong password, as stable does.
- **#13994 keeps main's send-email node right.** It applies to every send-email step and can be granted to groups, where stable's rule was administrators-only for `externalRecipients: any`. The PR extends that right to every write path and leaves the product choice alone.
- **#13987 adds a path stable doesn't have.** The public `GET /api/objects` magic-table branch now reads with RBAC and multitenancy on explicitly.
- **Follow-up, outside these fixes:** `lib/Service/Sync/HarvestHttpClient.php` uses `OutboundUrlGuard` without the address pin that #13985 adds for webhooks.
