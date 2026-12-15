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
