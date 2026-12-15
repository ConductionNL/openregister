# Fitted worst units, openregister main bddaa8f9ec1

Written by lane estimator-fit (cc-8, 15 Dec 2026) with the fitted counting of branch `cloud/estimator-fit`
(tools/sig/check_sig_maintainability.py: ScanUnitReader and call-level fan-in; evidence in
tools/sig/estimator-fit-2026-12.md on that branch). Unit lines are signature to closing brace; `<file>` is the
code outside every unit; McCabe counts each `??`. Unit interfacing is not yet fitted: its list ranks by
parameters as before. 300 rows per property, worst first.

Caution: a large `<file>` unit can also be methods lizard failed to read (on the reference snapshot
`CredentialBrokerService.php` lost 29 of its functions that way); check the file before splitting it.

## Unit size (lines)

| # | file:line | unit | measure | lines |
|---|---|---|---|---|
| 1 | `appinfo/routes.php:1` | `<file>` | 1541 | 1541 |
| 2 | `lib/Service/Credential/CredentialBrokerService.php:1` | `<file>` | 837 | 837 |
| 3 | `lib/Service/CoreServiceBindings.php:1` | `<file>` | 678 | 678 |
| 4 | `lib/Service/Schemas/PropertyValidatorHandler.php:1` | `<file>` | 506 | 506 |
| 5 | `lib/Service/McpDiscoveryService.php:1` | `<file>` | 501 | 501 |
| 6 | `lib/Service/ProcessesServiceBindings.php:1` | `<file>` | 497 | 497 |
| 7 | `appinfo/class-aliases.php:1` | `<file>` | 378 | 378 |
| 8 | `lib/Controller/WebhooksController.php:1` | `<file>` | 340 | 340 |
| 9 | `lib/Middleware/ErrorMessageTranslationMiddleware.php:1` | `<file>` | 340 | 340 |
| 10 | `lib/Service/Integration/BuiltinIntegrationServices.php:1` | `<file>` | 307 | 307 |
| 11 | `lib/Service/Calculation/CalculationEvaluator.php:1` | `<file>` | 303 | 303 |
| 12 | `lib/Service/Notification/NotificationTemplateRegistry.php:1` | `<file>` | 301 | 301 |
| 13 | `lib/Search/Service/OData/ODataService.php:1` | `<file>` | 289 | 289 |
| 14 | `lib/Service/ComplianceServiceBindings.php:1` | `<file>` | 267 | 267 |
| 15 | `lib/Service/ContractBindings.php:1` | `<file>` | 244 | 244 |
| 16 | `lib/Service/Export/Odt/OdtWriter.php:1` | `<file>` | 236 | 236 |
| 17 | `lib/Db/MagicMapper.php:1` | `<file>` | 230 | 230 |
| 18 | `lib/Service/Integration/IntegrationWiring.php:1` | `<file>` | 230 | 230 |
| 19 | `lib/Service/Credential/DoriathCredentialStore.php:1` | `<file>` | 226 | 226 |
| 20 | `lib/Db/MagicMapper/MagicMetadataColumns.php:1` | `<file>` | 215 | 215 |
| 21 | `lib/Db/MagicMapper/MagicSearchHandler.php:1` | `<file>` | 214 | 214 |
| 22 | `lib/Service/ObjectService.php:1` | `<file>` | 197 | 197 |
| 23 | `lib/Service/Flow/FlowWiring.php:1` | `<file>` | 188 | 188 |
| 24 | `lean.php:1` | `<file>` | 179 | 179 |
| 25 | `lib/Notifications/Service/Notification/TaskNotificationRules.php:1` | `<file>` | 178 | 178 |
| 26 | `lib/Service/Credential/OutsideCustody.php:1` | `<file>` | 177 | 177 |
| 27 | `lib/Controller/ObjectsController.php:1` | `<file>` | 175 | 175 |
| 28 | `lib/Repair/SeedTaskFixtures.php:1` | `<file>` | 174 | 174 |
| 29 | `lib/Service/OasService.php:1` | `<file>` | 168 | 168 |
| 30 | `lib/Files/FilesRegistrar.php:1` | `<file>` | 159 | 159 |
| 31 | `lib/Service/Object/SaveObject.php:1` | `<file>` | 158 | 158 |
| 32 | `lib/Service/ObjectSource/ObjectSourceWiring.php:1` | `<file>` | 155 | 155 |
| 33 | `lib/Controller/RelationsController.php:1` | `<file>` | 148 | 148 |
| 34 | `lib/Files/Service/InboundMessage/RemoteReferenceHold.php:1` | `<file>` | 148 | 148 |
| 35 | `lib/Files/Service/TextExtraction/EntityRecognitionHandler.php:1` | `<file>` | 130 | 130 |
| 36 | `lib/Controller/SchemasController.php:1` | `<file>` | 126 | 126 |
| 37 | `lib/Db/AuditTrailMapperInterface.php:1` | `<file>` | 123 | 123 |
| 38 | `lib/Service/Object/PermissionHandler.php:1` | `<file>` | 121 | 121 |
| 39 | `lib/Service/SchemaService.php:1` | `<file>` | 121 | 121 |
| 40 | `lib/Service/Configuration/ImportHandler.php:1` | `<file>` | 120 | 120 |
| 41 | `lib/Notifications/NotificationsWiring.php:1` | `<file>` | 114 | 114 |
| 42 | `lib/Service/Credential/ClientCredentialsExchange.php:1` | `<file>` | 114 | 114 |
| 43 | `lib/Contract/ObjectServiceInterface.php:1` | `<file>` | 113 | 113 |
| 44 | `lib/Service/Configuration/ConfigurationServiceRegistrar.php:1` | `<file>` | 113 | 113 |
| 45 | `lib/Service/ContentScanService.php:1` | `<file>` | 111 | 111 |
| 46 | `lib/Notifications/Service/Notification/SystemSchemaRules.php:1` | `<file>` | 109 | 109 |
| 47 | `lib/Search/SearchWiring.php:1` | `<file>` | 107 | 107 |
| 48 | `lib/Db/Schema.php:1` | `<file>` | 106 | 106 |
| 49 | `lib/Service/Credential/OAuth2RefreshExchange.php:1` | `<file>` | 104 | 104 |
| 50 | `lib/Service/Exchange/ExportKeyService.php:1` | `<file>` | 104 | 104 |
| 51 | `lib/Db/Task.php:1` | `<file>` | 103 | 103 |
| 52 | `lib/Db/MagicMapper.php:8467` | `MagicMapper::updateObjectIn` | 98 | 98 |
| 53 | `lib/Mcp/BuiltIn/FlowMcpToolProvider.php:1` | `<file>` | 98 | 98 |
| 54 | `lib/Service/Object/SaveObject/FilePropertyHandler.php:1` | `<file>` | 97 | 97 |
| 55 | `lib/Service/ObjectSource/NcEntitySemanticMap.php:1` | `<file>` | 97 | 97 |
| 56 | `lib/Service/FileService.php:1` | `<file>` | 96 | 96 |
| 57 | `lib/Service/File/ExecutableContentDetector.php:1` | `<file>` | 95 | 95 |
| 58 | `lib/Controller/RegistersController.php:1` | `<file>` | 94 | 94 |
| 59 | `lib/Service/Credential/OAuth2TokenSet.php:1` | `<file>` | 94 | 94 |
| 60 | `lib/Controller/OrganisationController.php:1` | `<file>` | 93 | 93 |
| 61 | `lib/Service/Credential/OAuth2RefreshService.php:1` | `<file>` | 90 | 90 |
| 62 | `lib/Db/ObjectEntity.php:1` | `<file>` | 89 | 89 |
| 63 | `lib/Files/Controller/FilesController.php:1` | `<file>` | 89 | 89 |
| 64 | `lib/Kernel/Contracts/ObjectOperationsInterface.php:1` | `<file>` | 89 | 89 |
| 65 | `lib/Service/Object/SaveObject.php:4188` | `SaveObject::prepareObjectForUpdate` | 89 | 89 |
| 66 | `lib/Service/Settings/FileSettingsHandler.php:1` | `<file>` | 89 | 89 |
| 67 | `lib/Listener/WebhookEventListener.php:1` | `<file>` | 87 | 87 |
| 68 | `lib/Db/SchemaMapper.php:1` | `<file>` | 86 | 86 |
| 69 | `lib/Service/SettingsService.php:1` | `<file>` | 85 | 85 |
| 70 | `lib/Repair/SeedAppVirtualSchemas.php:1` | `<file>` | 81 | 81 |
| 71 | `lib/Search/Service/Reporting/HtmlReportWriter.php:1` | `<file>` | 80 | 80 |
| 72 | `lib/Controller/AuditTrailController.php:1` | `<file>` | 79 | 79 |
| 73 | `lib/Db/AuditTrailMapper.php:1` | `<file>` | 79 | 79 |
| 74 | `lib/Db/FlowTimer.php:1` | `<file>` | 79 | 79 |
| 75 | `lib/Service/AuthenticationService.php:1` | `<file>` | 79 | 79 |
| 76 | `lib/Service/ExportService.php:1` | `<file>` | 79 | 79 |
| 77 | `lib/Db/CaseItem.php:1` | `<file>` | 78 | 78 |
| 78 | `lib/Db/Organisation.php:1` | `<file>` | 78 | 78 |
| 79 | `lib/Service/Credential/NextcloudVaultCredentialStore.php:1` | `<file>` | 78 | 78 |
| 80 | `lib/Service/Flow/Nodes/ObjectWriteNode.php:1` | `<file>` | 77 | 77 |
| 81 | `lib/Controller/ConfigurationController.php:1` | `<file>` | 76 | 76 |
| 82 | `lib/Db/DbRegistrar.php:1` | `<file>` | 76 | 76 |
| 83 | `lib/Repair/SeedZgwZakenMigrationPack.php:1` | `<file>` | 75 | 75 |
| 84 | `lib/Service/Capability/ToolGrantResolver.php:231` | `ToolGrantResolver::resolve` | 75 | 75 |
| 85 | `lib/Service/Settings/CacheSettingsHandler.php:1` | `<file>` | 75 | 75 |
| 86 | `lib/Controller/FederationController.php:497` | `FederationController::createObject` | 74 | 74 |
| 87 | `lib/Db/MagicMapper.php:2414` | `MagicMapper::runUnionBatch` | 74 | 74 |
| 88 | `lib/Db/MagicMapper.php:5951` | `MagicMapper::findAcross` | 74 | 74 |
| 89 | `lib/Db/MagicMapper.php:11631` | `MagicMapper::updateChange` | 74 | 74 |
| 90 | `lib/Db/OrganisationMapper.php:1` | `<file>` | 74 | 74 |
| 91 | `lib/Controller/ImportPreviewController.php:1` | `<file>` | 73 | 73 |
| 92 | `lib/Db/Task/TaskFieldTypes.php:1` | `<file>` | 72 | 72 |
| 93 | `lib/Service/Exchange/OneUseJobKey.php:1` | `<file>` | 72 | 72 |
| 94 | `lib/Db/MagicMapper.php:2320` | `MagicMapper::searchAcrossMultipleTablesWithUnion` | 71 | 71 |
| 95 | `lib/Db/MagicMapper.php:5839` | `MagicMapper::findByUuidsIn` | 71 | 71 |
| 96 | `lib/Service/Operations/IndexReconciliationProbes.php:1` | `<file>` | 71 | 71 |
| 97 | `lib/Controller/TaskController.php:1` | `<file>` | 70 | 70 |
| 98 | `lib/Db/Schema/AnnotationVocabulary.php:1` | `<file>` | 70 | 70 |
| 99 | `lib/Kernel/Contracts/SchemaInterface.php:1` | `<file>` | 70 | 70 |
| 100 | `lib/Middleware/MiddlewareWiring.php:102` | `MiddlewareWiring::registerErrorMappers` | 70 | 70 |
| 101 | `lib/Db/MagicMapper.php:10324` | `MagicMapper::loadTableColumnCache` | 69 | 69 |
| 102 | `lib/Db/MagicMapper.php:11890` | `MagicMapper::restoreObject` | 69 | 69 |
| 103 | `lib/Service/Exchange/BrokeredKeys.php:1` | `<file>` | 69 | 69 |
| 104 | `lib/Db/SchemaPropertyInheritance.php:1` | `<file>` | 68 | 68 |
| 105 | `lib/Mcp/Db/AgentColumns.php:1` | `<file>` | 68 | 68 |
| 106 | `lib/Service/Lifecycle/TransitionEngine.php:2174` | `TransitionEngine::applyGraphTransition` | 68 | 68 |
| 107 | `lib/Service/Object/SaveObject.php:3923` | `SaveObject::prepareObjectForCreation` | 68 | 68 |
| 108 | `lib/Listener/ListenerRegistrar.php:613` | `,::registerGuardAndConstraintListeners` | 67 | 67 |
| 109 | `lib/Service/Oas/NlGovRuleCatalogue.php:1` | `<file>` | 67 | 67 |
| 110 | `lib/Service/Object/SaveObjects.php:1` | `<file>` | 67 | 67 |
| 111 | `lib/Service/ObjectService.php:1133` | `ObjectService::resolveSchemaRef` | 67 | 67 |
| 112 | `lib/Service/ScheduledReportService.php:1` | `<file>` | 67 | 67 |
| 113 | `lib/Db/EntityRelationMapper.php:1` | `<file>` | 66 | 66 |
| 114 | `lib/Listener/ListenerRegistrar.php:297` | `,::registerTaskAndCaseListeners` | 66 | 66 |
| 115 | `lib/Service/Aggregation/AggregationRunner.php:1` | `<file>` | 66 | 66 |
| 116 | `lib/Service/Case/ZaaktypeCaseSkeletonMapper.php:1` | `<file>` | 66 | 66 |
| 117 | `lib/Db/MagicMapper.php:11177` | `MagicMapper::readableUuidsIn` | 65 | 65 |
| 118 | `lib/Notifications/Db/TimelineEntry.php:1` | `<file>` | 65 | 65 |
| 119 | `lib/Service/ImportService.php:1` | `<file>` | 65 | 65 |
| 120 | `lib/Db/MagicMapper.php:13433` | `MagicMapper::resolveSchemaOwnership` | 64 | 64 |
| 121 | `lib/Listener/ListenerRegistrar.php:225` | `,::registerExtractionAndTriggerListeners` | 64 | 64 |
| 122 | `lib/Mcp/BuiltIn/IntegrationsToolProvider.php:1` | `<file>` | 64 | 64 |
| 123 | `lib/Middleware/MiddlewareWiring.php:180` | `MiddlewareWiring::registerApiSurface` | 64 | 64 |
| 124 | `lib/Db/MagicMapper.php:5109` | `MagicMapper::findInTable` | 63 | 63 |
| 125 | `lib/Notifications/Service/Notification/NotificationAnnotationValidator.php:1` | `<file>` | 63 | 63 |
| 126 | `lib/Service/File/DangerousFileExtensions.php:1` | `<file>` | 63 | 63 |
| 127 | `lib/Service/Lifecycle/TransitionEngine.php:970` | `TransitionEngine::availableActions` | 63 | 63 |
| 128 | `lib/Service/Object/SaveObject/ComputedFieldHandler.php:1` | `<file>` | 63 | 63 |
| 129 | `lib/Service/Object/ValidateObject.php:1` | `<file>` | 63 | 63 |
| 130 | `lib/Command/ExampleSetInstallCommand.php:1` | `<file>` | 62 | 62 |
| 131 | `lib/Controller/ArchivalController.php:1` | `<file>` | 62 | 62 |
| 132 | `lib/Controller/DeletedController.php:1` | `<file>` | 62 | 62 |
| 133 | `lib/Db/MagicMapper.php:6338` | `MagicMapper::crossTableHitIsReadable` | 62 | 62 |
| 134 | `lib/Db/SchemaMapperInterface.php:1` | `<file>` | 62 | 62 |
| 135 | `lib/Service/Hardening/HardeningReportService.php:1` | `<file>` | 62 | 62 |
| 136 | `lib/Controller/FederationController.php:1` | `<file>` | 61 | 61 |
| 137 | `lib/Db/MagicMapper/MagicRbacHandler.php:1` | `<file>` | 61 | 61 |
| 138 | `lib/Db/MagicMapper/MagicRowMetadata.php:1` | `<file>` | 61 | 61 |
| 139 | `lib/Search/Service/Geo/RdCrsTransformer.php:1` | `<file>` | 61 | 61 |
| 140 | `lib/Service/UserMigration/PersonalStateMigrator.php:1` | `<file>` | 61 | 61 |
| 141 | `lib/Controller/ObjectRelationsController.php:1` | `<file>` | 60 | 60 |
| 142 | `lib/Db/MagicMapper.php:4950` | `MagicMapper::dropTable` | 60 | 60 |
| 143 | `lib/Db/MagicMapper.php:6258` | `MagicMapper::resolveCrossTableHit` | 60 | 60 |
| 144 | `lib/Db/MagicMapper/MagicFacetHandler.php:1` | `<file>` | 60 | 60 |
| 145 | `lib/Service/TmloService.php:1` | `<file>` | 60 | 60 |
| 146 | `lib/Controller/BulkController.php:1` | `<file>` | 59 | 59 |
| 147 | `lib/Db/AuditTrail/AuditTrailFieldTypes.php:1` | `<file>` | 59 | 59 |
| 148 | `lib/Db/MagicMapper.php:12707` | `MagicMapper::searchBy` | 59 | 59 |
| 149 | `lib/Notifications/Service/Notification/AnnotationNotificationDispatcher.php:1` | `<file>` | 59 | 59 |
| 150 | `lib/Service/Configuration/ImportHandler.php:1069` | `ImportHandler::updateImportedRegister` | 59 | 59 |
| 151 | `lib/Service/Object/FacetListing.php:1` | `<file>` | 59 | 59 |
| 152 | `lib/Service/Reference/ObjectPreviewFormatter.php:1` | `<file>` | 59 | 59 |
| 153 | `lib/Db/Flow.php:1` | `<file>` | 58 | 58 |
| 154 | `lib/Db/MagicMapper.php:13511` | `MagicMapper::searchObjectsPaginatedMultiSchema` | 58 | 58 |
| 155 | `lib/Service/ObjectService.php:816` | `ObjectService::runAsAnonymous` | 58 | 58 |
| 156 | `lib/Service/ObjectService.php:1013` | `ObjectService::consumePendingSchemaRef` | 58 | 58 |
| 157 | `lib/Service/Task/TaskBuilder.php:1` | `<file>` | 58 | 58 |
| 158 | `lib/Db/MagicMapper.php:7833` | `MagicMapper::fetchCrossTableMatches` | 57 | 57 |
| 159 | `lib/Files/Service/File/DocumentProcessingHandler.php:1` | `<file>` | 57 | 57 |
| 160 | `lib/Mcp/BuiltIn/SchemaDerivedToolProvider.php:1` | `<file>` | 57 | 57 |
| 161 | `lib/Service/Flow/Bpmn/BpmnVocabulary.php:1` | `<file>` | 57 | 57 |
| 162 | `lib/Service/Object/SaveObject.php:3537` | `SaveObject::handleObjectUpdate` | 57 | 57 |
| 163 | `lib/Db/MagicMapper.php:1580` | `MagicMapper::saveObjectsToRegisterSchemaTable` | 56 | 56 |
| 164 | `lib/Db/MagicMapper.php:4275` | `MagicMapper::calculateRegisterSchemaVersion` | 56 | 56 |
| 165 | `lib/Db/MagicMapper.php:7084` | `MagicMapper::deletedItemsAcross` | 56 | 56 |
| 166 | `lib/Service/Anonymisation/PipelineSteps.php:1` | `<file>` | 56 | 56 |
| 167 | `lib/Service/Flow/FlowRunAdvancer.php:114` | `FlowRunAdvancer::advance` | 56 | 56 |
| 168 | `lib/Service/Form/FormFieldRules.php:1` | `<file>` | 56 | 56 |
| 169 | `lib/Service/Lifecycle/TransitionEngine.php:572` | `TransitionEngine::applyToSubject` | 56 | 56 |
| 170 | `lib/Service/Object/RenderObject.php:1` | `<file>` | 56 | 56 |
| 171 | `lib/Db/AbstractObjectMapper.php:1` | `<file>` | 55 | 55 |
| 172 | `lib/Db/AuditTrail.php:1` | `<file>` | 55 | 55 |
| 173 | `lib/Db/MagicMapper.php:3666` | `MagicMapper::createTableForRegisterSchema` | 55 | 55 |
| 174 | `lib/Db/ObjectEntity.php:1863` | `ObjectEntity::mergeTransientRenderFields` | 55 | 55 |
| 175 | `lib/Db/Organisation/OrganisationFieldTypes.php:1` | `<file>` | 55 | 55 |
| 176 | `lib/Db/SchemaMapper/SchemaDeclarationOrder.php:1` | `<file>` | 55 | 55 |
| 177 | `lib/Db/SearchTrailMapper.php:1` | `<file>` | 55 | 55 |
| 178 | `lib/Files/Service/FileSidebarService.php:1` | `<file>` | 55 | 55 |
| 179 | `lib/Service/Flow/FlowNodePreflight.php:1` | `<file>` | 55 | 55 |
| 180 | `lib/Service/Object/SaveObject.php:4437` | `SaveObject::applyClientSelfData` | 55 | 55 |
| 181 | `lib/Controller/AccessLinkController.php:1` | `<file>` | 54 | 54 |
| 182 | `lib/Db/FlowRun.php:1` | `<file>` | 54 | 54 |
| 183 | `lib/Service/ConfigurationService.php:1` | `<file>` | 54 | 54 |
| 184 | `lib/Service/Object/SaveObject.php:5172` | `SaveObject::prepareCascadeData` | 54 | 54 |
| 185 | `lib/Controller/ObjectsController.php:796` | `ObjectsController::crossTableSearch` | 53 | 53 |
| 186 | `lib/Db/BulkJob.php:1` | `<file>` | 53 | 53 |
| 187 | `lib/Db/MagicMapper.php:1984` | `MagicMapper::getSimpleFacetsUnion` | 53 | 53 |
| 188 | `lib/Db/MagicMapper.php:7256` | `MagicMapper::findFolderIdsByOrganisation` | 53 | 53 |
| 189 | `lib/Db/MagicMapper/MagicSearchHandler.php:1309` | `MagicSearchHandler::buildFilteredQuery` | 53 | 53 |
| 190 | `lib/Files/Db/Chunk.php:1` | `<file>` | 53 | 53 |
| 191 | `lib/Service/Merge/MergeService.php:1` | `<file>` | 53 | 53 |
| 192 | `lib/Service/Object/SaveObject.php:3726` | `SaveObject::handleObjectCreation` | 53 | 53 |
| 193 | `lib/Controller/FlowRunController.php:1` | `<file>` | 52 | 52 |
| 194 | `lib/Files/Controller/FileTextController.php:1` | `<file>` | 52 | 52 |
| 195 | `lib/Listener/ListenerRegistrar.php:497` | `,::registerSchemaAndCalculationListeners` | 52 | 52 |
| 196 | `lib/Middleware/Support/MiddlewareReplay.php:1` | `<file>` | 52 | 52 |
| 197 | `lib/Notifications/Service/Notification/NotificationTriggerValidator.php:1` | `<file>` | 52 | 52 |
| 198 | `lib/Repair/SeedCaseFixtures.php:1` | `<file>` | 52 | 52 |
| 199 | `lib/Service/Archival/ArchivalRetentionGuard.php:1` | `<file>` | 52 | 52 |
| 200 | `lib/Service/File/FilePublishingHandler.php:1` | `<file>` | 52 | 52 |
| 201 | `lib/Service/Oas/OasPropertySanitizer.php:1` | `<file>` | 52 | 52 |
| 202 | `lib/Service/Rules/RuleVocabularyTable.php:1` | `<file>` | 52 | 52 |
| 203 | `lib/Capabilities/CapabilityRegistrar.php:42` | `CapabilityRegistrar::register` | 51 | 51 |
| 204 | `lib/Db/Configuration.php:1` | `<file>` | 51 | 51 |
| 205 | `lib/Db/MagicMapper.php:1758` | `MagicMapper::countIn` | 51 | 51 |
| 206 | `lib/Db/MagicMapper.php:1918` | `MagicMapper::getSimpleFacetsFromRegisterSchemaTable` | 51 | 51 |
| 207 | `lib/Db/Schema/SchemaFieldTypes.php:1` | `<file>` | 51 | 51 |
| 208 | `lib/Db/Webhook.php:1` | `<file>` | 51 | 51 |
| 209 | `lib/Files/Controller/Settings/FileSettingsController.php:1` | `<file>` | 51 | 51 |
| 210 | `lib/Listener/ListenerRegistrar.php:1` | `<file>` | 51 | 51 |
| 211 | `lib/Service/AuditHashService.php:1` | `<file>` | 51 | 51 |
| 212 | `lib/Service/Object/PermissionHandler.php:2195` | `PermissionHandler::provenanceFor` | 51 | 51 |
| 213 | `lib/Service/Object/SaveObject/FileInputReader.php:1` | `<file>` | 51 | 51 |
| 214 | `lib/AppInfo/Application.php:1` | `<file>` | 50 | 50 |
| 215 | `lib/Controller/CredentialOauth2Controller.php:1` | `<file>` | 50 | 50 |
| 216 | `lib/Db/MagicMapper.php:9048` | `MagicMapper::deleteAllIn` | 50 | 50 |
| 217 | `lib/Db/MagicMapper.php:9314` | `MagicMapper::lockIn` | 50 | 50 |
| 218 | `lib/Db/MagicMapper.php:12401` | `MagicMapper::getSimpleFacets` | 50 | 50 |
| 219 | `lib/Listener/Registrar/FlowsListenerRegistrar.php:94` | `FlowsListenerRegistrar::registerFileAndDiscoveryListeners` | 50 | 50 |
| 220 | `lib/Mcp/Service/Mcp/McpResourcesService.php:1` | `<file>` | 50 | 50 |
| 221 | `lib/Service/FileService.php:2274` | `FileService::copyAttachedFile` | 50 | 50 |
| 222 | `lib/Service/Integration/LeafDescriptor.php:1` | `<file>` | 50 | 50 |
| 223 | `lib/Service/Object/SaveObject.php:4503` | `SaveObject::bindSelfFolder` | 50 | 50 |
| 224 | `lib/Service/SettingsServiceInterface.php:1` | `<file>` | 50 | 50 |
| 225 | `lib/BackgroundJob/DestructionListRun.php:1` | `<file>` | 49 | 49 |
| 226 | `lib/Command/PruneRetiredSchemasCommand.php:1` | `<file>` | 49 | 49 |
| 227 | `lib/Controller/FlowNodeRunController.php:1` | `<file>` | 49 | 49 |
| 228 | `lib/Controller/SearchTrailController.php:1` | `<file>` | 49 | 49 |
| 229 | `lib/Db/FlowTimer/FlowTimerFieldTypes.php:1` | `<file>` | 49 | 49 |
| 230 | `lib/Db/MagicMapper.php:2619` | `MagicMapper::unionPageInFull` | 49 | 49 |
| 231 | `lib/Search/Service/VectorizationService.php:146` | `VectorizationService::vectorizeBatch` | 49 | 49 |
| 232 | `lib/Service/AuthorizationService.php:340` | `AuthorizationService::authorizeJwt` | 49 | 49 |
| 233 | `lib/Service/ContactMatchingService.php:1` | `<file>` | 49 | 49 |
| 234 | `lib/Service/Integration/Providers/BrpPersonProvider.php:1` | `<file>` | 49 | 49 |
| 235 | `lib/Service/Lifecycle/TransitionEngine.php:1` | `<file>` | 49 | 49 |
| 236 | `lib/Service/Object/CacheHandler.php:1` | `<file>` | 49 | 49 |
| 237 | `lib/Db/EntityRelation.php:1` | `<file>` | 48 | 48 |
| 238 | `lib/Db/MagicMapper.php:6791` | `MagicMapper::fetchMagicRowById` | 48 | 48 |
| 239 | `lib/Db/ObjectEntity/ObjectEntityFieldTypes.php:1` | `<file>` | 48 | 48 |
| 240 | `lib/Db/Schema/ConfigurationEntryRules.php:1` | `<file>` | 48 | 48 |
| 241 | `lib/Listener/ListenerRegistrar.php:441` | `,::registerLifecycleAndFieldRuleListeners` | 48 | 48 |
| 242 | `lib/Listener/ListenerRegistrar.php:557` | `,::registerScoringAndValidationListeners` | 48 | 48 |
| 243 | `lib/Service/Aggregation/AggregationRunner.php:5449` | `AggregationRunner::resolveCrossTarget` | 48 | 48 |
| 244 | `lib/Service/Archival/RecordCategoryWrite.php:77` | `RecordCategoryWrite::set` | 48 | 48 |
| 245 | `lib/Service/MappingService.php:1` | `<file>` | 48 | 48 |
| 246 | `lib/Service/Object/PermissionHandler.php:4251` | `PermissionHandler::derivedGroupsFor` | 48 | 48 |
| 247 | `lib/Controller/CredentialController.php:1` | `<file>` | 47 | 47 |
| 248 | `lib/Db/FlowRunMapperInterface.php:1` | `<file>` | 47 | 47 |
| 249 | `lib/Db/MagicMapper.php:10048` | `MagicMapper::getAllMagicMapperTables` | 47 | 47 |
| 250 | `lib/Db/MagicMapper.php:11505` | `MagicMapper::dispatchCreatedDeferred` | 47 | 47 |
| 251 | `lib/Files/Service/File/ManualEntityService.php:1` | `<file>` | 47 | 47 |
| 252 | `lib/Listener/Registrar/FlowsListenerRegistrar.php:255` | `FlowsListenerRegistrar::registerPageScriptListeners` | 47 | 47 |
| 253 | `lib/Service/Aggregation/AggregationRunner.php:4642` | `AggregationRunner::narrowJoinedFilter` | 47 | 47 |
| 254 | `lib/Service/Flow/IFlowNodeTaxonomy.php:1` | `<file>` | 47 | 47 |
| 255 | `lib/Service/Flow/RegistryStepDispatcher.php:137` | `RegistryStepDispatcher::runNode` | 47 | 47 |
| 256 | `lib/Service/ObjectService.php:6465` | `ObjectService::paginateObjectSource` | 47 | 47 |
| 257 | `lib/Controller/EntityRelationsController.php:1` | `<file>` | 46 | 46 |
| 258 | `lib/Db/MagicMapper.php:6478` | `MagicMapper::loadLiveMagicTables` | 46 | 46 |
| 259 | `lib/Db/MagicMapper.php:12066` | `MagicMapper::ultraFastBulkSaveGroup` | 46 | 46 |
| 260 | `lib/Db/MagicMapper/MagicSearchHandler.php:628` | `MagicSearchHandler::searchTable` | 46 | 46 |
| 261 | `lib/Db/RegisterMapper.php:1` | `<file>` | 46 | 46 |
| 262 | `lib/Db/Source.php:1` | `<file>` | 46 | 46 |
| 263 | `lib/Files/Service/TextExtractionService.php:1` | `<file>` | 46 | 46 |
| 264 | `lib/Repair/SeedDirectoryVirtualSchemas.php:1` | `<file>` | 46 | 46 |
| 265 | `lib/Service/Object/ValidationErrorMessages.php:1` | `<file>` | 46 | 46 |
| 266 | `lib/Service/OrganisationService.php:1` | `<file>` | 46 | 46 |
| 267 | `lib/Service/PropertyRbacHandler.php:947` | `PropertyRbacHandler::checkPropertyAccess` | 46 | 46 |
| 268 | `lib/Controller/ObjectActionsController.php:1` | `<file>` | 45 | 45 |
| 269 | `lib/Db/CaseItem/CaseItemFieldTypes.php:1` | `<file>` | 45 | 45 |
| 270 | `lib/Db/Flow/FlowFieldTypes.php:1` | `<file>` | 45 | 45 |
| 271 | `lib/Db/MagicMapper.php:1648` | `MagicMapper::searchObjectsInRegisterSchemaTable` | 45 | 45 |
| 272 | `lib/Db/MagicMapper.php:3386` | `MagicMapper::searchAcrossMultipleTablesSequential` | 45 | 45 |
| 273 | `lib/Db/MagicMapper.php:6546` | `MagicMapper::locateIdentifierInMagicTables` | 45 | 45 |
| 274 | `lib/Db/MagicMapper/MagicSearchHandler.php:1897` | `MagicSearchHandler::buildWhereClause` | 45 | 45 |
| 275 | `lib/Files/Db/FileMapper.php:1` | `<file>` | 45 | 45 |
| 276 | `lib/Listener/ChangeGateListener.php:1` | `<file>` | 45 | 45 |
| 277 | `lib/Service/Configuration/ImportHandler.php:1300` | `ImportHandler::linkImportedSchemas` | 45 | 45 |
| 278 | `lib/Service/ExampleSet/ExampleSetInstaller.php:1` | `<file>` | 45 | 45 |
| 279 | `lib/Service/File/TiffCodec.php:1` | `<file>` | 45 | 45 |
| 280 | `lib/Service/Flow/FlowScheduleService.php:177` | `FlowScheduleService::fireIfDue` | 45 | 45 |
| 281 | `lib/Service/Lifecycle/TransitionEngine.php:825` | `TransitionEngine::executeProvider` | 45 | 45 |
| 282 | `lib/Controller/DsarCaseController.php:1` | `<file>` | 44 | 44 |
| 283 | `lib/Controller/FlowController.php:1` | `<file>` | 44 | 44 |
| 284 | `lib/Controller/RulesController.php:1` | `<file>` | 44 | 44 |
| 285 | `lib/Controller/Settings/EdepotSettingsController.php:1` | `<file>` | 44 | 44 |
| 286 | `lib/Controller/TasksController.php:1` | `<file>` | 44 | 44 |
| 287 | `lib/Controller/TmloController.php:1` | `<file>` | 44 | 44 |
| 288 | `lib/Db/MagicMapper.php:3585` | `MagicMapper::probeTableExistsInDatabase` | 44 | 44 |
| 289 | `lib/Db/MagicMapper.php:9533` | `MagicMapper::bulkUpsert` | 44 | 44 |
| 290 | `lib/Db/MagicMapper.php:12917` | `MagicMapper::countBy` | 44 | 44 |
| 291 | `lib/Files/Controller/FileExtractionController.php:1` | `<file>` | 44 | 44 |
| 292 | `lib/Files/Service/File/DocumentProcessingHandler.php:390` | `DocumentProcessingHandler::anonymize` | 44 | 44 |
| 293 | `lib/Service/Case/CasePlanTransitions.php:1` | `<file>` | 44 | 44 |
| 294 | `lib/Service/ExampleSet/ExampleSetRecord.php:1` | `<file>` | 44 | 44 |
| 295 | `lib/Service/FileServiceInterface.php:1` | `<file>` | 44 | 44 |
| 296 | `lib/Service/Flow/Nodes/FlowStateNode.php:1` | `<file>` | 44 | 44 |
| 297 | `lib/Service/Object/ExactDecimalSchemaParser.php:45` | `ExactDecimalSchemaParser::getDrafts` | 44 | 44 |
| 298 | `lib/Service/Rbac/PermissionCatalogueInterface.php:1` | `<file>` | 44 | 44 |
| 299 | `lib/Service/SystemOperationContext.php:148` | `SystemOperationContext::assertSystem` | 44 | 44 |
| 300 | `lib/Controller/Trait/HandlesExceptionsTrait.php:1` | `<file>` | 43 | 43 |

## Unit complexity (McCabe)

| # | file:line | unit | measure | lines |
|---|---|---|---|---|
| 1 | `lib/Db/MagicMapper.php:12401` | `MagicMapper::getSimpleFacets` | 24 | 50 |
| 2 | `lib/Db/MagicMapper.php:2619` | `MagicMapper::unionPageInFull` | 23 | 49 |
| 3 | `lib/Service/Flow/FlowSendItem.php:107` | `FlowSendItem::objectReference` | 17 | 29 |
| 4 | `lib/Controller/ArchivalHeldBackController.php:111` | `ArchivalHeldBackController::row` | 16 | 24 |
| 5 | `lib/Service/Rbac/BreakGlassTake.php:121` | `BreakGlassTake::fromContext` | 16 | 24 |
| 6 | `lib/Service/Exchange/EncryptedSetHeader.php:226` | `EncryptedSetHeader::isKnown` | 16 | 17 |
| 7 | `lib/Service/Lifecycle/TransitionEngine.php:970` | `TransitionEngine::availableActions` | 15 | 63 |
| 8 | `lib/Db/MagicMapper.php:10433` | `MagicMapper::primeTableExistenceForPairs` | 15 | 43 |
| 9 | `lib/Service/Configuration/ImportHandler.php:1600` | `ImportHandler::findOwnUnlinkedSchema` | 15 | 28 |
| 10 | `lib/Service/Bag/BagAddressLookup.php:226` | `BagAddressLookup::answer` | 15 | 25 |
| 11 | `lib/Service/Flow/FlowRunSeeds.php:70` | `FlowRunSeeds::seed` | 15 | 25 |
| 12 | `lib/Search/Service/Reporting/ReportSectionSource.php:70` | `ReportSectionSource::__construct` | 15 | 22 |
| 13 | `lib/Service/Anonymisation/EvaluationCorpus.php:127` | `EvaluationCorpus::document` | 15 | 18 |
| 14 | `lib/Db/MagicMapper.php:12540` | `MagicMapper::getFacetableFieldsFromSchemas` | 14 | 36 |
| 15 | `lib/Service/Import/BaseAttachments.php:48` | `BaseAttachments::fromCell` | 14 | 32 |
| 16 | `lib/Service/Party/PartyProfile.php:126` | `PartyProfile::compareProperty` | 14 | 29 |
| 17 | `lib/Service/Bag/BagAddressLookup.php:201` | `BagAddressLookup::matches` | 14 | 17 |
| 18 | `lib/Service/SearchTrailQueryConfig.php:76` | `SearchTrailQueryConfig::paging` | 14 | 15 |
| 19 | `lib/Service/Vectorization/Strategies/ObjectVectorizationStrategy.php:364` | `ObjectVectorizationStrategy::placementMetadata` | 14 | 14 |
| 20 | `lib/Db/MagicMapper.php:6546` | `MagicMapper::locateIdentifierInMagicTables` | 13 | 45 |
| 21 | `lib/Service/Config/Types/FlowShareableConfigType.php:150` | `FlowShareableConfigType::deserialise` | 13 | 34 |
| 22 | `lib/Db/SchemaMapper/NamedConditionCheck.php:85` | `NamedConditionCheck::conditionNodes` | 13 | 32 |
| 23 | `lib/Db/MagicMapper.php:13353` | `MagicMapper::searchWithoutSchema` | 13 | 28 |
| 24 | `lib/Service/Archival/ArchivalRetentionOverview.php:93` | `ArchivalRetentionOverview::legalHolds` | 13 | 28 |
| 25 | `lib/Service/Configuration/SeedReport.php:130` | `SeedReport::failuresFromResult` | 13 | 28 |
| 26 | `lib/Service/Observability/RouteTemplates.php:106` | `RouteTemplates::mapOf` | 13 | 26 |
| 27 | `lib/Service/LogExportFormatter.php:115` | `LogExportFormatter::settingColumns` | 13 | 24 |
| 28 | `lib/Notifications/Service/Notification/NotificationTriggerMatcher.php:304` | `NotificationTriggerMatcher::createdFilterMatches` | 13 | 23 |
| 29 | `lib/Service/Import/AirtableBaseReader.php:169` | `AirtableBaseReader::table` | 13 | 21 |
| 30 | `lib/Service/Rbac/PartyRelationship.php:76` | `PartyRelationship::fromData` | 13 | 17 |
| 31 | `lib/Db/MagicMapper.php:13236` | `MagicMapper::paginatedSearchScope` | 13 | 15 |
| 32 | `lib/Service/Task/TaskInboxService.php:685` | `TaskInboxService::contextRow` | 13 | 15 |
| 33 | `lib/Kernel/Contracts/MailObjectBinding.php:57` | `MailObjectBinding::fromObjectJson` | 13 | 14 |
| 34 | `lib/Service/Configuration/GitHubHandler.php:820` | `GitHubHandler::configurationFileEntry` | 13 | 14 |
| 35 | `lib/Db/MagicMapper.php:5951` | `MagicMapper::findAcross` | 12 | 74 |
| 36 | `lib/Db/MagicMapper.php:13433` | `MagicMapper::resolveSchemaOwnership` | 12 | 64 |
| 37 | `lib/Service/Archival/RecordCategoryWrite.php:77` | `RecordCategoryWrite::set` | 12 | 48 |
| 38 | `lib/Service/FlowLinkService.php:267` | `FlowLinkService::getLinkedOperations` | 12 | 36 |
| 39 | `lib/Search/Db/View.php:507` | `View::hydrate` | 12 | 34 |
| 40 | `lib/Files/Service/TextExtractionService.php:1263` | `TextExtractionService::textToChunks` | 12 | 27 |
| 41 | `lib/Service/Archival/AnonymisationCandidates.php:135` | `AnonymisationCandidates::candidateOf` | 12 | 26 |
| 42 | `lib/Service/Import/AirtableBaseReader.php:200` | `AirtableBaseReader::column` | 12 | 26 |
| 43 | `lib/Service/Rbac/ClearanceResolver.php:59` | `ClearanceResolver::resolve` | 12 | 26 |
| 44 | `lib/Service/ExportService.php:1759` | `ExportService::isRelationProperty` | 12 | 23 |
| 45 | `lib/Files/Service/TextExtractionService.php:1542` | `TextExtractionService::summarizeMetadataPayload` | 12 | 22 |
| 46 | `lib/Service/ObjectAction/ObjectActionElevation.php:204` | `ObjectActionElevation::entryRefusal` | 12 | 22 |
| 47 | `lib/Search/ObjectsProvider.php:1405` | `ObjectsProvider::orderKey` | 12 | 19 |
| 48 | `lib/Service/RegisterService.php:162` | `RegisterService::findAll` | 12 | 18 |
| 49 | `lib/Service/Integration/ActivityFeedMerge.php:203` | `ActivityFeedMerge::normalise` | 12 | 17 |
| 50 | `lib/Service/Notification/NotificationsAnnotationInstaller.php:143` | `NotificationsAnnotationInstaller::persistentHook` | 12 | 17 |
| 51 | `lib/Service/Object/SaveObject/LifecycleSeed.php:88` | `LifecycleSeed::specOf` | 12 | 17 |
| 52 | `lib/Service/RedactionPolicy/DetectionPatternRunner.php:97` | `DetectionPatternRunner::applicable` | 12 | 17 |
| 53 | `lib/Db/MagicMapper/MagicBulkHandler.php:361` | `MagicBulkHandler::displayColumns` | 12 | 16 |
| 54 | `lib/Kernel/Contracts/ListQuery.php:82` | `ListQuery::fromParams` | 12 | 16 |
| 55 | `lib/Service/Schema/PropertyRenameDeclarations.php:175` | `PropertyRenameDeclarations::undeclaredRename` | 12 | 16 |
| 56 | `lib/Service/Configuration/GitLabHandler.php:373` | `GitLabHandler::fileEntry` | 12 | 15 |
| 57 | `lib/Service/Flow/FlowRecipientAddresses.php:441` | `FlowRecipientAddresses::mappedAddressOf` | 12 | 15 |
| 58 | `lib/Middleware/Support/LeanGate.php:148` | `LeanGate::reason` | 12 | 13 |
| 59 | `lib/Service/Configuration/GitHubHandler.php:1698` | `GitHubHandler::stripIssueFields` | 12 | 13 |
| 60 | `lib/Service/RedactionPolicy/TermRule.php:275` | `TermRule::identity` | 12 | 13 |
| 61 | `lib/Service/Settings/ConfigurationSettingsHandler.php:866` | `ConfigurationSettingsHandler::versionInfoOf` | 12 | 11 |
| 62 | `lib/Db/MagicMapper.php:10324` | `MagicMapper::loadTableColumnCache` | 11 | 69 |
| 63 | `lib/Db/MagicMapper.php:2697` | `MagicMapper::unionRowsById` | 11 | 41 |
| 64 | `lib/Db/MagicMapper.php:4508` | `MagicMapper::updateObjectInRegisterSchemaTable` | 11 | 39 |
| 65 | `lib/Service/Lifecycle/TransitionEngine.php:1356` | `TransitionEngine::graphCandidates` | 11 | 39 |
| 66 | `lib/Db/MagicMapper.php:6143` | `MagicMapper::findThroughObjectIndex` | 11 | 38 |
| 67 | `lib/Service/Integration/ActivityFeedService.php:212` | `ActivityFeedService::auditRows` | 11 | 37 |
| 68 | `lib/Service/ConfigurationDeployment/SettingsDomainMap.php:183` | `SettingsDomainMap::project` | 11 | 35 |
| 69 | `lib/Search/Service/GraphQL/SchemaGenerator/RegisterQualifiedNames.php:62` | `RegisterQualifiedNames::entries` | 11 | 34 |
| 70 | `lib/Service/ObjectSource/OrganisationObjectSourceProvider.php:626` | `OrganisationObjectSourceProvider::readOrganisations` | 11 | 34 |
| 71 | `lib/Service/Lifecycle/LifecycleLabelText.php:50` | `LifecycleLabelText::resolve` | 11 | 33 |
| 72 | `lib/Service/Sharing/AccessLinkMintGuard.php:239` | `AccessLinkMintGuard::mayReadEverythingTheViewNames` | 11 | 31 |
| 73 | `lib/BackgroundJob/StateHistoryRebuildJob.php:226` | `StateHistoryRebuildJob::contextFor` | 11 | 29 |
| 74 | `lib/Service/Notification/NotificationTemplateRegistry.php:565` | `NotificationTemplateRegistry::edit` | 11 | 29 |
| 75 | `lib/Db/MagicMapper/DeletionMoment.php:54` | `DeletionMoment::of` | 11 | 28 |
| 76 | `lib/Service/Lifecycle/LifecycleEdgeVerdicts.php:179` | `LifecycleEdgeVerdicts::publishedInput` | 11 | 27 |
| 77 | `lib/Service/ExportService.php:1682` | `ExportService::extractLanguageSlot` | 11 | 26 |
| 78 | `lib/Db/AutomationRecordFilter.php:144` | `AutomationRecordFilter::fromParams` | 11 | 25 |
| 79 | `lib/Kernel/Contracts/CapacityPolicy.php:102` | `CapacityPolicy::fromStored` | 11 | 25 |
| 80 | `lib/Service/Flow/FlowWebhookResponse.php:200` | `FlowWebhookResponse::render` | 11 | 25 |
| 81 | `lib/Service/Configuration/ImportHandler.php:4191` | `ImportHandler::updateListedObject` | 11 | 24 |
| 82 | `lib/Service/Rbac/MandateEvidence.php:248` | `MandateEvidence::provenance` | 11 | 24 |
| 83 | `lib/Service/File/ImageRegion.php:74` | `ImageRegion::fromDetector` | 11 | 23 |
| 84 | `lib/Search/Service/DashboardService.php:158` | `DashboardService::auditTotals` | 11 | 22 |
| 85 | `lib/Service/Lifecycle/LifecycleStateValidator.php:141` | `LifecycleStateValidator::statesShapeErrors` | 11 | 22 |
| 86 | `lib/Service/Rbac/RevealFlusher.php:257` | `RevealFlusher::changedFor` | 11 | 22 |
| 87 | `lib/Db/ConfigurationMapper.php:542` | `ConfigurationMapper::findAll` | 11 | 21 |
| 88 | `lib/Notifications/Service/Notification/RecipientKindAnswer.php:117` | `RecipientKindAnswer::declaration` | 11 | 21 |
| 89 | `lib/Service/Archival/AnonymisationCandidates.php:97` | `AnonymisationCandidates::refusalOf` | 11 | 21 |
| 90 | `lib/Service/Authorization/TokenGrantCeiling.php:65` | `TokenGrantCeiling::refusal` | 11 | 21 |
| 91 | `lib/Service/Settings/ConfigurationSettingsHandler.php:436` | `ConfigurationSettingsHandler::storeSubmittedSections` | 11 | 21 |
| 92 | `lib/Search/Service/Reporting/SpreadsheetReportWriter.php:373` | `SpreadsheetReportWriter::headlineFor` | 11 | 20 |
| 93 | `lib/Service/Anonymisation/RedactionVerdictStore.php:74` | `RedactionVerdictStore::publicForm` | 11 | 20 |
| 94 | `lib/Service/Archival/DestructionService.php:215` | `DestructionService::destroyedOverConflict` | 11 | 20 |
| 95 | `lib/Service/Archival/ArchivalTransferOverview.php:79` | `ArchivalTransferOverview::transferRow` | 11 | 19 |
| 96 | `lib/Service/Object/ContentSearchHandler.php:900` | `ContentSearchHandler::resolveScope` | 11 | 19 |
| 97 | `lib/Service/Task/ApprovalPositionForm.php:75` | `ApprovalPositionForm::declaration` | 11 | 19 |
| 98 | `lib/Service/Anonymisation/DetectorEvaluation.php:169` | `DetectorEvaluation::fromStored` | 11 | 18 |
| 99 | `lib/Service/ExampleSet/ExampleSetFlows.php:444` | `ExampleSetFlows::definition` | 11 | 18 |
| 100 | `lib/Service/Flow/Nodes/TriggerCalendarNode.php:222` | `TriggerCalendarNode::validateConfig` | 11 | 17 |
| 101 | `lib/Service/Rbac/DepartmentMatrixPersonValues.php:139` | `DepartmentMatrixPersonValues::valuesFor` | 11 | 17 |
| 102 | `lib/Controller/ObjectsController.php:2028` | `ObjectsController::totalFromShortPage` | 11 | 16 |
| 103 | `lib/Db/Flow/FlowJson.php:69` | `FlowJson::defaults` | 11 | 16 |
| 104 | `lib/Service/Flow/Nodes/LinkObjectNode.php:252` | `LinkObjectNode::validateConfig` | 11 | 16 |
| 105 | `lib/Service/Gdpr/ProcessingAnnotationReader.php:87` | `ProcessingAnnotationReader::subjectIdFields` | 11 | 16 |
| 106 | `lib/Service/Object/SaveObject/RelationPropertyShape.php:72` | `RelationPropertyShape::targetSchemaId` | 11 | 16 |
| 107 | `lib/Db/MagicMapper/TokenCeiling.php:114` | `TokenCeiling::refuses` | 11 | 15 |
| 108 | `lib/Service/Import/Provenance.php:130` | `Provenance::fromArray` | 11 | 15 |
| 109 | `lib/Db/Source/SourceJson.php:123` | `SourceJson::harvest` | 11 | 14 |
| 110 | `lib/Files/Service/Integration/AttachTargetSearch.php:274` | `AttachTargetSearch::identity` | 11 | 14 |
| 111 | `lib/Notifications/Service/Notification/ScheduledMessageStore.php:280` | `ScheduledMessageStore::rowOf` | 11 | 14 |
| 112 | `lib/Service/Lifecycle/StateConditionEvaluator.php:306` | `StateConditionEvaluator::declarationOf` | 11 | 14 |
| 113 | `lib/Listener/StateEntryFreezeListener.php:130` | `StateEntryFreezeListener::stateFreezes` | 11 | 13 |
| 114 | `lib/Service/Integration/Providers/FlowProvider.php:150` | `FlowProvider::operationFields` | 11 | 11 |
| 115 | `lib/Service/Organisation/ObjectGraphTransfer.php:424` | `ObjectGraphTransfer::checkWalk` | 11 | 11 |
| 116 | `lib/Files/Controller/FilesController.php:1931` | `FilesController::uploadAt` | 11 | 9 |
| 117 | `lib/Db/MagicMapper.php:2414` | `MagicMapper::runUnionBatch` | 10 | 74 |
| 118 | `lib/Db/MagicMapper.php:11631` | `MagicMapper::updateChange` | 10 | 74 |
| 119 | `lib/Db/MagicMapper.php:11177` | `MagicMapper::readableUuidsIn` | 10 | 65 |
| 120 | `lib/Db/MagicMapper.php:7833` | `MagicMapper::fetchCrossTableMatches` | 10 | 57 |
| 121 | `lib/Service/ExportService.php:1351` | `ExportService::resolveUuidNameMap` | 10 | 41 |
| 122 | `lib/Db/MagicMapper.php:3318` | `MagicMapper::convertUnionRowToObjectEntity` | 10 | 39 |
| 123 | `lib/Service/GraphQL/GraphQLResolver.php:151` | `GraphQLResolver::resolveList` | 10 | 38 |
| 124 | `lib/Db/MagicMapper.php:10499` | `MagicMapper::pairsWithRows` | 10 | 36 |
| 125 | `lib/Controller/ObjectsController.php:3568` | `ObjectsController::shownObject` | 10 | 34 |
| 126 | `lib/Db/MagicMapper.php:3225` | `MagicMapper::collectAllPropertyColumns` | 10 | 33 |
| 127 | `lib/Db/SchemaMapper/ArchivalDeclarationRefusals.php:189` | `ArchivalDeclarationRefusals::checkAnonymisationProfile` | 10 | 33 |
| 128 | `lib/Calendar/VeventComponents.php:132` | `VeventComponents::toComponent` | 10 | 31 |
| 129 | `lib/Db/ObjectIndexBackfill.php:76` | `ObjectIndexBackfill::run` | 10 | 31 |
| 130 | `lib/Service/Configuration/ImportHandler.php:1361` | `ImportHandler::importMapping` | 10 | 31 |
| 131 | `lib/Controller/AuditQueryController.php:206` | `AuditQueryController::buildCsvFromAuditEntries` | 10 | 30 |
| 132 | `lib/Controller/ExportKeysController.php:177` | `ExportKeysController::guarded` | 10 | 29 |
| 133 | `lib/Db/MagicMapper.php:5340` | `MagicMapper::rowForIdentifier` | 10 | 29 |
| 134 | `lib/Files/Service/Integration/AttachTargetFilter.php:226` | `AttachTargetFilter::searchResults` | 10 | 29 |
| 135 | `lib/Search/SearchProviderIdentities.php:191` | `SearchProviderIdentities::claimsFrom` | 10 | 29 |
| 136 | `lib/Service/Dmn/DecisionTableValidator.php:120` | `DecisionTableValidator::validateColumns` | 10 | 29 |
| 137 | `lib/Service/ExampleSet/ExampleSetTaskCalendar.php:80` | `ExampleSetTaskCalendar::ensureFor` | 10 | 29 |
| 138 | `lib/Notifications/Service/Notification/ScheduledMessageStore.php:149` | `ScheduledMessageStore::insert` | 10 | 27 |
| 139 | `lib/Search/Service/Quality/DuplicateDetectionService.php:682` | `DuplicateDetectionService::textScores` | 10 | 27 |
| 140 | `lib/Service/Configuration/ImportHandler.php:2618` | `ImportHandler::importFromJson` | 10 | 27 |
| 141 | `lib/Service/GraphQL/AdminQueryExport.php:139` | `AdminQueryExport::firstList` | 10 | 27 |
| 142 | `lib/BackgroundJob/SyncConfigurationsJob.php:415` | `SyncConfigurationsJob::refuseElevation` | 10 | 26 |
| 143 | `lib/Service/IdentifierMatch/IdentifierMatchService.php:308` | `IdentifierMatchService::pageOf` | 10 | 26 |
| 144 | `lib/Service/Integration/ActivityFeedCriteria.php:44` | `ActivityFeedCriteria::fromQuery` | 10 | 26 |
| 145 | `lib/Controller/ObjectsController.php:1576` | `ObjectsController::crossTableTargets` | 10 | 25 |
| 146 | `lib/Service/Object/ReferentialIntegrityService.php:494` | `ReferentialIntegrityService::cascadePropertyTable` | 10 | 25 |
| 147 | `lib/Service/Relation/AffectedSet.php:272` | `AffectedSet::adjacency` | 10 | 25 |
| 148 | `lib/Service/Task/TaskListDirectory.php:107` | `TaskListDirectory::writableListOf` | 10 | 25 |
| 149 | `lib/Db/MagicMapper.php:7689` | `MagicMapper::listCrossTableScanTables` | 10 | 24 |
| 150 | `lib/Service/File/FileBatchHandler.php:252` | `FileBatchHandler::depublicationDate` | 10 | 24 |
| 151 | `lib/Service/Object/UniqueFieldScope.php:104` | `UniqueFieldScope::writeOrganisation` | 10 | 24 |
| 152 | `lib/Service/RetentionService.php:504` | `RetentionService::followSourceDate` | 10 | 24 |
| 153 | `lib/AppHost/Observability/MetricDescriptor.php:338` | `MetricDescriptor::validateZeroLabels` | 10 | 23 |
| 154 | `lib/Db/MagicMapper.php:10675` | `MagicMapper::readCatalogueColumns` | 10 | 22 |
| 155 | `lib/Search/Service/Reporting/ReportTemplateGenerator.php:142` | `ReportTemplateGenerator::assertSection` | 10 | 22 |
| 156 | `lib/Service/Aggregation/AggregationRunner.php:4140` | `AggregationRunner::mergeNativeMetricGroups` | 10 | 22 |
| 157 | `lib/Service/View/ViewObjectQuery.php:61` | `ViewObjectQuery::forView` | 10 | 22 |
| 158 | `lib/Service/File/OcrWords.php:86` | `OcrWords::box` | 10 | 21 |
| 159 | `lib/Service/Flow/PinnedStepOutput.php:58` | `PinnedStepOutput::itemsOf` | 10 | 21 |
| 160 | `lib/Service/Object/FacetWeekNumbering.php:100` | `FacetWeekNumbering::sharedCalendar` | 10 | 21 |
| 161 | `lib/Service/Rbac/SettingsChangeAuditor.php:160` | `SettingsChangeAuditor::changeOf` | 10 | 21 |
| 162 | `lib/Calendar/VeventSearchShape.php:119` | `VeventSearchShape::instant` | 10 | 20 |
| 163 | `lib/BackgroundJob/TaskSubstitutionJob.php:174` | `TaskSubstitutionJob::arguments` | 10 | 19 |
| 164 | `lib/Service/Config/GitHubApiBase.php:90` | `GitHubApiBase::normalise` | 10 | 19 |
| 165 | `lib/Service/Export/ExportValueRenderer.php:170` | `ExportValueRenderer::enumLabel` | 10 | 19 |
| 166 | `lib/Service/Import/BaseViewNames.php:47` | `BaseViewNames::of` | 10 | 19 |
| 167 | `lib/Service/Import/RefusedRowNumbers.php:67` | `RefusedRowNumbers::rowOf` | 10 | 19 |
| 168 | `lib/Service/Rbac/ReadRuleTenancy.php:76` | `ReadRuleTenancy::readsPublicUnconditionally` | 10 | 19 |
| 169 | `lib/Service/Archival/ArchivalDecisionResolver.php:665` | `ArchivalDecisionResolver::resolveBasis` | 10 | 18 |
| 170 | `lib/Service/Bag/BagBulkLoader.php:455` | `BagBulkLoader::uuidAndData` | 10 | 18 |
| 171 | `lib/Service/Flow/FlowCalendarIndex.php:81` | `FlowCalendarIndex::triggers` | 10 | 18 |
| 172 | `lib/Service/Flow/FlowDryRunService.php:218` | `FlowDryRunService::steps` | 10 | 18 |
| 173 | `lib/Service/Flow/Nodes/TaskConfigCommon.php:158` | `TaskConfigCommon::subjectAnchor` | 10 | 18 |
| 174 | `lib/Service/Integration/Providers/ActivityProvider.php:236` | `ActivityProvider::leafRow` | 10 | 18 |
| 175 | `lib/Service/Reference/ReferenceCardDeclaration.php:80` | `ReferenceCardDeclaration::of` | 10 | 18 |
| 176 | `lib/Controller/Support/ObjectRelationsPurposeScope.php:126` | `ObjectRelationsPurposeScope::refusedIn` | 10 | 17 |
| 177 | `lib/Middleware/Support/ApiPathAliases.php:178` | `ApiPathAliases::withVersionedAliases` | 10 | 17 |
| 178 | `lib/Service/AvgComplianceService.php:340` | `AvgComplianceService::configHasAttribution` | 10 | 17 |
| 179 | `lib/Service/ConfigurationDeployment/ConfigurationSeedService.php:268` | `ConfigurationSeedService::addressOf` | 10 | 17 |
| 180 | `lib/Service/Flow/FlowStepRetry.php:92` | `FlowStepRetry::for` | 10 | 17 |
| 181 | `lib/Service/Handoff/HandoffMappingEvaluator.php:163` | `HandoffMappingEvaluator::carryReference` | 10 | 17 |
| 182 | `lib/Service/History/StateHistoryRebuild.php:175` | `StateHistoryRebuild::moveOf` | 10 | 17 |
| 183 | `lib/Service/Oas/OasExtendedTypes.php:82` | `OasExtendedTypes::referenceFor` | 10 | 17 |
| 184 | `lib/AppHost/Service/PublicPageResolver.php:222` | `PublicPageResolver::publicRouteOf` | 10 | 16 |
| 185 | `lib/Calendar/DeclaredDateCalendars.php:267` | `DeclaredDateCalendars::withinTimerange` | 10 | 16 |
| 186 | `lib/Controller/ConfigurationController.php:1376` | `ConfigurationController::importPlan` | 10 | 16 |
| 187 | `lib/Service/Configuration/GitHubHandler.php:1007` | `GitHubHandler::getRepositoryInfo` | 10 | 16 |
| 188 | `lib/Service/Quality/QualityAuditEvaluator.php:89` | `QualityAuditEvaluator::definitionFaults` | 10 | 16 |
| 189 | `lib/Service/Reference/ObjectPreviewFormatter.php:728` | `ObjectPreviewFormatter::extractTitle` | 10 | 16 |
| 190 | `lib/Service/UserMigration/PersonalStateReader.php:247` | `PersonalStateReader::timelineEntries` | 10 | 16 |
| 191 | `lib/Mcp/Listener/ContextChatSubmissionListener.php:531` | `ContextChatSubmissionListener::resolveTitle` | 10 | 15 |
| 192 | `lib/Service/Form/FormUploadTokenFiles.php:99` | `FormUploadTokenFiles::recordOf` | 10 | 15 |
| 193 | `lib/Service/RedactionPolicy/DetectionPolicy.php:308` | `DetectionPolicy::isCovered` | 10 | 15 |
| 194 | `lib/Controller/Support/MagicMappedTable.php:53` | `MagicMappedTable::isMapped` | 10 | 14 |
| 195 | `lib/Service/ExampleSet/ExampleSetStore.php:912` | `ExampleSetStore::idOf` | 10 | 14 |
| 196 | `lib/Service/Survey/SurveyExportShaper.php:151` | `SurveyExportShaper::answerColumns` | 10 | 14 |
| 197 | `lib/Files/Service/File/Pdf/PdfTextReplacer.php:558` | `PdfTextReplacer::replaceStatsContext` | 10 | 13 |
| 198 | `lib/Service/Form/JourneyRepeatingCommit.php:499` | `JourneyRepeatingCommit::targetOf` | 10 | 13 |
| 199 | `lib/Service/Integration/Providers/OpenProjectProvider.php:278` | `OpenProjectProvider::normalizeRow` | 10 | 13 |
| 200 | `lib/Controller/Support/RelationUrlStamper.php:127` | `RelationUrlStamper::identityOf` | 10 | 12 |
| 201 | `lib/Search/Service/ViewService.php:646` | `ViewService::isFileOrImageProperty` | 10 | 12 |
| 202 | `lib/Service/Configuration/SeedReport.php:166` | `SeedReport::countsFromResult` | 10 | 12 |
| 203 | `lib/Service/Flow/Timer/FlowTimerFactory.php:284` | `FlowTimerFactory::applyProvenance` | 10 | 12 |
| 204 | `lib/Controller/Support/ObjectRequestParams.php:60` | `ObjectRequestParams::listing` | 10 | 11 |
| 205 | `lib/Service/Integration/Providers/XwikiProvider.php:348` | `XwikiProvider::pageIdentity` | 10 | 11 |
| 206 | `lib/Mcp/Service/Chat/ContextRetrievalHandler.php:171` | `ContextRetrievalHandler::searchSettings` | 10 | 10 |
| 207 | `lib/Db/MagicMapper.php:1984` | `MagicMapper::getSimpleFacetsUnion` | 9 | 53 |
| 208 | `lib/Db/MagicMapper.php:6739` | `MagicMapper::probeTableForIdentifier` | 9 | 40 |
| 209 | `lib/Collaboration/ObjectMembership.php:169` | `ObjectMembership::change` | 9 | 38 |
| 210 | `lib/Service/Flow/Nodes/CodeNode.php:273` | `CodeNode::execute` | 9 | 38 |
| 211 | `lib/Controller/FederationController.php:1015` | `FederationController::resolveAcceptedShare` | 9 | 35 |
| 212 | `lib/Db/MagicMapper.php:8399` | `MagicMapper::updateTakenIdentifier` | 9 | 35 |
| 213 | `lib/Controller/ObjectsController.php:3708` | `ObjectsController::grantedOnThisRecord` | 9 | 34 |
| 214 | `lib/Service/Export/XmlObjectWriter.php:178` | `XmlObjectWriter::writeValue` | 9 | 34 |
| 215 | `lib/Service/Form/AllErrorsObjectSchema.php:62` | `AllErrorsObjectSchema::doValidate` | 9 | 34 |
| 216 | `lib/Service/Rbac/UndeclaredPropertyConditions.php:80` | `UndeclaredPropertyConditions::refuses` | 9 | 34 |
| 217 | `lib/Controller/ObjectsController.php:396` | `ObjectsController::deletedRefusal` | 9 | 33 |
| 218 | `lib/Service/Object/SaveObject/MetadataHydrationHandler.php:694` | `MetadataHydrationHandler::objectName` | 9 | 33 |
| 219 | `lib/Db/MagicMapper.php:8833` | `MagicMapper::softDeleteItem` | 9 | 32 |
| 220 | `lib/Repair/AdoptRegistersOfAMissingOrganisation.php:93` | `AdoptRegistersOfAMissingOrganisation::run` | 9 | 32 |
| 221 | `lib/Service/Import/BaseExportDocuments.php:50` | `BaseExportDocuments::read` | 9 | 32 |
| 222 | `lib/Capabilities/SearchScopesCapability.php:176` | `SearchScopesCapability::availableScopes` | 9 | 31 |
| 223 | `lib/Service/Configuration/ImportHandler.php:3438` | `ImportHandler::importFlowComponents` | 9 | 31 |
| 224 | `lib/Capabilities/PlatformCapability.php:149` | `PlatformCapability::appBlocks` | 9 | 30 |
| 225 | `lib/Files/Db/ChunkRelationCarryOver.php:68` | `ChunkRelationCarryOver::carry` | 9 | 30 |
| 226 | `lib/Notification/FlowSubjectRenderer.php:53` | `FlowSubjectRenderer::render` | 9 | 30 |
| 227 | `lib/Search/Service/Quality/ObjectTextSimilarity.php:87` | `ObjectTextSimilarity::signaturesOf` | 9 | 30 |
| 228 | `lib/Kernel/Compat/ImplementationForm.php:86` | `ImplementationForm::firstParameterAccepts` | 9 | 29 |
| 229 | `lib/Service/ExampleSet/ExampleSetDraft.php:54` | `ExampleSetDraft::split` | 9 | 29 |
| 230 | `lib/Service/ExportService.php:1516` | `ExportService::schemaColumns` | 9 | 29 |
| 231 | `lib/Service/Party/PartyRecipients.php:109` | `PartyRecipients::recipientOf` | 9 | 29 |
| 232 | `lib/Service/Schemas/GeneratedIdentifierDeclaration.php:176` | `GeneratedIdentifierDeclaration::fromAnnotation` | 9 | 29 |
| 233 | `lib/Service/Sync/HarvestHttpClient.php:158` | `HarvestHttpClient::attempt` | 9 | 29 |
| 234 | `lib/Mcp/Listener/ContextChatSubmissionListener.php:261` | `ContextChatSubmissionListener::deferEvent` | 9 | 28 |
| 235 | `lib/Notification/ObservabilitySubjectRenderer.php:59` | `ObservabilitySubjectRenderer::render` | 9 | 28 |
| 236 | `lib/Db/Schema/PreviewUrlTemplate.php:71` | `PreviewUrlTemplate::validated` | 9 | 27 |
| 237 | `lib/Files/Service/RiskLevelService.php:139` | `RiskLevelService::computeRiskLevel` | 9 | 27 |
| 238 | `lib/Service/Mail/MailThreadService.php:95` | `MailThreadService::readableSiblings` | 9 | 27 |
| 239 | `lib/Service/Anonymisation/PersonRegisterRun.php:119` | `PersonRegisterRun::apply` | 9 | 26 |
| 240 | `lib/Service/Confidentiality/ConfidentialityReadGate.php:142` | `ConfidentialityReadGate::refuses` | 9 | 26 |
| 241 | `lib/Service/ExampleSet/ExampleSetAdminService.php:264` | `ExampleSetAdminService::perform` | 9 | 26 |
| 242 | `lib/Service/Flow/FlowNodeDeclarations.php:200` | `FlowNodeDeclarations::assertErrorBranchLeadsSomewhere` | 9 | 26 |
| 243 | `lib/Db/MagicMapper.php:2157` | `MagicMapper::countAcrossMultipleTables` | 9 | 25 |
| 244 | `lib/Service/Flow/Timer/FlowTimerFactory.php:316` | `FlowTimerFactory::applyCalendarScope` | 9 | 25 |
| 245 | `lib/Service/Operations/ReindexSelection.php:196` | `ReindexSelection::fromArray` | 9 | 25 |
| 246 | `lib/Service/Schemas/RetentionAnnotationValidator.php:57` | `RetentionAnnotationValidator::validate` | 9 | 25 |
| 247 | `lib/Controller/TaskListsController.php:107` | `TaskListsController::create` | 9 | 24 |
| 248 | `lib/Db/MagicMapper/DeferredEventSnapshots.php:194` | `DeferredEventSnapshots::objectOf` | 9 | 24 |
| 249 | `lib/Service/Anonymisation/DetectorVersionHistory.php:111` | `DetectorVersionHistory::all` | 9 | 24 |
| 250 | `lib/Service/ExampleSet/ExampleSetAppointments.php:510` | `ExampleSetAppointments::publicRefusal` | 9 | 24 |
| 251 | `lib/Service/Flow/FlowEdgeConditions.php:58` | `FlowEdgeConditions::findings` | 9 | 24 |
| 252 | `lib/Service/Lifecycle/LifecycleEdgeList.php:59` | `LifecycleEdgeList::read` | 9 | 24 |
| 253 | `lib/Service/Vectorization/Strategies/ObjectVectorizationStrategy.php:411` | `ObjectVectorizationStrategy::extractFirstStringField` | 9 | 23 |
| 254 | `lib/Db/MagicMapper.php:12192` | `MagicMapper::ultraFastBulkSaveSingleSchema` | 9 | 22 |
| 255 | `lib/Db/MagicMapper/JsonArrayContainment.php:68` | `JsonArrayContainment::json` | 9 | 22 |
| 256 | `lib/Files/Controller/ObjectFolderController.php:377` | `ObjectFolderController::uploadedFiles` | 9 | 22 |
| 257 | `lib/Files/Service/File/Pdf/PdfInfoText.php:135` | `PdfInfoText::escapeAt` | 9 | 22 |
| 258 | `lib/Search/Service/Reporting/HtmlReportWriter.php:204` | `=::renderBody` | 9 | 22 |
| 259 | `lib/Service/Archival/ArchivalContainment.php:85` | `ArchivalContainment::partsIn` | 9 | 22 |
| 260 | `lib/Service/Deletion/DeletionWindowService.php:212` | `DeletionWindowService::windowOf` | 9 | 22 |
| 261 | `lib/Service/Oas/OasByKeyPaths.php:98` | `OasByKeyPaths::byKey` | 9 | 22 |
| 262 | `lib/Service/Rbac/ViewShareResolver.php:426` | `ViewShareResolver::readableShare` | 9 | 22 |
| 263 | `lib/Service/Schemas/PortalPropertyPolicy.php:154` | `PortalPropertyPolicy::refusedChanges` | 9 | 22 |
| 264 | `lib/Service/Sharing/LinkJourneyGuard.php:141` | `LinkJourneyGuard::fitRefusal` | 9 | 22 |
| 265 | `lib/Db/MagicMapper/MagicBulkHandler.php:241` | `MagicBulkHandler::identityColumns` | 9 | 21 |
| 266 | `lib/Notifications/Service/Notification/RuleMessageRenderer.php:210` | `RuleMessageRenderer::catalogueText` | 9 | 21 |
| 267 | `lib/Service/Connection/ConnectionReportKind.php:90` | `ConnectionReportKind::options` | 9 | 21 |
| 268 | `lib/Service/Dmn/DecisionTableStore.php:212` | `DecisionTableStore::lookup` | 9 | 21 |
| 269 | `lib/Service/Flow/Nodes/WaitNode.php:291` | `WaitNode::rendered` | 9 | 21 |
| 270 | `lib/Service/Integration/Providers/ExternalRegisterProvider.php:195` | `ExternalRegisterProvider::list` | 9 | 21 |
| 271 | `lib/Service/Object/SaveObjects/BulkObjectQuota.php:120` | `BulkObjectQuota::scopeOf` | 9 | 21 |
| 272 | `lib/Service/Rbac/McpScope.php:138` | `McpScope::offeredActions` | 9 | 21 |
| 273 | `lib/Service/Relation/AffectedSet.php:148` | `AffectedSet::partitionEdges` | 9 | 21 |
| 274 | `lib/Service/Schemas/SemanticReferenceDeclaration.php:90` | `SemanticReferenceDeclaration::assert` | 9 | 21 |
| 275 | `lib/Controller/ActionRightsController.php:142` | `ActionRightsController::validMap` | 9 | 20 |
| 276 | `lib/Db/MagicMapper.php:3275` | `MagicMapper::unionTextColumns` | 9 | 20 |
| 277 | `lib/Db/MagicMapper/TokenCeiling.php:77` | `TokenCeiling::predicate` | 9 | 20 |
| 278 | `lib/Dto/DeepLinkRegistration.php:119` | `DeepLinkRegistration::resolveFileUrl` | 9 | 20 |
| 279 | `lib/Service/ContactLinkRoleOccupants.php:77` | `ContactLinkRoleOccupants::occupiedRole` | 9 | 20 |
| 280 | `lib/Service/Interaction/UnreadCountCalculator.php:270` | `UnreadCountCalculator::toMoment` | 9 | 20 |
| 281 | `lib/Service/Object/FacetEntry.php:123` | `FacetEntry::build` | 9 | 20 |
| 282 | `lib/Service/Object/InverseRelationPreload.php:237` | `InverseRelationPreload::extractInverseConfig` | 9 | 20 |
| 283 | `lib/Service/Object/SystemOwnedProperties.php:78` | `SystemOwnedProperties::violations` | 9 | 20 |
| 284 | `lib/Service/Rbac/PersonalTokenGrantStore.php:172` | `PersonalTokenGrantStore::issuedRecord` | 9 | 20 |
| 285 | `lib/Db/Schema/PropertySourceConfigShape.php:73` | `PropertySourceConfigShape::shapedProperty` | 9 | 19 |
| 286 | `lib/Middleware/ErrorMessageTranslationMiddleware.php:491` | `ErrorMessageTranslationMiddleware::withRebuiltSummary` | 9 | 19 |
| 287 | `lib/Service/ActivityFilterService.php:439` | `ActivityFilterService::normaliseRow` | 9 | 19 |
| 288 | `lib/Service/Authorization/GrantableRightsIndex.php:319` | `GrantableRightsIndex::dialectVerbs` | 9 | 19 |
| 289 | `lib/Service/ExternalLink/ExternalLinkResolver.php:128` | `ExternalLinkResolver::resolveOne` | 9 | 19 |
| 290 | `lib/Service/Flow/FlowEmailAnnouncer.php:95` | `FlowEmailAnnouncer::event` | 9 | 19 |
| 291 | `lib/Service/Flow/Nodes/ObjectWriteNode.php:638` | `ObjectWriteNode::writtenUuids` | 9 | 19 |
| 292 | `lib/Service/Flow/Nodes/RouterNode.php:251` | `RouterNode::outputFor` | 9 | 19 |
| 293 | `lib/Service/Lifecycle/LifecycleEdgesOptionsCheck.php:123` | `LifecycleEdgesOptionsCheck::wrongKinds` | 9 | 19 |
| 294 | `lib/Service/Object/SaveObject/ClassificationFloorGuard.php:93` | `ClassificationFloorGuard::floorValue` | 9 | 19 |
| 295 | `lib/Service/Schemas/RegisterModelService.php:214` | `RegisterModelService::declaredEdge` | 9 | 19 |
| 296 | `lib/Service/Search/ContentSnippetFinder.php:151` | `ContentSnippetFinder::copiesOf` | 9 | 19 |
| 297 | `lib/AppHost/Scheduling/ScheduleReleaseReader.php:81` | `ScheduleReleaseReader::releaseOf` | 9 | 18 |
| 298 | `lib/Db/SchemaMapper/SchemaListAnswerCache.php:102` | `SchemaListAnswerCache::key` | 9 | 18 |
| 299 | `lib/Files/Service/File/EmlRedactor.php:171` | `EmlRedactor::headers` | 9 | 18 |
| 300 | `lib/Listener/ApprovalChainGateListener.php:328` | `ApprovalChainGateListener::resolveTierPositions` | 9 | 18 |

## Unit interfacing (parameters)

| # | file:line | unit | measure | lines |
|---|---|---|---|---|
| 1 | `lib/Db/MagicMapper/MagicSearchHandler.php:458` | `MagicSearchHandler::__construct` | 14 | 21 |
| 2 | `lib/Service/Object/RenderObject.php:2297` | `RenderObject::renderEntity` | 12 | 19 |
| 3 | `lib/Service/File/FolderManagementHandler.php:104` | `FolderManagementHandler::__construct` | 12 | 15 |
| 4 | `lib/Service/File/ImageRedactionService.php:88` | `ImageRedactionService::__construct` | 11 | 14 |
| 5 | `lib/Service/FileService.php:1492` | `FileService::addFile` | 10 | 30 |
| 6 | `lib/Mcp/Attribute/McpTool.php:130` | `McpTool::__construct` | 10 | 13 |
| 7 | `lib/Db/SchemaMapper.php:2141` | `SchemaMapper::findAll` | 8 | 16 |
| 8 | `lib/Service/ExportService.php:206` | `ExportService::__construct` | 8 | 16 |
| 9 | `lib/Service/Credential/CredentialBrokerService.php:222` | `CredentialBrokerService::request` | 7 | 24 |
| 10 | `lib/Db/SchemaMapper.php:2004` | `SchemaMapper::findBySlug` | 7 | 19 |
| 11 | `lib/Service/RegisterService.php:162` | `RegisterService::findAll` | 7 | 18 |
| 12 | `lib/Service/Object/RenderObject.php:5678` | `RenderObject::renderEntities` | 7 | 15 |
| 13 | `lib/Db/MagicMapper.php:13130` | `MagicMapper::searchObjectsPaginated` | 7 | 12 |
| 14 | `lib/Service/Export/ExportAuditRecorder.php:90` | `ExportAuditRecorder::recordCompleted` | 7 | 12 |
| 15 | `lib/Controller/Support/ObjectSharingControllerServices.php:52` | `ObjectSharingControllerServices::__construct` | 7 | 10 |
| 16 | `lib/Controller/Support/SourcesDomain.php:52` | `SourcesDomain::__construct` | 7 | 10 |
| 17 | `lib/Dto/DeepLinkRegistration.php:66` | `DeepLinkRegistration::__construct` | 7 | 10 |
| 18 | `lib/Service/Credential/CredentialOutbound.php:49` | `CredentialOutbound::__construct` | 7 | 10 |
| 19 | `lib/Event/AppWebhookEvents.php:121` | `AppWebhookEvents::declare` | 6 | 30 |
| 20 | `lib/Service/Configuration/ImportHandler.php:2618` | `ImportHandler::importFromJson` | 6 | 27 |
| 21 | `lib/Event/ObjectEventSubscription.php:252` | `ObjectEventSubscription::subscribe` | 6 | 26 |
| 22 | `lib/Db/MagicMapper/MagicSearchHandler.php:1273` | `MagicSearchHandler::applyAccessControlToQuery` | 6 | 22 |
| 23 | `lib/Notifications/Db/TimelineEntryMapper.php:131` | `TimelineEntryMapper::findForObject` | 6 | 22 |
| 24 | `lib/Service/FileService.php:1582` | `FileService::saveFile` | 6 | 22 |
| 25 | `lib/Service/FileService.php:1968` | `FileService::anonymizeDocument` | 6 | 22 |
| 26 | `lib/Db/ConfigurationMapper.php:542` | `ConfigurationMapper::findAll` | 6 | 21 |
| 27 | `lib/Service/AuthorizationService.php:120` | `AuthorizationService::__construct` | 6 | 17 |
| 28 | `lib/Service/SettingsService.php:280` | `SettingsService::__construct` | 6 | 17 |
| 29 | `lib/Controller/TablesController.php:100` | `TablesController::__construct` | 6 | 16 |
| 30 | `lib/Db/MagicMapper.php:10807` | `MagicMapper::find` | 6 | 16 |
| 31 | `lib/Service/Config/FederatedConfigService.php:383` | `FederatedConfigService::publish` | 6 | 16 |
| 32 | `lib/Service/Object/FacetHandler.php:112` | `FacetHandler::__construct` | 6 | 15 |
| 33 | `lib/Notifications/Service/Notification/AnnotationNotificationDispatcher.php:175` | `AnnotationNotificationDispatcher::__construct` | 6 | 14 |
| 34 | `lib/Service/ConfigurationService.php:407` | `ConfigurationService::importFromJson` | 6 | 14 |
| 35 | `lib/Service/SemanticProviderCatalogue.php:91` | `SemanticProviderCatalogue::__construct` | 6 | 14 |
| 36 | `lib/BackgroundJob/SyncConfigurationsJob.php:96` | `SyncConfigurationsJob::__construct` | 6 | 13 |
| 37 | `lib/Controller/CaseController.php:208` | `CaseController::create` | 6 | 13 |
| 38 | `lib/Db/MagicMapper.php:12683` | `MagicMapper::searchObjects` | 6 | 13 |
| 39 | `lib/Service/TaskService.php:125` | `TaskService::__construct` | 6 | 13 |
| 40 | `lib/BackgroundJob/SearchIndexSyncJob.php:91` | `SearchIndexSyncJob::__construct` | 6 | 12 |
| 41 | `lib/Db/AuditTrailMapper.php:3788` | `createAuditTrailEntry` | 6 | 12 |
| 42 | `lib/Db/MagicMapper.php:5080` | `MagicMapper::findInRegisterSchemaTable` | 6 | 12 |
| 43 | `lib/Db/MagicMapper.php:9291` | `MagicMapper::lockObjectEntity` | 6 | 12 |
| 44 | `lib/Notifications/Service/Notification/RuleFiring.php:155` | `RuleFiring::__construct` | 6 | 12 |
| 45 | `lib/Service/Anonymisation/BackendInfo.php:68` | `BackendInfo::__construct` | 6 | 12 |
| 46 | `lib/Service/Edepot/MdtoXmlGenerator.php:164` | `MdtoXmlGenerator::__construct` | 6 | 12 |
| 47 | `lib/Service/Handoff/HandoffService.php:294` | `HandoffService::execute` | 6 | 12 |
| 48 | `lib/BackgroundJob/PublishedDigestVerifyJob.php:72` | `PublishedDigestVerifyJob::__construct` | 6 | 11 |
| 49 | `lib/Controller/InboundMessageController.php:62` | `InboundMessageController::__construct` | 6 | 11 |
| 50 | `lib/Db/MagicMapper/TableStructureSync.php:57` | `TableStructureSync::__construct` | 6 | 11 |
| 51 | `lib/Service/Export/ExportAuditRecorder.php:117` | `ExportAuditRecorder::recordRefused` | 6 | 11 |
| 52 | `lib/Service/Flow/Nodes/WriteFileNode.php:106` | `WriteFileNode::__construct` | 6 | 11 |
| 53 | `lib/BackgroundJob/ActorForwardedJob.php:76` | `ActorForwardedJob::__construct` | 6 | 10 |
| 54 | `lib/Calendar/ObjectDateCalendarScope.php:47` | `ObjectDateCalendarScope::__construct` | 6 | 10 |
| 55 | `lib/Controller/ArchivalHeldBackController.php:63` | `ArchivalHeldBackController::__construct` | 6 | 10 |
| 56 | `lib/Controller/BreakGlassController.php:68` | `BreakGlassController::__construct` | 6 | 10 |
| 57 | `lib/Controller/JourneyRunController.php:76` | `JourneyRunController::__construct` | 6 | 10 |
| 58 | `lib/Controller/ObjectExportController.php:90` | `ObjectExportController::__construct` | 6 | 10 |
| 59 | `lib/Controller/RecordPdfController.php:80` | `RecordPdfController::__construct` | 6 | 10 |
| 60 | `lib/Db/MagicMapper.php:12896` | `MagicMapper::countSearchObjects` | 6 | 10 |
| 61 | `lib/Event/FolderAccessDeniedEvent.php:46` | `FolderAccessDeniedEvent::__construct` | 6 | 10 |
| 62 | `lib/Event/ObjectNoteAddedEvent.php:51` | `ObjectNoteAddedEvent::__construct` | 6 | 10 |
| 63 | `lib/Exception/OrganisationFromPropertyException.php:73` | `OrganisationFromPropertyException::__construct` | 6 | 10 |
| 64 | `lib/Files/Service/Integration/AttachTargetSearch.php:69` | `AttachTargetSearch::__construct` | 6 | 10 |
| 65 | `lib/Listener/FlowNodeRegistrationListener.php:61` | `FlowNodeRegistrationListener::__construct` | 6 | 10 |
| 66 | `lib/Listener/PlatformShareRoutingListener.php:117` | `PlatformShareRoutingListener::__construct` | 6 | 10 |
| 67 | `lib/Notifications/Service/Timeline/TimelineEntryService.php:89` | `TimelineEntryService::__construct` | 6 | 10 |
| 68 | `lib/Service/Configuration/GitHubHandler.php:110` | `GitHubHandler::__construct` | 6 | 10 |
| 69 | `lib/Service/ConfigurationDeployment/ConfigurationDraftService.php:81` | `ConfigurationDraftService::__construct` | 6 | 10 |
| 70 | `lib/Service/File/RegisterFilesShare.php:81` | `RegisterFilesShare::__construct` | 6 | 10 |
| 71 | `lib/Service/Organisation/PromotionService.php:130` | `PromotionService::__construct` | 6 | 10 |
| 72 | `lib/AppHost/Observability/MetricDescriptor.php:83` | `MetricDescriptor::__construct` | 6 | 9 |
| 73 | `lib/Calendar/DeclaredDateCalendars.php:94` | `DeclaredDateCalendars::__construct` | 6 | 9 |
| 74 | `lib/Contract/ObjectFindOptions.php:48` | `ObjectFindOptions::__construct` | 6 | 9 |
| 75 | `lib/Contract/ObjectSaveOptions.php:52` | `ObjectSaveOptions::__construct` | 6 | 9 |
| 76 | `lib/Controller/Support/AccessLinkDomain.php:51` | `AccessLinkDomain::__construct` | 6 | 9 |
| 77 | `lib/Controller/Support/FederationControllerServices.php:50` | `FederationControllerServices::__construct` | 6 | 9 |
| 78 | `lib/Controller/Support/ImportPreviewDomain.php:51` | `ImportPreviewDomain::__construct` | 6 | 9 |
| 79 | `lib/Controller/Support/PermissionsAuditMatrix.php:50` | `PermissionsAuditMatrix::__construct` | 6 | 9 |
| 80 | `lib/Controller/Support/TransferControllerServices.php:50` | `TransferControllerServices::__construct` | 6 | 9 |
| 81 | `lib/Db/Flow/FlowSelection.php:44` | `FlowSelection::__construct` | 6 | 9 |
| 82 | `lib/Db/MagicMapper/MagicTableHandler.php:79` | `MagicTableHandler::__construct` | 6 | 9 |
| 83 | `lib/Files/Controller/Support/FileTextDomain.php:50` | `FileTextDomain::__construct` | 6 | 9 |
| 84 | `lib/Files/Service/File/PdfDocumentSanitizer.php:63` | `PdfDocumentSanitizer::__construct` | 6 | 9 |
| 85 | `lib/Files/Service/ProvidedTextRequest.php:46` | `ProvidedTextRequest::__construct` | 6 | 9 |
| 86 | `lib/Files/Service/Sharing/AccessLinkReaderSources.php:51` | `AccessLinkReaderSources::__construct` | 6 | 9 |
| 87 | `lib/Kernel/Contracts/Value/DestructionQuery.php:60` | `DestructionQuery::__construct` | 6 | 9 |
| 88 | `lib/Kernel/Contracts/Value/GitHubIssueSelection.php:40` | `GitHubIssueSelection::__construct` | 6 | 9 |
| 89 | `lib/Kernel/Contracts/Value/NoteDraft.php:53` | `NoteDraft::__construct` | 6 | 9 |
| 90 | `lib/Notifications/Controller/Support/NotesControllerServices.php:50` | `NotesControllerServices::__construct` | 6 | 9 |
| 91 | `lib/Notifications/Service/Notification/RuleAudience.php:48` | `RuleAudience::__construct` | 6 | 9 |
| 92 | `lib/Search/FlowTasksProvider.php:91` | `FlowTasksProvider::__construct` | 6 | 9 |
| 93 | `lib/Search/Service/ViewService.php:78` | `ViewService::__construct` | 6 | 9 |
| 94 | `lib/Service/AuditHashService.php:280` | `AuditHashService::__construct` | 6 | 9 |
| 95 | `lib/Service/Confidentiality/ConfidentialityRule.php:63` | `ConfidentialityRule::__construct` | 6 | 9 |
| 96 | `lib/Service/Config/RepoFilesPublish.php:54` | `RepoFilesPublish::__construct` | 6 | 9 |
| 97 | `lib/Service/Credential/DeclaredProviderDecisions.php:99` | `DeclaredProviderDecisions::__construct` | 6 | 9 |
| 98 | `lib/Service/Credential/VaultBacklogMigrator.php:79` | `VaultBacklogMigrator::__construct` | 6 | 9 |
| 99 | `lib/Service/Deletion/DestructionServices.php:61` | `DestructionServices::__construct` | 6 | 9 |
| 100 | `lib/Service/ExampleSet/ExampleSetAdminRuntime.php:54` | `ExampleSetAdminRuntime::__construct` | 6 | 9 |
| 101 | `lib/Service/Export/Odt/OdtHouseStyle.php:61` | `OdtHouseStyle::__construct` | 6 | 9 |
| 102 | `lib/Service/File/DocumentAnonymization.php:48` | `DocumentAnonymization::__construct` | 6 | 9 |
| 103 | `lib/Service/File/ImageRegion.php:52` | `ImageRegion::__construct` | 6 | 9 |
| 104 | `lib/Service/File/MalwareScanGate.php:60` | `MalwareScanGate::__construct` | 6 | 9 |
| 105 | `lib/Service/Flow/CodeRun.php:46` | `CodeRun::__construct` | 6 | 9 |
| 106 | `lib/Service/Flow/FlowCalendarService.php:94` | `FlowCalendarService::__construct` | 6 | 9 |
| 107 | `lib/Service/Flow/FlowRunMigrationService.php:98` | `FlowRunMigrationService::__construct` | 6 | 9 |
| 108 | `lib/Service/Form/JourneyStepCommit.php:41` | `JourneyStepCommit::__construct` | 6 | 9 |
| 109 | `lib/Service/Import/BaseImportPass.php:60` | `BaseImportPass::__construct` | 6 | 9 |
| 110 | `lib/Service/Import/InstanceSetLoader.php:68` | `InstanceSetLoader::__construct` | 6 | 9 |
| 111 | `lib/Service/Import/InstanceSetSerialiser.php:100` | `InstanceSetSerialiser::__construct` | 6 | 9 |
| 112 | `lib/Service/Import/RecordImport/RecordImportRequest.php:45` | `RecordImportRequest::__construct` | 6 | 9 |
| 113 | `lib/Service/Mcp/McpAgentScopeServices.php:51` | `McpAgentScopeServices::__construct` | 6 | 9 |
| 114 | `lib/Service/Merge/ReferenceMove.php:45` | `ReferenceMove::__construct` | 6 | 9 |
| 115 | `lib/Service/Object/DeletionOptions.php:52` | `DeletionOptions::__construct` | 6 | 9 |
| 116 | `lib/Service/Object/ObjectFindRequest.php:44` | `ObjectFindRequest::__construct` | 6 | 9 |
| 117 | `lib/Service/Operations/ReindexSelectionService.php:81` | `ReindexSelectionService::__construct` | 6 | 9 |
| 118 | `lib/Service/Query/RelatedRowFilter.php:78` | `RelatedRowFilter::__construct` | 6 | 9 |
| 119 | `lib/Service/Rbac/PartyRelationship.php:52` | `PartyRelationship::__construct` | 6 | 9 |
| 120 | `lib/Service/Resilience/CircuitBreaker.php:78` | `CircuitBreaker::__construct` | 6 | 9 |
| 121 | `lib/Service/RetentionService.php:113` | `RetentionService::__construct` | 6 | 9 |
| 122 | `lib/Service/SchemaDeletionStores.php:53` | `SchemaDeletionStores::__construct` | 6 | 9 |
| 123 | `lib/Service/Search/ContentSnippetFinder.php:68` | `ContentSnippetFinder::__construct` | 6 | 9 |
| 124 | `lib/Service/Search/ContentSnippetSource.php:42` | `ContentSnippetSource::__construct` | 6 | 9 |
| 125 | `lib/Service/ShippedBaseline/ShippedConfigurationGuard.php:112` | `ShippedConfigurationGuard::__construct` | 6 | 9 |
| 126 | `lib/Service/Survey/SurveyAnswering.php:81` | `SurveyAnswering::__construct` | 6 | 9 |
| 127 | `lib/Service/Survey/SurveyInvitationRequest.php:42` | `SurveyInvitationRequest::__construct` | 6 | 9 |
| 128 | `lib/Service/Task/TaskSeeds.php:60` | `TaskSeeds::__construct` | 6 | 9 |
| 129 | `lib/Service/Case/CasePlanService.php:234` | `CasePlanService::ensureItems` | 6 | 6 |
| 130 | `lib/Service/Connection/ConnectionHealthReportBuilder.php:585` | `ConnectionHealthReportBuilder::attentionRow` | 6 | 3 |
| 131 | `lib/Service/Lifecycle/TransitionEngine.php:192` | `TransitionEngine::__construct` | 5 | 32 |
| 132 | `lib/Service/Integration/LeafDescriptor.php:247` | `LeafDescriptor::__construct` | 5 | 29 |
| 133 | `lib/Service/Aggregation/AggregationRunner.php:265` | `AggregationRunner::__construct` | 5 | 26 |
| 134 | `lib/Service/Integration/Providers/MessageDispatchProvider.php:245` | `MessageDispatchProvider::dispatch` | 5 | 25 |
| 135 | `lib/Service/Credential/OutsideVaultConnection.php:59` | `OutsideVaultConnection::__construct` | 5 | 24 |
| 136 | `lib/Mcp/Db/AgentMapper.php:299` | `AgentMapper::findAll` | 5 | 23 |
| 137 | `lib/Calendar/ObjectDateCalendar.php:136` | `ObjectDateCalendar::search` | 5 | 21 |
| 138 | `lib/Service/Handoff/HandoffService.php:341` | `HandoffService::executeAsApp` | 5 | 21 |
| 139 | `lib/Service/Rbac/TokenGrantRenewals.php:63` | `TokenGrantRenewals::after` | 5 | 20 |
| 140 | `lib/Db/MagicMapper.php:10911` | `MagicMapper::findAcrossAllSources` | 5 | 19 |
| 141 | `lib/Files/Service/File/SanitizationReport.php:145` | `SanitizationReport::__construct` | 5 | 19 |
| 142 | `lib/Search/Service/GraphQL/GraphQLService.php:117` | `GraphQLService::executeBounded` | 5 | 19 |
| 143 | `lib/Service/OasService.php:404` | `OasService::__construct` | 5 | 19 |
| 144 | `lib/Service/Archival/DestructionReviewService.php:239` | `DestructionReviewService::recordAnswer` | 5 | 18 |
| 145 | `lib/Db/AuditTrailMapper.php:700` | `findAll` | 5 | 17 |
| 146 | `lib/Service/Bag/BagAddressLookup.php:201` | `BagAddressLookup::matches` | 5 | 17 |
| 147 | `lib/Service/Export/RecordPdfRows.php:67` | `RecordPdfRows::table` | 5 | 17 |
| 148 | `lib/Service/Rbac/MandateEvidence.php:100` | `MandateEvidence::evidence` | 5 | 17 |
| 149 | `lib/Calendar/RegisterCalendar.php:170` | `RegisterCalendar::search` | 5 | 16 |
| 150 | `lib/Service/Config/FederatedConfigService.php:1093` | `FederatedConfigService::fetchBundle` | 5 | 16 |
| 151 | `lib/Service/Flow/FlowItems.php:116` | `FlowItems::item` | 5 | 16 |
| 152 | `lib/Service/Sharing/ObjectAccessLinks.php:111` | `ObjectAccessLinks::recordObjectUse` | 5 | 16 |
| 153 | `lib/Event/ObjectEventSubscription.php:203` | `ObjectEventSubscription::register` | 5 | 15 |
| 154 | `lib/Service/Merge/MergeService.php:218` | `MergeService::__construct` | 5 | 15 |
| 155 | `lib/Service/SearchTrailService.php:120` | `SearchTrailService::__construct` | 5 | 15 |
| 156 | `lib/Controller/ScopesController.php:116` | `ScopesController::__construct` | 5 | 14 |
| 157 | `lib/Controller/Support/DraftVersionRead.php:82` | `DraftVersionRead::of` | 5 | 14 |
| 158 | `lib/Db/MagicMapper.php:7059` | `MagicMapper::findDeletedPageAcrossAllMagicTables` | 5 | 14 |
| 159 | `lib/Service/Config/FederatedConfigService.php:1135` | `FederatedConfigService::fetchPackage` | 5 | 14 |
| 160 | `lib/Service/Form/AllErrorsSchemaParser.php:70` | `AllErrorsSchemaParser::parseSchemaKeywords` | 5 | 14 |
| 161 | `lib/Db/MultiTenancyTrait.php:108` | `MultiTenancyTrait::applyOrganisationFilter` | 5 | 13 |
| 162 | `lib/Service/Sharing/AccessLinkTerms.php:79` | `AccessLinkTerms::__construct` | 5 | 13 |
| 163 | `lib/Db/MagicMapper.php:12045` | `MagicMapper::ultraFastBulkSave` | 5 | 12 |
| 164 | `lib/Db/WebhookMapper.php:140` | `WebhookMapper::__construct` | 5 | 12 |
| 165 | `lib/Files/Controller/FilesController.php:2986` | `FilesController::restoreVersion` | 5 | 12 |
| 166 | `lib/BackgroundJob/SharerAccessSweepJob.php:65` | `SharerAccessSweepJob::__construct` | 5 | 11 |
| 167 | `lib/Controller/ChunkedUploadController.php:112` | `ChunkedUploadController::part` | 5 | 11 |
| 168 | `lib/Controller/TaskController.php:917` | `=>::complete` | 5 | 11 |
| 169 | `lib/Db/MagicMapper.php:8123` | `MagicMapper::insertObjectEntity` | 5 | 11 |
| 170 | `lib/Db/MagicMapper.php:8628` | `MagicMapper::deleteObjectEntity` | 5 | 11 |
| 171 | `lib/Service/Flow/Nodes/TagObjectNode.php:109` | `TagObjectNode::__construct` | 5 | 11 |
| 172 | `lib/Service/TalkLinkService.php:113` | `TalkLinkService::__construct` | 5 | 11 |
| 173 | `lib/BackgroundJob/InstanceSetRunner.php:51` | `InstanceSetRunner::__construct` | 5 | 10 |
| 174 | `lib/Db/AuditRecording/AuditTrailRecorder.php:226` | `AuditTrailRecorder::recordExport` | 5 | 10 |
| 175 | `lib/Db/MagicMapper.php:7009` | `MagicMapper::findDeletedAcrossAllMagicTables` | 5 | 10 |
| 176 | `lib/Db/MagicMapper.php:9469` | `MagicMapper::unlockObjectEntity` | 5 | 10 |
| 177 | `lib/Db/MagicMapper.php:9869` | `MagicMapper::findByRelationBatchInSchema` | 5 | 10 |
| 178 | `lib/Event/CustomScopeEvaluatedEvent.php:56` | `CustomScopeEvaluatedEvent::__construct` | 5 | 10 |
| 179 | `lib/Event/CustomScopeEvaluatingEvent.php:73` | `CustomScopeEvaluatingEvent::__construct` | 5 | 10 |
| 180 | `lib/Files/Service/File/OfficeSessionService.php:286` | `OfficeSessionService::officePageUrl` | 5 | 10 |
| 181 | `lib/Search/Controller/WooReportController.php:77` | `WooReportController::__construct` | 5 | 10 |
| 182 | `lib/Search/Service/ViewPresentationService.php:78` | `ViewPresentationService::__construct` | 5 | 10 |
| 183 | `lib/Service/ApiCaller/ApiCallRecorder.php:118` | `ApiCallRecorder::__construct` | 5 | 10 |
| 184 | `lib/Service/Object/SaveObject/FilePropertyHandler.php:190` | `FilePropertyHandler::__construct` | 5 | 10 |
| 185 | `lib/Service/RedactionPolicy/AlwaysMatchOverride.php:75` | `AlwaysMatchOverride::refusal` | 5 | 10 |
| 186 | `lib/AppHost/Controller/GenericDashboardController.php:73` | `GenericDashboardController::__construct` | 5 | 9 |
| 187 | `lib/AppHost/Controller/GenericMetricsController.php:76` | `GenericMetricsController::__construct` | 5 | 9 |
| 188 | `lib/BackgroundJob/ContextChatSubmissionJob.php:72` | `ContextChatSubmissionJob::__construct` | 5 | 9 |
| 189 | `lib/BackgroundJob/DeferredObjectEventJob.php:70` | `DeferredObjectEventJob::__construct` | 5 | 9 |
| 190 | `lib/BackgroundJob/RelatedRetentionRecalculationJob.php:64` | `RelatedRetentionRecalculationJob::__construct` | 5 | 9 |
| 191 | `lib/BackgroundJob/TaskSubstitutionJob.php:79` | `TaskSubstitutionJob::__construct` | 5 | 9 |
| 192 | `lib/Controller/ArchivalOverviewController.php:60` | `ArchivalOverviewController::__construct` | 5 | 9 |
| 193 | `lib/Controller/ExportRunsController.php:75` | `ExportRunsController::__construct` | 5 | 9 |
| 194 | `lib/Controller/FileEntityRelationsController.php:54` | `FileEntityRelationsController::__construct` | 5 | 9 |
| 195 | `lib/Controller/FlowProgressController.php:75` | `FlowProgressController::__construct` | 5 | 9 |
| 196 | `lib/Controller/HardeningBarController.php:57` | `HardeningBarController::__construct` | 5 | 9 |
| 197 | `lib/Controller/HardeningHeldGrantController.php:64` | `HardeningHeldGrantController::__construct` | 5 | 9 |
| 198 | `lib/Controller/NamesController.php:70` | `NamesController::__construct` | 5 | 9 |
| 199 | `lib/Controller/ObjectsSharedWithMeController.php:66` | `ObjectsSharedWithMeController::__construct` | 5 | 9 |
| 200 | `lib/Controller/QualityAuditController.php:78` | `QualityAuditController::__construct` | 5 | 9 |
| 201 | `lib/Controller/RedactionCustodyController.php:55` | `RedactionCustodyController::__construct` | 5 | 9 |
| 202 | `lib/Controller/SchemaChangeFollowersController.php:57` | `SchemaChangeFollowersController::__construct` | 5 | 9 |
| 203 | `lib/Controller/Support/ObjectReadBatch.php:75` | `ObjectReadBatch::__construct` | 5 | 9 |
| 204 | `lib/Controller/SurveyResultsController.php:57` | `SurveyResultsController::__construct` | 5 | 9 |
| 205 | `lib/Controller/TaskListsController.php:55` | `TaskListsController::__construct` | 5 | 9 |
| 206 | `lib/Db/EntityRelationMapper.php:134` | `EntityRelationMapper::__construct` | 5 | 9 |
| 207 | `lib/Db/MagicMapper.php:11101` | `MagicMapper::markSeen` | 5 | 9 |
| 208 | `lib/Db/MagicMapper/MagicTableIndexer.php:100` | `MagicTableIndexer::__construct` | 5 | 9 |
| 209 | `lib/Event/ActionEvaluatedEvent.php:66` | `ActionEvaluatedEvent::__construct` | 5 | 9 |
| 210 | `lib/Event/DecisionChangeRequestedEvent.php:73` | `DecisionChangeRequestedEvent::__construct` | 5 | 9 |
| 211 | `lib/Event/RegistrySubscriptionRequestedEvent.php:53` | `RegistrySubscriptionRequestedEvent::__construct` | 5 | 9 |
| 212 | `lib/Exception/ObjectExistsException.php:87` | `ObjectExistsException::__construct` | 5 | 9 |
| 213 | `lib/Exception/RuleRefusedException.php:47` | `RuleRefusedException::__construct` | 5 | 9 |
| 214 | `lib/Exception/SchemaNotInRegisterException.php:86` | `SchemaNotInRegisterException::__construct` | 5 | 9 |
| 215 | `lib/Files/Controller/ObjectFilesArchiveController.php:70` | `ObjectFilesArchiveController::__construct` | 5 | 9 |
| 216 | `lib/Files/Service/File/AnonymisedEmlAttachment.php:53` | `AnonymisedEmlAttachment::__construct` | 5 | 9 |
| 217 | `lib/Notifications/Service/Notification/NcNotificationSender.php:60` | `NcNotificationSender::__construct` | 5 | 9 |
| 218 | `lib/Notifications/Service/Notification/TalkSender.php:61` | `TalkSender::__construct` | 5 | 9 |
| 219 | `lib/Service/ConfigurationDeployment/SettingsDraftGate.php:85` | `SettingsDraftGate::__construct` | 5 | 9 |
| 220 | `lib/Service/EmailLinkReconciler.php:73` | `EmailLinkReconciler::__construct` | 5 | 9 |
| 221 | `lib/Service/Flow/Timer/TermQuery.php:51` | `TermQuery::__construct` | 5 | 9 |
| 222 | `lib/Service/Gdpr/Subject/SubjectDeclaredFieldIndex.php:73` | `SubjectDeclaredFieldIndex::__construct` | 5 | 9 |
| 223 | `lib/Service/Lifecycle/LifecycleOffEdgeMove.php:64` | `LifecycleOffEdgeMove::__construct` | 5 | 9 |
| 224 | `lib/Service/Organisation/PromotionPackageReader.php:60` | `PromotionPackageReader::__construct` | 5 | 9 |
| 225 | `lib/Service/ProcessingLogService.php:113` | `ProcessingLogService::__construct` | 5 | 9 |
| 226 | `lib/AppHost/Observability/MetricSample.php:68` | `MetricSample::single` | 5 | 8 |
| 227 | `lib/AppHost/Observability/MetricsEngine.php:51` | `MetricsEngine::__construct` | 5 | 8 |
| 228 | `lib/AppHost/Scheduling/CompiledScheduleFlow.php:49` | `CompiledScheduleFlow::__construct` | 5 | 8 |
| 229 | `lib/BackgroundJob/Support/ActorForwardingServices.php:48` | `ActorForwardingServices::__construct` | 5 | 8 |
| 230 | `lib/BackgroundJob/Support/ArchivalRetentionSources.php:48` | `ArchivalRetentionSources::__construct` | 5 | 8 |
| 231 | `lib/Capabilities/IntegrationsCapabilityServices.php:51` | `IntegrationsCapabilityServices::__construct` | 5 | 8 |
| 232 | `lib/Collaboration/ObjectMembership.php:120` | `ObjectMembership::__construct` | 5 | 8 |
| 233 | `lib/Collaboration/ObjectResourceProvider.php:82` | `ObjectResourceProvider::__construct` | 5 | 8 |
| 234 | `lib/Contract/ObjectDeletion.php:57` | `ObjectDeletion::__construct` | 5 | 8 |
| 235 | `lib/Contract/RegisterSlugResolution.php:73` | `RegisterSlugResolution::__construct` | 5 | 8 |
| 236 | `lib/Controller/Support/ArchivalDecisions.php:48` | `ArchivalDecisions::__construct` | 5 | 8 |
| 237 | `lib/Controller/Support/AuditTrailLog.php:48` | `AuditTrailLog::__construct` | 5 | 8 |
| 238 | `lib/Controller/Support/CalendarEventsControllerServices.php:48` | `CalendarEventsControllerServices::__construct` | 5 | 8 |
| 239 | `lib/Controller/Support/CredentialVault.php:48` | `CredentialVault::__construct` | 5 | 8 |
| 240 | `lib/Controller/Support/DeletedStore.php:48` | `DeletedStore::__construct` | 5 | 8 |
| 241 | `lib/Controller/Support/FederatedConfigControllerServices.php:47` | `FederatedConfigControllerServices::__construct` | 5 | 8 |
| 242 | `lib/Controller/Support/HeldGrantApplier.php:52` | `HeldGrantApplier::__construct` | 5 | 8 |
| 243 | `lib/Controller/Support/OrganisationDomain.php:51` | `OrganisationDomain::__construct` | 5 | 8 |
| 244 | `lib/Controller/Support/RegistersControllerServices.php:42` | `RegistersControllerServices::__construct` | 5 | 8 |
| 245 | `lib/Controller/Support/SchemaMigrationDomain.php:48` | `SchemaMigrationDomain::__construct` | 5 | 8 |
| 246 | `lib/Db/ApiCallKey.php:82` | `ApiCallKey::__construct` | 5 | 8 |
| 247 | `lib/Db/MagicMapper/MagicUnionBatch.php:41` | `MagicUnionBatch::__construct` | 5 | 8 |
| 248 | `lib/Db/MagicMapper/ObjectFieldFilter.php:41` | `ObjectFieldFilter::__construct` | 5 | 8 |
| 249 | `lib/Db/MagicMapper/RawObjectFieldFilter.php:42` | `RawObjectFieldFilter::__construct` | 5 | 8 |
| 250 | `lib/Db/SchemaMapper/SchemaMapperServices.php:54` | `SchemaMapperServices::__construct` | 5 | 8 |
| 251 | `lib/Db/TaskInboxAnchor.php:62` | `TaskInboxAnchor::__construct` | 5 | 8 |
| 252 | `lib/Db/TaskInboxFilter.php:45` | `TaskInboxFilter::__construct` | 5 | 8 |
| 253 | `lib/Event/PermissionVerb.php:49` | `PermissionVerb::__construct` | 5 | 8 |
| 254 | `lib/Files/Controller/Support/FileSettingsControllerServices.php:48` | `FileSettingsControllerServices::__construct` | 5 | 8 |
| 255 | `lib/Files/Controller/Support/FileSidebarControllerServices.php:42` | `FileSidebarControllerServices::__construct` | 5 | 8 |
| 256 | `lib/Files/Controller/Support/FileStore.php:48` | `FileStore::__construct` | 5 | 8 |
| 257 | `lib/Files/Service/File/ManualEntityRecording.php:47` | `ManualEntityRecording::__construct` | 5 | 8 |
| 258 | `lib/Files/Service/File/PlaceholderLookup.php:43` | `PlaceholderLookup::__construct` | 5 | 8 |
| 259 | `lib/Files/Service/File/SanitizationHiddenCounts.php:46` | `SanitizationHiddenCounts::__construct` | 5 | 8 |
| 260 | `lib/Files/Service/TextExtraction/AnalyzeCall.php:42` | `AnalyzeCall::__construct` | 5 | 8 |
| 261 | `lib/Files/Service/TextExtraction/ArchiveTextExtractor.php:97` | `ArchiveTextExtractor::__construct` | 5 | 8 |
| 262 | `lib/Files/Service/TextExtraction/TextExtractionReaders.php:38` | `TextExtractionReaders::__construct` | 5 | 8 |
| 263 | `lib/Files/Service/TextExtraction/TextExtractionStorage.php:46` | `TextExtractionStorage::__construct` | 5 | 8 |
| 264 | `lib/Kernel/Contracts/Core/ObjectAuditEntry.php:42` | `ObjectAuditEntry::__construct` | 5 | 8 |
| 265 | `lib/Kernel/Contracts/KeywordChunkSearch.php:48` | `KeywordChunkSearch::__construct` | 5 | 8 |
| 266 | `lib/Kernel/Contracts/ListQuery.php:59` | `ListQuery::__construct` | 5 | 8 |
| 267 | `lib/Kernel/Contracts/StructurePreservation.php:112` | `StructurePreservation::__construct` | 5 | 8 |
| 268 | `lib/Kernel/Contracts/Value/DocumentAnonymisationOptions.php:44` | `DocumentAnonymisationOptions::__construct` | 5 | 8 |
| 269 | `lib/Kernel/Contracts/Value/NewConversation.php:46` | `NewConversation::__construct` | 5 | 8 |
| 270 | `lib/Kernel/Contracts/Value/WordReplacementRequest.php:52` | `WordReplacementRequest::__construct` | 5 | 8 |
| 271 | `lib/Listener/ConsentEnvelopeOnSaveListener.php:80` | `ConsentEnvelopeOnSaveListener::__construct` | 5 | 8 |
| 272 | `lib/Listener/FlowNodes/TriggerFlowNodes.php:53` | `TriggerFlowNodes::__construct` | 5 | 8 |
| 273 | `lib/Listener/GeneratedIdentifierListener.php:87` | `GeneratedIdentifierListener::__construct` | 5 | 8 |
| 274 | `lib/Listener/ObjectChangeListener.php:95` | `ObjectChangeListener::__construct` | 5 | 8 |
| 275 | `lib/Mcp/BuiltIn/SchemasToolProvider.php:67` | `SchemasToolProvider::__construct` | 5 | 8 |
| 276 | `lib/Mcp/Listener/ContextChatSubmissionServices.php:51` | `ContextChatSubmissionServices::__construct` | 5 | 8 |
| 277 | `lib/Mcp/Tool/ObjectsTool.php:201` | `ObjectsTool::searchObjects` | 5 | 8 |
| 278 | `lib/Middleware/RequestMetricsMiddleware.php:65` | `RequestMetricsMiddleware::__construct` | 5 | 8 |
| 279 | `lib/Notifications/Service/Notification/DeliveryLedger.php:46` | `DeliveryLedger::__construct` | 5 | 8 |
| 280 | `lib/Notifications/Service/Notification/EmailSender.php:69` | `EmailSender::__construct` | 5 | 8 |
| 281 | `lib/Notifications/Service/Notification/MessageChannels.php:43` | `MessageChannels::__construct` | 5 | 8 |
| 282 | `lib/Notifications/Service/Notification/MessageRendering.php:48` | `MessageRendering::__construct` | 5 | 8 |
| 283 | `lib/Notifications/Service/Notification/NoteTriggerContext.php:75` | `NoteTriggerContext::__construct` | 5 | 8 |
| 284 | `lib/Notifications/Service/Notification/NotificationPreferenceService.php:194` | `NotificationPreferenceService::__construct` | 5 | 8 |
| 285 | `lib/Notifications/Service/Notification/ReferrerRecipients.php:79` | `ReferrerRecipients::__construct` | 5 | 8 |
| 286 | `lib/Notifications/Service/Notification/RuleMessageRenderer.php:52` | `RuleMessageRenderer::__construct` | 5 | 8 |
| 287 | `lib/Notifications/Service/Notification/ScheduledMessageScheduler.php:71` | `ScheduledMessageScheduler::__construct` | 5 | 8 |
| 288 | `lib/Notifications/Service/Timeline/TimelineEntrySearchService.php:100` | `TimelineEntrySearchService::__construct` | 5 | 8 |
| 289 | `lib/Search/Controller/Support/DuplicateControllerServices.php:48` | `DuplicateControllerServices::__construct` | 5 | 8 |
| 290 | `lib/Search/Controller/Support/ViewsControllerServices.php:48` | `ViewsControllerServices::__construct` | 5 | 8 |
| 291 | `lib/Search/Service/Reporting/ReportRenderService.php:71` | `ReportRenderService::__construct` | 5 | 8 |
| 292 | `lib/Search/Service/Reporting/ReportRowReader.php:72` | `ReportRowReader::__construct` | 5 | 8 |
| 293 | `lib/Search/Service/Reporting/WooReportRequest.php:44` | `WooReportRequest::__construct` | 5 | 8 |
| 294 | `lib/Service/Aggregation/AdhocAggregationRun.php:60` | `AdhocAggregationRun::__construct` | 5 | 8 |
| 295 | `lib/Service/Anonymisation/OriginalCustodyService.php:70` | `OriginalCustodyService::__construct` | 5 | 8 |
| 296 | `lib/Service/Anonymisation/PersonRegisterRun.php:67` | `PersonRegisterRun::__construct` | 5 | 8 |
| 297 | `lib/Service/ApiCaller/ApiCallObservation.php:48` | `ApiCallObservation::__construct` | 5 | 8 |
| 298 | `lib/Service/Archival/AuditTrailAnonymisationTarget.php:80` | `AuditTrailAnonymisationTarget::__construct` | 5 | 8 |
| 299 | `lib/Service/Authorization/GroupReconciler.php:69` | `GroupReconciler::__construct` | 5 | 8 |
| 300 | `lib/Service/Authorization/GroupRightsReconciler.php:74` | `GroupRightsReconciler::__construct` | 5 | 8 |

## Module coupling (call-level fan-in, PHP under lib/)

Ranked by fan-in x module lines (the volume a module puts above the bounds 10 / 20 / 50).

| # | module | fan-in | lines |
|---|---|---|---|
| 1 | `lib/Db/MagicMapper.php` | 20 | 6706 |
| 2 | `lib/Db/Schema.php` | 96 | 762 |
| 3 | `lib/Service/ObjectService.php` | 18 | 3318 |
| 4 | `lib/Files/Service/TextExtraction/EntityRecognitionHandler.php` | 48 | 1149 |
| 5 | `lib/Db/MagicMapper/MagicSearchHandler.php` | 17 | 3219 |
| 6 | `lib/Db/ObjectEntity.php` | 72 | 698 |
| 7 | `lib/Kernel/Contracts/ObjectOperationsInterface.php` | 398 | 92 |
| 8 | `lib/Service/Credential/CredentialBrokerService.php` | 35 | 904 |
| 9 | `lib/Db/MagicMapper/MagicRbacHandler.php` | 22 | 1424 |
| 10 | `lib/Db/SchemaMapperInterface.php` | 322 | 62 |
| 11 | `lib/Db/TaskMapper.php` | 31 | 583 |
| 12 | `lib/Db/Task.php` | 142 | 116 |
| 13 | `lib/Kernel/Contracts/ListQuery.php` | 235 | 69 |
| 14 | `lib/Db/CaseItem.php` | 136 | 103 |
| 15 | `lib/Service/Schemas/PropertyValidatorHandler.php` | 16 | 786 |
| 16 | `lib/Db/FlowRun.php` | 96 | 109 |
| 17 | `lib/Db/AuditTrailMapperInterface.php` | 84 | 123 |
| 18 | `lib/Mcp/Tool/AbstractTool.php` | 51 | 187 |
| 19 | `lib/AppHost/Service/GenericStoreService.php` | 25 | 298 |
| 20 | `lib/Service/Flow/Nodes/ObjectWriteNode.php` | 14 | 482 |
| 21 | `lib/Service/PropertyRbacHandler.php` | 17 | 394 |
| 22 | `lib/Db/FlowTimer.php` | 69 | 95 |
| 23 | `lib/Service/Settings/FileSettingsHandler.php` | 14 | 467 |
| 24 | `lib/Db/MagicMapper/MagicOrganizationHandler.php` | 26 | 248 |
| 25 | `lib/Service/Flow/FlowTaskBridge.php` | 22 | 280 |
| 26 | `lib/AppHost/Service/AppHostSettingsService.php` | 20 | 296 |
| 27 | `lib/Service/WriteCause.php` | 87 | 66 |
| 28 | `lib/Service/ObjectAction/ObjectActionDefinition.php` | 46 | 124 |
| 29 | `lib/Db/Flow.php` | 49 | 113 |
| 30 | `lib/Service/ExampleSet/ExampleSetStore.php` | 11 | 463 |
| 31 | `lib/Service/ConditionMatcher.php` | 19 | 264 |
| 32 | `lib/Service/ExampleSet/ExampleSetAccounts.php` | 32 | 152 |
| 33 | `lib/Db/AccessLink.php` | 34 | 142 |
| 34 | `lib/Service/File/TiffCodec.php` | 13 | 369 |
| 35 | `lib/Service/Flow/FlowEngine.php` | 13 | 358 |
| 36 | `lib/Db/RegisterMapperInterface.php` | 172 | 27 |
| 37 | `lib/Service/LinkServiceRuntime.php` | 171 | 27 |
| 38 | `lib/Db/MagicMapper/MagicTableHandler.php` | 11 | 405 |
| 39 | `lib/Service/Edepot/TransferListService.php` | 21 | 199 |
| 40 | `lib/Service/Flow/FlowItems.php` | 127 | 32 |
| 41 | `lib/Service/WritePhaseProbe.php` | 32 | 126 |
| 42 | `lib/Service/Object/SaveObject/ObjectSlugHandler.php` | 26 | 155 |
| 43 | `lib/Support/FilterParams.php` | 19 | 203 |
| 44 | `lib/Notifications/Service/Timeline/TimelineEntryService.php` | 16 | 238 |
| 45 | `lib/Search/Service/ViewService.php` | 13 | 277 |
| 46 | `lib/Service/Edepot/MdtoDocumentWriter.php` | 44 | 81 |
| 47 | `lib/Service/Rules/RelativeTimeCondition.php` | 18 | 184 |
| 48 | `lib/Search/Service/DashboardService.php` | 11 | 300 |
| 49 | `lib/Service/Flow/Timer/WorkingCalendarDefinition.php` | 16 | 202 |
| 50 | `lib/Service/Hardening/HardeningPolicy.php` | 20 | 159 |
| 51 | `lib/Db/SchemaMapper/SchemaDeclarationOrder.php` | 46 | 69 |
| 52 | `lib/Service/Lifecycle/GraphMoveCatalogue.php` | 15 | 208 |
| 53 | `lib/Notifications/Service/TimelineVisibilityService.php` | 23 | 134 |
| 54 | `lib/Service/ExampleSet/ExampleSetEngineRows.php` | 23 | 134 |
| 55 | `lib/Search/Service/Aggregation/AggregationQuery.php` | 28 | 110 |
| 56 | `lib/Service/Task/TaskCalendarProjector.php` | 11 | 278 |
| 57 | `lib/Listener/CoreListenerRegistrar.php` | 25 | 120 |
| 58 | `lib/Service/Relation/RelationTypeResolver.php` | 15 | 200 |
| 59 | `lib/Service/Form/FormDestinationValidator.php` | 16 | 187 |
| 60 | `lib/Service/Gdpr/DataSubjectRequestService.php` | 11 | 271 |
| 61 | `lib/Service/Sharing/ObjectShareLookup.php` | 29 | 102 |
| 62 | `lib/Db/OrganisationMapperInterface.php` | 72 | 41 |
| 63 | `lib/Service/Survey/SurveyRules.php` | 22 | 134 |
| 64 | `lib/Service/Oas/OasValidationReport.php` | 32 | 89 |
| 65 | `lib/Db/LinkColumn.php` | 85 | 33 |
| 66 | `lib/Service/Task/TaskFormReader.php` | 12 | 230 |
| 67 | `lib/Kernel/Contracts/ObjectRef.php` | 192 | 14 |
| 68 | `lib/Service/Object/DraftStatusPolicy.php` | 19 | 140 |
| 69 | `lib/Db/MagicMapper/RbacMatchSql.php` | 14 | 187 |
| 70 | `lib/Service/ShippedBaseline/DivergenceComparator.php` | 26 | 100 |
| 71 | `lib/Search/Service/Aggregation/AggregateReportPeriods.php` | 12 | 213 |
| 72 | `lib/Service/Observability/RequestMetricsStore.php` | 17 | 148 |
| 73 | `lib/Files/Service/File/ObjectFolderBrowser.php` | 11 | 228 |
| 74 | `lib/Controller/Support/ObjectSharingEndpoint.php` | 25 | 100 |
| 75 | `lib/Service/Survey/SurveyRecords.php` | 20 | 125 |
| 76 | `lib/Service/Rules/RuleVocabulary.php` | 75 | 33 |
| 77 | `lib/Service/MailTableQueries.php` | 21 | 117 |
| 78 | `lib/Service/Rules/NamedConditionLibrary.php` | 21 | 116 |
| 79 | `lib/Service/Retention/ExpiryDeclaration.php` | 14 | 172 |
| 80 | `lib/Db/FlowRunMapperInterface.php` | 51 | 47 |
| 81 | `lib/Service/SystemOperationContext.php` | 43 | 55 |
| 82 | `lib/Files/Service/TextExtraction/OoxmlElements.php` | 38 | 62 |
| 83 | `lib/Service/Flow/IFlowNodeTaxonomy.php` | 50 | 47 |
| 84 | `lib/Db/BulkJob.php` | 34 | 69 |
| 85 | `lib/Kernel/Contracts/AppIdentity.php` | 378 | 6 |
| 86 | `lib/Service/ShippedBaseline/DescriptorParts.php` | 28 | 81 |
| 87 | `lib/Db/MagicMapper/MagicCatalogueCache.php` | 14 | 160 |
| 88 | `lib/Service/ObjectAction/ObjectActionSecrets.php` | 17 | 131 |
| 89 | `lib/Service/File/PublishedDigestService.php` | 18 | 123 |
| 90 | `lib/Service/Object/PermissionAsk.php` | 67 | 33 |
| 91 | `lib/Service/SchemaImport/SchemaOrgSnapshot.php` | 11 | 199 |
| 92 | `lib/Service/Credential/DeclaredProviderResolver.php` | 11 | 195 |
| 93 | `lib/Files/Service/File/Sanitizer/OfficePartSurgery.php` | 17 | 126 |
| 94 | `lib/Service/Import/BaseColumn.php` | 73 | 28 |
| 95 | `lib/Service/ShippedBaseline/ShippedBaselineStore.php` | 21 | 97 |
| 96 | `lib/Service/Schema/SchemaVersioningService.php` | 15 | 135 |
| 97 | `lib/Service/Export/Odt/OdtFont.php` | 11 | 181 |
| 98 | `lib/Service/Flow/Bpmn/FlowBpmnExporter.php` | 11 | 179 |
| 99 | `lib/Kernel/Contracts/AppSettingsInterface.php` | 53 | 37 |
| 100 | `lib/Service/Rbac/GrantConstraints.php` | 14 | 140 |
| 101 | `lib/Service/Anonymisation/PipelineSteps.php` | 24 | 80 |
| 102 | `lib/Search/Service/Aggregation/AggregateReportEnvelope.php` | 11 | 174 |
| 103 | `lib/Service/Form/JourneyDefinition.php` | 11 | 172 |
| 104 | `lib/Db/AuditTrail.php` | 20 | 94 |
| 105 | `lib/Db/RequestIdentityMap.php` | 26 | 72 |
| 106 | `lib/Service/Flow/Nodes/TaskConfigCommon.php` | 20 | 93 |
| 107 | `lib/Kernel/Contracts/PropertyAuthorization.php` | 32 | 58 |
| 108 | `lib/Controller/Support/GdprRequestParams.php` | 31 | 59 |
| 109 | `lib/Service/ExampleSet/ExampleSetPaths.php` | 27 | 67 |
| 110 | `lib/Db/MagicMapper/MagicColumnSql.php` | 21 | 86 |
| 111 | `lib/Service/Rbac/ExplicitRevealRules.php` | 24 | 75 |
| 112 | `lib/Service/Flow/Timer/FlowTimerValues.php` | 31 | 58 |
| 113 | `lib/Db/SchemaMapper/SchemaRowCache.php` | 14 | 128 |
| 114 | `lib/Service/Flow/FlowResumeState.php` | 29 | 61 |
| 115 | `lib/Db/MagicMapper/NestedPathFilter.php` | 11 | 158 |
| 116 | `lib/Support/NullFilter.php` | 18 | 96 |
| 117 | `lib/Service/Flow/Nodes/PortalTaskConfig.php` | 11 | 156 |
| 118 | `lib/Service/Exchange/EncryptedSetHeader.php` | 22 | 77 |
| 119 | `lib/Service/Rbac/ClassificationScale.php` | 23 | 73 |
| 120 | `lib/Db/RegisterSchema.php` | 103 | 16 |
| 121 | `lib/Service/Exchange/BrokeredKeys.php` | 22 | 74 |
| 122 | `lib/Service/File/ExecutableContentDetector.php` | 11 | 147 |
| 123 | `lib/Service/Query/ReferenceFilterParser.php` | 11 | 143 |
| 124 | `lib/Db/SchemaMapper/SchemaAnnotation.php` | 38 | 41 |
| 125 | `lib/Service/Flow/Principal/PrincipalReference.php` | 18 | 85 |
| 126 | `lib/Service/Task/TaskState.php` | 18 | 85 |
| 127 | `lib/Service/Search/SearchIndex/SearchIndexStore.php` | 11 | 138 |
| 128 | `lib/Service/Delegation/DelegationVerdict.php` | 30 | 50 |
| 129 | `lib/Service/Flow/FlowItemShape.php` | 20 | 75 |
| 130 | `lib/Service/ObjectAction/ObjectActionGate.php` | 12 | 125 |
| 131 | `lib/Service/Schemas/SchemaRefInRegister.php` | 28 | 53 |
| 132 | `lib/Service/Rbac/TokenGrant.php` | 11 | 134 |
| 133 | `lib/Db/MagicMapper/RbacSqlDialect.php` | 16 | 92 |
| 134 | `lib/Db/TaskInboxCriteria.php` | 21 | 70 |
| 135 | `lib/Service/Rbac/NestedMatchPath.php` | 18 | 81 |
| 136 | `lib/Service/Settings/OwnSettingsChangeRecorder.php` | 11 | 132 |
| 137 | `lib/Service/ConfigurationDeployment/DeploymentRefusedException.php` | 38 | 38 |
| 138 | `lib/Controller/Support/ObjectRelationsRequest.php` | 23 | 62 |
| 139 | `lib/Service/Flow/FlowExpression.php` | 25 | 57 |
| 140 | `lib/Controller/Support/LinkedSourceActions.php` | 27 | 52 |
| 141 | `lib/Db/PortalTaskDelivery.php` | 14 | 99 |
| 142 | `lib/Notifications/Service/Notification/SystemSchemaRules.php` | 11 | 126 |
| 143 | `lib/Service/TalkLink/TalkGateway.php` | 14 | 99 |
| 144 | `lib/Controller/Support/LinkedSourceResponses.php` | 46 | 30 |
| 145 | `lib/Db/TypedFieldsJson.php` | 37 | 37 |
| 146 | `lib/Service/Rbac/ObjectScopeResolver.php` | 12 | 111 |
| 147 | `lib/Db/ImportPreviewRow.php` | 21 | 63 |
| 148 | `lib/Service/Flow/Timer/SlaCalculatorInterface.php` | 49 | 27 |
| 149 | `lib/Service/Anonymisation/PersonRegisterSource.php` | 14 | 93 |
| 150 | `lib/Exception/ObjectStateWriteException.php` | 19 | 68 |
| 151 | `lib/Service/FileServiceInterface.php` | 29 | 44 |
| 152 | `lib/BulkAction/BulkActionResult.php` | 41 | 31 |
| 153 | `lib/Db/FlowVersion.php` | 30 | 42 |
| 154 | `lib/Service/TimeManagerRows.php` | 14 | 90 |
| 155 | `lib/Service/File/DocumentStore.php` | 14 | 87 |
| 156 | `lib/Db/DelegationGrant.php` | 19 | 64 |
| 157 | `lib/Service/Edepot/MdtoValueReader.php` | 27 | 44 |
| 158 | `lib/Notifications/Service/Notification/ScheduledMessagePolicy.php` | 15 | 79 |
| 159 | `lib/Kernel/Contracts/Core/ObjectAccessInterface.php` | 38 | 31 |
| 160 | `lib/Exception/SanitizationException.php` | 45 | 26 |
| 161 | `lib/Service/Oas/NlGovRuleCatalogue.php` | 13 | 90 |
| 162 | `lib/Service/Rbac/RevealCollector.php` | 12 | 97 |
| 163 | `lib/Service/Flow/FlowGraphDiff.php` | 11 | 104 |
| 164 | `lib/Db/SchemaRun.php` | 20 | 57 |
| 165 | `lib/Service/OrganisationServiceInterface.php` | 33 | 34 |
| 166 | `lib/Service/Flow/FlowLifecycleRefused.php` | 18 | 62 |
| 167 | `lib/Service/Dmn/Interchange/DmnElements.php` | 30 | 36 |
| 168 | `lib/Service/File/DocumentMoveLedger.php` | 14 | 77 |
| 169 | `lib/Service/Anonymisation/ProbeResult.php` | 21 | 51 |
| 170 | `lib/Db/ExportProfile.php` | 15 | 71 |
| 171 | `lib/Service/Search/SearchIndex/SearchIndexState.php` | 17 | 62 |
| 172 | `lib/Service/Archival/ArchivalText.php` | 35 | 30 |
| 173 | `lib/Db/ConfigurationMapperInterface.php` | 40 | 25 |
| 174 | `lib/Service/Anonymisation/BackendState.php` | 40 | 25 |
| 175 | `lib/Db/LikeOperator.php` | 18 | 55 |
| 176 | `lib/Db/FlowMapperInterface.php` | 47 | 21 |
| 177 | `lib/Db/Support/SecretAtRest.php` | 17 | 58 |
| 178 | `lib/Service/Decision/ReviewPolicy.php` | 17 | 58 |
| 179 | `lib/Kernel/Contracts/Core/ObjectReaderInterface.php` | 25 | 39 |
| 180 | `lib/Service/ShippedBaseline/GuardedAnnotations.php` | 19 | 51 |
| 181 | `lib/Kernel/Contracts/NoteServiceInterface.php` | 34 | 28 |
| 182 | `lib/Service/Flow/FlowGraph.php` | 17 | 56 |
| 183 | `lib/Service/Authorization/DeclaredGroupRights.php` | 12 | 79 |
| 184 | `lib/Service/Flow/Bpmn/BpmnVocabulary.php` | 11 | 84 |
| 185 | `lib/Service/Search/TextSearchConfiguration.php` | 13 | 70 |
| 186 | `lib/Db/DbRegistrar.php` | 11 | 82 |
| 187 | `lib/Db/CaseItemAudit.php` | 18 | 50 |
| 188 | `lib/Service/Anonymisation/RedactionLeakRoute.php` | 30 | 30 |
| 189 | `lib/Service/Rbac/ShareGrantAttributes.php` | 11 | 81 |
| 190 | `lib/Service/ConfigurationDeployment/SettingsDomainMap.php` | 12 | 74 |
| 191 | `lib/Db/MagicMapper/SqliteCatalogue.php` | 13 | 68 |
| 192 | `lib/Db/ContactLink.php` | 12 | 73 |
| 193 | `lib/Kernel/Contracts/AdministratorCheck.php` | 28 | 31 |
| 194 | `lib/Kernel/Contracts/Core/TenancyInterface.php` | 31 | 28 |
| 195 | `lib/Service/ConfigurationDeployment/ConfigurationLayer.php` | 32 | 27 |
| 196 | `lib/Service/Flow/Nodes/NodeFormField.php` | 72 | 12 |
| 197 | `lib/Controller/Support/GdprRegisterReplies.php` | 20 | 43 |
| 198 | `lib/Service/Gdpr/Seam/ProviderSet.php` | 20 | 43 |
| 199 | `lib/Db/ContactLinkMapperInterface.php` | 39 | 22 |
| 200 | `lib/Notifications/Db/AdministeredDeclaration.php` | 18 | 47 |
| 201 | `lib/Db/TaskSequence.php` | 15 | 56 |
| 202 | `lib/Service/Gdpr/Erasure/ErasureBucket.php` | 22 | 38 |
| 203 | `lib/Support/FleetAppId.php` | 19 | 44 |
| 204 | `lib/Db/FlowReadCache.php` | 12 | 69 |
| 205 | `lib/Service/Anonymisation/DetectorVersion.php` | 12 | 69 |
| 206 | `lib/Db/EntityRelation.php` | 14 | 59 |
| 207 | `lib/Service/Flow/Nodes/MessagingNodeBase.php` | 11 | 75 |
| 208 | `lib/Db/ObjectRelation.php` | 19 | 43 |
| 209 | `lib/Service/Integration/AbstractIntegrationProvider.php` | 19 | 43 |
| 210 | `lib/Db/FlowStream.php` | 11 | 74 |
| 211 | `lib/Exception/PdfAnonymisationException.php` | 26 | 31 |
| 212 | `lib/Controller/Support/OperationsActingRequest.php` | 25 | 32 |
| 213 | `lib/Service/OrganisationContext.php` | 25 | 32 |
| 214 | `lib/Db/RegistrySubscription.php` | 17 | 47 |
| 215 | `lib/Mcp/Service/Mcp/McpAnnotationValidator.php` | 16 | 49 |
| 216 | `lib/Exception/FormSubmitRefusedException.php` | 27 | 29 |
| 217 | `lib/Service/Flow/FlowServiceInterface.php` | 32 | 24 |
| 218 | `lib/Kernel/Contracts/CapacityPolicy.php` | 17 | 45 |
| 219 | `lib/Service/ExampleSet/ExampleSetChangeFields.php` | 15 | 51 |
| 220 | `lib/Service/Flow/FlowRunContext.php` | 18 | 42 |
| 221 | `lib/Kernel/Contracts/BackendStatement.php` | 11 | 68 |
| 222 | `lib/Service/Rbac/PermissionCatalogueInterface.php` | 17 | 44 |
| 223 | `lib/Service/Sync/SyncRecordStatus.php` | 22 | 34 |
| 224 | `lib/Service/Connection/ConnectionReportKind.php` | 16 | 46 |
| 225 | `lib/Command/MagicTableSelection.php` | 15 | 49 |
| 226 | `lib/Service/Bag/BagAddressRecord.php` | 17 | 43 |
| 227 | `lib/Service/Lifecycle/LifecycleDeclarationForms.php` | 11 | 65 |
| 228 | `lib/Service/Export/SpreadsheetCell.php` | 21 | 34 |
| 229 | `lib/Service/Observability/ApcuCounters.php` | 15 | 47 |
| 230 | `lib/Exception/ProviderUnavailableException.php` | 24 | 29 |
| 231 | `lib/Service/Sharing/AccessLinkServiceInterface.php` | 30 | 23 |
| 232 | `lib/Service/Object/DraftOwner.php` | 13 | 53 |
| 233 | `lib/Service/Rules/RuleTrace.php` | 16 | 43 |
| 234 | `lib/Service/ExampleSet/ExampleSetConfigStore.php` | 14 | 49 |
| 235 | `lib/Db/DocumentMove.php` | 18 | 38 |
| 236 | `lib/Service/Config/FederatedConfigServiceInterface.php` | 17 | 40 |
| 237 | `lib/Service/Flow/FlowRunServiceInterface.php` | 34 | 20 |
| 238 | `lib/Service/Deletion/DestructionScope.php` | 27 | 25 |
| 239 | `lib/Search/Service/GraphQL/SchemaGenerator/GraphQLNames.php` | 12 | 56 |
| 240 | `lib/Service/ExampleSet/ExampleSetWrittenValue.php` | 11 | 60 |
| 241 | `lib/Service/Archival/Appraisal.php` | 16 | 41 |
| 242 | `lib/Service/Flow/Timer/WorkingCalendarScope.php` | 14 | 46 |
| 243 | `lib/Controller/Support/ObjectLinkRoute.php` | 58 | 11 |
| 244 | `lib/Service/PropertyAccessRequest.php` | 18 | 35 |
| 245 | `lib/Db/JobRun.php` | 11 | 57 |
| 246 | `lib/Service/Object/ObjectEventGate.php` | 11 | 57 |
| 247 | `lib/Service/Export/ExportRequest.php` | 12 | 52 |
| 248 | `lib/Notification/SubjectRenderer.php` | 31 | 20 |
| 249 | `lib/Service/Archival/DestructionReviewServiceInterface.php` | 20 | 31 |
| 250 | `lib/Files/Controller/Support/FileAccessCheck.php` | 22 | 28 |
| 251 | `lib/Kernel/Contracts/RunRecordsInterface.php` | 38 | 16 |
| 252 | `lib/Exception/LockedException.php` | 13 | 46 |
| 253 | `lib/Db/WebhookMapperInterface.php` | 28 | 21 |
| 254 | `lib/Kernel/Contracts/PropertySearchProfileInterface.php` | 21 | 28 |
| 255 | `lib/Notifications/Service/Notification/ScheduledFilterGrammar.php` | 17 | 34 |
| 256 | `lib/Formats/UuidFormat.php` | 23 | 25 |
| 257 | `lib/Kernel/Compat/DirectServiceAliases.php` | 25 | 23 |
| 258 | `lib/Db/MagicMapper/MagicObjectFinderInterface.php` | 27 | 21 |
| 259 | `lib/Service/RegisterServiceInterface.php` | 27 | 21 |
| 260 | `lib/Db/Translation.php` | 11 | 51 |
| 261 | `lib/AppHost/Observability/MetricSample.php` | 28 | 20 |
| 262 | `lib/Controller/Support/TaskLeafGuard.php` | 13 | 43 |
| 263 | `lib/Files/Service/File/CallerFileAccess.php` | 12 | 46 |
| 264 | `lib/Exception/NotAuthorizedException.php` | 78 | 7 |
| 265 | `lib/Service/Integration/IntegrationProviderInvoker.php` | 13 | 42 |
| 266 | `lib/Kernel/Contracts/RegisterSchemaRef.php` | 54 | 10 |
| 267 | `lib/Files/Db/EntityRelationMapperInterface.php` | 13 | 41 |
| 268 | `lib/Service/Archival/RecordState.php` | 13 | 41 |
| 269 | `lib/Service/Flow/FlowErrorPolicy.php` | 17 | 31 |
| 270 | `lib/Service/RetentionServiceInterface.php` | 21 | 25 |
| 271 | `lib/Kernel/Contracts/ConversationMapperInterface.php` | 20 | 26 |
| 272 | `lib/Service/Rbac/PrincipalReach.php` | 20 | 26 |
| 273 | `lib/Service/Oas/NlGovFindings.php` | 19 | 27 |
| 274 | `lib/Db/EmailLinkMapperInterface.php` | 23 | 22 |
| 275 | `lib/Exception/FileActionRefusedException.php` | 23 | 22 |
| 276 | `lib/Service/Rules/RuleDescriptor.php` | 11 | 45 |
| 277 | `lib/Db/QueryPage.php` | 26 | 19 |
| 278 | `lib/Service/Flow/FlowNextHint.php` | 13 | 38 |
| 279 | `lib/Search/Service/Reporting/ReportRowFields.php` | 12 | 41 |
| 280 | `lib/Service/Schemas/SchemaDeclarationValidators.php` | 12 | 41 |
| 281 | `lib/Service/Flow/FlowToken.php` | 11 | 44 |
| 282 | `lib/Kernel/Contracts/TaskManagerInterface.php` | 19 | 25 |
| 283 | `lib/Exception/DraftActivationRefusedException.php` | 11 | 43 |
| 284 | `lib/Exception/ValidationException.php` | 26 | 18 |
| 285 | `lib/Service/TenantLifecycleServiceInterface.php` | 15 | 31 |
| 286 | `lib/Service/Task/TaskServiceInterface.php` | 11 | 42 |
| 287 | `lib/Controller/Support/GdprRegisterAccess.php` | 19 | 24 |
| 288 | `lib/Service/Flow/FlowNodeResumeState.php` | 11 | 41 |
| 289 | `lib/Service/Handoff/HandoffKindContracts.php` | 11 | 40 |
| 290 | `lib/Files/Db/FileMapperInterface.php` | 12 | 35 |
| 291 | `lib/Kernel/Contracts/Core/ManagedFoldersInterface.php` | 15 | 28 |
| 292 | `lib/Kernel/Contracts/Notifications/MessageChannelsInterface.php` | 18 | 23 |
| 293 | `lib/Db/SourceMapperInterface.php` | 24 | 17 |
| 294 | `lib/Service/Archival/AnonymisationProfile.php` | 17 | 24 |
| 295 | `lib/Kernel/Contracts/AgentMapperInterface.php` | 20 | 20 |
| 296 | `lib/Kernel/Contracts/GitHubClientInterface.php` | 16 | 25 |
| 297 | `lib/Service/Task/TaskAct.php` | 33 | 12 |
| 298 | `lib/Kernel/Contracts/Core/ViewerReachInterface.php` | 26 | 15 |
| 299 | `lib/Service/Object/SaveObjectInterface.php` | 12 | 32 |
| 300 | `lib/Db/WebhookLogMapperInterface.php` | 19 | 20 |
