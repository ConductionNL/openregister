# Callers of find() on the register and schema mappers

Measured on `main` at cfba8b22 with `grep -rnE "(registerMapper|schemaMapper)->find\(" lib`: 309 call lines, 132 pass `_rbac: false` on the same line, and 177 do not, in the 111 files below. A multi-line call may pass the flag on a later line, so a file listed here is a candidate, not yet a confirmed default caller. The class column is a first sort by path; step 1 of design.md confirms each file when it flips it.

The grep also misses a flag passed by position: `CalculationOnSaveListener.php:448` calls `registerMapper->find($registerRef, false, false)`, which already turns the check off, so that file counts one default caller, not two.

| File | Call lines without `_rbac: false` | Class |
|---|---|---|
| `lib/BackgroundJob/ArchivalRetentionTask.php` | 1 | system (job, listener, repair, command) |
| `lib/BackgroundJob/DeferredObjectEventJob.php` | 2 | system (job, listener, repair, command) |
| `lib/Command/DedupeRegistersCommand.php` | 1 | system (job, listener, repair, command) |
| `lib/Command/PurgeCandidates.php` | 1 | system (job, listener, repair, command) |
| `lib/Command/RematerialiseCalculationsCommand.php` | 1 | system (job, listener, repair, command) |
| `lib/Controller/ObjectsController.php` | 2 | request path (object or tool endpoint) |
| `lib/Controller/RegistersController.php` | 4 | definition endpoint (the check belongs here) |
| `lib/Controller/RegistrySubscriptionController.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/RulesController.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/SchemasController.php` | 11 | definition endpoint (the check belongs here) |
| `lib/Controller/Support/ArchivalNominationDesk.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/Support/BulkSchemaGate.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/Support/DeletedListFilter.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/Support/DestructionListReview.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/Support/ImportRegisterManageCheck.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/Support/ObjectIntegrationGuard.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/Support/SchemaConversionPreview.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/Support/SchemaImportPersister.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/Support/SchemaImportSource.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/Support/SchemaMigrationInput.php` | 1 | system (job, listener, repair, command) |
| `lib/Controller/Support/ScopeCatalogue.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/SurvivorshipController.php` | 1 | request path (object or tool endpoint) |
| `lib/Controller/TablesController.php` | 2 | request path (object or tool endpoint) |
| `lib/Controller/TmloController.php` | 2 | request path (object or tool endpoint) |
| `lib/Db/MagicMapper.php` | 10 | plumbing (service read inside another operation) |
| `lib/Db/RegisterLinkedSchemas.php` | 1 | plumbing (service read inside another operation) |
| `lib/Files/Service/FileSidebarService.php` | 1 | plumbing (service read inside another operation) |
| `lib/Files/Service/TextExtraction/ObjectHandler.php` | 2 | plumbing (service read inside another operation) |
| `lib/Listener/AnnotationNotificationListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Listener/ApprovalChainAdvanceListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Listener/AutoTransitionRecordListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Listener/CalculationOnSaveListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Listener/LifecycleScheduleListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Listener/SourceRecordChangeListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Listener/StateFieldRuleListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Listener/SurvivorshipRecomputeListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Listener/TranslationProjectionListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Mcp/BuiltIn/SchemasToolProvider.php` | 2 | request path (object or tool endpoint) |
| `lib/Mcp/Tool/SchemaTool.php` | 3 | request path (object or tool endpoint) |
| `lib/Notifications/BackgroundJob/NotificationQueueFlushJob.php` | 1 | system (job, listener, repair, command) |
| `lib/Notifications/Controller/NotificationSubscriptionsController.php` | 2 | request path (object or tool endpoint) |
| `lib/Notifications/Service/GraphQL/SubscriptionService.php` | 1 | plumbing (service read inside another operation) |
| `lib/Notifications/Service/Notification/AnnotationNotificationDispatcher.php` | 1 | plumbing (service read inside another operation) |
| `lib/Repair/MigrateNotificationSubscriptionsToUserConfig.php` | 1 | system (job, listener, repair, command) |
| `lib/Search/BackgroundJob/AggregationThresholdJob.php` | 1 | system (job, listener, repair, command) |
| `lib/Search/BackgroundJob/ReportRenderJob.php` | 1 | system (job, listener, repair, command) |
| `lib/Search/Listener/AggregationThresholdListener.php` | 1 | system (job, listener, repair, command) |
| `lib/Search/Service/Geo/GeoFenceLocator.php` | 1 | plumbing (service read inside another operation) |
| `lib/Search/Service/RegisterSchemaLookup.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Aggregation/AggregationRunner.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Archival/DestructionListRepository.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Archival/MdtoMappingResolver.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Archival/ObjectArchivalAnnotation.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Archival/PendingDestructionLists.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Archival/RecordWithSchemaReader.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/AuthorizationAuditService.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/BulkJob/BulkJobExecutor.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Calculation/CalculationRematerialiser.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Configuration/AppSchemaBySlug.php` | 1 | import |
| `lib/Service/Configuration/ApplicationRegisterStore.php` | 1 | import |
| `lib/Service/Configuration/ImportHandler.php` | 3 | import |
| `lib/Service/Configuration/RegisterScopedSchemaIds.php` | 1 | import |
| `lib/Service/ContactMatchFormatter.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Deletion/DeletedObjectAuthorizer.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/File/FolderManagementHandler.php` | 3 | plumbing (service read inside another operation) |
| `lib/Service/Flow/Nodes/TriggerCalendarNode.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Gdpr/Erasure/ErasureSchemaResolver.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Handoff/HandoffAuditWriter.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Handoff/HandoffAvailability.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Handoff/HandoffService.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Hinge/LensResolver.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Integration/BuiltinProviders/LinkedTaskCreator.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Interaction/SubstantiveChangeEvaluator.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Lifecycle/AutoTransitionDecider.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Lifecycle/LifecycleActionListing.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Lifecycle/SchemaReading.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Lifecycle/TransitionEventScope.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Merge/MergeSchemaConfig.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Object/CacheHandler.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Object/LockAuthorization.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Object/ObjectReadAccess.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Object/PermissionHandler.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Object/SaveObject/RegisterReferenceLookup.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Object/SaveObject/RelationCascadeHandler.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Object/SaveObject/SaveLookups.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Object/SearchResultShaper.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Object/UtilityHandler.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Object/ValidateObject.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/ObjectService.php` | 9 | plumbing (service read inside another operation) |
| `lib/Service/Query/RelatedRowNames.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Rbac/EffectiveAuthorization.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Rbac/OwnershipChildReader.php` | 3 | plumbing (service read inside another operation) |
| `lib/Service/Rbac/PermissionReportScope.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Rbac/SchemaManageGate.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/RegisterPayload.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/RegisterSchemaLinkageRepairService.php` | 1 | system (job, listener, repair, command) |
| `lib/Service/RegisterScopedSchemaResolver.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/RegisterService.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Registry/RegistryUpdateTargetGuard.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Resolver/TenantScopedEntityFinder.php` | 5 | plumbing (service read inside another operation) |
| `lib/Service/Rules/AdministeredValidationEnforcer.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/ScheduledReportService.php` | 2 | plumbing (service read inside another operation) |
| `lib/Service/Schema/SchemaMigrationService.php` | 2 | system (job, listener, repair, command) |
| `lib/Service/Schema/SchemaRevalidationService.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Schema/SchemaSlugRename.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/SchemaDeletionService.php` | 3 | plumbing (service read inside another operation) |
| `lib/Service/SchemaMagicTables.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Schemas/ReferenceFilterOperandGuard.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Schemas/SchemaCacheHandler.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Serializer/RegisterSerializer.php` | 1 | plumbing (service read inside another operation) |
| `lib/Service/Settings/ValidationOperationsHandler.php` | 1 | plumbing (service read inside another operation) |

## Part 3

Plumbing and system callers flipped in the third part (`_rbac: false` with a call-site comment): 38 files under `lib/Service`, `lib/Db`, `lib/Files`, `lib/Search` and `lib/Notifications`. Left on the default on purpose, because they return the definition or enforce access through the read: the controllers, the MCP tools, `ObjectService`, `UtilityHandler`, `PermissionReportScope`, `RegisterReferenceLookup`, `RelationCascadeHandler`, `TenantScopedEntityFinder`, `RegisterService`, `RegisterSerializer`, `RegisterPayload`, `ScheduledReportService` (its two access checks), `SchemaDeletionService`, `SchemaMigrationService`, `SchemaSlugRename`, `SchemaCacheHandler`, `ValidationOperationsHandler` and `AggregationRunner` (its public-branch refusal relies on the read being refused; `AggregationRunnerNativeSqlTest` fails when it is flipped).

Request-path callers flipped in the fourth part (`_rbac: false` with a call-site comment), because each loads the definition to serve or guard an object operation and returns nothing of it to the reader: `RegistrySubscriptionController` (the schema whose authorization decides the update), `Support/ArchivalNominationDesk` (the record's schema, read without RBAC like the record), `Support/BulkSchemaGate` (the schema whose write authorization it evaluates), `Support/DestructionListReview` (the dual-approval setting; on the default a reviewer without schema read would skip dual approval), `Support/ObjectIntegrationGuard` (only the object source), `Support/SchemaImportPersister` (the register the imported schema is attached to; `update()` checks its own permission) and `SurvivorshipController` (the object's survivorship configuration). Left on the default after reading them, because they answer a definition or a definition-shaped view to the caller, or refuse when it cannot be read: `ObjectsController::registerOrNull()`, `RulesController::resolveSchema()`, `Support/ImportRegisterManageCheck`, `Support/SchemaConversionPreview`, `Support/SchemaImportSource`, `Support/SchemaMigrationInput`, `Support/ScopeCatalogue`, `TablesController::registerOf()` and `TmloController` (its export and summary scopes).

Also read before turning the check on, and left on the default: `ObjectService` (its register and schema reads for an object already pass `_rbac: false`; `serializedSchemasOf()` returns definitions and `deleteObjectsByRegister()` is the register teardown), `UtilityHandler::normalizeEntity()` (a generic resolver whose result may be returned), `PermissionReportScope::registers()` (the report lists the registers it covers) and `NotificationSubscriptionsController::refuseScope()` (it refuses a register or schema the caller cannot reach).

The fifth part turns the check on: both `find()` methods evaluate `verifyRbacPermission('read', ...)` when `_rbac` is true, before the request cache, because the cache key leaves the flag out (cx-8's note on #24569). `tests/Unit/Db/RegisterSchemaReadRbacTest.php` covers both scenarios with a cached entity, and fails with the check removed.
