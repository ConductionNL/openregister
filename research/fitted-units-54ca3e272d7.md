# Fitted worst units, openregister feature/refactoring 54ca3e272d7

Written by cx-8 (2 Jan 2027) for the weekly measurement story ConductionNL/openregister#17614, with the fitted
counting in tools/sig/check_sig_maintainability.py (ScanUnitReader, call-level fan-in) on that head. Unit lines
are signature to closing brace; `<file>` is the code outside every unit; McCabe counts each `??`. Unit
interfacing ranks by parameters. 300 rows per property, worst first. Same layout as fitted-units-bddaa8f9ec1.md.

Caution: a large `<file>` unit can also be methods lizard failed to read; check the file before splitting it.

## Unit size (lines)

| # | file:line | unit | measure | lines |
|---|---|---|---|---|
| 1 | `appinfo/routes.php:1` | `<file>` | 1561 | 1561 |
| 2 | `lib/Service/CoreServiceBindings.php:1` | `<file>` | 768 | 768 |
| 3 | `lib/Service/ProcessesServiceBindings.php:1` | `<file>` | 558 | 558 |
| 4 | `lib/Service/ComplianceServiceBindings.php:1` | `<file>` | 292 | 292 |
| 5 | `lib/Db/MagicMapper.php:1` | `<file>` | 257 | 257 |
| 6 | `lib/Service/ObjectService.php:1` | `<file>` | 199 | 199 |
| 7 | `lib/Controller/ObjectsController.php:1` | `<file>` | 191 | 191 |
| 8 | `lib/Service/Object/SaveObject.php:1` | `<file>` | 152 | 152 |
| 9 | `lib/Service/Configuration/ImportHandler.php:1` | `<file>` | 134 | 134 |
| 10 | `lib/Controller/SchemasController.php:1` | `<file>` | 128 | 128 |
| 11 | `lib/Service/Object/PermissionHandler.php:1` | `<file>` | 121 | 121 |
| 12 | `lib/Contract/ObjectServiceInterface.php:1` | `<file>` | 113 | 113 |
| 13 | `lib/Service/Configuration/ConfigurationServiceFactories.php:1` | `<file>` | 112 | 112 |
| 14 | `lib/Db/Schema.php:1` | `<file>` | 109 | 109 |
| 15 | `lib/Db/Task.php:1` | `<file>` | 103 | 103 |
| 16 | `lib/Controller/RegistersController.php:1` | `<file>` | 98 | 98 |
| 17 | `lib/Controller/OrganisationController.php:1` | `<file>` | 93 | 93 |
| 18 | `lib/Service/FileService.php:1` | `<file>` | 92 | 92 |
| 19 | `lib/Db/ObjectEntity.php:1` | `<file>` | 91 | 91 |
| 20 | `lib/Db/SchemaMapper.php:1` | `<file>` | 91 | 91 |
| 21 | `lib/Db/MagicMapper/MagicSearchHandler.php:1` | `<file>` | 90 | 90 |
| 22 | `lib/Service/Flow/Nodes/ObjectWriteNode.php:1` | `<file>` | 88 | 88 |
| 23 | `lib/Files/Controller/FilesController.php:1` | `<file>` | 86 | 86 |
| 24 | `lib/Listener/CoreListenerSlots.php:1` | `<file>` | 81 | 81 |
| 25 | `lib/Db/AuditTrailMapper.php:1` | `<file>` | 80 | 80 |
| 26 | `lib/Db/FlowTimer.php:1` | `<file>` | 79 | 79 |
| 27 | `lib/Db/Organisation.php:1` | `<file>` | 79 | 79 |
| 28 | `lib/Service/AuthenticationService.php:1` | `<file>` | 79 | 79 |
| 29 | `lib/Db/CaseItem.php:1` | `<file>` | 78 | 78 |
| 30 | `lib/Service/Settings/CacheSettingsHandler.php:1` | `<file>` | 76 | 76 |
| 31 | `lib/Service/Settings/FileSettingsHandler.php:1` | `<file>` | 73 | 73 |
| 32 | `lib/Service/ExportService.php:1` | `<file>` | 71 | 71 |
| 33 | `lib/Service/Object/SaveObjects.php:1` | `<file>` | 71 | 71 |
| 34 | `lib/Controller/TaskController.php:1` | `<file>` | 67 | 67 |
| 35 | `lib/Service/Aggregation/AggregationRunner.php:1` | `<file>` | 64 | 64 |
| 36 | `lib/Service/ImportService.php:1` | `<file>` | 63 | 63 |
| 37 | `lib/Service/ScheduledReportService.php:1` | `<file>` | 62 | 62 |
| 38 | `lib/Service/Object/RenderObject.php:1` | `<file>` | 61 | 61 |
| 39 | `lib/Service/TmloService.php:1` | `<file>` | 61 | 61 |
| 40 | `lib/Db/Flow.php:1` | `<file>` | 60 | 60 |
| 41 | `lib/Db/FlowRun.php:1` | `<file>` | 60 | 60 |
| 42 | `lib/Db/MagicMapper/MagicRbacHandler.php:1` | `<file>` | 60 | 60 |
| 43 | `lib/Service/Flow/FlowNodePreflight.php:1` | `<file>` | 60 | 60 |
| 44 | `lib/Db/IntegrationsMapperBindings.php:1` | `<file>` | 59 | 59 |
| 45 | `lib/Files/Service/TextExtractionService.php:1` | `<file>` | 59 | 59 |
| 46 | `lib/Notifications/Service/Notification/AnnotationNotificationDispatcher.php:1` | `<file>` | 59 | 59 |
| 47 | `lib/Service/Integration/IntegrationBoot.php:1` | `<file>` | 59 | 59 |
| 48 | `lib/Service/ObjectService.php:1010` | `ObjectService::consumePendingSchemaRef` | 58 | 58 |
| 49 | `lib/Db/SchemaMapper/SchemaDeclarationOrder.php:1` | `<file>` | 57 | 57 |
| 50 | `lib/Service/Anonymisation/PipelineSteps.php:1` | `<file>` | 56 | 56 |
| 51 | `lib/Db/AbstractObjectMapper.php:1` | `<file>` | 55 | 55 |
| 52 | `lib/Db/AuditTrail.php:1` | `<file>` | 55 | 55 |
| 53 | `lib/Db/ImportPreview.php:1` | `<file>` | 55 | 55 |
| 54 | `lib/Files/Db/Chunk.php:1` | `<file>` | 55 | 55 |
| 55 | `lib/Service/ConfigurationService.php:1` | `<file>` | 55 | 55 |
| 56 | `lib/Controller/FlowRunController.php:1` | `<file>` | 54 | 54 |
| 57 | `lib/Controller/FlowController.php:1` | `<file>` | 53 | 53 |
| 58 | `lib/Db/BulkJob.php:1` | `<file>` | 53 | 53 |
| 59 | `lib/Files/Service/File/DocumentProcessingHandler.php:1` | `<file>` | 53 | 53 |
| 60 | `lib/Service/MappingService.php:1` | `<file>` | 53 | 53 |
| 61 | `lib/Service/Merge/MergeService.php:1` | `<file>` | 53 | 53 |
| 62 | `lib/Listener/ListenerRegistrar.php:272` | `,::registerSchemaAndCalculationListeners` | 52 | 52 |
| 63 | `lib/Controller/ImportPreviewController.php:1` | `<file>` | 51 | 51 |
| 64 | `lib/Db/Configuration.php:1` | `<file>` | 51 | 51 |
| 65 | `lib/Db/Webhook.php:1` | `<file>` | 51 | 51 |
| 66 | `lib/Service/AuditHashService.php:1` | `<file>` | 51 | 51 |
| 67 | `lib/Listener/Registrar/FlowsListenerRegistrar.php:92` | `FlowsListenerRegistrar::registerFileAndDiscoveryListeners` | 50 | 50 |
| 68 | `lib/Service/Integration/LeafDescriptor.php:1` | `<file>` | 50 | 50 |
| 69 | `lib/Service/Object/CacheHandler.php:1` | `<file>` | 50 | 50 |
| 70 | `lib/Controller/FederationController.php:1` | `<file>` | 49 | 49 |
| 71 | `lib/Service/Form/FormFieldRules.php:1` | `<file>` | 49 | 49 |
| 72 | `lib/Service/Integration/Providers/BrpPersonProvider.php:1` | `<file>` | 49 | 49 |
| 73 | `lib/Listener/ListenerRegistrar.php:216` | `,::registerLifecycleAndFieldRuleListeners` | 48 | 48 |
| 74 | `lib/Service/Object/ReferentialIntegrityService.php:1` | `<file>` | 48 | 48 |
| 75 | `lib/Service/OrganisationService.php:1` | `<file>` | 48 | 48 |
| 76 | `lib/AppInfo/Application.php:1` | `<file>` | 47 | 47 |
| 77 | `lib/BackgroundJob/DestructionListRun.php:1` | `<file>` | 47 | 47 |
| 78 | `lib/Db/MagicMapperInterface.php:1` | `<file>` | 47 | 47 |
| 79 | `lib/Files/Service/TextExtraction/EntityRecognitionHandler.php:1` | `<file>` | 47 | 47 |
| 80 | `lib/Service/Flow/IFlowNodeTaxonomy.php:1` | `<file>` | 47 | 47 |
| 81 | `lib/Controller/CredentialOauth2Controller.php:1` | `<file>` | 46 | 46 |
| 82 | `lib/Controller/RulesController.php:1` | `<file>` | 46 | 46 |
| 83 | `lib/Db/Source.php:1` | `<file>` | 46 | 46 |
| 84 | `lib/Files/Db/AnonymisationLog.php:1` | `<file>` | 46 | 46 |
| 85 | `lib/Service/PropertyRuleEvaluation.php:83` | `PropertyRuleEvaluation::grants` | 46 | 46 |
| 86 | `lib/Controller/AccessLinkController.php:1` | `<file>` | 45 | 45 |
| 87 | `lib/Controller/ObjectActionsController.php:1` | `<file>` | 45 | 45 |
| 88 | `lib/Service/ExampleSet/ExampleSetInstaller.php:1` | `<file>` | 45 | 45 |
| 89 | `lib/Service/ExampleSet/ExampleSetRecord.php:1` | `<file>` | 45 | 45 |
| 90 | `lib/Service/Flow/FlowScheduleService.php:244` | `FlowScheduleService::fireIfDue` | 45 | 45 |
| 91 | `lib/Controller/TmloController.php:1` | `<file>` | 44 | 44 |
| 92 | `lib/Db/EntityRelation.php:1` | `<file>` | 44 | 44 |
| 93 | `lib/Db/ProcessesMapperBindings.php:1` | `<file>` | 44 | 44 |
| 94 | `lib/Files/Service/File/DocumentProcessingHandler.php:406` | `DocumentProcessingHandler::anonymize` | 44 | 44 |
| 95 | `lib/Service/Case/CasePlanTransitions.php:1` | `<file>` | 44 | 44 |
| 96 | `lib/Service/Flow/FlowMessagingService.php:1` | `<file>` | 44 | 44 |
| 97 | `lib/Db/MagicMapper/MagicFacetHandler.php:1` | `<file>` | 43 | 43 |
| 98 | `lib/Db/MagicMapper/MagicFacetHandler.php:1400` | `MagicFacetHandler::extendFacetConfig` | 43 | 43 |
| 99 | `lib/Db/SearchTrail.php:1` | `<file>` | 43 | 43 |
| 100 | `lib/Db/Verwerkingsactiviteit.php:1` | `<file>` | 43 | 43 |
| 101 | `lib/Mcp/Controller/McpServerController.php:1` | `<file>` | 43 | 43 |
| 102 | `lib/Repair/MigrateApprovalChainsToTasks.php:1` | `<file>` | 43 | 43 |
| 103 | `lib/Service/File/ExecutableContentDetector.php:1` | `<file>` | 43 | 43 |
| 104 | `lib/Service/Flow/Nodes/MessagingNodeBase.php:80` | `MessagingNodeBase::getDisplayName` | 43 | 43 |
| 105 | `lib/Service/RetentionService.php:1` | `<file>` | 43 | 43 |
| 106 | `lib/BackgroundJob/FlowRunWorker.php:1` | `<file>` | 42 | 42 |
| 107 | `lib/Controller/ArchivalController.php:1` | `<file>` | 42 | 42 |
| 108 | `lib/Controller/DsarCaseController.php:1` | `<file>` | 42 | 42 |
| 109 | `lib/Controller/FormsController.php:1` | `<file>` | 42 | 42 |
| 110 | `lib/Controller/Support/FederatedObjectCreates.php:79` | `FederatedObjectCreates::newObjectPayload` | 42 | 42 |
| 111 | `lib/Db/AuditTrailMapper.php:245` | `insertHashChained` | 42 | 42 |
| 112 | `lib/Db/SchemaRun.php:1` | `<file>` | 42 | 42 |
| 113 | `lib/Listener/Registrar/ComplianceListenerRegistrar.php:1` | `<file>` | 42 | 42 |
| 114 | `lib/Search/Db/View.php:1` | `<file>` | 42 | 42 |
| 115 | `lib/Service/Connection/ConnectionReporter.php:1` | `<file>` | 42 | 42 |
| 116 | `lib/Service/Credential/CredentialAdmission.php:114` | `CredentialAdmission::sharedOrGranted` | 42 | 42 |
| 117 | `lib/Service/File/TiffCodec.php:1` | `<file>` | 42 | 42 |
| 118 | `lib/Service/Flow/Nodes/ObjectReadNode.php:297` | `ObjectReadNode::itemsFor` | 42 | 42 |
| 119 | `lib/Service/Schemas/ExtendingFormDeclaration.php:1` | `<file>` | 42 | 42 |
| 120 | `lib/Service/ServiceRegistrar.php:1` | `<file>` | 42 | 42 |
| 121 | `lib/Service/Sharing/ObjectShareLookup.php:185` | `ObjectShareLookup::container` | 42 | 42 |
| 122 | `lib/BackgroundJob/ArchivalRetentionTask.php:1` | `<file>` | 41 | 41 |
| 123 | `lib/Controller/ConfigurationController.php:1` | `<file>` | 41 | 41 |
| 124 | `lib/Files/Service/TextExtraction/AnalyzeEntityMapping.php:1` | `<file>` | 41 | 41 |
| 125 | `lib/Listener/ListenerRegistrar.php:1` | `<file>` | 41 | 41 |
| 126 | `lib/Listener/ListenerRegistrar.php:520` | `,::registerContentAndNotificationListeners` | 41 | 41 |
| 127 | `lib/Mcp/Db/Agent.php:1` | `<file>` | 41 | 41 |
| 128 | `lib/Notifications/Listener/Registrar/NotificationEntityEvents.php:1` | `<file>` | 41 | 41 |
| 129 | `lib/Service/Archival/Appraisal.php:1` | `<file>` | 41 | 41 |
| 130 | `lib/Service/Archival/RecordState.php:1` | `<file>` | 41 | 41 |
| 131 | `lib/Service/BugReport/ConductionApps.php:1` | `<file>` | 41 | 41 |
| 132 | `lib/Service/Flow/FlowHistorySweep.php:56` | `FlowHistorySweep::sweep` | 41 | 41 |
| 133 | `lib/Service/Flow/FlowObjectFields.php:1` | `<file>` | 41 | 41 |
| 134 | `lib/Service/Flow/FlowPaletteEntry.php:60` | `FlowPaletteEntry::of` | 41 | 41 |
| 135 | `lib/Service/Object/PermissionHandler.php:4196` | `PermissionHandler::resolveAuthorization` | 41 | 41 |
| 136 | `lib/Service/Object/SaveObject/FilePropertyHandler.php:1` | `<file>` | 41 | 41 |
| 137 | `lib/Service/ObjectService.php:6409` | `ObjectService::searchObjectsPaginated` | 41 | 41 |
| 138 | `lib/Service/Settings/ObjectRetentionHandler.php:1` | `<file>` | 41 | 41 |
| 139 | `lib/Service/TimeTrackerLinkService.php:1` | `<file>` | 41 | 41 |
| 140 | `lib/Controller/BulkController.php:1` | `<file>` | 40 | 40 |
| 141 | `lib/Controller/BulkJobsController.php:1` | `<file>` | 40 | 40 |
| 142 | `lib/Controller/PortalTaskController.php:1` | `<file>` | 40 | 40 |
| 143 | `lib/Listener/ListenerRegistrar.php:332` | `,::registerScoringAndValidationListeners` | 40 | 40 |
| 144 | `lib/Mcp/McpWiring.php:1` | `<file>` | 40 | 40 |
| 145 | `lib/Service/File/ObjectFilesZip.php:1` | `<file>` | 40 | 40 |
| 146 | `lib/Service/OasService.php:1` | `<file>` | 40 | 40 |
| 147 | `lib/AppHost/Controller/GenericStoreController.php:182` | `GenericStoreController::searchAnswer` | 39 | 39 |
| 148 | `lib/Controller/CaseController.php:1` | `<file>` | 39 | 39 |
| 149 | `lib/Controller/ChatController.php:1` | `<file>` | 39 | 39 |
| 150 | `lib/Controller/FlowNodeRunController.php:1` | `<file>` | 39 | 39 |
| 151 | `lib/Controller/ObjectRelationGraphController.php:1` | `<file>` | 39 | 39 |
| 152 | `lib/Controller/Settings/ValidationSettingsController.php:1` | `<file>` | 39 | 39 |
| 153 | `lib/Controller/TranslationController.php:1` | `<file>` | 39 | 39 |
| 154 | `lib/Db/Register.php:1` | `<file>` | 39 | 39 |
| 155 | `lib/Db/TaskSequence.php:1` | `<file>` | 39 | 39 |
| 156 | `lib/Files/Service/File/Sanitizer/DocxSanitizer.php:1` | `<file>` | 39 | 39 |
| 157 | `lib/Listener/Registrar/FlowsListenerRegistrar.php:1` | `<file>` | 39 | 39 |
| 158 | `lib/Mcp/BuiltIn/DerivedToolDescriptors.php:324` | `DerivedToolDescriptors::buildOutputSchema` | 39 | 39 |
| 159 | `lib/Notifications/Db/TimelineEntry.php:1` | `<file>` | 39 | 39 |
| 160 | `lib/Service/ExampleSet/ExampleSetEngineRows.php:128` | `ExampleSetEngineRows::part` | 39 | 39 |
| 161 | `lib/Service/Flow/FlowItemPlacement.php:180` | `FlowItemPlacement::advance` | 39 | 39 |
| 162 | `lib/AppHost/Store/StoreManifest.php:1` | `<file>` | 38 | 38 |
| 163 | `lib/Controller/AuditTrailController.php:1` | `<file>` | 38 | 38 |
| 164 | `lib/Db/ObjectRelation.php:1` | `<file>` | 38 | 38 |
| 165 | `lib/Db/RegisterMapper.php:1` | `<file>` | 38 | 38 |
| 166 | `lib/Files/Controller/FileExtractionController.php:1` | `<file>` | 38 | 38 |
| 167 | `lib/Mcp/BuiltIn/FlowMcpToolProvider.php:392` | `FlowMcpToolProvider::assertRunnable` | 38 | 38 |
| 168 | `lib/Middleware/MiddlewareSurfaceWiring.php:55` | `MiddlewareSurfaceWiring::registerApiSurface` | 38 | 38 |
| 169 | `lib/Service/AuditCanonicalV1.php:1` | `<file>` | 38 | 38 |
| 170 | `lib/Service/Flow/Nodes/LockObjectNode.php:1` | `<file>` | 38 | 38 |
| 171 | `lib/Service/ObjectService.php:3239` | `ObjectService::setContextFromParameters` | 38 | 38 |
| 172 | `lib/Service/ObjectService.php:4880` | `ObjectService::deleteWithinScope` | 38 | 38 |
| 173 | `lib/Service/Sharing/AccessLinkMintGuard.php:147` | `AccessLinkMintGuard::mayPublishView` | 38 | 38 |
| 174 | `lib/BulkAction/AbstractPropertyWriteAction.php:70` | `AbstractPropertyWriteAction::patchFor` | 37 | 37 |
| 175 | `lib/Controller/RetentionController.php:1` | `<file>` | 37 | 37 |
| 176 | `lib/Controller/Settings/EdepotSettingsController.php:1` | `<file>` | 37 | 37 |
| 177 | `lib/Db/Application.php:1` | `<file>` | 37 | 37 |
| 178 | `lib/Listener/FrozenNodeWriteListener.php:1` | `<file>` | 37 | 37 |
| 179 | `lib/Notifications/Controller/TimelineEntriesController.php:1` | `<file>` | 37 | 37 |
| 180 | `lib/Notifications/Db/ScheduledReport.php:1` | `<file>` | 37 | 37 |
| 181 | `lib/Notifications/Listener/SystemEntityNotificationListener.php:1` | `<file>` | 37 | 37 |
| 182 | `lib/Repair/MigrateRegisterFlowsToTable.php:461` | `MigrateRegisterFlowsToTable::registerFlows` | 37 | 37 |
| 183 | `lib/Service/Capability/ToolGrantResolver.php:946` | `ToolGrantResolver::descriptorsById` | 37 | 37 |
| 184 | `lib/Service/ConditionMatcher.php:1` | `<file>` | 37 | 37 |
| 185 | `lib/Service/Flow/FlowStoredContext.php:99` | `FlowStoredContext::storable` | 37 | 37 |
| 186 | `lib/Service/Flow/Nodes/ObjectFollowNode.php:1` | `<file>` | 37 | 37 |
| 187 | `lib/Service/Form/FormBodyValidator.php:1` | `<file>` | 37 | 37 |
| 188 | `lib/Service/Object/QueryHandler.php:1` | `<file>` | 37 | 37 |
| 189 | `lib/Service/Object/SaveObject/ComputedFieldHandler.php:1` | `<file>` | 37 | 37 |
| 190 | `lib/Service/ObjectService.php:3787` | `ObjectService::handleCascadingWithContextPreservation` | 37 | 37 |
| 191 | `lib/Service/WebhookService.php:1` | `<file>` | 37 | 37 |
| 192 | `lib/Command/DedupCollidedSchemasCommand.php:1` | `<file>` | 36 | 36 |
| 193 | `lib/Controller/ChatStreamController.php:1` | `<file>` | 36 | 36 |
| 194 | `lib/Controller/ConversationController.php:1` | `<file>` | 36 | 36 |
| 195 | `lib/Controller/ObjectDraftController.php:1` | `<file>` | 36 | 36 |
| 196 | `lib/Controller/ObjectRelationsController.php:1` | `<file>` | 36 | 36 |
| 197 | `lib/Db/ConfigurationDraft.php:1` | `<file>` | 36 | 36 |
| 198 | `lib/Db/MagicMapper/MagicTableHandler.php:99` | `MagicTableHandler::ensureTargetTable` | 36 | 36 |
| 199 | `lib/Db/TaskMapperInterface.php:1` | `<file>` | 36 | 36 |
| 200 | `lib/Listener/FlowTaskListenerRegistrar.php:232` | `FlowTaskListenerRegistrar::registerTaskProjectionAndCaseListeners` | 36 | 36 |
| 201 | `lib/Middleware/MiddlewareGuardWiring.php:55` | `MiddlewareGuardWiring::registerRequestGuards` | 36 | 36 |
| 202 | `lib/Middleware/MiddlewareRefusalWiring.php:100` | `MiddlewareRefusalWiring::registerRefusalMappers` | 36 | 36 |
| 203 | `lib/Repair/MigrateRegisterFlowsToTable.php:1` | `<file>` | 36 | 36 |
| 204 | `lib/Service/Credential/BrokerCallGuard.php:71` | `BrokerCallGuard::normalisePath` | 36 | 36 |
| 205 | `lib/Service/Flow/RegistryStepDispatcher.php:150` | `RegistryStepDispatcher::runNode` | 36 | 36 |
| 206 | `lib/Service/Hardening/HardeningPolicy.php:1` | `<file>` | 36 | 36 |
| 207 | `lib/Service/ObjectService.php:6126` | `ObjectService::schemaWithinRegister` | 36 | 36 |
| 208 | `lib/Service/SettingsService.php:1` | `<file>` | 36 | 36 |
| 209 | `lib/Service/Shacl/Constraint/DatatypeConstraint.php:1` | `<file>` | 36 | 36 |
| 210 | `lib/Service/Task/TaskService.php:1` | `<file>` | 36 | 36 |
| 211 | `lib/BackgroundJob/TransferExecutionJob.php:1` | `<file>` | 35 | 35 |
| 212 | `lib/Capabilities/IntegrationsCapability.php:101` | `IntegrationsCapability::getCapabilities` | 35 | 35 |
| 213 | `lib/Db/DelegationGrant.php:1` | `<file>` | 35 | 35 |
| 214 | `lib/Db/MagicMapper.php:665` | `MagicMapper::__construct` | 35 | 35 |
| 215 | `lib/Db/MagicMapper.php:10800` | `MagicMapper::updateObjectIn` | 35 | 35 |
| 216 | `lib/Db/Translation.php:1` | `<file>` | 35 | 35 |
| 217 | `lib/Files/Controller/Settings/FileSettingsController.php:1` | `<file>` | 35 | 35 |
| 218 | `lib/Listener/ChangeGateListener.php:1` | `<file>` | 35 | 35 |
| 219 | `lib/Listener/FlowTaskListenerRegistrar.php:144` | `FlowTaskListenerRegistrar::registerFlowRunListeners` | 35 | 35 |
| 220 | `lib/Listener/FlowTaskListenerRegistrar.php:187` | `FlowTaskListenerRegistrar::registerTaskAndCaseListeners` | 35 | 35 |
| 221 | `lib/Listener/ListenerRegistrar.php:423` | `,::registerQuotaAndSourceListeners` | 35 | 35 |
| 222 | `lib/Middleware/MiddlewareRefusalWiring.php:55` | `MiddlewareRefusalWiring::registerErrorMappers` | 35 | 35 |
| 223 | `lib/Service/Capability/ToolGrantResolver.php:1009` | `ToolGrantResolver::sanitizeGrants` | 35 | 35 |
| 224 | `lib/Service/DsarService.php:1` | `<file>` | 35 | 35 |
| 225 | `lib/Service/Flow/FlowRunWiring.php:129` | `FlowRunWiring::registerStepDispatcher` | 35 | 35 |
| 226 | `lib/Service/Flow/FlowSave.php:99` | `FlowSave::save` | 35 | 35 |
| 227 | `lib/Service/Flow/Nodes/UserTaskNode.php:1` | `<file>` | 35 | 35 |
| 228 | `lib/Service/Object/ValidateObject.php:327` | `ValidateObject::transformPropertyForOpenRegister` | 35 | 35 |
| 229 | `lib/Service/PlatformServiceBindings.php:1` | `<file>` | 35 | 35 |
| 230 | `lib/Service/Rbac/DenyRowSql.php:93` | `DenyRowSql::notDeniedRowSql` | 35 | 35 |
| 231 | `lib/Service/Settings/LlmSettingsHandler.php:1` | `<file>` | 35 | 35 |
| 232 | `lib/AppHost/LeafRegistration.php:1` | `<file>` | 34 | 34 |
| 233 | `lib/Controller/SettingsController.php:1` | `<file>` | 34 | 34 |
| 234 | `lib/Db/ContactLink.php:1` | `<file>` | 34 | 34 |
| 235 | `lib/Db/Endpoint.php:1` | `<file>` | 34 | 34 |
| 236 | `lib/Db/FederatedShare.php:1` | `<file>` | 34 | 34 |
| 237 | `lib/Db/PortalTaskDelivery.php:1` | `<file>` | 34 | 34 |
| 238 | `lib/Files/Service/File/ObjectFileMigration.php:1` | `<file>` | 34 | 34 |
| 239 | `lib/Files/Service/File/Pdf/PdfMetadataSanitizer.php:1` | `<file>` | 34 | 34 |
| 240 | `lib/Listener/FileChangeListener.php:1` | `<file>` | 34 | 34 |
| 241 | `lib/Listener/Registrar/FlowsListenerRegistrar.php:195` | `FlowsListenerRegistrar::registerAppIntegrationListeners` | 34 | 34 |
| 242 | `lib/Service/Configuration/ImportHandler.php:1373` | `ImportHandler::linkImportedSchemas` | 34 | 34 |
| 243 | `lib/Service/Credential/CredentialLookup.php:76` | `CredentialLookup::find` | 34 | 34 |
| 244 | `lib/Service/ExampleSet/ExampleSetEngineRows.php:214` | `ExampleSetEngineRows::write` | 34 | 34 |
| 245 | `lib/Service/File/DocumentReferenceMap.php:1` | `<file>` | 34 | 34 |
| 246 | `lib/Service/Flow/Nodes/CodeNode.php:1` | `<file>` | 34 | 34 |
| 247 | `lib/Service/Flow/Timer/FlowTimerService.php:1` | `<file>` | 34 | 34 |
| 248 | `lib/Service/Handoff/HandoffService.php:1` | `<file>` | 34 | 34 |
| 249 | `lib/Service/Integration/LeafRegistry.php:227` | `LeafRegistry::judgeMissingBundle` | 34 | 34 |
| 250 | `lib/BackgroundJob/BlobMigrationJob.php:1` | `<file>` | 33 | 33 |
| 251 | `lib/Controller/CalendarFeedController.php:1` | `<file>` | 33 | 33 |
| 252 | `lib/Db/MagicMapper.php:11863` | `MagicMapper::lockIn` | 33 | 33 |
| 253 | `lib/Db/MappingMapper.php:160` | `MappingMapper::findAll` | 33 | 33 |
| 254 | `lib/Db/TaskInboxCriteria.php:1` | `<file>` | 33 | 33 |
| 255 | `lib/Listener/FlowTriggerListener.php:1` | `<file>` | 33 | 33 |
| 256 | `lib/Listener/ListenerRegistrar.php:380` | `,::registerGuardAndConstraintListeners` | 33 | 33 |
| 257 | `lib/Mcp/Tool/ObjectsTool.php:122` | `ObjectsTool::invokeFunction` | 33 | 33 |
| 258 | `lib/Search/Service/GraphQL/SchemaGenerator/TypeMapperHandler.php:1` | `<file>` | 33 | 33 |
| 259 | `lib/Service/AuthorizationService.php:1` | `<file>` | 33 | 33 |
| 260 | `lib/Service/AvgRetentionService.php:1` | `<file>` | 33 | 33 |
| 261 | `lib/Service/Chat/ChatProxyHandler.php:281` | `ChatProxyHandler::rebuildResponse` | 33 | 33 |
| 262 | `lib/Service/ExampleSet/ExampleSetFragmentShape.php:1` | `<file>` | 33 | 33 |
| 263 | `lib/Service/FileService.php:847` | `FileService::assertObjectFolderAccessible` | 33 | 33 |
| 264 | `lib/Service/Flow/FlowLifecycleRefused.php:1` | `<file>` | 33 | 33 |
| 265 | `lib/Service/Flow/FlowRunAdmission.php:63` | `FlowRunAdmission::admit` | 33 | 33 |
| 266 | `lib/Service/Flow/FlowRunQueuer.php:69` | `FlowRunQueuer::queue` | 33 | 33 |
| 267 | `lib/Service/Flow/Nodes/ObjectNoteNode.php:1` | `<file>` | 33 | 33 |
| 268 | `lib/Service/Import/ImportRowPayload.php:86` | `ImportRowPayload::withTargetId` | 33 | 33 |
| 269 | `lib/Service/Object/ReferentialIntegrityService.php:1786` | `ReferentialIntegrityService::referenceSql` | 33 | 33 |
| 270 | `lib/Service/ObjectService.php:4703` | `ObjectService::assertStoredFolderBinding` | 33 | 33 |
| 271 | `lib/Service/Rules/RelativeTimeCondition.php:1` | `<file>` | 33 | 33 |
| 272 | `lib/Service/Schemas/SchemaCacheHandler.php:434` | `SchemaCacheHandler::deleteRowsForInvalidation` | 33 | 33 |
| 273 | `lib/Service/Sync/HarvestPipelineService.php:1` | `<file>` | 33 | 33 |
| 274 | `lib/Support/FilterParams.php:1` | `<file>` | 33 | 33 |
| 275 | `lib/BackgroundJob/DsarDpiaDetectionJob.php:1` | `<file>` | 32 | 32 |
| 276 | `lib/Command/MigrateStorageCommand.php:1` | `<file>` | 32 | 32 |
| 277 | `lib/Controller/CalendarEventsController.php:1` | `<file>` | 32 | 32 |
| 278 | `lib/Controller/DelegationController.php:1` | `<file>` | 32 | 32 |
| 279 | `lib/Controller/DeletedController.php:1` | `<file>` | 32 | 32 |
| 280 | `lib/Controller/GdprEntitiesController.php:1` | `<file>` | 32 | 32 |
| 281 | `lib/Controller/RelationsController.php:1` | `<file>` | 32 | 32 |
| 282 | `lib/Controller/WebhooksController.php:1` | `<file>` | 32 | 32 |
| 283 | `lib/Db/AccessLink.php:1` | `<file>` | 32 | 32 |
| 284 | `lib/Db/ComplianceMapperBindings.php:1` | `<file>` | 32 | 32 |
| 285 | `lib/Db/MappingMapper.php:379` | `MappingMapper::updateFromArray` | 32 | 32 |
| 286 | `lib/Files/BackgroundJob/CronFileTextExtractionJob.php:117` | `CronFileTextExtractionJob::extractInCronMode` | 32 | 32 |
| 287 | `lib/Listener/Registrar/FlowsListenerRegistrar.php:251` | `FlowsListenerRegistrar::registerPageScriptListeners` | 32 | 32 |
| 288 | `lib/Mcp/Service/ChatService.php:1` | `<file>` | 32 | 32 |
| 289 | `lib/Repair/SeedVocabularyRegister.php:1` | `<file>` | 32 | 32 |
| 290 | `lib/Search/Controller/AggregationController.php:1` | `<file>` | 32 | 32 |
| 291 | `lib/Service/Configuration/DescriptorConfigIdsInterface.php:1` | `<file>` | 32 | 32 |
| 292 | `lib/Service/Credential/CredentialMinting.php:1` | `<file>` | 32 | 32 |
| 293 | `lib/Service/Flow/Nodes/FlowStateNode.php:1` | `<file>` | 32 | 32 |
| 294 | `lib/Service/Flow/Nodes/PortalTaskNode.php:1` | `<file>` | 32 | 32 |
| 295 | `lib/Service/Oas/OasExtendedTypes.php:1` | `<file>` | 32 | 32 |
| 296 | `lib/Service/Object/MergeRun.php:1` | `<file>` | 32 | 32 |
| 297 | `lib/Service/Object/SaveObject.php:3004` | `SaveObject::createNewForSave` | 32 | 32 |
| 298 | `lib/Service/Object/SaveObject.php:3907` | `SaveObject::handleObjectCreation` | 32 | 32 |
| 299 | `lib/Service/ObjectService.php:968` | `ObjectService::setRegister` | 32 | 32 |
| 300 | `lib/Service/Operations/SupportBundleService.php:1` | `<file>` | 32 | 32 |

## Unit complexity (McCabe)

| # | file:line | unit | measure | lines |
|---|---|---|---|---|
| 1 | `lib/Service/Flow/FlowRecipientEntries.php:164` | `FlowRecipientEntries::mappedAddressOf` | 12 | 15 |
| 2 | `lib/Service/RedactionPolicy/TermRule.php:282` | `TermRule::identity` | 12 | 13 |
| 3 | `lib/Service/Object/ContentSearchProbes.php:222` | `ContentSearchProbes::resolveScope` | 11 | 19 |
| 4 | `lib/Service/ExampleSet/ExampleSetFlows.php:478` | `ExampleSetFlows::definition` | 11 | 18 |
| 5 | `lib/Files/Service/Integration/AttachTargetSearch.php:287` | `AttachTargetSearch::identity` | 11 | 14 |
| 6 | `lib/Service/Lifecycle/StateConditionEvaluator.php:301` | `StateConditionEvaluator::declarationOf` | 11 | 14 |
| 7 | `lib/Service/Configuration/GitHubRepositoryReader.php:618` | `GitHubRepositoryReader::configurationSummary` | 11 | 12 |
| 8 | `lib/Service/Configuration/GitLabHandler.php:395` | `GitLabHandler::configurationSummary` | 11 | 12 |
| 9 | `lib/Service/Integration/Providers/FlowProvider.php:154` | `FlowProvider::operationFields` | 11 | 11 |
| 10 | `lib/Service/Config/Types/FlowShareableConfigType.php:175` | `FlowShareableConfigType::installIncoming` | 10 | 25 |
| 11 | `lib/Service/Configuration/ImportHandler.php:3743` | `ImportHandler::updateListedObject` | 10 | 20 |
| 12 | `lib/Service/Archival/ArchivalDecisionResolver.php:665` | `ArchivalDecisionResolver::resolveBasis` | 10 | 18 |
| 13 | `lib/Service/Flow/FlowRunOutcomeSummary.php:130` | `FlowRunOutcomeSummary::withNested` | 10 | 18 |
| 14 | `lib/Service/Flow/Nodes/TaskConfigCommon.php:158` | `TaskConfigCommon::subjectAnchor` | 10 | 18 |
| 15 | `lib/Service/Integration/Providers/ActivityProvider.php:243` | `ActivityProvider::leafRow` | 10 | 18 |
| 16 | `lib/Controller/Support/ObjectRelationsPurposeScope.php:126` | `ObjectRelationsPurposeScope::refusedIn` | 10 | 17 |
| 17 | `lib/Middleware/Support/ApiPathAliases.php:178` | `ApiPathAliases::withVersionedAliases` | 10 | 17 |
| 18 | `lib/Search/Service/Reporting/JsonReportWriter.php:107` | `JsonReportWriter::section` | 10 | 17 |
| 19 | `lib/Service/History/StateHistoryRebuild.php:175` | `StateHistoryRebuild::moveOf` | 10 | 17 |
| 20 | `lib/Controller/ConfigurationController.php:1329` | `ConfigurationController::importPlan` | 10 | 16 |
| 21 | `lib/Service/Configuration/GitHubRepositoryReader.php:813` | `GitHubRepositoryReader::getRepositoryInfo` | 10 | 16 |
| 22 | `lib/Service/Flow/FlowRunSeeds.php:93` | `FlowRunSeeds::runEntity` | 10 | 16 |
| 23 | `lib/Service/Reference/ObjectPreviewText.php:86` | `ObjectPreviewText::extractTitle` | 10 | 16 |
| 24 | `lib/Service/UserMigration/PersonalStateReader.php:255` | `PersonalStateReader::timelineEntries` | 10 | 16 |
| 25 | `lib/Mcp/Listener/ContextChatCandidate.php:56` | `ContextChatCandidate::title` | 10 | 15 |
| 26 | `lib/Service/Form/FormUploadTokenFiles.php:99` | `FormUploadTokenFiles::recordOf` | 10 | 15 |
| 27 | `lib/Service/SchemaImport/Provider/SchemaProvider.php:186` | `SchemaProvider::fromArray` | 10 | 15 |
| 28 | `lib/Controller/Support/MagicMappedTable.php:53` | `MagicMappedTable::isMapped` | 10 | 14 |
| 29 | `lib/Search/Service/OData/ODataEntityReads.php:253` | `ODataEntityReads::rowMeta` | 10 | 14 |
| 30 | `lib/Service/ExampleSet/ExampleSetRowValues.php:66` | `ExampleSetRowValues::idOf` | 10 | 14 |
| 31 | `lib/Service/Survey/SurveyExportShaper.php:151` | `SurveyExportShaper::answerColumns` | 10 | 14 |
| 32 | `lib/Db/Schema/SchemaJson.php:93` | `SchemaJson::identity` | 10 | 13 |
| 33 | `lib/Files/Service/File/Pdf/PdfResidualCheck.php:244` | `PdfResidualCheck::replaceStatsContext` | 10 | 13 |
| 34 | `lib/Service/Form/JourneyRepeatItemTarget.php:148` | `JourneyRepeatItemTarget::targetOf` | 10 | 13 |
| 35 | `lib/Service/Integration/Providers/OpenProjectProvider.php:282` | `OpenProjectProvider::normalizeRow` | 10 | 13 |
| 36 | `lib/Controller/Support/RelationUrlStamper.php:127` | `RelationUrlStamper::identityOf` | 10 | 12 |
| 37 | `lib/Search/Service/Reporting/ReportStatusHistory.php:378` | `ReportStatusHistory::uuidOf` | 10 | 12 |
| 38 | `lib/Service/Configuration/SeedFileEntry.php:167` | `SeedFileEntry::countsFromResult` | 10 | 12 |
| 39 | `lib/Service/Flow/Timer/FlowTimerFactory.php:336` | `FlowTimerFactory::applyProvenance` | 10 | 12 |
| 40 | `lib/Controller/Support/ObjectRequestParams.php:60` | `ObjectRequestParams::listing` | 10 | 11 |
| 41 | `lib/Mcp/Service/Chat/ContextRetrievalHandler.php:170` | `ContextRetrievalHandler::searchSettings` | 10 | 10 |
| 42 | `lib/Db/MagicMapper/MagicBulkRowPreparer.php:147` | `MagicBulkRowPreparer::identityColumns` | 9 | 23 |
| 43 | `lib/Search/Service/Reporting/HtmlReportWriter.php:139` | `HtmlReportWriter::renderBody` | 9 | 22 |
| 44 | `lib/Service/ExampleSet/ExampleSetFragmentShape.php:293` | `ExampleSetFragmentShape::registration` | 9 | 21 |
| 45 | `lib/Service/Object/InverseRelationPreload.php:240` | `InverseRelationPreload::extractInverseConfig` | 9 | 20 |
| 46 | `lib/Service/Authorization/GrantableRightsIndex.php:321` | `GrantableRightsIndex::dialectVerbs` | 9 | 19 |
| 47 | `lib/Service/Flow/Nodes/ObjectWriteNode.php:802` | `ObjectWriteNode::writtenUuids` | 9 | 19 |
| 48 | `lib/Service/FlowLinkService.php:298` | `FlowLinkService::withOperation` | 9 | 19 |
| 49 | `lib/Listener/ApprovalChainGateListener.php:328` | `ApprovalChainGateListener::resolveTierPositions` | 9 | 18 |
| 50 | `lib/Service/ConfigurationDeployment/DeploymentService.php:206` | `DeploymentService::restoringChange` | 9 | 18 |
| 51 | `lib/Service/Import/BaseImportPass.php:148` | `BaseImportPass::columnPlan` | 9 | 18 |
| 52 | `lib/Service/ObjectServiceMapperAdapter.php:332` | `ObjectServiceMapperAdapter::findAllPaginated` | 9 | 18 |
| 53 | `lib/Search/Service/ViewPersonalState.php:154` | `ViewPersonalState::localView` | 9 | 17 |
| 54 | `lib/Service/Archival/SelectionListSeeder.php:324` | `SelectionListSeeder::rowOf` | 9 | 17 |
| 55 | `lib/Service/Edepot/Transport/RestApiTransport.php:241` | `RestApiTransport::objectResults` | 9 | 17 |
| 56 | `lib/Service/ExampleSet/ExampleSetInstaller.php:1781` | `ExampleSetInstaller::changedPaths` | 9 | 17 |
| 57 | `lib/Service/ExampleSet/ExampleSetSeedHooks.php:160` | `ExampleSetSeedHooks::refusals` | 9 | 17 |
| 58 | `lib/Service/Flow/FlowConsentParking.php:243` | `FlowConsentParking::unreleasableReason` | 9 | 17 |
| 59 | `lib/Service/Import/MatchResolver.php:212` | `MatchResolver::readValue` | 9 | 17 |
| 60 | `lib/Service/Search/SearchResultDeclaration.php:76` | `SearchResultDeclaration::of` | 9 | 17 |
| 61 | `lib/Service/Vocabulary/ConceptLifecycle.php:285` | `ConceptLifecycle::validateAgainstShape` | 9 | 17 |
| 62 | `lib/Federation/OpenRegisterCloudFederationProvider.php:114` | `OpenRegisterCloudFederationProvider::incomingShareParams` | 9 | 16 |
| 63 | `lib/Notification/ReportSubjectRenderer.php:94` | `ReportSubjectRenderer::deliveredMessage` | 9 | 16 |
| 64 | `lib/Search/Service/Reporting/TransparencyCategoryVocabulary.php:57` | `TransparencyCategoryVocabulary::categoriesOf` | 9 | 16 |
| 65 | `lib/Service/Configuration/AppConfigurationRecord.php:159` | `AppConfigurationRecord::declared` | 9 | 16 |
| 66 | `lib/Service/Configuration/AppConfigurationRecord.php:268` | `AppConfigurationRecord::githubSource` | 9 | 16 |
| 67 | `lib/Service/ExampleSet/ExampleSetGrants.php:99` | `ExampleSetGrants::refusal` | 9 | 16 |
| 68 | `lib/Service/Gdpr/ProcessingAnnotationReader.php:57` | `ProcessingAnnotationReader::read` | 9 | 16 |
| 69 | `lib/Service/Hardening/StatementService.php:140` | `StatementService::statementFrom` | 9 | 16 |
| 70 | `lib/Service/Integration/Providers/TalkProvider.php:197` | `TalkProvider::rowFromLink` | 9 | 16 |
| 71 | `lib/Service/Observability/RequestAlertEvaluator.php:348` | `RequestAlertEvaluator::snapshot` | 9 | 16 |
| 72 | `lib/Service/Rbac/RecordMetadataConditions.php:116` | `RecordMetadataConditions::valueIn` | 9 | 16 |
| 73 | `lib/Service/UserMigration/PersonalStateReader.php:228` | `PersonalStateReader::feedTokens` | 9 | 16 |
| 74 | `lib/Service/Anonymisation/EvaluationCorpusReader.php:73` | `EvaluationCorpusReader::fromArray` | 9 | 15 |
| 75 | `lib/Service/Case/Interchange/CmmnPlanWriter.php:276` | `CmmnPlanWriter::writeDefinition` | 9 | 15 |
| 76 | `lib/Service/Flow/Nodes/TransitionNode.php:274` | `TransitionNode::objectIdOf` | 9 | 15 |
| 77 | `lib/Service/Form/FormFieldRules.php:244` | `FormFieldRules::looserConstraints` | 9 | 15 |
| 78 | `lib/Service/Object/SaveObjects.php:1848` | `SaveObjects::rowIdentityCandidates` | 9 | 15 |
| 79 | `lib/Service/ObjectService.php:2257` | `ObjectService::findAllSelection` | 9 | 15 |
| 80 | `lib/Service/UserMigration/PersonalStateRestore.php:191` | `PersonalStateRestore::localWatch` | 9 | 15 |
| 81 | `lib/Db/SearchTrail/SearchTrailFiller.php:76` | `SearchTrailFiller::searchParameters` | 9 | 14 |
| 82 | `lib/Listener/SchemaActionStepDeclarationCheck.php:90` | `SchemaActionStepDeclarationCheck::assertActionStepAuthors` | 9 | 14 |
| 83 | `lib/Notifications/Service/Notification/ScheduledMessageStore.php:171` | `ScheduledMessageStore::columnsOf` | 9 | 14 |
| 84 | `lib/Search/Service/Reporting/ReportDistribution.php:121` | `ReportDistribution::namesValue` | 9 | 14 |
| 85 | `lib/Service/Flow/FlowTriggerRenameCheck.php:236` | `FlowTriggerRenameCheck::watchedFields` | 9 | 14 |
| 86 | `lib/Service/Flow/Nodes/ObjectNotePosting.php:158` | `ObjectNotePosting::presentOrSynced` | 9 | 14 |
| 87 | `lib/Service/Flow/Nodes/ObjectWriteLifecycleImport.php:202` | `ObjectWriteLifecycleImport::targetState` | 9 | 14 |
| 88 | `lib/Service/OpenProjectLinkService.php:651` | `OpenProjectLinkService::normaliseRow` | 9 | 14 |
| 89 | `lib/Service/Task/ApprovalPositionForm.php:75` | `ApprovalPositionForm::declaration` | 9 | 14 |
| 90 | `lib/Service/Translation/GlossaryService.php:265` | `GlossaryService::entry` | 9 | 14 |
| 91 | `lib/Service/Urn/UrnMoveTrail.php:66` | `UrnMoveTrail::movedTo` | 9 | 14 |
| 92 | `lib/Controller/AnalyticsSeriesController.php:141` | `AnalyticsSeriesController::storeSeries` | 9 | 13 |
| 93 | `lib/Controller/SchemasController.php:2231` | `,::updateBodyRefusal` | 9 | 13 |
| 94 | `lib/Controller/Support/AuditListParams.php:354` | `AuditListParams::requestedFilters` | 9 | 13 |
| 95 | `lib/Repair/MigrateRegisterFlowsToTable.php:582` | `MigrateRegisterFlowsToTable::fromArray` | 9 | 13 |
| 96 | `lib/Service/Hinge/ReferencingRecordSummary.php:122` | `ReferencingRecordSummary::resolveStatusField` | 9 | 13 |
| 97 | `lib/Service/Import/ImportErrorsCsv.php:82` | `ImportErrorsCsv::row` | 9 | 13 |
| 98 | `lib/Service/Object/LockHandler.php:627` | `LockHandler::publicLockInfo` | 9 | 13 |
| 99 | `lib/Service/SchemaImport/ProvenanceBlock.php:54` | `ProvenanceBlock::build` | 9 | 13 |
| 100 | `lib/Service/ShippedBaseline/ShippedBaselineStore.php:136` | `ShippedBaselineStore::baselineIn` | 9 | 13 |
| 101 | `lib/Service/Task/TaskSubjectLocator.php:155` | `TaskSubjectLocator::withLocation` | 9 | 13 |
| 102 | `lib/AppHost/Store/Source/GitHubStoreSource.php:431` | `GitHubStoreSource::toCard` | 9 | 12 |
| 103 | `lib/Controller/Support/DraftKeysOnList.php:212` | `DraftKeysOnList::uuidOf` | 9 | 12 |
| 104 | `lib/Listener/ConceptDeleteGuardListener.php:342` | `ConceptDeleteGuardListener::schemeReferenceOf` | 9 | 12 |
| 105 | `lib/Mcp/Service/Chat/ToolParameterSchema.php:49` | `ToolParameterSchema::schemaToParameter` | 9 | 12 |
| 106 | `lib/Search/Service/Reporting/ReportInstanceObjects.php:178` | `ReportInstanceObjects::mergedGroups` | 9 | 12 |
| 107 | `lib/Service/Flow/FlowDryRunWalk.php:152` | `FlowDryRunWalk::step` | 9 | 12 |
| 108 | `lib/Service/Import/InstanceSetUnlistedObjects.php:109` | `InstanceSetUnlistedObjects::unlistedObjects` | 9 | 12 |
| 109 | `lib/Service/Integration/Providers/ShareRow.php:201` | `ShareRow::serviceRowTerms` | 9 | 12 |
| 110 | `lib/Service/ObjectSource/SourceListShape.php:46` | `SourceListShape::declaredQuery` | 9 | 12 |
| 111 | `lib/Controller/Support/DeletedListParams.php:134` | `DeletedListParams::requestedSort` | 9 | 11 |
| 112 | `lib/Listener/DeclaredFlowFactory.php:127` | `DeclaredFlowFactory::applyDeclaration` | 9 | 11 |
| 113 | `lib/Service/Relation/AffectedSet.php:108` | `AffectedSet::visibleNodes` | 9 | 11 |
| 114 | `lib/Controller/Support/SearchTrailQueryParams.php:127` | `SearchTrailQueryParams::sortParams` | 9 | 10 |
| 115 | `lib/Db/MagicMapper/MagicTableIndexer.php:388` | `MagicTableIndexer::wantsArrayGinIndex` | 9 | 10 |
| 116 | `lib/Files/Service/File/PdfSanitizationReport.php:109` | `PdfSanitizationReport::__construct` | 9 | 10 |
| 117 | `lib/Notifications/Service/Notification/NotificationTriggerMatcher.php:260` | `NotificationTriggerMatcher::calculatedChangeMatches` | 9 | 10 |
| 118 | `lib/Service/Case/CasePlanValidation.php:209` | `CasePlanValidation::validateGuards` | 9 | 10 |
| 119 | `lib/Service/File/TiffPageShape.php:95` | `TiffPageShape::__construct` | 9 | 10 |
| 120 | `lib/Service/Search/ContentSnippetFinder.php:148` | `ContentSnippetFinder::matchedHit` | 9 | 10 |
| 121 | `lib/AppHost/Observability/Source/FacetBucketReader.php:57` | `FacetBucketReader::bucketsOf` | 9 | 9 |
| 122 | `lib/Repair/PerArrivalMergePin.php:77` | `PerArrivalMergePin::unpinnedMerge` | 9 | 9 |
| 123 | `lib/Service/Anonymisation/EvaluationCorpusReader.php:122` | `EvaluationCorpusReader::goldSpan` | 9 | 9 |
| 124 | `lib/Service/OwnedWebhookView.php:289` | `]::objectUuidOf` | 9 | 9 |
| 125 | `lib/Service/SchemaImport/Check/ReimportRequest.php:98` | `ReimportRequest::__construct` | 9 | 9 |
| 126 | `lib/Db/FlowRun/FlowRunTerminalItems.php:99` | `FlowRunTerminalItems::countOf` | 9 | 8 |
| 127 | `lib/Controller/Support/ObjectReadOptions.php:77` | `ObjectReadOptions::__construct` | 9 | 7 |
| 128 | `lib/Service/Sync/SourceService.php:189` | `SourceService::validate` | 9 | 7 |
| 129 | `lib/Service/Gdpr/DataSubjectRequestService.php:214` | `DataSubjectRequestService::discover` | 8 | 25 |
| 130 | `lib/Service/Object/SaveObject.php:1604` | `SaveObject::orphanScope` | 8 | 24 |
| 131 | `lib/Service/RetentionService.php:875` | `RetentionService::objectDestructionRefusal` | 8 | 24 |
| 132 | `lib/Service/Anonymisation/PersonRegisterRun.php:119` | `PersonRegisterRun::apply` | 8 | 23 |
| 133 | `lib/Service/SchemaService.php:2046` | `SchemaService::recommendPropertyType` | 8 | 23 |
| 134 | `lib/Service/ExampleSet/ExampleSetPrerequisites.php:256` | `ExampleSetPrerequisites::ensureOrganisations` | 8 | 22 |
| 135 | `lib/Service/Archival/ArchivalDeclarationReader.php:79` | `ArchivalDeclarationReader::read` | 8 | 21 |
| 136 | `lib/Service/Flow/Timer/LifecycleTimerOutcome.php:128` | `LifecycleTimerOutcome::action` | 8 | 21 |
| 137 | `lib/Service/RedactionPolicy/ProfileResolver.php:85` | `ProfileResolver::resolve` | 8 | 21 |
| 138 | `lib/Service/Flow/Nodes/RouterNode.php:254` | `RouterNode::outputFor` | 8 | 20 |
| 139 | `lib/Db/FlowRun.php:608` | `FlowRun::defaultedJson` | 8 | 19 |
| 140 | `lib/Service/Schemas/ReferenceFilterDeclaration.php:169` | `ReferenceFilterDeclaration::condition` | 8 | 19 |
| 141 | `lib/Service/Settings/ConfigurationSettingsHandler.php:398` | `ConfigurationSettingsHandler::storeSubmittedSections` | 8 | 19 |
| 142 | `lib/Service/SharedSchema/RegisterConfigurationLocator.php:148` | `RegisterConfigurationLocator::schemasForRegisterSlug` | 8 | 19 |
| 143 | `lib/Service/View/ViewAlert.php:134` | `ViewAlert::parse` | 8 | 19 |
| 144 | `lib/BulkAction/TransitionAction.php:275` | `TransitionAction::lifecycleState` | 8 | 18 |
| 145 | `lib/Search/Service/ExampleSet/ExampleSetViews.php:216` | `ExampleSetViews::oneShareRefusal` | 8 | 18 |
| 146 | `lib/Service/ExampleSet/ExampleSetMoment.php:129` | `ExampleSetMoment::dayOf` | 8 | 18 |
| 147 | `lib/Service/Export/ExportProfileService.php:457` | `ExportProfileService::applyShape` | 8 | 18 |
| 148 | `lib/Service/Flow/Nodes/WriteFilePlanner.php:90` | `WriteFilePlanner::planFor` | 8 | 18 |
| 149 | `lib/Service/Flow/Oversight/OrganisationHaltCheck.php:131` | `OrganisationHaltCheck::runOrganisation` | 8 | 18 |
| 150 | `lib/Service/Oas/NlGovDateTimeRules.php:125` | `NlGovDateTimeRules::children` | 8 | 18 |
| 151 | `lib/Service/Object/PropertySourceLanguage.php:53` | `PropertySourceLanguage::forProperty` | 8 | 18 |
| 152 | `lib/Service/Object/RenderObject.php:6690` | `RenderObject::fileIdsOfValue` | 8 | 18 |
| 153 | `lib/Service/ObjectSource/DbalAggregator.php:191` | `DbalAggregator::dateBucket` | 8 | 18 |
| 154 | `lib/Service/RetentionService.php:463` | `RetentionService::recalculateActionDate` | 8 | 18 |
| 155 | `lib/Service/Search/ObjectSearchResultFormatter.php:370` | `ObjectSearchResultFormatter::matchedMemberOf` | 8 | 18 |
| 156 | `lib/Service/Survey/SurveyRules.php:167` | `SurveyRules::refuseInvitation` | 8 | 18 |
| 157 | `lib/Db/ObjectEntity.php:1828` | `ObjectEntity::getLockedByRun` | 8 | 17 |
| 158 | `lib/Search/Service/Reporting/ReportRenderService.php:293` | `ReportRenderService::runAggregation` | 8 | 17 |
| 159 | `lib/Service/Archival/ArchiveActionDateCalculator.php:295` | `ArchiveActionDateCalculator::brondatumFromRelation` | 8 | 17 |
| 160 | `lib/Service/Archival/DestructionListTally.php:44` | `DestructionListTally::groupedBySchema` | 8 | 17 |
| 161 | `lib/Service/Export/PdfReportHtml.php:124` | `PdfReportHtml::sectionTitle` | 8 | 17 |
| 162 | `lib/Service/Flow/FlowStepRetry.php:100` | `FlowStepRetry::for` | 8 | 17 |
| 163 | `lib/Service/Flow/Nodes/UserTaskItemPerformers.php:116` | `UserTaskItemPerformers::fallbackForAnEmptyAssignee` | 8 | 17 |
| 164 | `lib/Service/Import/InstanceSetLoader.php:197` | `InstanceSetLoader::schemaRows` | 8 | 17 |
| 165 | `lib/Service/Lifecycle/LifecycleStateValidator.php:370` | `LifecycleStateValidator::hiddenInputHits` | 8 | 17 |
| 166 | `lib/Service/Mail/MailThreadAssembler.php:233` | `MailThreadAssembler::byDate` | 8 | 17 |
| 167 | `lib/Service/Oas/OasPropertySanitizer.php:167` | `OasPropertySanitizer::nested` | 8 | 17 |
| 168 | `lib/Service/Oas/OasPropertySanitizer.php:306` | `OasPropertySanitizer::normaliseType` | 8 | 17 |
| 169 | `lib/Service/Object/FacetEntry.php:123` | `FacetEntry::build` | 8 | 17 |
| 170 | `lib/Service/Object/ObjectCopyIncoming.php:94` | `ObjectCopyIncoming::incomingOutcome` | 8 | 17 |
| 171 | `lib/Service/Object/SaveObject/LifecycleSeed.php:88` | `LifecycleSeed::specOf` | 8 | 17 |
| 172 | `lib/Service/Object/ValidateObject.php:881` | `ValidateObject::transformSelfReference` | 8 | 17 |
| 173 | `lib/Service/Portal/PortalTaskService.php:462` | `PortalTaskService::contentOf` | 8 | 17 |
| 174 | `lib/Service/Rbac/BreakGlassDeclaration.php:146` | `BreakGlassDeclaration::errorsOf` | 8 | 17 |
| 175 | `lib/Db/MagicMapper/MagicBulkRowPreparer.php:283` | `MagicBulkRowPreparer::withExpiry` | 8 | 16 |
| 176 | `lib/Db/MagicMapper/UnionPageLayout.php:187` | `UnionPageLayout::rowInFull` | 8 | 16 |
| 177 | `lib/Dto/BulkSaveOutcome.php:362` | `BulkSaveOutcome::extractRowUuid` | 8 | 16 |
| 178 | `lib/Files/Service/Integration/AttachTargetFilter.php:150` | `AttachTargetFilter::offerableTarget` | 8 | 16 |
| 179 | `lib/Mcp/BuiltIn/ToolInvocationDigest.php:115` | `ToolInvocationDigest::refusalCode` | 8 | 16 |
| 180 | `lib/Notifications/Service/Notification/ForcedChannelPolicy.php:248` | `ForcedChannelPolicy::validate` | 8 | 16 |
| 181 | `lib/Repair/MigrateNotificationSubscriptionsToUserConfig.php:226` | `MigrateNotificationSubscriptionsToUserConfig::migrateRow` | 8 | 16 |
| 182 | `lib/Service/Archival/LinkedRetentionConflictFinder.php:357` | `LinkedRetentionConflictFinder::kindOf` | 8 | 16 |
| 183 | `lib/Service/Calculation/CalculationAnnotationValidator.php:711` | `CalculationAnnotationValidator::validateAggregateRef` | 8 | 16 |
| 184 | `lib/Service/CollectiveLinkService.php:353` | `CollectiveLinkService::hydrateLink` | 8 | 16 |
| 185 | `lib/Service/ExampleSet/ExampleSetInstaller.php:446` | `ExampleSetInstaller::announce` | 8 | 16 |
| 186 | `lib/Service/ExampleSet/ExampleSetInstaller.php:1347` | `ExampleSetInstaller::withObjectJsonFields` | 8 | 16 |
| 187 | `lib/Service/Exchange/ExportKeyDirectory.php:139` | `ExportKeyDirectory::keyRow` | 8 | 16 |
| 188 | `lib/Service/Flow/FlowItems.php:121` | `FlowItems::item` | 8 | 16 |
| 189 | `lib/Service/Flow/Nodes/ObjectNoteSyncConfig.php:61` | `ObjectNoteSyncConfig::validate` | 8 | 16 |
| 190 | `lib/Service/Gdpr/DpiaPatternDetectionService.php:251` | `DpiaPatternDetectionService::tally` | 8 | 16 |
| 191 | `lib/Service/Handoff/HandoffService.php:737` | `HandoffService::declaredHandoffs` | 8 | 16 |
| 192 | `lib/Service/Import/NocoDbApiReader.php:130` | `NocoDbApiReader::table` | 8 | 16 |
| 193 | `lib/Service/Integration/Providers/EmailProvider.php:201` | `EmailProvider::linkEmailFor` | 8 | 16 |
| 194 | `lib/Service/Integration/Providers/FormsProvider.php:411` | `FormsProvider::formData` | 8 | 16 |
| 195 | `lib/Service/Lifecycle/AutoTransitionDecider.php:161` | `AutoTransitionDecider::annotationFor` | 8 | 16 |
| 196 | `lib/Service/Object/ObjectKeyResolver.php:171` | `ObjectKeyResolver::uuidOf` | 8 | 16 |
| 197 | `lib/Service/Party/PartyEntries.php:99` | `PartyEntries::normaliseAddress` | 8 | 16 |
| 198 | `lib/Service/Schemas/PropertyTitles.php:180` | `PropertyTitles::projectedProperty` | 8 | 16 |
| 199 | `lib/BackgroundJob/OriginalRetentionJob.php:238` | `OriginalRetentionJob::nominatedToKeep` | 8 | 15 |
| 200 | `lib/Controller/RegistersController.php:1004` | `RegistersController::updateRefusal` | 8 | 15 |
| 201 | `lib/Controller/Support/RegisterGitHubPublisher.php:179` | `RegisterGitHubPublisher::target` | 8 | 15 |
| 202 | `lib/Db/MagicMapper/MagicIndexDeclarations.php:69` | `MagicIndexDeclarations::wantsEqualityIndex` | 8 | 15 |
| 203 | `lib/Notifications/Service/Notification/ReferrerRecipients.php:201` | `ReferrerRecipients::location` | 8 | 15 |
| 204 | `lib/Search/Service/Aggregation/AggregationQueryShape.php:86` | `AggregationQueryShape::normaliseMetricEntry` | 8 | 15 |
| 205 | `lib/Search/Service/Reporting/ReportGroupedTable.php:75` | `ReportGroupedTable::metrics` | 8 | 15 |
| 206 | `lib/Search/Service/ViewObjectQueries.php:87` | `ViewObjectQueries::calendarSpec` | 8 | 15 |
| 207 | `lib/Service/Archival/DependantRetentionIndex.php:178` | `DependantRetentionIndex::targetOf` | 8 | 15 |
| 208 | `lib/Service/Exchange/InstanceSetEncryption.php:109` | `InstanceSetEncryption::withKey` | 8 | 15 |
| 209 | `lib/Service/Flow/FlowDefinitionBuilder.php:241` | `FlowDefinitionBuilder::refuseLegacyShape` | 8 | 15 |
| 210 | `lib/Service/Form/JourneyFieldNames.php:82` | `JourneyFieldNames::ofWrite` | 8 | 15 |
| 211 | `lib/Service/Integration/Providers/BrpPersonFacts.php:91` | `BrpPersonFacts::displayName` | 8 | 15 |
| 212 | `lib/Service/JsonLd/JsonLdPaginationTerms.php:81` | `JsonLdPaginationTerms::buildNextLink` | 8 | 15 |
| 213 | `lib/Service/Merge/MergeService.php:1065` | `MergeService::isReversible` | 8 | 15 |
| 214 | `lib/Service/Object/ValidateObject.php:1886` | `ValidateObject::childSchemas` | 8 | 15 |
| 215 | `lib/Service/Observability/RequestMetricsStore.php:241` | `RequestMetricsStore::cacheTotals` | 8 | 15 |
| 216 | `lib/Service/Rbac/BreakGlassDeclaration.php:121` | `BreakGlassDeclaration::fromBlock` | 8 | 15 |
| 217 | `lib/Service/Schema/PropertyRenameDeclarations.php:95` | `PropertyRenameDeclarations::retireAfter` | 8 | 15 |
| 218 | `lib/Service/SearchTrailQueryConfig.php:76` | `SearchTrailQueryConfig::paging` | 8 | 15 |
| 219 | `lib/Service/Settings/AnonymisationSettingsForm.php:150` | `AnonymisationSettingsForm::readableAnonymisation` | 8 | 15 |
| 220 | `lib/Service/Settings/AnonymisationSettingsNormaliser.php:130` | `AnonymisationSettingsNormaliser::withNormalisedSources` | 8 | 15 |
| 221 | `lib/Service/SettingsService.php:718` | `SettingsService::hasPostgresExtension` | 8 | 15 |
| 222 | `lib/Db/RegisterActionStepGuard.php:68` | `RegisterActionStepGuard::assertAuthors` | 8 | 14 |
| 223 | `lib/Db/SchemaMapper/AccessDeclarationChecks.php:337` | `AccessDeclarationChecks::auditsWithoutRead` | 8 | 14 |
| 224 | `lib/Notifications/Service/Timeline/NoteByline.php:93` | `NoteByline::author` | 8 | 14 |
| 225 | `lib/Search/Service/Reporting/ReportJsonSection.php:46` | `ReportJsonSection::pick` | 8 | 14 |
| 226 | `lib/Search/Service/Reporting/ReportRowList.php:97` | `ReportRowList::__construct` | 8 | 14 |
| 227 | `lib/Search/Service/Reporting/ReportRowList.php:160` | `ReportRowList::fieldColumn` | 8 | 14 |
| 228 | `lib/Service/AnalyticsLinkService.php:578` | `AnalyticsLinkService::fetchReportInfo` | 8 | 14 |
| 229 | `lib/Service/Archival/ArchivalNominationService.php:316` | `ArchivalNominationService::graphFinal` | 8 | 14 |
| 230 | `lib/Service/Archival/ArchivalRetentionOverview.php:129` | `ArchivalRetentionOverview::holdRow` | 8 | 14 |
| 231 | `lib/Service/Archival/ArchivalTransferOverview.php:79` | `ArchivalTransferOverview::transferRow` | 8 | 14 |
| 232 | `lib/Service/Archival/NominationDerivation.php:106` | `NominationDerivation::fromSelectionList` | 8 | 14 |
| 233 | `lib/Service/ExampleSet/ExampleSetArchival.php:244` | `ExampleSetArchival::putBack` | 8 | 14 |
| 234 | `lib/Service/ExampleSet/ExampleSetProfiles.php:131` | `ExampleSetProfiles::absenceOf` | 8 | 14 |
| 235 | `lib/Service/File/PdfTextLayerWords.php:260` | `PdfTextLayerWords::runOf` | 8 | 14 |
| 236 | `lib/Service/File/RegisterFilesSharePolicy.php:57` | `RegisterFilesSharePolicy::settingOf` | 8 | 14 |
| 237 | `lib/Service/Flow/FlowNextHint.php:67` | `FlowNextHint::declared` | 8 | 14 |
| 238 | `lib/Service/Flow/FlowRunEvents.php:134` | `FlowRunEvents::declaredBy` | 8 | 14 |
| 239 | `lib/Service/Form/AllErrorsObjectSchema.php:128` | `AllErrorsObjectSchema::keywordGroups` | 8 | 14 |
| 240 | `lib/Service/Lifecycle/LifecycleActionListing.php:234` | `LifecycleActionListing::delegatedActions` | 8 | 14 |
| 241 | `lib/Service/Object/FacetSchemaScope.php:56` | `FacetSchemaScope::forQuery` | 8 | 14 |
| 242 | `lib/Service/Object/OwnIdProperty.php:135` | `OwnIdProperty::isInjected` | 8 | 14 |
| 243 | `lib/Service/Object/ValidateObject.php:1678` | `ValidateObject::collectComputedProperties` | 8 | 14 |
| 244 | `lib/Service/ObjectAction/ObjectActionElevation.php:273` | `ObjectActionElevation::hasWildcard` | 8 | 14 |
| 245 | `lib/Service/ProcessingAttribution.php:59` | `ProcessingAttribution::activityUuid` | 8 | 14 |
| 246 | `lib/Service/Quota/ObjectQuotaService.php:79` | `ObjectQuotaService::limitFor` | 8 | 14 |
| 247 | `lib/Service/Rules/RuleScope.php:48` | `RuleScope::fromDeclaration` | 8 | 14 |
| 248 | `lib/Service/Search/VectorResultFilter.php:265` | `VectorResultFilter::insideAnyScope` | 8 | 14 |
| 249 | `lib/Service/Shacl/ShapesSource.php:124` | `ShapesSource::forRefresh` | 8 | 14 |
| 250 | `lib/Service/Task/TaskFormCompletion.php:196` | `TaskFormCompletion::uncheckedItems` | 8 | 14 |
| 251 | `lib/Command/AdoptLeafOrganisationsCommand.php:791` | `AdoptLeafOrganisationsCommand::resolveUuid` | 8 | 13 |
| 252 | `lib/Db/MagicMapper/MagicObjectReferenceShape.php:76` | `MagicObjectReferenceShape::resolveObjectReference` | 8 | 13 |
| 253 | `lib/Db/Schema/SchemaJson.php:192` | `SchemaJson::composition` | 8 | 13 |
| 254 | `lib/Files/Service/File/Pdf/PdfEmbeddedFileStripper.php:116` | `PdfEmbeddedFileStripper::archivalAttachment` | 8 | 13 |
| 255 | `lib/Notifications/Service/Notification/DigestScheduleEvaluator.php:63` | `DigestScheduleEvaluator::isValidDigestSpec` | 8 | 13 |
| 256 | `lib/Reference/TeamResourceDeclaration.php:65` | `TeamResourceDeclaration::of` | 8 | 13 |
| 257 | `lib/Repair/SeedTaskFixtures.php:266` | `SeedTaskFixtures::insertAudit` | 8 | 13 |
| 258 | `lib/Search/Service/Reporting/ReportGroupedTable.php:254` | `ReportGroupedTable::row` | 8 | 13 |
| 259 | `lib/Search/Service/Reporting/ReportStatusHistory.php:196` | `ReportStatusHistory::changeOf` | 8 | 13 |
| 260 | `lib/Search/Service/Reporting/SpreadsheetReportWriter.php:419` | `SpreadsheetReportWriter::describeSource` | 8 | 13 |
| 261 | `lib/Service/Archival/AnonymisationCandidates.php:224` | `AnonymisationCandidates::profileBlock` | 8 | 13 |
| 262 | `lib/Service/CalendarEvent/VeventCodec.php:299` | `VeventCodec::veventReminderMinutes` | 8 | 13 |
| 263 | `lib/Service/Edepot/MdtoSourceReader.php:430` | `MdtoSourceReader::legalHoldRestriction` | 8 | 13 |
| 264 | `lib/Service/Flow/FlowConsentParking.php:379` | `FlowConsentParking::parkedAt` | 8 | 13 |
| 265 | `lib/Service/Flow/FlowWebhookSecrets.php:144` | `FlowWebhookSecrets::find` | 8 | 13 |
| 266 | `lib/Service/Flow/MacroRunChanges.php:106` | `MacroRunChanges::changeOf` | 8 | 13 |
| 267 | `lib/Service/Flow/Nodes/EntityReadNode.php:230` | `EntityReadNode::validateConfig` | 8 | 13 |
| 268 | `lib/Service/Form/FormDefinitionResolver.php:176` | `FormDefinitionResolver::destinationWrites` | 8 | 13 |
| 269 | `lib/Service/Object/SaveObject/FilePropertyHandler.php:226` | `FilePropertyHandler::isFileInSchema` | 8 | 13 |
| 270 | `lib/Service/Object/SaveObject/FilePropertyHandler.php:684` | `FilePropertyHandler::processFileObjectInput` | 8 | 13 |
| 271 | `lib/Service/Object/SaveObject/ReferenceValidator.php:91` | `ReferenceValidator::validateProperty` | 8 | 13 |
| 272 | `lib/Service/Rbac/AccessDeclarationValidators.php:107` | `AccessDeclarationValidators::hierarchyParentOf` | 8 | 13 |
| 273 | `lib/Controller/RevertController.php:176` | `=>::revertPoint` | 8 | 12 |
| 274 | `lib/Controller/Support/ObjectActionSelectionAnswers.php:59` | `ObjectActionSelectionAnswers::selectedRow` | 8 | 12 |
| 275 | `lib/Listener/ObjectQuotaListener.php:160` | `ObjectQuotaListener::quotaScopeOf` | 8 | 12 |
| 276 | `lib/Mcp/Service/Chat/RetrievedSource.php:70` | `RetrievedSource::toArray` | 8 | 12 |
| 277 | `lib/Notifications/BackgroundJob/TaskScheduledNotificationJob.php:133` | `TaskScheduledNotificationJob::scheduledTrigger` | 8 | 12 |
| 278 | `lib/Search/Service/Aggregation/AggregateReportEnvelope.php:273` | `AggregateReportEnvelope::keyColumns` | 8 | 12 |
| 279 | `lib/Search/Service/OData/ODataEntityTypes.php:131` | `ODataEntityTypes::edmType` | 8 | 12 |
| 280 | `lib/Service/AuditRetentionResolver.php:226` | `AuditRetentionResolver::indefiniteSource` | 8 | 12 |
| 281 | `lib/Service/Bag/BagAddressLookup.php:272` | `BagAddressLookup::answer` | 8 | 12 |
| 282 | `lib/Service/CollectiveLinkService.php:719` | `CollectiveLinkService::applyPageInfo` | 8 | 12 |
| 283 | `lib/Service/Configuration/AppImportJobRecorder.php:195` | `AppImportJobRecorder::jobRow` | 8 | 12 |
| 284 | `lib/Service/File/FilePropertyRules.php:46` | `FilePropertyRules::fileConfigOf` | 8 | 12 |
| 285 | `lib/Service/Flow/FlowDocumentSteps.php:75` | `FlowDocumentSteps::stepFrom` | 8 | 12 |
| 286 | `lib/Service/FlowLinkService.php:405` | `FlowLinkService::pickerRow` | 8 | 12 |
| 287 | `lib/Service/Form/FormFieldRules.php:183` | `FormFieldRules::enumOf` | 8 | 12 |
| 288 | `lib/Service/GraphQL/ListAggregations.php:133` | `ListAggregations::validatorInput` | 8 | 12 |
| 289 | `lib/Service/Import/BaserowCells.php:73` | `BaserowCells::optionLabel` | 8 | 12 |
| 290 | `lib/Service/Import/ExportedObjectUuid.php:45` | `ExportedObjectUuid::of` | 8 | 12 |
| 291 | `lib/Service/Rbac/HierarchyColumnCatalogue.php:343` | `HierarchyColumnCatalogue::tablesFromRows` | 8 | 12 |
| 292 | `lib/Service/Schema/PropertyRenameDeclarations.php:175` | `PropertyRenameDeclarations::undeclaredRename` | 8 | 12 |
| 293 | `lib/Service/SchemaImport/SnapshotProvenanceMigration.php:84` | `SnapshotProvenanceMigration::presetFor` | 8 | 12 |
| 294 | `lib/Service/Shacl/SchemaClassIri.php:44` | `SchemaClassIri::of` | 8 | 12 |
| 295 | `lib/Service/Survivorship/SurvivorshipResolver.php:384` | `SurvivorshipResolver::competingValues` | 8 | 12 |
| 296 | `lib/Service/Task/TaskFieldReader.php:131` | `TaskFieldReader::checklistItem` | 8 | 12 |
| 297 | `lib/Db/SchemaMapper/SchemaReferenceSearch.php:66` | `SchemaReferenceSearch::propertyReferences` | 8 | 11 |
| 298 | `lib/Files/Controller/FilesController.php:1905` | `FilesController::normalizeSingleFile` | 8 | 11 |
| 299 | `lib/Listener/CalculationOnSaveListener.php:239` | `CalculationOnSaveListener::isDue` | 8 | 11 |
| 300 | `lib/Search/Controller/Support/ViewEdits.php:111` | `ViewEdits::patchedDefinition` | 8 | 11 |

## Unit interfacing (parameters)

| # | file:line | unit | measure | lines |
|---|---|---|---|---|
| 1 | `lib/Service/Object/RenderObject.php:2324` | `RenderObject::renderEntity` | 12 | 19 |
| 2 | `lib/Service/FileService.php:1509` | `FileService::addFile` | 10 | 24 |
| 3 | `lib/Mcp/Attribute/McpTool.php:130` | `McpTool::__construct` | 10 | 13 |
| 4 | `lib/Db/SchemaMapper.php:2232` | `SchemaMapper::findAll` | 8 | 15 |
| 5 | `lib/Db/Flow/FlowSelection.php:49` | `FlowSelection::__construct` | 8 | 11 |
| 6 | `lib/Db/SchemaMapper.php:2076` | `SchemaMapper::findBySlug` | 7 | 16 |
| 7 | `lib/Service/RegisterService.php:159` | `RegisterService::findAll` | 7 | 16 |
| 8 | `lib/Service/Credential/CredentialBrokerService.php:168` | `CredentialBrokerService::request` | 7 | 14 |
| 9 | `lib/Db/MagicMapper.php:16980` | `MagicMapper::searchObjectsPaginated` | 7 | 12 |
| 10 | `lib/Dto/DeepLinkRegistration.php:65` | `DeepLinkRegistration::__construct` | 7 | 10 |
| 11 | `lib/Service/FileService.php:2025` | `FileService::anonymizeDocument` | 6 | 20 |
| 12 | `lib/Service/AuthorizationService.php:123` | `AuthorizationService::__construct` | 6 | 17 |
| 13 | `lib/Service/SettingsService.php:200` | `SettingsService::__construct` | 6 | 17 |
| 14 | `lib/Db/ConfigurationMapper.php:559` | `ConfigurationMapper::findAll` | 6 | 16 |
| 15 | `lib/Service/Config/FederatedConfigService.php:319` | `FederatedConfigService::publish` | 6 | 16 |
| 16 | `lib/Service/FileService.php:1619` | `FileService::saveFile` | 6 | 15 |
| 17 | `lib/Notifications/Service/Notification/AnnotationNotificationDispatcher.php:175` | `AnnotationNotificationDispatcher::__construct` | 6 | 14 |
| 18 | `lib/Controller/CaseController.php:208` | `CaseController::create` | 6 | 13 |
| 19 | `lib/Service/TaskService.php:125` | `TaskService::__construct` | 6 | 13 |
| 20 | `lib/Db/AuditTrailMapper.php:3882` | `createAuditTrailEntry` | 6 | 12 |
| 21 | `lib/Db/MagicMapper.php:13687` | `MagicMapper::find` | 6 | 12 |
| 22 | `lib/Event/AppWebhookEvents.php:123` | `AppWebhookEvents::declare` | 6 | 12 |
| 23 | `lib/Notifications/Service/Notification/RuleFiring.php:155` | `RuleFiring::__construct` | 6 | 12 |
| 24 | `lib/Service/Anonymisation/BackendInfo.php:68` | `BackendInfo::__construct` | 6 | 12 |
| 25 | `lib/Service/Configuration/ImportHandler.php:2401` | `ImportHandler::importFromJson` | 6 | 12 |
| 26 | `lib/Service/Handoff/HandoffService.php:262` | `HandoffService::execute` | 6 | 12 |
| 27 | `lib/Service/Lifecycle/TransitionEngineModes.php:74` | `TransitionEngineModes::__construct` | 6 | 12 |
| 28 | `lib/Db/MagicMapper/TableStructureSync.php:57` | `TableStructureSync::__construct` | 6 | 11 |
| 29 | `lib/Event/ObjectEventSubscription.php:338` | `ObjectEventSubscription::subscribe` | 6 | 11 |
| 30 | `lib/Service/ConfigurationService.php:414` | `ConfigurationService::importFromJson` | 6 | 11 |
| 31 | `lib/Db/MagicMapper.php:16345` | `MagicMapper::searchObjects` | 6 | 10 |
| 32 | `lib/Db/MagicMapper.php:16658` | `MagicMapper::countSearchObjects` | 6 | 10 |
| 33 | `lib/Event/FolderAccessDeniedEvent.php:46` | `FolderAccessDeniedEvent::__construct` | 6 | 10 |
| 34 | `lib/AppHost/Observability/MetricDescriptor.php:83` | `MetricDescriptor::__construct` | 6 | 9 |
| 35 | `lib/Contract/ObjectFindOptions.php:48` | `ObjectFindOptions::__construct` | 6 | 9 |
| 36 | `lib/Contract/ObjectSaveOptions.php:52` | `ObjectSaveOptions::__construct` | 6 | 9 |
| 37 | `lib/Controller/Support/AccessLinkDomain.php:51` | `AccessLinkDomain::__construct` | 6 | 9 |
| 38 | `lib/Controller/Support/ObjectRelationGraphServices.php:50` | `ObjectRelationGraphServices::__construct` | 6 | 9 |
| 39 | `lib/Db/MagicMapper/MagicTableHandler.php:71` | `MagicTableHandler::__construct` | 6 | 9 |
| 40 | `lib/Files/Controller/Support/FileStore.php:50` | `FileStore::__construct` | 6 | 9 |
| 41 | `lib/Files/Service/ProvidedTextRequest.php:46` | `ProvidedTextRequest::__construct` | 6 | 9 |
| 42 | `lib/Files/Service/Sharing/AccessLinkReaderSources.php:51` | `AccessLinkReaderSources::__construct` | 6 | 9 |
| 43 | `lib/Kernel/Contracts/Core/UsedAccessLink.php:46` | `UsedAccessLink::__construct` | 6 | 9 |
| 44 | `lib/Kernel/Contracts/Value/DestructionQuery.php:60` | `DestructionQuery::__construct` | 6 | 9 |
| 45 | `lib/Kernel/Contracts/Value/GitHubIssueSelection.php:40` | `GitHubIssueSelection::__construct` | 6 | 9 |
| 46 | `lib/Kernel/Contracts/Value/NoteDraft.php:83` | `NoteDraft::__construct` | 6 | 9 |
| 47 | `lib/Notifications/Controller/Support/NotesControllerServices.php:51` | `NotesControllerServices::__construct` | 6 | 9 |
| 48 | `lib/Search/Service/Reporting/ReportTemplateGenerator.php:97` | `ReportTemplateGenerator::__construct` | 6 | 9 |
| 49 | `lib/Service/AuditHashService.php:285` | `AuditHashService::__construct` | 6 | 9 |
| 50 | `lib/Service/Config/RepoFilesPublish.php:54` | `RepoFilesPublish::__construct` | 6 | 9 |
| 51 | `lib/Service/Credential/CredentialPrincipals.php:54` | `CredentialPrincipals::__construct` | 6 | 9 |
| 52 | `lib/Service/File/DocumentAnonymization.php:48` | `DocumentAnonymization::__construct` | 6 | 9 |
| 53 | `lib/Service/File/ImageRegion.php:52` | `ImageRegion::__construct` | 6 | 9 |
| 54 | `lib/Service/Import/BaseImportPass.php:60` | `BaseImportPass::__construct` | 6 | 9 |
| 55 | `lib/Service/Import/RecordImport/RecordImportRequest.php:45` | `RecordImportRequest::__construct` | 6 | 9 |
| 56 | `lib/Service/Lifecycle/LifecycleScheduleStep.php:46` | `LifecycleScheduleStep::__construct` | 6 | 9 |
| 57 | `lib/Service/Lifecycle/LifecycleStaticMode.php:59` | `LifecycleStaticMode::__construct` | 6 | 9 |
| 58 | `lib/Service/Object/DeletionOptions.php:52` | `DeletionOptions::__construct` | 6 | 9 |
| 59 | `lib/Service/Object/ObjectFindRequest.php:44` | `ObjectFindRequest::__construct` | 6 | 9 |
| 60 | `lib/Service/Query/RelatedRowFilter.php:78` | `RelatedRowFilter::__construct` | 6 | 9 |
| 61 | `lib/Service/Shacl/ShaclResult.php:45` | `ShaclResult::__construct` | 6 | 9 |
| 62 | `lib/Service/Aggregation/AggregationRunner.php:244` | `AggregationRunner::__construct` | 5 | 26 |
| 63 | `lib/Service/Integration/Providers/MessageDispatchProvider.php:253` | `MessageDispatchProvider::dispatch` | 5 | 25 |
| 64 | `lib/Calendar/ObjectDateCalendar.php:141` | `ObjectDateCalendar::search` | 5 | 16 |
| 65 | `lib/Calendar/RegisterCalendar.php:177` | `RegisterCalendar::search` | 5 | 16 |
| 66 | `lib/Service/Flow/FlowItems.php:121` | `FlowItems::item` | 5 | 16 |
| 67 | `lib/Service/Integration/LeafDescriptor.php:247` | `LeafDescriptor::__construct` | 5 | 16 |
| 68 | `lib/Db/MagicMapper.php:14001` | `MagicMapper::markSeen` | 5 | 15 |
| 69 | `lib/Event/ObjectEventSubscription.php:287` | `ObjectEventSubscription::register` | 5 | 15 |
| 70 | `lib/Files/Service/File/ObjectFileMigration.php:166` | `ObjectFileMigration::__construct` | 5 | 15 |
| 71 | `lib/Service/Config/FederatedConfigService.php:624` | `FederatedConfigService::fetchPackage` | 5 | 15 |
| 72 | `lib/Service/Merge/MergeService.php:218` | `MergeService::__construct` | 5 | 15 |
| 73 | `lib/Service/Credential/OutsideVaultConnection.php:59` | `OutsideVaultConnection::__construct` | 5 | 14 |
| 74 | `lib/Service/Form/AllErrorsSchemaParser.php:74` | `AllErrorsSchemaParser::parseSchemaKeywords` | 5 | 14 |
| 75 | `lib/Service/RetentionService.php:153` | `RetentionService::__construct` | 5 | 14 |
| 76 | `lib/Files/Service/File/SanitizationReport.php:145` | `SanitizationReport::__construct` | 5 | 13 |
| 77 | `lib/Mcp/Db/AgentMapper.php:302` | `AgentMapper::findAll` | 5 | 13 |
| 78 | `lib/Service/ObjectSource/OrganisationObjectSourceProvider.php:140` | `OrganisationObjectSourceProvider::__construct` | 5 | 13 |
| 79 | `lib/Service/Operations/ConsistencyCheckService.php:82` | `ConsistencyCheckService::__construct` | 5 | 13 |
| 80 | `lib/Service/Sharing/AccessLinkTerms.php:79` | `AccessLinkTerms::__construct` | 5 | 13 |
| 81 | `lib/Files/Controller/FilesController.php:3012` | `FilesController::restoreVersion` | 5 | 12 |
| 82 | `lib/Service/Edepot/MdtoXmlGenerator.php:170` | `MdtoXmlGenerator::__construct` | 5 | 12 |
| 83 | `lib/Controller/ChunkedUploadController.php:112` | `ChunkedUploadController::part` | 5 | 11 |
| 84 | `lib/Controller/TaskController.php:780` | `=>::complete` | 5 | 11 |
| 85 | `lib/Db/AuditTrailMapper.php:712` | `findAll` | 5 | 11 |
| 86 | `lib/Contract/LockRequest.php:59` | `LockRequest::__construct` | 5 | 10 |
| 87 | `lib/Event/CustomScopeEvaluatedEvent.php:56` | `CustomScopeEvaluatedEvent::__construct` | 5 | 10 |
| 88 | `lib/Event/CustomScopeEvaluatingEvent.php:73` | `CustomScopeEvaluatingEvent::__construct` | 5 | 10 |
| 89 | `lib/Service/ConditionMatcher.php:146` | `ConditionMatcher::__construct` | 5 | 10 |
| 90 | `lib/Service/FileService.php:1564` | `FileService::uploadFor` | 5 | 10 |
| 91 | `lib/AppHost/Controller/GenericDashboardController.php:73` | `GenericDashboardController::__construct` | 5 | 9 |
| 92 | `lib/AppHost/Controller/GenericMetricsController.php:76` | `GenericMetricsController::__construct` | 5 | 9 |
| 93 | `lib/Collaboration/ObjectMembership.php:125` | `ObjectMembership::__construct` | 5 | 9 |
| 94 | `lib/Controller/Support/ObjectReadBatch.php:81` | `ObjectReadBatch::__construct` | 5 | 9 |
| 95 | `lib/Db/MagicMapper/MagicPostgresIndexes.php:51` | `MagicPostgresIndexes::__construct` | 5 | 9 |
| 96 | `lib/Db/SearchTrailMapper.php:100` | `SearchTrailMapper::__construct` | 5 | 9 |
| 97 | `lib/Event/ActionEvaluatedEvent.php:66` | `ActionEvaluatedEvent::__construct` | 5 | 9 |
| 98 | `lib/Event/DecisionChangeRequestedEvent.php:73` | `DecisionChangeRequestedEvent::__construct` | 5 | 9 |
| 99 | `lib/Event/RegistrySubscriptionRequestedEvent.php:53` | `RegistrySubscriptionRequestedEvent::__construct` | 5 | 9 |
| 100 | `lib/Event/WebhookDeliveryRequestedEvent.php:62` | `WebhookDeliveryRequestedEvent::__construct` | 5 | 9 |
| 101 | `lib/Exception/RuleRefusedException.php:47` | `RuleRefusedException::__construct` | 5 | 9 |
| 102 | `lib/Exception/SchemaNotInRegisterException.php:86` | `SchemaNotInRegisterException::__construct` | 5 | 9 |
| 103 | `lib/Files/Service/File/AnonymisedEmlAttachment.php:53` | `AnonymisedEmlAttachment::__construct` | 5 | 9 |
| 104 | `lib/Notifications/Service/Notification/RuleMessageRenderer.php:59` | `RuleMessageRenderer::__construct` | 5 | 9 |
| 105 | `lib/Notifications/Service/Notification/ScheduledMessageScheduler.php:75` | `ScheduledMessageScheduler::__construct` | 5 | 9 |
| 106 | `lib/Notifications/Service/Notification/TalkSender.php:61` | `TalkSender::__construct` | 5 | 9 |
| 107 | `lib/Service/File/MalwareScanGate.php:66` | `MalwareScanGate::__construct` | 5 | 9 |
| 108 | `lib/Service/Flow/Timer/TermQuery.php:51` | `TermQuery::__construct` | 5 | 9 |
| 109 | `lib/Service/Mcp/McpAgentScopeServices.php:57` | `McpAgentScopeServices::__construct` | 5 | 9 |
| 110 | `lib/Service/Rules/AdministeredValidationEnforcer.php:61` | `AdministeredValidationEnforcer::__construct` | 5 | 9 |
| 111 | `lib/Service/Survey/SurveyAnswering.php:88` | `SurveyAnswering::__construct` | 5 | 9 |
| 112 | `lib/AppHost/Observability/MetricSample.php:68` | `MetricSample::single` | 5 | 8 |
| 113 | `lib/AppHost/Scheduling/CompiledScheduleFlow.php:49` | `CompiledScheduleFlow::__construct` | 5 | 8 |
| 114 | `lib/AppHost/Scheduling/ScheduleFlowSync.php:53` | `ScheduleFlowSync::__construct` | 5 | 8 |
| 115 | `lib/BackgroundJob/Support/ActorForwardingServices.php:48` | `ActorForwardingServices::__construct` | 5 | 8 |
| 116 | `lib/BackgroundJob/Support/FlowClaimReaper.php:60` | `FlowClaimReaper::__construct` | 5 | 8 |
| 117 | `lib/Capabilities/IntegrationsCapabilityServices.php:51` | `IntegrationsCapabilityServices::__construct` | 5 | 8 |
| 118 | `lib/Contract/ObjectDeletion.php:57` | `ObjectDeletion::__construct` | 5 | 8 |
| 119 | `lib/Contract/RegisterSlugResolution.php:73` | `RegisterSlugResolution::__construct` | 5 | 8 |
| 120 | `lib/Controller/Support/CalendarEventsControllerServices.php:48` | `CalendarEventsControllerServices::__construct` | 5 | 8 |
| 121 | `lib/Controller/Support/RegistersControllerServices.php:42` | `RegistersControllerServices::__construct` | 5 | 8 |
| 122 | `lib/Db/MagicMapper/MagicFacetHandler.php:181` | `MagicFacetHandler::__construct` | 5 | 8 |
| 123 | `lib/Db/SchemaMapper/SchemaMapperServices.php:54` | `SchemaMapperServices::__construct` | 5 | 8 |
| 124 | `lib/Db/TaskInboxAnchor.php:62` | `TaskInboxAnchor::__construct` | 5 | 8 |
| 125 | `lib/Db/TaskInboxFilter.php:45` | `TaskInboxFilter::__construct` | 5 | 8 |
| 126 | `lib/Event/PermissionVerb.php:49` | `PermissionVerb::__construct` | 5 | 8 |
| 127 | `lib/Files/Controller/Support/FileSettingsControllerServices.php:48` | `FileSettingsControllerServices::__construct` | 5 | 8 |
| 128 | `lib/Files/Controller/Support/FileSidebarControllerServices.php:42` | `FileSidebarControllerServices::__construct` | 5 | 8 |
| 129 | `lib/Files/Controller/Support/FileTextDomain.php:47` | `FileTextDomain::__construct` | 5 | 8 |
| 130 | `lib/Files/Service/File/ManualEntityRecording.php:47` | `ManualEntityRecording::__construct` | 5 | 8 |
| 131 | `lib/Files/Service/File/ManualEntityWrite.php:49` | `ManualEntityWrite::__construct` | 5 | 8 |
| 132 | `lib/Files/Service/File/SanitizationHiddenCounts.php:46` | `SanitizationHiddenCounts::__construct` | 5 | 8 |
| 133 | `lib/Files/Service/TextExtraction/AnalyzeCall.php:42` | `AnalyzeCall::__construct` | 5 | 8 |
| 134 | `lib/Files/Service/TextExtraction/TextExtractionReaders.php:38` | `TextExtractionReaders::__construct` | 5 | 8 |
| 135 | `lib/Files/Service/TextExtraction/TextExtractionStorage.php:46` | `TextExtractionStorage::__construct` | 5 | 8 |
| 136 | `lib/Kernel/Contracts/Core/ObjectAuditEntry.php:42` | `ObjectAuditEntry::__construct` | 5 | 8 |
| 137 | `lib/Kernel/Contracts/Integrations/HandoffRequest.php:51` | `HandoffRequest::__construct` | 5 | 8 |
| 138 | `lib/Kernel/Contracts/KeywordChunkSearch.php:48` | `KeywordChunkSearch::__construct` | 5 | 8 |
| 139 | `lib/Kernel/Contracts/ListQuery.php:59` | `ListQuery::__construct` | 5 | 8 |
| 140 | `lib/Kernel/Contracts/StructurePreservation.php:112` | `StructurePreservation::__construct` | 5 | 8 |
| 141 | `lib/Kernel/Contracts/Value/DocumentAnonymisationOptions.php:44` | `DocumentAnonymisationOptions::__construct` | 5 | 8 |
| 142 | `lib/Kernel/Contracts/Value/NewConversation.php:46` | `NewConversation::__construct` | 5 | 8 |
| 143 | `lib/Kernel/Contracts/Value/WordReplacementRequest.php:52` | `WordReplacementRequest::__construct` | 5 | 8 |
| 144 | `lib/Listener/ObjectChangeListener.php:95` | `ObjectChangeListener::__construct` | 5 | 8 |
| 145 | `lib/Mcp/BuiltIn/SchemasToolProvider.php:67` | `SchemasToolProvider::__construct` | 5 | 8 |
| 146 | `lib/Mcp/Tool/ObjectsTool.php:173` | `ObjectsTool::searchObjects` | 5 | 8 |
| 147 | `lib/Notifications/Service/Notification/ChannelSet.php:46` | `ChannelSet::__construct` | 5 | 8 |
| 148 | `lib/Notifications/Service/Notification/DeliveryLedger.php:46` | `DeliveryLedger::__construct` | 5 | 8 |
| 149 | `lib/Notifications/Service/Notification/EmailSender.php:69` | `EmailSender::__construct` | 5 | 8 |
| 150 | `lib/Notifications/Service/Notification/MessageChannels.php:43` | `MessageChannels::__construct` | 5 | 8 |
| 151 | `lib/Notifications/Service/Notification/MessageRendering.php:48` | `MessageRendering::__construct` | 5 | 8 |
| 152 | `lib/Notifications/Service/Notification/NoteTriggerContext.php:75` | `NoteTriggerContext::__construct` | 5 | 8 |
| 153 | `lib/Notifications/Service/Notification/RecipientSource.php:41` | `RecipientSource::__construct` | 5 | 8 |
| 154 | `lib/Search/Service/Reporting/ReportRenderService.php:86` | `ReportRenderService::__construct` | 5 | 8 |
| 155 | `lib/Search/Service/Reporting/TransparencyReportRequest.php:44` | `TransparencyReportRequest::__construct` | 5 | 8 |
| 156 | `lib/Service/Anonymisation/OriginalCustodyService.php:70` | `OriginalCustodyService::__construct` | 5 | 8 |
| 157 | `lib/Service/Anonymisation/PersonRegisterRun.php:67` | `PersonRegisterRun::__construct` | 5 | 8 |
| 158 | `lib/Service/ApiCaller/ApiCallObservation.php:48` | `ApiCallObservation::__construct` | 5 | 8 |
| 159 | `lib/Service/Authorization/PermissionMatrixRequest.php:51` | `PermissionMatrixRequest::__construct` | 5 | 8 |
| 160 | `lib/Service/Authorization/ServiceAccountRequest.php:44` | `ServiceAccountRequest::__construct` | 5 | 8 |
| 161 | `lib/Service/BugReport/SupportLogService.php:57` | `SupportLogService::__construct` | 5 | 8 |
| 162 | `lib/Service/CapturedTime.php:58` | `CapturedTime::__construct` | 5 | 8 |
| 163 | `lib/Service/Configuration/GitHubHandler.php:59` | `GitHubHandler::__construct` | 5 | 8 |
| 164 | `lib/Service/Configuration/ImportHandlerServices.php:49` | `ImportHandlerServices::__construct` | 5 | 8 |
| 165 | `lib/Service/Configuration/SeedReport.php:66` | `SeedReport::__construct` | 5 | 8 |
| 166 | `lib/Service/Connection/ConnectionHealthReport.php:45` | `ConnectionHealthReport::__construct` | 5 | 8 |
| 167 | `lib/Service/Credential/InjectableSecretPath.php:45` | `InjectableSecretPath::__construct` | 5 | 8 |
| 168 | `lib/Service/Deletion/DeletionServiceBundle.php:51` | `DeletionServiceBundle::__construct` | 5 | 8 |
| 169 | `lib/Service/Deletion/DestructionCompanions.php:47` | `DestructionCompanions::__construct` | 5 | 8 |
| 170 | `lib/Service/Deletion/DestructionServices.php:53` | `DestructionServices::__construct` | 5 | 8 |
| 171 | `lib/Service/ExampleSet/ExampleSetInstaller.php:100` | `ExampleSetInstaller::__construct` | 5 | 8 |
| 172 | `lib/Service/ExampleSet/ExampleSetPrerequisites.php:53` | `ExampleSetPrerequisites::__construct` | 5 | 8 |
| 173 | `lib/Service/File/DocumentCopyRun.php:74` | `DocumentCopyRun::__construct` | 5 | 8 |
| 174 | `lib/Service/File/DocumentStoreMovePlatform.php:49` | `DocumentStoreMovePlatform::__construct` | 5 | 8 |
| 175 | `lib/Service/File/FilePublishingHandler.php:68` | `FilePublishingHandler::__construct` | 5 | 8 |
| 176 | `lib/Service/File/FilePublishingParts.php:56` | `FilePublishingParts::__construct` | 5 | 8 |
| 177 | `lib/Service/File/FileServicePlatform.php:49` | `FileServicePlatform::__construct` | 5 | 8 |
| 178 | `lib/Service/File/ImageRedactionRecords.php:49` | `ImageRedactionRecords::__construct` | 5 | 8 |
| 179 | `lib/Service/File/UpdateFileHandler.php:84` | `UpdateFileHandler::__construct` | 5 | 8 |
| 180 | `lib/Service/Flow/Nodes/ObjectStepRights.php:55` | `ObjectStepRights::__construct` | 5 | 8 |
| 181 | `lib/Service/Gdpr/SubjectRecords.php:50` | `SubjectRecords::__construct` | 5 | 8 |
| 182 | `lib/Service/Handoff/HandoffQueueDrainer.php:52` | `HandoffQueueDrainer::__construct` | 5 | 8 |
| 183 | `lib/Service/IdentifierSchemeMigrationRequest.php:45` | `IdentifierSchemeMigrationRequest::__construct` | 5 | 8 |
| 184 | `lib/Service/Import/BaseColumn.php:64` | `BaseColumn::__construct` | 5 | 8 |
| 185 | `lib/Service/Import/ImportPreviewMatching.php:46` | `ImportPreviewMatching::__construct` | 5 | 8 |
| 186 | `lib/Service/Import/InstanceSetLoader.php:63` | `InstanceSetLoader::__construct` | 5 | 8 |
| 187 | `lib/Service/Interaction/ReadHistoryService.php:116` | `ReadHistoryService::__construct` | 5 | 8 |
| 188 | `lib/Service/Lifecycle/TransitionAnnouncer.php:61` | `TransitionAnnouncer::__construct` | 5 | 8 |
| 189 | `lib/Service/Lifecycle/TransitionEngineServices.php:43` | `TransitionEngineServices::__construct` | 5 | 8 |
| 190 | `lib/Service/Object/BulkRowRules.php:55` | `BulkRowRules::__construct` | 5 | 8 |
| 191 | `lib/Service/Object/CascadeDeleteOrigin.php:36` | `CascadeDeleteOrigin::__construct` | 5 | 8 |
| 192 | `lib/Service/Object/SaveObject/SaveObjectPlatform.php:48` | `SaveObjectPlatform::__construct` | 5 | 8 |
| 193 | `lib/Service/Object/SaveObject/SaveObjectValueHandlers.php:48` | `SaveObjectValueHandlers::__construct` | 5 | 8 |
| 194 | `lib/Service/Object/SaveObject/StreamingSave.php:48` | `StreamingSave::__construct` | 5 | 8 |
| 195 | `lib/Service/ObjectSource/CommentNoteObjectSourceProvider.php:102` | `CommentNoteObjectSourceProvider::__construct` | 5 | 8 |
| 196 | `lib/Service/OwnedWebhookView.php:92` | `]::__construct` | 5 | 8 |
| 197 | `lib/Service/Query/RelatedRowBoundCondition.php:46` | `RelatedRowBoundCondition::__construct` | 5 | 8 |
| 198 | `lib/Service/Query/RelatedRowSqlTarget.php:45` | `RelatedRowSqlTarget::__construct` | 5 | 8 |
| 199 | `lib/Service/Rbac/BreakGlassDeclaration.php:84` | `BreakGlassDeclaration::__construct` | 5 | 8 |
| 200 | `lib/Service/Rbac/GrantTerms.php:46` | `GrantTerms::__construct` | 5 | 8 |
| 201 | `lib/Service/Rbac/IdentifierMatchReveal.php:44` | `IdentifierMatchReveal::__construct` | 5 | 8 |
| 202 | `lib/Service/Rbac/PersonalTokenGrantBinder.php:65` | `PersonalTokenGrantBinder::__construct` | 5 | 8 |
| 203 | `lib/Service/Rbac/ProvenanceOptions.php:42` | `ProvenanceOptions::__construct` | 5 | 8 |
| 204 | `lib/Service/Registry/InboundUpdate.php:47` | `InboundUpdate::__construct` | 5 | 8 |
| 205 | `lib/Service/ScheduledReportDelivery.php:49` | `ScheduledReportDelivery::__construct` | 5 | 8 |
| 206 | `lib/Service/ScheduledReportExporters.php:50` | `ScheduledReportExporters::__construct` | 5 | 8 |
| 207 | `lib/Service/Schemas/GeneratedIdentifierDeclaration.php:127` | `GeneratedIdentifierDeclaration::__construct` | 5 | 8 |
| 208 | `lib/Service/Settings/FileSettingsHandler.php:207` | `FileSettingsHandler::__construct` | 5 | 8 |
| 209 | `lib/Service/SharedSchema/SchemaTableMigrator.php:89` | `SchemaTableMigrator::__construct` | 5 | 8 |
| 210 | `lib/Service/Task/TaskSubstitution.php:87` | `TaskSubstitution::__construct` | 5 | 8 |
| 211 | `lib/Service/TextExtraction/EntityRecognitionBackends.php:48` | `EntityRecognitionBackends::__construct` | 5 | 8 |
| 212 | `lib/Service/WebhookDispatchServices.php:46` | `WebhookDispatchServices::__construct` | 5 | 8 |
| 213 | `lib/Controller/ObjectIntegrationsController.php:241` | `ObjectIntegrationsController::show` | 5 | 6 |
| 214 | `lib/Controller/ObjectIntegrationsController.php:363` | `ObjectIntegrationsController::update` | 5 | 6 |
| 215 | `lib/Controller/ObjectIntegrationsController.php:406` | `ObjectIntegrationsController::destroy` | 5 | 6 |
| 216 | `lib/Service/TaskService.php:528` | `TaskService::createTask` | 5 | 6 |
| 217 | `lib/Controller/FormLinksController.php:312` | `FormLinksController::destroySubmission` | 5 | 5 |
| 218 | `lib/Service/Flow/FlowService.php:142` | `FlowService::findAll` | 5 | 4 |
| 219 | `lib/Service/Flow/FlowService.php:665` | `FlowService::run` | 5 | 3 |
| 220 | `src/modals/object/l10n.js:44` | `n` | 5 | 3 |
| 221 | `lib/Service/ObjectService.php:6409` | `ObjectService::searchObjectsPaginated` | 4 | 41 |
| 222 | `lib/Db/MagicMapper.php:665` | `MagicMapper::__construct` | 4 | 35 |
| 223 | `lib/Service/ObjectService.php:535` | `ObjectService::__construct` | 4 | 31 |
| 224 | `lib/Service/Object/SaveObject.php:388` | `SaveObject::__construct` | 4 | 27 |
| 225 | `lib/Service/ObjectService.php:2563` | `ObjectService::saveObject` | 4 | 27 |
| 226 | `lib/Service/Object/SaveObjects.php:389` | `SaveObjects::saveObjects` | 4 | 26 |
| 227 | `lib/BackgroundJob/FlowRunWorker.php:235` | `FlowRunWorker::__construct` | 4 | 25 |
| 228 | `lib/Controller/ObjectsController.php:6473` | `ObjectsController::contracts` | 4 | 25 |
| 229 | `lib/Service/ApiVersion/ApiVersion.php:174` | `ApiVersion::__construct` | 4 | 25 |
| 230 | `lib/Service/ConfigurationService.php:195` | `ConfigurationService::__construct` | 4 | 24 |
| 231 | `lib/Service/Object/QueryHandler.php:242` | `QueryHandler::countSearchObjects` | 4 | 24 |
| 232 | `lib/Files/Controller/FilesController.php:3304` | `FilesController::preview` | 4 | 23 |
| 233 | `lib/Service/Object/QueryHandler.php:420` | `QueryHandler::searchObjectsPaginated` | 4 | 23 |
| 234 | `lib/Service/Task/TaskService.php:512` | `TaskService::offer` | 4 | 23 |
| 235 | `lib/Controller/ObjectsController.php:6653` | `ObjectsController::used` | 4 | 22 |
| 236 | `lib/Service/Object/QueryHandler.php:480` | `QueryHandler::searchObjectsPaginatedDatabase` | 4 | 22 |
| 237 | `lib/Service/ObjectService.php:1610` | `ObjectService::find` | 4 | 22 |
| 238 | `lib/Controller/ObjectsController.php:3757` | `ObjectsController::show` | 4 | 21 |
| 239 | `lib/Service/ScheduledReportService.php:246` | `ScheduledReportService::__construct` | 4 | 21 |
| 240 | `lib/BackgroundJob/LogCleanUpTask.php:118` | `LogCleanUpTask::__construct` | 4 | 20 |
| 241 | `lib/Service/Flow/FlowNodeRegistry.php:138` | `FlowNodeRegistry::__construct` | 4 | 20 |
| 242 | `lib/Service/Handoff/HandoffService.php:162` | `HandoffService::__construct` | 4 | 20 |
| 243 | `lib/Service/ObjectService.php:8898` | `ObjectService::updateObject` | 4 | 20 |
| 244 | `lib/Controller/ObjectsController.php:6604` | `ObjectsController::uses` | 4 | 19 |
| 245 | `lib/Db/MagicMapper.php:13748` | `MagicMapper::findObjectUntimed` | 4 | 19 |
| 246 | `lib/Db/SchemaMapper.php:281` | `SchemaMapper::__construct` | 4 | 19 |
| 247 | `lib/Files/Controller/FilesController.php:1133` | `FilesController::show` | 4 | 19 |
| 248 | `lib/Search/Service/Aggregation/AggregateReportPeriods.php:104` | `AggregateReportPeriods::fillGaps` | 4 | 19 |
| 249 | `lib/Service/Aggregation/AggregationRunner.php:831` | `AggregationRunner::runAdhoc` | 4 | 19 |
| 250 | `lib/Service/Exchange/EncryptedSetReader.php:97` | `EncryptedSetReader::decrypt` | 4 | 19 |
| 251 | `lib/Service/Import/RecordImport/ColumnMapper.php:78` | `ColumnMapper::confirm` | 4 | 19 |
| 252 | `lib/Service/Object/MovedObjectLookup.php:86` | `MovedObjectLookup::movedFrom` | 4 | 19 |
| 253 | `lib/Service/Object/RenderObject.php:2359` | `RenderObject::render` | 4 | 19 |
| 254 | `lib/Service/ObjectService.php:6033` | `ObjectService::searchObjectsBySlug` | 4 | 19 |
| 255 | `lib/Service/Rbac/ProvenanceResolver.php:307` | `ProvenanceResolver::grantInLevel` | 4 | 19 |
| 256 | `lib/Service/Rbac/SharerFolderAccess.php:105` | `SharerFolderAccess::ensureFor` | 4 | 19 |
| 257 | `lib/Service/Resolver/Exception/PropertyNotFoundException.php:47` | `PropertyNotFoundException::__construct` | 4 | 19 |
| 258 | `lib/Controller/Support/FederatedWriteTargets.php:125` | `FederatedWriteTargets::writableTarget` | 4 | 18 |
| 259 | `lib/Db/MagicMapper/MagicBulkUpsertSql.php:173` | `MagicBulkUpsertSql::changedPredicate` | 4 | 18 |
| 260 | `lib/Db/RegisterMapper.php:224` | `RegisterMapper::__construct` | 4 | 18 |
| 261 | `lib/Db/SchemaMapper.php:365` | `SchemaMapper::find` | 4 | 18 |
| 262 | `lib/Files/Controller/ObjectFilesArchiveController.php:89` | `ObjectFilesArchiveController::downloadFiles` | 4 | 18 |
| 263 | `lib/Files/Service/File/AnonymisationLogWriter.php:185` | `AnonymisationLogWriter::setDiagnostics` | 4 | 18 |
| 264 | `lib/Search/Service/Reporting/ReportSectionQuery.php:84` | `ReportSectionQuery::data` | 4 | 18 |
| 265 | `lib/Service/Audit/AuditReport.php:107` | `AuditReport::build` | 4 | 18 |
| 266 | `lib/Service/Flow/FlowEntityReadRequest.php:60` | `FlowEntityReadRequest::forItem` | 4 | 18 |
| 267 | `lib/Service/Object/PermissionHandler.php:3164` | `PermissionHandler::checkPermission` | 4 | 18 |
| 268 | `lib/Service/RegisterService.php:85` | `RegisterService::__construct` | 4 | 18 |
| 269 | `lib/Controller/ObjectsController.php:5895` | `ObjectsController::patch` | 4 | 17 |
| 270 | `lib/Controller/ObjectsController.php:7121` | `ObjectsController::copy` | 4 | 17 |
| 271 | `lib/Controller/ObjectsController.php:8022` | `ObjectsController::merge` | 4 | 17 |
| 272 | `lib/Files/Controller/FilesController.php:2746` | `FilesController::copy` | 4 | 17 |
| 273 | `lib/Files/Controller/FilesController.php:2782` | `FilesController::move` | 4 | 17 |
| 274 | `lib/Service/Archival/DestructionReviewService.php:250` | `DestructionReviewService::recordAnswer` | 4 | 17 |
| 275 | `lib/Service/Calendar/ObjectDateDeclaration.php:168` | `ObjectDateDeclaration::__construct` | 4 | 17 |
| 276 | `lib/Service/Credential/InjectableSecretWriter.php:157` | `InjectableSecretWriter::put` | 4 | 17 |
| 277 | `lib/Service/ExampleSet/ExampleSetChanges.php:229` | `ExampleSetChanges::follow` | 4 | 17 |
| 278 | `lib/Service/Flow/FlowMessagingService.php:187` | `FlowMessagingService::__construct` | 4 | 17 |
| 279 | `lib/Service/ObjectService.php:2096` | `ObjectService::findSilent` | 4 | 17 |
| 280 | `lib/Service/Observability/RequestMetricsRecorder.php:99` | `RequestMetricsRecorder::record` | 4 | 17 |
| 281 | `lib/Service/Search/VectorSearchFacade.php:128` | `VectorSearchFacade::searchHybrid` | 4 | 17 |
| 282 | `lib/Controller/ObjectsController.php:5650` | `ObjectsController::update` | 4 | 16 |
| 283 | `lib/Controller/ObjectsController.php:6073` | `ObjectsController::postPatch` | 4 | 16 |
| 284 | `lib/Controller/ObjectsController.php:8849` | `ObjectsController::referencedBy` | 4 | 16 |
| 285 | `lib/Controller/ObjectsController.php:8926` | `ObjectsController::geoFeatures` | 4 | 16 |
| 286 | `lib/Controller/Support/ObjectReadRequest.php:74` | `ObjectReadRequest::__construct` | 4 | 16 |
| 287 | `lib/Controller/TaskEventsController.php:119` | `TaskEventsController::__construct` | 4 | 16 |
| 288 | `lib/Db/EntityRelationMapper.php:681` | `EntityRelationMapper::linkDecision` | 4 | 16 |
| 289 | `lib/Db/MagicMapper.php:6184` | `MagicMapper::findInTable` | 4 | 16 |
| 290 | `lib/Db/MagicMapper/NullFilter.php:161` | `NullFilter::conditionsFor` | 4 | 16 |
| 291 | `lib/Db/ObjectIndexMapper.php:458` | `ObjectIndexMapper::locateUuids` | 4 | 16 |
| 292 | `lib/Files/Controller/FilesController.php:2252` | `FilesController::delete` | 4 | 16 |
| 293 | `lib/Files/Controller/FilesController.php:2976` | `FilesController::listVersions` | 4 | 16 |
| 294 | `lib/Files/Service/File/FileAuditHandler.php:168` | `FileAuditHandler::logFileAction` | 4 | 16 |
| 295 | `lib/Notifications/BackgroundJob/ScheduledNotificationJob.php:66` | `ScheduledNotificationJob::__construct` | 4 | 16 |
| 296 | `lib/Notifications/Service/Notification/NotificationCoalescer.php:95` | `NotificationCoalescer::__construct` | 4 | 16 |
| 297 | `lib/Search/Service/Reporting/ReportRowReader.php:135` | `ReportRowReader::rows` | 4 | 16 |
| 298 | `lib/Service/Anonymisation/TextDisclosureRecorder.php:62` | `TextDisclosureRecorder::record` | 4 | 16 |
| 299 | `lib/Service/Config/FederatedConfigService.php:158` | `FederatedConfigService::__construct` | 4 | 16 |
| 300 | `lib/Service/Config/FederatedConfigService.php:231` | `FederatedConfigService::install` | 4 | 16 |

## Module coupling (call-level fan-in, PHP under lib/)

Ranked by fan-in x module lines (the volume a module puts above the bounds 10 / 20 / 50).

| # | module | fan-in | lines |
|---|---|---|---|
| 1 | `lib/Db/ObjectEntity.php` | 91 | 553 |
| 2 | `lib/Db/Schema.php` | 84 | 548 |
| 3 | `lib/Kernel/Contracts/ListQuery.php` | 246 | 80 |
| 4 | `lib/Db/FlowRun.php` | 113 | 149 |
| 5 | `lib/Db/CaseItem.php` | 135 | 103 |
| 6 | `lib/Service/Flow/Nodes/ObjectWriteNode.php` | 16 | 702 |
| 7 | `lib/Service/Sparql/Parser/TokenStream.php` | 211 | 53 |
| 8 | `lib/Db/Task.php` | 92 | 117 |
| 9 | `lib/Mcp/Tool/AbstractTool.php` | 51 | 210 |
| 10 | `lib/Search/Service/Reporting/ReportMetricExpression.php` | 29 | 303 |
| 11 | `lib/Service/File/TiffCodec.php` | 36 | 228 |
| 12 | `lib/Service/ObjectAction/ObjectActionDefinition.php` | 45 | 159 |
| 13 | `lib/Service/WriteCause.php` | 93 | 76 |
| 14 | `lib/Db/FlowTimer.php` | 73 | 95 |
| 15 | `lib/Search/Service/Aggregation/AggregationQuery.php` | 56 | 120 |
| 16 | `lib/Service/Settings/FileSettingsHandler.php` | 22 | 305 |
| 17 | `lib/Service/Flow/FlowWriteOutcomes.php` | 63 | 104 |
| 18 | `lib/Service/Flow/FlowItems.php` | 157 | 41 |
| 19 | `lib/Db/Flow.php` | 52 | 122 |
| 20 | `lib/Service/Flow/FlowMessagingService.php` | 19 | 331 |
| 21 | `lib/AppHost/Service/GenericStoreService.php` | 27 | 217 |
| 22 | `lib/Service/ExampleSet/ExampleSetAccounts.php` | 32 | 180 |
| 23 | `lib/AppHost/Service/AppHostSettingsService.php` | 20 | 270 |
| 24 | `lib/Service/WritePhaseProbe.php` | 32 | 159 |
| 25 | `lib/Service/Edepot/MdtoDocumentWriter.php` | 59 | 85 |
| 26 | `lib/Db/AccessLink.php` | 32 | 153 |
| 27 | `lib/Service/Edepot/TransferListService.php` | 21 | 222 |
| 28 | `lib/Db/ObjectIndexMapper.php` | 18 | 242 |
| 29 | `lib/Service/Hardening/HardeningPolicy.php` | 25 | 165 |
| 30 | `lib/Notifications/Service/Timeline/TimelineEntryService.php` | 15 | 274 |
| 31 | `lib/Service/Flow/FlowNodePreflight.php` | 14 | 288 |
| 32 | `lib/Service/Survey/SurveyRules.php` | 24 | 160 |
| 33 | `lib/Service/ExampleSet/ExampleSetEngineRows.php` | 22 | 168 |
| 34 | `lib/Service/Query/RelatedRowExistsClause.php` | 14 | 264 |
| 35 | `lib/Db/MagicMapper/MagicOrganizationHandler.php` | 16 | 226 |
| 36 | `lib/Service/Rules/RelativeTimeCondition.php` | 18 | 200 |
| 37 | `lib/Files/Service/File/ObjectFolderTree.php` | 24 | 148 |
| 38 | `lib/Service/Sharing/ObjectShareLookup.php` | 29 | 122 |
| 39 | `lib/Search/Service/Aggregation/AggregateReportPeriods.php` | 16 | 221 |
| 40 | `lib/Service/SystemOperationContext.php` | 44 | 79 |
| 41 | `lib/Db/SchemaMapper/SchemaDeclarationOrder.php` | 48 | 72 |
| 42 | `lib/Service/Form/FormDestinationValidator.php` | 16 | 211 |
| 43 | `lib/Service/Task/TaskCalendarProjector.php` | 13 | 259 |
| 44 | `lib/Service/Oas/OasValidationReport.php` | 34 | 92 |
| 45 | `lib/Service/Task/TaskFormReader.php` | 12 | 260 |
| 46 | `lib/Db/MagicMapper/RbacMatchSql.php` | 14 | 220 |
| 47 | `lib/Service/Object/DraftStatusPolicy.php` | 19 | 162 |
| 48 | `lib/Db/LinkColumn.php` | 85 | 36 |
| 49 | `lib/Support/FilterParams.php` | 16 | 185 |
| 50 | `lib/Service/ShippedBaseline/DescriptorParts.php` | 29 | 101 |
| 51 | `lib/Service/Flow/Timer/WorkingCalendarDefinition.php` | 16 | 183 |
| 52 | `lib/Service/Object/SaveObject/ObjectSlugHandler.php` | 17 | 167 |
| 53 | `lib/Service/Flow/IFlowNodeTaxonomy.php` | 60 | 47 |
| 54 | `lib/Search/Service/Reporting/ReportRowReader.php` | 31 | 90 |
| 55 | `lib/Service/Survey/SurveyRecords.php` | 20 | 138 |
| 56 | `lib/Service/Observability/RequestMetricsStore.php` | 17 | 162 |
| 57 | `lib/Service/ShippedBaseline/DivergenceComparator.php` | 23 | 118 |
| 58 | `lib/Service/ObjectAction/ObjectActionSecrets.php` | 17 | 157 |
| 59 | `lib/Files/Service/TextExtraction/OoxmlElements.php` | 38 | 69 |
| 60 | `lib/Service/File/PublishedDigestService.php` | 18 | 145 |
| 61 | `lib/Service/Rbac/GrantConstraints.php` | 14 | 182 |
| 62 | `lib/Db/MagicMapper/MagicCatalogueCache.php` | 14 | 181 |
| 63 | `lib/Service/Schemas/GeneratedIdentifierDeclaration.php` | 11 | 229 |
| 64 | `lib/Kernel/Contracts/AppIdentity.php` | 417 | 6 |
| 65 | `lib/Service/Flow/FlowItemShape.php` | 23 | 108 |
| 66 | `lib/Service/Flow/Bpmn/FlowBpmnExporter.php` | 11 | 223 |
| 67 | `lib/Db/MagicMapper/MagicTableIndexer.php` | 11 | 221 |
| 68 | `lib/Db/BulkJob.php` | 34 | 70 |
| 69 | `lib/Service/MailTableQueries.php` | 20 | 119 |
| 70 | `lib/Service/Object/PermissionAsk.php` | 66 | 36 |
| 71 | `lib/Controller/Support/AuditListParams.php` | 12 | 197 |
| 72 | `lib/Service/Lifecycle/GraphMoveCatalogue.php` | 11 | 214 |
| 73 | `lib/Files/Service/File/Pdf/PdfValueReader.php` | 17 | 138 |
| 74 | `lib/Service/Credential/CredentialAdmission.php` | 12 | 195 |
| 75 | `lib/Controller/Support/ObjectSharingEndpoint.php` | 21 | 111 |
| 76 | `lib/Service/Flow/Nodes/IterateNode.php` | 12 | 193 |
| 77 | `lib/Service/Credential/DeclaredProviderResolver.php` | 11 | 210 |
| 78 | `lib/Service/ExampleSet/ExampleSetPaths.php` | 30 | 77 |
| 79 | `lib/Files/Service/File/Sanitizer/OfficePartSurgery.php` | 16 | 142 |
| 80 | `lib/Search/Controller/Support/ViewResponses.php` | 31 | 73 |
| 81 | `lib/Service/PropertyRbacHandler.php` | 14 | 160 |
| 82 | `lib/Db/RequestIdentityMap.php` | 26 | 86 |
| 83 | `lib/Service/Rbac/NestedMatchPath.php` | 19 | 116 |
| 84 | `lib/Service/Anonymisation/PipelineSteps.php` | 26 | 83 |
| 85 | `lib/Service/LinkServiceRuntimeInterface.php` | 165 | 13 |
| 86 | `lib/Db/MagicMapper/MagicColumnSql.php` | 21 | 102 |
| 87 | `lib/Service/Flow/Nodes/TaskConfigCommon.php` | 20 | 107 |
| 88 | `lib/Db/MagicMapper/NullFilter.php` | 18 | 118 |
| 89 | `lib/Service/Schemas/SchemaRefInRegister.php` | 29 | 73 |
| 90 | `lib/Service/Flow/FlowResumeState.php` | 29 | 72 |
| 91 | `lib/Service/Flow/Timer/FlowTimerValues.php` | 32 | 65 |
| 92 | `lib/Controller/Support/GdprRequestParams.php` | 31 | 67 |
| 93 | `lib/Db/Flow/FlowSelection.php` | 19 | 109 |
| 94 | `lib/Search/Service/Reporting/ReportPeriod.php` | 12 | 172 |
| 95 | `lib/Service/Rbac/ClassificationScale.php` | 24 | 86 |
| 96 | `lib/Service/Rbac/ExplicitRevealRules.php` | 24 | 86 |
| 97 | `lib/Controller/Support/ObjectRelationsRequest.php` | 25 | 82 |
| 98 | `lib/Service/Exchange/EncryptedSetHeader.php` | 22 | 93 |
| 99 | `lib/Service/Query/ReferenceFilterParser.php` | 11 | 186 |
| 100 | `lib/Db/SchemaMapper/SchemaRowCache.php` | 14 | 146 |
| 101 | `lib/Service/Retention/ExpiryDeclaration.php` | 15 | 136 |
| 102 | `lib/Service/Flow/FlowExpression.php` | 27 | 75 |
| 103 | `lib/Db/MagicMapper/NestedPathFilter.php` | 11 | 184 |
| 104 | `lib/Service/ShippedBaseline/ShippedBaselineStore.php` | 20 | 101 |
| 105 | `lib/Service/Flow/Principal/PrincipalReference.php` | 18 | 112 |
| 106 | `lib/Service/Flow/Nodes/PortalTaskConfig.php` | 11 | 182 |
| 107 | `lib/Notifications/Service/Notification/ScheduledMessagePolicy.php` | 18 | 110 |
| 108 | `lib/Db/AuditTrail.php` | 20 | 98 |
| 109 | `lib/Service/ObjectSource/DbalSourceConfig.php` | 25 | 78 |
| 110 | `lib/Service/SchemaImport/SchemaOrgSnapshot.php` | 15 | 130 |
| 111 | `lib/Service/Bag/BagAddressRecord.php` | 18 | 108 |
| 112 | `lib/Db/MagicMapper/SqliteCatalogue.php` | 21 | 91 |
| 113 | `lib/Service/Deletion/CascadeRestoreService.php` | 29 | 65 |
| 114 | `lib/Search/Service/Reporting/ReportRowFields.php` | 35 | 53 |
| 115 | `lib/Service/Exchange/BrokeredKeys.php` | 22 | 84 |
| 116 | `lib/Db/RegisterSchema.php` | 115 | 16 |
| 117 | `lib/Service/Search/SearchIndex/SearchIndexStore.php` | 11 | 167 |
| 118 | `lib/Controller/Support/LinkedSourceActions.php` | 27 | 68 |
| 119 | `lib/Service/Form/JourneyDefinition.php` | 12 | 150 |
| 120 | `lib/Service/TimeManagerRows.php` | 15 | 118 |
| 121 | `lib/AppHost/Service/StoreRegistryTransport.php` | 12 | 142 |
| 122 | `lib/Service/Object/ContentSearchProbes.php` | 12 | 142 |
| 123 | `lib/Db/TaskInboxCriteria.php` | 21 | 81 |
| 124 | `lib/Service/Configuration/GitHubTokens.php` | 17 | 100 |
| 125 | `lib/Service/Flow/FlowStepReport.php` | 17 | 100 |
| 126 | `lib/Exception/ObjectStateWriteException.php` | 22 | 77 |
| 127 | `lib/Db/SchemaMapper/SchemaAnnotation.php` | 40 | 42 |
| 128 | `lib/Files/Service/TextExtraction/EntityVocabulary.php` | 62 | 27 |
| 129 | `lib/Db/MagicMapper/RbacSqlDialect.php` | 17 | 98 |
| 130 | `lib/Service/ConfigurationDeployment/DeploymentRefusedException.php` | 38 | 43 |
| 131 | `lib/Service/Settings/OwnSettingsChangeRecorder.php` | 11 | 147 |
| 132 | `lib/Service/Rbac/ObjectScopeResolver.php` | 11 | 143 |
| 133 | `lib/Kernel/Contracts/PropertyAuthorization.php` | 23 | 67 |
| 134 | `lib/Service/Rules/RuleVocabulary.php` | 51 | 30 |
| 135 | `lib/Controller/Support/BulkRefusals.php` | 14 | 109 |
| 136 | `lib/Service/Flow/FlowEngine.php` | 25 | 61 |
| 137 | `lib/Db/TypedFieldsJson.php` | 37 | 41 |
| 138 | `lib/Service/Delegation/DelegationVerdict.php` | 25 | 60 |
| 139 | `lib/Service/Flow/FlowGraph.php` | 24 | 62 |
| 140 | `lib/Service/Flow/Nodes/ObjectWriteOwner.php` | 11 | 135 |
| 141 | `lib/Service/Anonymisation/PersonRegisterSource.php` | 14 | 106 |
| 142 | `lib/Service/Object/CascadeShapes.php` | 14 | 106 |
| 143 | `lib/Db/PortalTaskDelivery.php` | 14 | 105 |
| 144 | `lib/Search/Service/Aggregation/AggregateReportEnvelope.php` | 13 | 112 |
| 145 | `lib/Controller/Support/LinkedSourceResponses.php` | 46 | 31 |
| 146 | `lib/Db/FieldTypesFile.php` | 43 | 33 |
| 147 | `lib/Service/Rules/NamedConditionLibrary.php` | 11 | 129 |
| 148 | `lib/Service/TalkLink/TalkGateway.php` | 13 | 107 |
| 149 | `lib/Service/Flow/FlowIdentity.php` | 11 | 126 |
| 150 | `lib/Kernel/Contracts/Core/MapperTenancyInterface.php` | 91 | 15 |
| 151 | `lib/Db/ImportPreviewRow.php` | 21 | 64 |
| 152 | `lib/Service/Rbac/RevealCollector.php` | 12 | 111 |
| 153 | `lib/Service/SchemaImport/DialectDetector.php` | 12 | 111 |
| 154 | `lib/Service/File/DocumentStore.php` | 14 | 95 |
| 155 | `lib/Service/Edepot/MdtoValueReader.php` | 27 | 49 |
| 156 | `lib/Db/FlowVersion.php` | 30 | 44 |
| 157 | `lib/Db/MagicMapper/MagicIndexDeclarations.php` | 16 | 82 |
| 158 | `lib/Service/Flow/FlowGraphDiff.php` | 11 | 118 |
| 159 | `lib/Service/Rbac/ShareGrantAttributes.php` | 12 | 107 |
| 160 | `lib/Service/Task/TaskState.php` | 18 | 71 |
| 161 | `lib/BulkAction/BulkActionResult.php` | 41 | 31 |
| 162 | `lib/Service/Integration/Providers/BrpPersonsEnvelope.php` | 16 | 79 |
| 163 | `lib/Db/LikeOperator.php` | 19 | 66 |
| 164 | `lib/Controller/Support/ArchivalAccess.php` | 16 | 78 |
| 165 | `lib/Service/Export/Odt/OdtFont.php` | 12 | 104 |
| 166 | `lib/Service/Flow/Nodes/MessagingNodeBase.php` | 11 | 113 |
| 167 | `lib/Service/Flow/FlowLifecycleRefused.php` | 18 | 69 |
| 168 | `lib/Db/ObjectEntity/ObjectLocking.php` | 12 | 102 |
| 169 | `lib/Exception/SanitizationException.php` | 45 | 27 |
| 170 | `lib/Middleware/Support/LeanGate.php` | 14 | 86 |
| 171 | `lib/Service/ShippedBaseline/GuardedAnnotations.php` | 20 | 60 |
| 172 | `lib/Service/Archival/ArchivalText.php` | 35 | 34 |
| 173 | `lib/Service/File/DocumentMoveLedger.php` | 14 | 85 |
| 174 | `lib/Db/TaskMapperInterface.php` | 33 | 36 |
| 175 | `lib/Db/MagicMapper/MagicTableCache.php` | 21 | 56 |
| 176 | `lib/Service/Credential/CredentialSecretReader.php` | 12 | 98 |
| 177 | `lib/Service/Dmn/Interchange/DmnElements.php` | 29 | 40 |
| 178 | `lib/Db/DelegationGrant.php` | 17 | 68 |
| 179 | `lib/Service/Search/SearchIndex/SearchIndexState.php` | 17 | 68 |
| 180 | `lib/Service/Query/RelatedRowSqlParts.php` | 15 | 77 |
| 181 | `lib/Db/ExportProfile.php` | 15 | 76 |
| 182 | `lib/Db/SchemaRun.php` | 20 | 57 |
| 183 | `lib/Service/ExampleSet/ExampleSetConfigStore.php` | 16 | 69 |
| 184 | `lib/Service/Authorization/DeclaredGroupRights.php` | 12 | 91 |
| 185 | `lib/Kernel/Contracts/CapacityPolicy.php` | 17 | 64 |
| 186 | `lib/Service/Decision/ReviewPolicy.php` | 17 | 62 |
| 187 | `lib/Service/Anonymisation/BackendState.php` | 40 | 26 |
| 188 | `lib/Files/Service/NoteSyncFields.php` | 11 | 94 |
| 189 | `lib/Service/ObjectAction/ObjectActionGate.php` | 12 | 86 |
| 190 | `lib/Kernel/Contracts/Core/RegisterSchemaCatalogInterface.php` | 93 | 11 |
| 191 | `lib/Service/Flow/Nodes/NodeFormField.php` | 85 | 12 |
| 192 | `lib/Service/Import/BaseColumn.php` | 36 | 28 |
| 193 | `lib/Db/FlowReadCache.php` | 13 | 77 |
| 194 | `lib/Service/Flow/Nodes/WebhookTriggerOptions.php` | 13 | 77 |
| 195 | `lib/Notification/SubjectRenderer.php` | 31 | 32 |
| 196 | `lib/Service/ConfigurationDeployment/ConfigurationLayer.php` | 32 | 31 |
| 197 | `lib/Support/FleetAppId.php` | 19 | 52 |
| 198 | `lib/Files/Service/File/ObjectFolderBrowser.php` | 12 | 81 |
| 199 | `lib/Service/Anonymisation/DetectorVersion.php` | 12 | 81 |
| 200 | `lib/Service/Schema/SchemaVersioningService.php` | 17 | 57 |
| 201 | `lib/Db/RegistrySubscription.php` | 16 | 60 |
| 202 | `lib/Service/Gdpr/Seam/ProviderSet.php` | 20 | 48 |
| 203 | `lib/Kernel/Contracts/AdministratorCheck.php` | 27 | 35 |
| 204 | `lib/Service/ConfigurationDeployment/SettingsDomainMap.php` | 12 | 78 |
| 205 | `lib/Service/Search/TextSearchConfiguration.php` | 12 | 78 |
| 206 | `lib/Service/Anonymisation/RedactionLeakRoute.php` | 31 | 30 |
| 207 | `lib/Kernel/Compat/DirectServiceAliases.php` | 32 | 29 |
| 208 | `lib/Listener/CoreListenerRegistrar.php` | 25 | 37 |
| 209 | `lib/Db/CaseItemAudit.php` | 18 | 51 |
| 210 | `lib/Controller/Support/OperationsActingRequest.php` | 25 | 36 |
| 211 | `lib/Mcp/Service/Mcp/McpAnnotationValidator.php` | 16 | 56 |
| 212 | `lib/Controller/Support/GdprRegisterReplies.php` | 20 | 44 |
| 213 | `lib/Service/ExampleSet/ExampleSetChangeFields.php` | 16 | 55 |
| 214 | `lib/Service/ExampleSet/ExampleSetWrittenValue.php` | 13 | 67 |
| 215 | `lib/Search/Service/Reporting/ReportSectionRows.php` | 15 | 58 |
| 216 | `lib/Support/NumericValue.php` | 20 | 43 |
| 217 | `lib/Db/FlowStream.php` | 11 | 78 |
| 218 | `lib/Service/Gdpr/Erasure/ErasureBucket.php` | 22 | 39 |
| 219 | `lib/Service/Integration/AbstractIntegrationProvider.php` | 19 | 45 |
| 220 | `lib/Service/Observability/ApcuCounters.php` | 15 | 57 |
| 221 | `lib/Service/Lifecycle/LifecycleDeclarationForms.php` | 11 | 77 |
| 222 | `lib/Notifications/Db/AdministeredDeclaration.php` | 18 | 47 |
| 223 | `lib/Db/TaskSequence.php` | 15 | 56 |
| 224 | `lib/Exception/FormSubmitRefusedException.php` | 28 | 30 |
| 225 | `lib/Service/Flow/FlowFieldPath.php` | 19 | 44 |
| 226 | `lib/Command/MagicTableSelection.php` | 15 | 55 |
| 227 | `lib/Files/Service/NoteLockService.php` | 11 | 75 |
| 228 | `lib/Kernel/Contracts/BackendStatement.php` | 11 | 75 |
| 229 | `lib/Service/Flow/FlowToken.php` | 15 | 55 |
| 230 | `lib/Service/OrganisationContext.php` | 25 | 33 |
| 231 | `lib/Db/Support/SecretAtRest.php` | 13 | 63 |
| 232 | `lib/Db/ObjectRelation.php` | 19 | 43 |
| 233 | `lib/Service/Object/DraftOwner.php` | 14 | 58 |
| 234 | `lib/Files/Service/File/CallerFileAccess.php` | 15 | 54 |
| 235 | `lib/Service/ExampleSet/ExampleSetRunRecord.php` | 15 | 54 |
| 236 | `lib/Service/Configuration/SeedShipmentRecord.php` | 11 | 73 |
| 237 | `lib/Controller/Support/BulkJobParams.php` | 16 | 50 |
| 238 | `lib/Exception/PdfAnonymisationException.php` | 25 | 32 |
| 239 | `lib/Service/Flow/FlowNodeResumeState.php` | 17 | 46 |
| 240 | `lib/Service/Sparql/Parser/TokenType.php` | 46 | 17 |
| 241 | `lib/Service/Webhook/OwnedWebhookFieldRules.php` | 11 | 71 |
| 242 | `lib/Service/Integration/IntegrationProviderInvoker.php` | 14 | 55 |
| 243 | `lib/Service/Sync/SyncRecordStatus.php` | 22 | 35 |
| 244 | `lib/Search/Service/GraphQL/SchemaGenerator/GraphQLNames.php` | 12 | 64 |
| 245 | `lib/Service/Export/SpreadsheetCell.php` | 21 | 36 |
| 246 | `lib/Service/Flow/Timer/WorkingCalendarScope.php` | 14 | 54 |
| 247 | `lib/Controller/Support/WebhookAccess.php` | 11 | 68 |
| 248 | `lib/Service/Object/ObjectEventGate.php` | 11 | 68 |
| 249 | `lib/Service/Flow/Bpmn/BpmnVocabulary.php` | 11 | 67 |
| 250 | `lib/Service/Credential/CredentialProviderGuard.php` | 12 | 61 |
| 251 | `lib/Controller/Support/ObjectLinkRoute.php` | 66 | 11 |
| 252 | `lib/Service/PropertyAccessRequest.php` | 19 | 38 |
| 253 | `lib/Db/DocumentMove.php` | 18 | 40 |
| 254 | `lib/Service/Credential/CredentialLock.php` | 11 | 64 |
| 255 | `lib/Exception/ProviderUnavailableException.php` | 24 | 29 |
| 256 | `lib/Db/JobRun.php` | 11 | 63 |
| 257 | `lib/Exception/LockedException.php` | 13 | 53 |
| 258 | `lib/Service/Rules/RuleTrace.php` | 16 | 43 |
| 259 | `lib/Exception/SchemaImportException.php` | 21 | 32 |
| 260 | `lib/Service/Export/ExportRequest.php` | 12 | 55 |
| 261 | `lib/Service/Archival/Appraisal.php` | 16 | 41 |
| 262 | `lib/Service/Deletion/DestructionScope.php` | 26 | 25 |
| 263 | `lib/Kernel/Contracts/Value/NoteDraft.php` | 11 | 59 |
| 264 | `lib/Service/ExampleSet/ExampleSetRowValues.php` | 11 | 59 |
| 265 | `lib/Notifications/Service/Notification/ScheduledFilterGrammar.php` | 17 | 38 |
| 266 | `lib/Files/Controller/Support/FileAccessCheck.php` | 22 | 28 |
| 267 | `lib/Kernel/Contracts/RunRecordsInterface.php` | 38 | 16 |
| 268 | `lib/Controller/Support/TaskLeafGuard.php` | 13 | 46 |
| 269 | `lib/Exception/NotAuthorizedException.php` | 83 | 7 |
| 270 | `lib/Formats/UuidFormat.php` | 23 | 25 |
| 271 | `lib/Service/Flow/FlowErrorPolicy.php` | 17 | 33 |
| 272 | `lib/Kernel/Contracts/RegisterSchemaRef.php` | 55 | 10 |
| 273 | `lib/Controller/Support/DsarCaseResponses.php` | 13 | 41 |
| 274 | `lib/Service/Archival/RecordState.php` | 13 | 41 |
| 275 | `lib/Notifications/Service/TimelineVisibilityServiceInterface.php` | 28 | 19 |
| 276 | `lib/Service/Oas/NlGovFindings.php` | 19 | 28 |
| 277 | `lib/Db/MagicMapper/MagicObjectFinderInterface.php` | 26 | 20 |
| 278 | `lib/Db/QueryPage.php` | 26 | 20 |
| 279 | `lib/Service/Rbac/PrincipalReach.php` | 20 | 26 |
| 280 | `lib/Controller/Support/DeletedBatchReplies.php` | 11 | 47 |
| 281 | `lib/Exception/FileActionRefusedException.php` | 23 | 22 |
| 282 | `lib/Service/Rules/RuleDescriptor.php` | 11 | 46 |
| 283 | `lib/Db/MagicMapper/ScanTable.php` | 24 | 21 |
| 284 | `lib/AppHost/Observability/MetricSample.php` | 25 | 20 |
| 285 | `lib/Exception/ValidationException.php` | 27 | 18 |
| 286 | `lib/Exception/DraftActivationRefusedException.php` | 11 | 44 |
| 287 | `lib/Notifications/Controller/Support/WatcherResponses.php` | 14 | 34 |
| 288 | `lib/Controller/Support/GdprRegisterAccess.php` | 19 | 25 |
| 289 | `lib/Service/Flow/FlowNextHint.php` | 11 | 43 |
| 290 | `lib/Kernel/Contracts/Integrations/CredentialBrokerStoreInterface.php` | 35 | 13 |
| 291 | `lib/Service/Handoff/HandoffKindContracts.php` | 11 | 41 |
| 292 | `lib/Service/SchemaImport/Fetch/SchemaFetchException.php` | 11 | 41 |
| 293 | `lib/Notifications/Service/Notification/SystemSchemaRules.php` | 11 | 40 |
| 294 | `lib/Service/Task/TaskAct.php` | 36 | 12 |
| 295 | `lib/Service/Hardening/HardeningControlCatalogue.php` | 13 | 33 |
| 296 | `lib/Service/Dmn/Interchange/DmnMappingReport.php` | 14 | 30 |
| 297 | `lib/Service/Schemas/PropertyVocabularyTables.php` | 15 | 28 |
| 298 | `lib/Service/Oas/NlGovRuleCatalogue.php` | 13 | 32 |
| 299 | `lib/Service/Connection/ConnectionRowValues.php` | 11 | 37 |
| 300 | `lib/Mcp/BuiltIn/AbstractBuiltInToolProvider.php` | 15 | 27 |
