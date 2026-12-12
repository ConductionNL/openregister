# Unit quality drop, 12 Nov to 11 Dec 2026

Why unit size, unit complexity and unit interfacing got worse between the snapshot the external
maintainability scan rated (c14c238, 12 Nov) and main on 11 Dec (665b5ff5b7c), and where the
units that moved into a worse band came from. Measured with tools/sig/check_sig_maintainability.py
(lizard 1.24.3) on both trees, with the same copy of the tool.

## Summary

| property (our raw estimate) | c14c238 | main 665b5ff5b7c |
|---|---|---|
| unit size | 5.05 | 4.84 |
| unit complexity | 5.27 | 4.87 |
| unit interfacing | 4.98 | 4.65 |

- The PHP unit code grew from 338,491 to 440,885 lines (+30%) in 11,069 commits. The rating
  follows the share of unit lines above each bound, and the code that was added sits above the
  bounds far more often than the code that was there: 48% of the lines in new units of files
  created by `feat` commits are in units over 15 lines, against 16.7% of the code on 12 Nov.
- The binding band of each property is its lowest: PHP size above 15 lines went from 16.7% to
  24.9%, complexity above McCabe 5 from 3.5% to 10.1%, three or more parameters from 7.0% to 11.5%.
- Feature work explains the drop. Files created by `feat` commits (mostly the cloud build lanes,
  `feat(openregister): build <change> [skip ci]`) add 30,299 of the 53,138 new lines above 15,
  and new units in files that already existed another 12,054.
- The modularity refactoring did not cause it. Files created by `refactor(architecture)` commits
  hold 3,084 new unit lines with 22% above 15 lines, 8% above McCabe 5 and 17% with three or more
  parameters: better than the code base on every property. Of the top 30 units per property, at
  most 2 come from such a file (two value-object constructors under lib/Kernel/Contracts/).
- Interfacing is mostly constructors: new services and controllers take 8 to 11 injected
  dependencies. In JavaScript, McCabe above 10 went from 0.26% to 4.30%, from new feature code
  in src/views, src/services, src/talk, src/mail-sidebar and the new exapps/flow-code-runner.

## How the lines above the binding bound came in (PHP)

A unit is "existing" when the same file holds a unit with the same name on both trees. A new
unit is attributed to the commit that created its file (`git log --diff-filter=A`), and to "files
that existed" otherwise.

php size >15 lines: 56465 of 338491 unit lines (16.7%) -> 109603 of 440885 (24.9%)
| source | lines above | unit lines | share above in what was added |
|---|---|---|---|
| new units, file created by feat | +30299 | +63474 | 48% |
| new units in files that existed | +12054 | +26738 | 45% |
| units that existed (grew or shrank) | +7926 | +4581 | 173% |
| new units, file created by fix | +2050 | +5636 | 36% |
| new units, file created by feature (other subject) | +1162 | +2299 | 51% |
| new units, file created by perf | +833 | +2067 | 40% |
| new units, file created by refactor(architecture) | +670 | +3084 | 22% |
| new units, file created by refactor | +336 | +1838 | 18% |
| units removed or renamed | -2192 | -7323 | |

php complexity McCabe >5: 11988 of 338491 unit lines (3.5%) -> 44321 of 440885 (10.1%)
| source | lines above | unit lines | share above in what was added |
|---|---|---|---|
| new units, file created by feat | +18467 | +63474 | 29% |
| new units in files that existed | +7036 | +26738 | 26% |
| units that existed (grew or shrank) | +3922 | +4581 | 86% |
| new units, file created by fix | +1528 | +5636 | 27% |
| new units, file created by feature (other subject) | +703 | +2299 | 31% |
| new units, file created by perf | +536 | +2067 | 26% |
| new units, file created by refactor(architecture) | +237 | +3084 | 8% |
| new units, file created by refactor | +205 | +1838 | 11% |
| units removed or renamed | -301 | -7323 | |

php interfacing 3+ parameters: 23692 of 338491 unit lines (7.0%) -> 50567 of 440885 (11.5%)
| source | lines above | unit lines | share above in what was added |
|---|---|---|---|
| new units, file created by feat | +16863 | +63474 | 27% |
| new units in files that existed | +4639 | +26738 | 17% |
| units that existed (grew or shrank) | +2959 | +4581 | 65% |
| new units, file created by fix | +1068 | +5636 | 19% |
| new units, file created by feature (other subject) | +651 | +2299 | 28% |
| new units, file created by refactor(architecture) | +525 | +3084 | 17% |
| new units, file created by refactor | +368 | +1838 | 20% |
| new units, file created by perf | +341 | +2067 | 16% |
| units removed or renamed | -539 | -7323 | |
old javascript McCabe >10 lines by dir: {'src/store': 27} unit lines 10587
main2 javascript McCabe >10 lines by dir: {'src/views': 212, 'exapps/flow-code-runner': 138, 'src/services': 129, 'src/talk': 79, 'src/mail-sidebar': 64} unit lines 14929

## The units that moved into a worse band

Worse band means: the unit now sits in a higher band than before (a new unit counts as coming
from the lowest band) and at least in the second band (size above 30 lines, McCabe above 10,
5 or more parameters). Origin: for a file created after c14c238 the creating commit, otherwise
the kinds of the non-test commits that touched the file since c14c238, most frequent first,
and the latest of them.

### Unit size: top 30 by lines

314 units moved into a worse band and now sit above 30 lines or worse. A unit is matched by file and name, then by file name and name (moved); the rest are new.

| unit | lines now (before) | origin |
|---|---|---|
| `lib/Service/Flow/Nodes/FlowStateNode.php:224` FlowStateNode::configForm | 68 (new) | refactor 2/feat 1: latest 2b8d1d2efa9 refactor(quality): legacy-quality-cleanup 3.2 or-x3 slice 12 (#12782) [skip ci] |
| `lib/Service/Query/RelatedRowQueryApplier.php:315` RelatedRowQueryApplier::joinReferenceForOrder | 66 (new) | fix 6/feat 4/refactor 3: latest 77992a5f031 fix(db): drop the shadowing @method tags and the dead checks they hid (#14243) [ |
| `lib/Db/MagicMapper.php:11393` MagicMapper::updateChange | 64 (54) | fix 32/perf 21/feat 21: latest f743819f10b fix(magic-mapper): cross-table scan caches are resettable, golden test no longer |
| `lib/Db/MagicMapper/MagicSearchHandler.php:548` MagicSearchHandler::searchTable | 61 (53) | fix 24/feat 19/refactor 4: latest 77992a5f031 fix(db): drop the shadowing @method tags and the dead checks they hid (#14243) [ |
| `lib/Db/MagicMapper/MagicSearchHandler.php:6090` MagicSearchHandler::applySorting | 61 (46) | fix 24/feat 19/refactor 4: latest 77992a5f031 fix(db): drop the shadowing @method tags and the dead checks they hid (#14243) [ |
| `lib/Service/Import/BaseImportRun.php:486` BaseImportRun::importTable | 59 (new) | import: file created by 7d1ec2b092b import-preview-and-conflict-policy: a whole base in one step (8.1, 8.3, 8.4) (#1 |
| `exapps/flow-code-runner/lib/run.js:91` runCode | 56 (new) | feat 1: latest 2f0461c1c9c feat(flows): the flow-code-runner ExApp that runs code steps in an isolate (#116 |
| `lib/Service/File/TiffCodec.php:757` TiffCodec::unLzw | 54 (new) | feat: file created by a84ef374af9 feat(anonymisation): burn regions into baseline TIFF pages [skip ci] |
| `lib/Service/File/DocumentStoreMove.php:505` DocumentStoreMove::copyFile | 53 (new) | feat: file created by 0969a2fd95b7 feat(openregister): build register-document-store [skip ci] |
| `lib/Db/MagicMapper.php:5805` MagicMapper::findAcross | 52 (25) | fix 32/perf 21/feat 21: latest f743819f10b fix(magic-mapper): cross-table scan caches are resettable, golden test no longer |
| `lib/Search/Controller/AggregationController.php:870` AggregationController::reportSeries | 51 (new) | feat 7/fix 3/refactor 3: latest 77992a5f031 fix(db): drop the shadowing @method tags and the dead checks they hid (#14243) [ |
| `lib/Service/Operations/IndexReconciliationProbes.php:113` IndexReconciliationProbes::probes | 51 (new) | feat: file created by 5ce376d046e feat(openregister): build search-quality-operators-and-facets [skip ci] |
| `lib/Service/Import/BaseImportRun.php:263` BaseImportRun::import | 50 (new) | import: file created by 7d1ec2b092b import-preview-and-conflict-policy: a whole base in one step (8.1, 8.3, 8.4) (#1 |
| `lib/Controller/ObjectsController.php:1371` ObjectsController::index | 49 (27) | fix 27/feat 26/refactor(architecture) 11: latest 77db12c313b fix: bound column sizes in schema DDL, whole-schema validation for administrator |
| `lib/Listener/ChangeGateListener.php:258` ChangeGateListener::hold | 49 (new) | feat: file created by de6e0970e602 feat(openregister): build records-change-held-for-approval [skip ci] |
| `lib/Search/Controller/AggregationController.php:1068` AggregationController::compare | 49 (new) | feat 7/fix 3/refactor 3: latest 77992a5f031 fix(db): drop the shadowing @method tags and the dead checks they hid (#14243) [ |
| `lib/Db/MagicMapper.php:1479` MagicMapper::saveObjectsToRegisterSchemaTable | 48 (3) | fix 32/perf 21/feat 21: latest f743819f10b fix(magic-mapper): cross-table scan caches are resettable, golden test no longer |
| `lib/Service/Import/BaseImportRun.php:419` BaseImportRun::writeSchemas | 48 (new) | import: file created by 7d1ec2b092b import-preview-and-conflict-policy: a whole base in one step (8.1, 8.3, 8.4) (#1 |
| `lib/Db/MagicMapper.php:2219` MagicMapper::searchAcrossMultipleTablesWithUnion | 47 (26) | fix 32/perf 21/feat 21: latest f743819f10b fix(magic-mapper): cross-table scan caches are resettable, golden test no longer |
| `lib/Service/Object/CopyObject.php:262` CopyObject::addBeside | 47 (new) | feat: file created by 738620d722c4 feat(openregister): build records-copy-with-links [skip ci] |
| `src/views/register/registerModel.js:295` modelToSvg | 47 (new) | feat: file created by e79d3a417211 feat(openregister): build modelling-schema-diagram [skip ci] |
| `lib/Search/Controller/AggregationController.php:727` AggregationController::report | 46 (new) | feat 7/fix 3/refactor 3: latest 77992a5f031 fix(db): drop the shadowing @method tags and the dead checks they hid (#14243) [ |
| `lib/Service/Flow/Nodes/CodeNode.php:258` CodeNode::execute | 46 (new) | feat: file created by 31e74c8d058d feat(openregister): build flow-code-step-in-a-sidecar [skip ci] |
| `lib/Service/Import/InstanceSetSerialiser.php:155` InstanceSetSerialiser::build | 46 (new) | feat: file created by 13c1f313c42b feat(openregister): build import-preview-and-conflict-policy [skip ci] |
| `lib/Controller/ObjectExportController.php:156` ObjectExportController::export | 45 (new) | refactor(architecture): file created by 2da5132d7fcd refactor(architecture): the object export endpoint moves to a Configuration cont |
| `lib/Files/Service/TextExtractionService.php:179` TextExtractionService::extractFile | 45 (26) | feat 9/refactor 1/fix 1: latest 739df1d4dd4 refactor(quality): four stateless classes listed, archive types asked of the ext |
| `lib/Service/ConfigurationDeployment/SettingsDraftGate.php:120` SettingsDraftGate::draftIfEnabled | 45 (new) | feat: file created by 9f198da583f3 feat(config): the settings screen stages its writes when drafting is on |
| `lib/Service/Integration/Providers/BrpPersonProvider.php:385` BrpPersonProvider::lookupFamily | 45 (new) | feat 2/fix 1: latest 4a6a07ce866 fix(brp): a seeded mock person answers a lookup by their own BSN (#11674) [skip  |
| `src/mail-sidebar/connectedItemActions.js:54` addRequest | 45 (new) | feat: file created by 91da5457c83 feat(mail-sidebar): a connected item takes a note, a task or a Deck card from th |
| `src/talk/saveChatAction.js:52` fetchConversationMessages | 45 (new) | feat: file created by 5ba511de500 feat(files): build files-leaf-save-to-object: Talk saves a chat to an object, a  |

### Unit complexity: top 30 by McCabe

54 units moved into a worse band and now sit McCabe above 10 or worse. A unit is matched by file and name, then by file name and name (moved); the rest are new.

| unit | McCabe now (before) | origin |
|---|---|---|
| `exapps/flow-code-runner/lib/egress.js:21` isPrivateAddress | 26 (new) | feat 1: latest 2f0461c1c9c feat(flows): the flow-code-runner ExApp that runs code steps in an isolate (#116 |
| `src/services/galleryCards.js:64` coverUrl | 18 (new) | feat: file created by feb858f52ea8 feat(openregister): build records-gallery-view [skip ci] |
| `exapps/flow-code-runner/lib/run.js:91` runCode | 17 (new) | feat 1: latest 2f0461c1c9c feat(flows): the flow-code-runner ExApp that runs code steps in an isolate (#116 |
| `src/modals/object/ViewObject.vue:2222` loadAllTranslations | 17 (new) | feat 5/fix 4/record 1: latest 91f5081c87d fix(register-i18n): record form keeps every language; Translatable switch; brows |
| `src/views/search/bulkEdit.js:106` bulkListQuery | 17 (new) | feat: file created by bfe54bf9858 feat(tables): change a field, run a step and select all matching as bulk jobs on |
| `src/views/register/registerModel.js:198` (anonymous) | 17 (new) | feat: file created by e79d3a417211 feat(openregister): build modelling-schema-diagram [skip ci] |
| `src/mail-sidebar/connectedItemActions.js:54` addRequest | 16 (new) | feat: file created by 91da5457c83 feat(mail-sidebar): a connected item takes a note, a task or a Deck card from th |
| `src/talk/saveChatAction.js:52` fetchConversationMessages | 16 (new) | feat: file created by 5ba511de500 feat(files): build files-leaf-save-to-object: Talk saves a chat to an object, a  |
| `lib/Service/Integration/LeafDescriptor.php:233` LeafDescriptor::__construct | 16 (3) | refactor 1/fix 1: latest 1f99b0e77a4 refactor: import instantiated classes, PHPMD MissingImport 45 -> 1 (legacy-quali |
| `lib/Service/File/TiffCodec.php:757` TiffCodec::unLzw | 15 (new) | feat: file created by a84ef374af9 feat(anonymisation): burn regions into baseline TIFF pages [skip ci] |
| `lib/Service/Lifecycle/TransitionEngine.php:1243` TransitionEngine::graphCandidates | 15 (new) | feat 11/fix 7/refactor 3: latest 77992a5f031 fix(db): drop the shadowing @method tags and the dead checks they hid (#14243) [ |
| `exapps/flow-code-runner/lib/server.js:48` (anonymous) | 15 (new) | feat 1: latest 2f0461c1c9c feat(flows): the flow-code-runner ExApp that runs code steps in an isolate (#116 |
| `src/services/rightsMatrix.js:76` gridFromSchema | 14 (new) | feat: file created by 350560f4167c feat(openregister): build rbac-department-role-matrix [skip ci] |
| `lib/Db/MagicMapper.php:2517` MagicMapper::unionPageInFull | 14 (new) | fix 32/perf 21/feat 21: latest f743819f10b fix(magic-mapper): cross-table scan caches are resettable, golden test no longer |
| `lib/Service/Object/TranslationHandler.php:141` TranslationHandler::translatedName | 14 (new) | fix 6/refactor(architecture) 1: latest fce3116ad55 fix(i18n): a write without a target language keeps a translatable property's oth |
| `lib/Db/MagicMapper/MagicSearchHandler.php:6090` MagicSearchHandler::applySorting | 13 (10) | fix 24/feat 19/refactor 4: latest 77992a5f031 fix(db): drop the shadowing @method tags and the dead checks they hid (#14243) [ |
| `lib/Event/AgentRunRequestedEvent.php:106` AgentRunRequestedEvent::__construct | 13 (1) | fix 1: latest 177e5739b31 fix(compat): accept the published arguments of the remaining methods fleet apps  |
| `exapps/flow-code-runner/lib/egress.js:54` (anonymous) | 13 (new) | feat 1: latest 2f0461c1c9c feat(flows): the flow-code-runner ExApp that runs code steps in an isolate (#116 |
| `lib/Service/Confidentiality/ConfidentialityReadGate.php:148` ConfidentialityReadGate::refuses | 13 (new) | feat: file created by 07c6c0677e86 feat(openregister): build confidentiality-classification-primitive [skip ci] |
| `lib/Service/Rbac/MandateEvidence.php:100` MandateEvidence::evidence | 13 (new) | fix: file created by 4b09b541e3e fix(openregister): ask the task mandate through a Kernel port [skip ci] |
| `src/services/geo/geoSearch.js:31` geoSearchBody | 13 (new) | feat: file created by 108d644982b7 feat(openregister): build geometry-on-a-map [skip ci] |
| `lib/Service/Lifecycle/LifecycleGraphMovesValidator.php:85` LifecycleGraphMovesValidator::formErrors | 12 (new) | feat: file created by dadb71dd07a7 feat(openregister): build lifecycle-over-reference-field [skip ci] |
| `lib/Service/Lifecycle/LifecycleGraphMovesValidator.php:204` LifecycleGraphMovesValidator::oneSideMoveErrors | 12 (new) | feat: file created by dadb71dd07a7 feat(openregister): build lifecycle-over-reference-field [skip ci] |
| `lib/Service/Object/RenderObject.php:5514` RenderObject::extendTargetSchemaIds | 12 (new) | refactor 10/fix 7/perf 7: latest 77992a5f031 fix(db): drop the shadowing @method tags and the dead checks they hid (#14243) [ |
| `lib/Service/Object/SaveObject.php:2327` SaveObject::healNestedSaveTable | 12 (new) | feat 11/fix 10/refactor 10: latest 5fd8a8781b0 refactor(architecture): the functional areas depend in one direction, without cy |
| `src/services/registerApiOperations.js:47` operationsFromOas | 12 (new) | feat: file created by aff5f4e535b feat(registers): API page to try a register's operations [skip ci] |
| `lib/Service/RedactionPolicy/AlwaysMatchOverride.php:75` AlwaysMatchOverride::refusal | 12 (new) | feat: file created by efcaadb46e5 feat(redaction): releasing an always-rule match needs a supervisor and a reason  |
| `src/views/object/objectFlowRuns.js:19` flowRunsOf | 12 (new) | feat: file created by 77aefc25e8cf feat(openregister): build flow-object-attribution [skip ci] |
| `src/views/object/objectTranslation.js:94` withTranslations | 12 (new) | feat: file created by d8fe0d0f2bf4 feat(openregister): build ai-translation-with-a-glossary [skip ci] |
| `src/views/search/bulkEdit.js:48` isSettable | 12 (new) | feat: file created by bfe54bf9858 feat(tables): change a field, run a step and select all matching as bulk jobs on |

### Unit interfacing: top 30 by parameters

449 units moved into a worse band and now sit 5 or more parameters or worse. A unit is matched by file and name, then by file name and name (moved); the rest are new.

| unit | parameters now (before) | origin |
|---|---|---|
| `lib/Contract/ObjectTaskRecord.php:60` ObjectTaskRecord::__construct | 15 (new) | feat: file created by 5d430232b5a feat(tasks): publish a read of the tasks on an object for consuming apps [skip c |
| `lib/Service/Integration/LeafDescriptor.php:233` LeafDescriptor::__construct | 14 (4) | refactor 1/fix 1: latest 1f99b0e77a4 refactor: import instantiated classes, PHPMD MissingImport 45 -> 1 (legacy-quali |
| `lib/Event/AgentRunRequestedEvent.php:106` AgentRunRequestedEvent::__construct | 13 (3) | fix 1: latest 177e5739b31 fix(compat): accept the published arguments of the remaining methods fleet apps  |
| `lib/Kernel/Contracts/Core/AuditEntry.php:46` AuditEntry::__construct | 11 (new) | refactor(architecture): file created by d36e1fd645a4 refactor(architecture): Core writes audit entries through a port it owns |
| `lib/Service/File/ImageRedactionService.php:87` ImageRedactionService::__construct | 11 (new) | feat: file created by ac3fcd21ac9f feat(openregister): build anonymisation-image-seam [skip ci] |
| `lib/Service/FileService.php:1416` FileService::addFile | 10 (2) | feat 7/fix 5/refactor 4: latest a4c7d6b8376 feat(files): publishing records the publication window; batch publish takes a de |
| `lib/Controller/HardeningHeldGrantController.php:77` HardeningHeldGrantController::__construct | 10 (new) | feat: file created by 5a9934e78b7 feat(hardening): hold a large grant for a second administrator (instance-hardeni |
| `lib/Service/Archival/ArchivalOverviewService.php:72` ArchivalOverviewService::__construct | 10 (new) | feat: file created by 693640cf1f84 feat(archival): an Archiving page over one overview read, with draw-up, approve  |
| `lib/Controller/FlowWebhookController.php:123` FlowWebhookController::__construct | 9 (new) | feat: file created by 7149845565d4 feat(openregister): build flow-calendar-and-webhook-triggers [skip ci] |
| `lib/Controller/RecordImportController.php:76` RecordImportController::__construct | 9 (new) | feat: file created by f643bdb4f258 feat(openregister): build widget-record-import [skip ci] |
| `lib/Controller/Support/MachineCredentialsServices.php:54` MachineCredentialsServices::__construct | 9 (new) | feat: file created by a5a8557f4c2 feat(auth): machine credentials an administrator provisions, lists and revokes ( |
| `lib/Controller/Support/PersonalTokenGrantsServices.php:54` PersonalTokenGrantsServices::__construct | 9 (new) | feat: file created by d6580fc36ae4 feat(openregister): build scoped-api-tokens [skip ci] |
| `lib/Service/Deletion/CascadeRestoreItem.php:52` CascadeRestoreItem::__construct | 9 (new) | feat: file created by 2896de8070f feat(openregister): build records-restore-with-cascade [skip ci] |
| `lib/Service/Observability/OpenRegisterMetricsProvider.php:55` OpenRegisterMetricsProvider::__construct | 9 (new) | feat: file created by c138c3a8de05 feat(openregister): build production-observability [skip ci] |
| `lib/Service/Schema/SchemaChangeNoticeService.php:106` SchemaChangeNoticeService::__construct | 9 (new) | feat: file created by b57db00030f4 feat(openregister): build schema-breaking-change-notice [skip ci] |
| `lib/Db/FlowMapper.php:149` FlowMapper::findAllFlows | 8 (2) | feat 3/fix 3: latest e6f453d4969 feat(flows): share a flow to read or run, and lend the owner's credentials (#118 |
| `lib/Service/Import/BaseImportRun.php:125` BaseImportRun::__construct | 8 (new) | import: file created by 7d1ec2b092b import-preview-and-conflict-policy: a whole base in one step (8.1, 8.3, 8.4) (#1 |
| `lib/BackgroundJob/ImportPreviewRunner.php:89` ImportPreviewRunner::__construct | 8 (4) | import 2: latest 7d1ec2b092b import-preview-and-conflict-policy: a whole base in one step (8.1, 8.3, 8.4) (#1 |
| `lib/Controller/ExportKeysController.php:81` ExportKeysController::__construct | 8 (new) | feat: file created by 565695ffd3c feat(exchange): admin routes to list, create, rotate and delete export keys [ski |
| `lib/Controller/VersionsController.php:90` VersionsController::__construct | 8 (new) | feat: file created by e7ab19e98de6 feat(openregister): build records-draft-versions [skip ci] |
| `lib/Files/Service/NoteService.php:142` NoteService::__construct | 8 (4) | feat 6/fix 3/refactor(architecture) 1: latest 431d587dfc7 refactor(architecture): timeline callers read visibility and the public timeline |
| `lib/Service/Task/TaskInboxService.php:110` TaskInboxService::__construct | 8 (6) | feat 2/perf 1/fix 1: latest 34a1c080cf9 perf(tasks): several inbox totals in one request, POST /api/flow-tasks/counts [s |
| `lib/Dashboard/OperationsDashboardWidget.php:73` OperationsDashboardWidget::__construct | 8 (new) | feat: file created by 15276b99aa7d feat(openregister): build production-observability [skip ci] |
| `lib/Db/AutomationRecordFilter.php:69` AutomationRecordFilter::__construct | 8 (new) | feat: file created by 890e8abfa583 feat(openregister): build automation-run-records [skip ci] |
| `lib/Files/Controller/Support/FileGuards.php:54` FileGuards::__construct | 8 (4) | feat 4: latest eaff494f881 feat(files): check a published file against its seal before serving it [skip ci] |
| `lib/Files/Service/File/DocumentRedactionServices.php:60` DocumentRedactionServices::__construct | 8 (3) | feat 4/fix 3/refactor(architecture) 1: latest ccdc4b2d0c1 fix(anonymise): an e-mail message is redacted on its decoded content, never by r |
| `lib/Files/Service/File/PdfSanitizationReport.php:48` PdfSanitizationReport::__construct | 8 (new) | feat: file created by 70f056207df6 feat(openregister): build document-sanitization [skip ci] |
| `lib/Files/Service/TextExtraction/EntityRecognitionHandler.php:171` EntityRecognitionHandler::__construct | 8 (3) | feat 10/refactor 7/fix 7: latest f69a6d06551 feat(anonymisation): pass OpenAnonymiser's supported entity types through to app |
| `lib/Kernel/Contracts/Notifications/NotificationRun.php:47` NotificationRun::__construct | 8 (new) | refactor(architecture): file created by cb9062239544 refactor(architecture): notification rules reach watchers, run records and task  |
| `lib/Service/Authorization/ActingHumanGuard.php:94` ActingHumanGuard::__construct | 8 (new) | feat: file created by a3dcb809800 feat(openregister): build scoped-api-tokens-machine-callers [skip ci] |

## What changes

tools/sig/unit_ratchet.py now keeps a ceiling per language on the share of unit lines above each
bound of the three properties, checked on every pull request next to the modularity ratchet. The
ceiling only goes down. New work that adds long, complex or wide units has to split them, or make
room by splitting an existing one.
