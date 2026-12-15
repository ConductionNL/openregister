# thin-kernel-interfaces log

## 2026-12-15T09:34:56Z ag-8: step 1 inventory (openregister main a1c27bc4, no PR yet)
Code lines = non-blank, non-comment lines; methods = function declarations. 122 interfaces under lib/ exceed 15 code lines; 1 is published (lib/Contract/ObjectServiceInterface, leave in place).

```
 123 lines  61 methods  lib/Db/AuditTrailMapperInterface.php 
 113 lines  29 methods  lib/Contract/ObjectServiceInterface.php PUBLISHED
  92 lines  48 methods  lib/Kernel/Contracts/ObjectOperationsInterface.php 
  70 lines  59 methods  lib/Kernel/Contracts/SchemaInterface.php 
  62 lines  43 methods  lib/Db/SchemaMapperInterface.php 
  50 lines  41 methods  lib/Service/SettingsServiceInterface.php 
  47 lines  34 methods  lib/Db/FlowRunMapperInterface.php 
  44 lines  17 methods  lib/Service/FileServiceInterface.php 
  44 lines   8 methods  lib/Service/Rbac/PermissionCatalogueInterface.php 
  42 lines  26 methods  lib/Service/Task/TaskServiceInterface.php 
  41 lines  30 methods  lib/Db/OrganisationMapperInterface.php 
  41 lines  19 methods  lib/Files/Db/EntityRelationMapperInterface.php 
  40 lines  14 methods  lib/Service/Config/FederatedConfigServiceInterface.php 
  40 lines  13 methods  lib/Db/MagicMapper/MagicCrossTableReaderInterface.php 
  39 lines  21 methods  lib/Kernel/Contracts/Core/ObjectReaderInterface.php 
  37 lines  32 methods  lib/Kernel/Contracts/AppSettingsInterface.php 
  37 lines   0 methods  lib/Db/MagicMapperInterface.php 
  35 lines  25 methods  lib/Files/Db/FileMapperInterface.php 
  34 lines  24 methods  lib/Service/OrganisationServiceInterface.php 
  32 lines  15 methods  lib/Service/Object/SaveObjectInterface.php 
  32 lines   0 methods  lib/Service/Configuration/DescriptorConfigIdsInterface.php 
  31 lines  16 methods  lib/Kernel/Contracts/Core/ObjectAccessInterface.php 
  31 lines   9 methods  lib/Service/Archival/DestructionReviewServiceInterface.php 
  31 lines   7 methods  lib/Service/TenantLifecycleServiceInterface.php 
  30 lines  20 methods  lib/Db/MagicMapper/MagicTableMaintenanceInterface.php 
  30 lines   6 methods  lib/Kernel/Contracts/Integrations/CredentialBrokerInterface.php 
  28 lines  15 methods  lib/Kernel/Contracts/NoteServiceInterface.php 
  28 lines  14 methods  lib/Kernel/Contracts/Core/ManagedFoldersInterface.php 
  28 lines  12 methods  lib/Kernel/Contracts/Core/TenancyInterface.php 
  28 lines  12 methods  lib/Db/MagicMapper/MagicObjectWriterInterface.php 
  28 lines   3 methods  lib/Kernel/Contracts/PropertySearchProfileInterface.php 
  28 lines   0 methods  lib/Service/Sync/SyncRecordStatusInterface.php 
  28 lines   0 methods  lib/Service/Hardening/ThrottledSurfacesInterface.php 
  27 lines  21 methods  lib/Db/RegisterMapperInterface.php 
  27 lines  18 methods  lib/Kernel/Contracts/RegisterInterface.php 
  27 lines   9 methods  lib/Service/Flow/Timer/SlaCalculatorInterface.php 
  27 lines   9 methods  lib/Db/MagicMapper/MagicObjectSearchInterface.php 
  27 lines   9 methods  lib/Db/JobRunMapperInterface.php 
  26 lines  20 methods  lib/Kernel/Contracts/EntityEventsInterface.php 
  26 lines  17 methods  lib/Db/SearchTrailMapperInterface.php 
```

Fleet code search for the short names (other repos, PHP; a hit may be a same-named local interface, so check the FQCN before splitting):
- no fleet hit: AuditTrailMapperInterface, ObjectOperationsInterface, FlowRunMapperInterface, OrganisationMapperInterface -> safe to split first (largest: AuditTrailMapperInterface 123 lines / 61 methods, then Kernel/Contracts/ObjectOperationsInterface 92 / 48).
- fleet hits (treat as published until the FQCN check says otherwise): SchemaInterface (12 repos), SettingsServiceInterface (11), FileServiceInterface (decidiq, filinq, learniq, pipelinq, shillinq), TaskServiceInterface (decidiq, learniq, pipelinq), SchemaMapperInterface (dossiq), PermissionCatalogueInterface (dossiq).
- 0-method files over 15 lines (MagicMapperInterface, DescriptorConfigIdsInterface, SyncRecordStatusInterface, ThrottledSurfacesInterface) are constant lists: splitting them is a different move (constants to a final class), check what callers read.

Next run: branch cloud/thin-iface-audit-trail-mapper, split lib/Db/AuditTrailMapperInterface by caller groups (grep callers per method), old interface extends the thin ones, retype callers; run tools/sig/modularity_check.py --check, ComponentDefinitionTest, ComponentDependencyRulesTest and the touched unit tests.

## 2026-12-15T09:35:41Z ag-8: AuditTrailMapperInterface caller analysis (no PR yet)
61 methods; 84 lib callers besides the implementation (36 only inject/pass it on). Method sets the callers actually call:
```
61 methods; 84 lib callers (excl. impl)
unused by any lib caller: ['flushDeferredReads', 'revertObjectWith', 'statisticsTotalsOfEveryPair', 'countByActionPrefix', 'countObjectTrail', 'findTriggeredActions', 'tombstoneObjectTrail', 'recordToolInvocation', 'recordSharedMasterDataRefusal', 'recordRegisterEvent', 'slugBackfillSummary', 'insertOrUpdate']

distinct caller method-sets (count: set):
36 []
6 ['recordObjectEvent']
5 ['findTrail']
2 ['find', 'recordObjectEvent']
2 ['find', 'recordObjectEvent', 'update']
2 ['insertAuditTrails']
2 ['createAuditTrail', 'find', 'update']
1 ['countByImportJobId', 'createAuditTrail', 'findByImportJobId', 'findByObjectUntil', 'findTrail', 'getRequestImportJobId', 'objectUuidsByImportJobId', 'recordExport', 'recordHardeningChange', 'recordPurposeRefusal', 'recordSlugBackfill', 'setRequestImportJobId']
1 ['buildEntry', 'findTrail', 'insertAuditTrails']
1 ['find', 'setRequestImportJobId']
1 ['countTrail', 'find', 'findTrail']
1 ['findChangesForObject', 'insert']
1 ['recordPartyQueryRefusal']
1 ['recordSlugBackfill']
1 ['buildEntry', 'insertAuditTrails', 'recordIntegrityAction', 'update']
1 ['find', 'findTrail']
1 ['createAuditTrail', 'delete', 'find', 'recordChange', 'update']
1 ['find', 'findObjectActions', 'insertAuditTrails']
1 ['createAuditTrailEntry', 'findObjectActions']
1 ['applyRetentionExpiry', 'insert', 'insertAuditTrails']
1 ['findObjectActions']
1 ['deferRead', 'findLatestReadsByUser', 'recordRead']
1 ['createAuditTrail']
1 ['delete', 'find', 'findObjectActions', 'recordObjectEvent']
1 ['delete', 'find', 'findByImportJobId', 'statisticsTotals', 'statisticsTotalsPerPair', 'update']
1 ['find', 'findByIdentifier', 'getActionCounts', 'getProcessingActivities']
1 ['countByPurpose', 'find', 'insert', 'update']
1 ['delete', 'find', 'getStatisticsGroupedBySchema', 'insert', 'recordChange', 'statisticsTotals', 'update']
1 ['findTrail', 'recordObjectEvent']
1 ['countDestructions', 'findDestructions', 'oldestDestruction']
1 ['actionChartData', 'actionDistribution', 'detailedStatistics', 'mostActiveObjects']
1 ['find', 'findObjectActions', 'findObjectUuidsAfter']
1 ['clearLogs', 'findPurgedHorizons', 'purgeExpiredLogs', 'setExpiryDate']
1 ['delete', 'find', 'objectUuidsByImportJobId']
1 ['find']
1 ['delete', 'find', 'update']
```
Proposed thin interfaces under lib/Kernel/Contracts/Audit/ (old AuditTrailMapperInterface extends all, so the container and AuditTrailMapper keep working; trim each to <=15 code lines when writing):
- AuditEventRecorderInterface: recordObjectEvent, recordChange, createAuditTrail, createAuditTrailEntry (the 6+ single-method recordObjectEvent callers retype to this)
- AuditRefusalRecorderInterface: recordExport, recordHardeningChange, recordPurposeRefusal, recordPartyQueryRefusal, recordSlugBackfill, recordIntegrityAction, recordToolInvocation, recordSharedMasterDataRefusal, recordRegisterEvent
- AuditReadRecorderInterface: recordRead, deferRead, flushDeferredReads, findLatestReadsByUser
- AuditBatchWriterInterface: buildEntry, insertAuditTrails, applyRetentionExpiry
- AuditTrailReaderInterface: findTrail, countTrail, findObjectActions, findChangesForObject, findByObjectUntil, findObjectUuidsAfter
- AuditImportJobTrailInterface: setRequestImportJobId, getRequestImportJobId, findByImportJobId, countByImportJobId, objectUuidsByImportJobId
- AuditStatisticsInterface: statisticsTotals, statisticsTotalsPerPair, statisticsTotalsOfEveryPair, getStatisticsGroupedBySchema, actionChartData, actionDistribution, detailedStatistics, mostActiveObjects, getActionCounts, getProcessingActivities, countByPurpose, countByActionPrefix (may need two)
- AuditDestructionLogInterface: countDestructions, findDestructions, oldestDestruction
- AuditRetentionInterface: clearLogs, findPurgedHorizons, purgeExpiredLogs, setExpiryDate, tombstoneObjectTrail
- the QBMapper CRUD (find, findByIdentifier, insert, update, delete, insertOrUpdate) stays on the wide interface.
Unused by any lib caller (check tests/controllers before keeping them on a thin interface): flushDeferredReads, revertObjectWith, statisticsTotalsOfEveryPair, countByActionPrefix, countObjectTrail, findTriggeredActions, tombstoneObjectTrail, recordToolInvocation, recordSharedMasterDataRefusal, recordRegisterEvent, slugBackfillSummary, insertOrUpdate.
First PR suggestion: introduce the interfaces + extends, retype only the single-purpose callers (recordObjectEvent x6, findTrail x5, insertAuditTrails x2, the destruction and retention callers); leave mixed CRUD callers on the wide interface.

## 2026-12-15T09:54:00Z ag-8: first slice pushed, NOT yet a PR
- Note: AuditTrailMapperInterface already extends six thin Core ports in lib/Kernel/Contracts/Core (ObjectAuditRecorderInterface, AuditHistoryInterface, ToolCallAuditInterface, AuditRowInsertInterface, RetainedAuditRowInterface, AuditTrailResaveInterface). New thin ports go beside them; many callers listed above can be retyped to the existing ports first.
- Branch openregister cloud/thin-iface-destruction-log f9220c6f: new Kernel/Contracts/Core/DestructionLogInterface (findDestructions, countDestructions, oldestDestruction), wide interface extends it, DestroyedTombstones + its test retyped. php -l, phpcs clean; DestroyedTombstonesTest 6 OK, DeletedControllerSyncFilterTest 13 OK (phpunit-unit-local.xml, per file: the --filter run over the whole suite took >5 min).
- Same as main (pre-existing): modularity_check --check output identical to main a1c27bc4 (already failing there), ComponentDefinitionTest 3 failures, AuditTrailMapperDestructionsTest 4 errors.
- NEW, to fix before the PR: ComponentDependencyRulesTest::testPhpReaderAgreesWithTheScript (main 1 failure -> branch 2): the committed edge list still has DestroyedTombstones' old edges; regenerate it with the script the test names (look in tests/Unit/Architecture/ComponentDependencyRulesTest.php for the generator) and check the new edge Controller/Support -> Kernel/Contracts/Core is allowed. Then open the PR with MERGE PLEASE (interface code lines: wide before/after in the PR body).

## 2026-12-15T10:40:29Z cb-7
- Opened openregister#16001 from ag-8's cloud/thin-iface-destruction-log (f9220c6f), unchanged: ComponentDependencyRulesTest gives the same single failure as main a1c27bc4 (testNoComponentEdgeBeyondTheBaseline, edges in ExampleSetAdminBusy/RecordCategoryWrite), testPhpReaderAgreesWithTheScript passes; modularity_check --check output identical to main. No edge regeneration needed.
- Next: the slices proposed above (AuditEventRecorderInterface for the recordObjectEvent callers first; check the six existing Core ports before adding a new one).

## 2026-12-15T13:47:38Z ag-7
- openregister#16022 merged into feature/refactoring (695a2938): FlowRunProgressWindowInterface (FlowProgressSources retyped + bound), FlowRunActiveRunsInterface, FlowRunSubjectHistoryInterface. Also added component-map rows for Command/ExampleSetAdminBusy (Configuration) and Controller/ArchivalClassificationController (Compliance), which the base lacked, so scripts/component-patterns.py writes again: ComponentDefinitionTest base 3 failures -> OK.
- openregister#16024 merged (452cbc80): FlowRunLookupInterface + FlowRunWriterInterface, both bound; FlowRunGuard/FlowRunAdvancer -> writer, FlowRunSignalService/FlowTaskBridge -> lookup. FlowRunMapperInterface 34 -> 18 code lines.
- Trap: scripts/component-deps.py and modularity_check.py read only git-TRACKED files, so testPhpReaderAgreesWithTheScript fails and the modularity check looks clean until the new interface files are committed. Commit first, then run them.
- New role files must get rows in scripts/component-map.csv and a run of python3 scripts/component-patterns.py (do not hand-edit the yaml).
- ComponentDependencyRulesTest on feature/refactoring now fails only on the 3 RecordCategoryWrite edges (Compliance -> Core), not from this lane.
- NEXT: FlowRunListingInterface (LIGHT_COLUMNS, findAllRuns, outcomeOf, countRunsForFlow) leaves FlowRunMapperInterface an empty extends list; then the next wide interface, largest first.
- 2026-12-15T14:34:08Z cb-8: #16030 #16031 #16032 merged into feature/refactoring (FlowRun listing role; SchemaMapperInterface ten roles).
- 2026-12-15T14:51:18Z cb-8: #16034 merged (SettingsServiceInterface eight roles); FileServiceInterface split in verification.
- 2026-12-15T15:04:41Z cb-8: #16042 merged (FileServiceInterface four roles). Run total: 5 merged PRs. Lease released.
- 2026-12-15T17:56:13Z cb-8: #16077 merged into feature/refactoring (acf4c7f3): SlaCalculatorInterface 27 -> 5 code lines (SlaUnits 14, SlaRoll 11, SlaArithmetic 10, SlaMeasure 8), roles bound in ProcessesServiceBindings, SlaCalculatorRolesTest; Timer suite 577 OK, modularity_check identical to base. Skip note: SyncRecordStatusInterface (28) is a status-constant table with no methods, nothing to split by role. NEXT largest: SchemaInterface 70, TaskServiceInterface 42 (25 methods, ~15 callers), AppSettingsInterface 37, MagicMapperInterface 37. Lease released.
