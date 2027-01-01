# Tasks: OpenRegister Legacy Quality Cleanup

## Phase 1 — Inventory + planning

- [x] 1.1 Capture baselines: run `composer phpcs`, `composer phpmd`, `composer phpstan` and record current counts. Results: phpcs 0 errors (gate clean); phpmd 52 violations (75 before this PR; ElseExpression, MissingImport, and ShortVariable/LongVariable fixed); phpstan-baseline.neon 1,371 entries / 6,868 lines. Grouped by cluster in `openspec/changes/openregister-legacy-quality-cleanup/quality-inventory-2026-06-04.md`. CI confirmed: `.forgejo/workflows/pre-merge-check-strict.yaml` runs `composer check:strict` on every PR.

## Phase 2 — PHPCS burn-down (per directory cluster)

For each cluster: fix errors, remove the phpcs.xml `<exclude-pattern>` entries for that bucket, verify gate stays green, ship one PR.

- [x] 2.1 Buckets 1-4 — Controllers (`lib/Controller/`); Services — core (`lib/Service/`); Services — object-graph (`lib/Service/ObjectHandlers/`); Db mappers (`lib/Db/*Mapper.php`). Fixed inline-IF (ternary) violations in EntityRelationMapper, EntityRelationsController, FileTextController. phpcs.xml had no legacy-debt excludes on `development`; gate already clean.
- [x] 2.2 Buckets 5-8 — Db entities (`lib/Db/*.php` excl. mappers); Migrations (`lib/Migration/`); Cron / background jobs (`lib/BackgroundJob/`, `lib/BackgroundJob/`); Repair steps (`lib/Repair/`). Fixed block-comment spacing in MagicMapper. Gate clean.
- [x] 2.3 Buckets 9-12 — Settings (`lib/Settings/`); Util / helpers (`lib/Service/`, `lib/Helper/`); Tests (`tests/`); Bootstrap / appinfo (`lib/AppInfo/`, `appinfo/`). Gate clean across all 12 buckets. phpcs.xml legacy-debt block was already absent on `development`; confirmed 0 errors post-fix.

## Phase 3 — PHPMD burn-down

Work the categories in roughly volume-descending order so the baseline shrinks visibly between PRs. Each sub-bullet is the full sweep across all 142 baselined files for that category.

- [x] 3.1 Categories fixed in this PR: ElseExpression (147→0) — reshaped all if/else chains to early-return/guard clauses across 15 files; MissingImport (41→0) — added `use RuntimeException`, `use ZipArchive`, `use Smalot\PdfParser\Parser as PdfParser` and removed inline FQCNs; ShortVariable ($s→$src). Remaining: CyclomaticComplexity (62→12), NPathComplexity (44→12) — these require method-extraction refactoring in follow-up PRs.
- [ ] 3.2 Categories — ExcessiveMethodLength (24→6) partial; StaticAccess (19→3) partial; LongVariable (17→1) partial; UndefinedVariable → initialise on all paths; UnusedFormalParameter → remove, or document via `@SuppressWarnings` when interface-mandated. Follow-up PR per cluster. **Multi-PR burn-down handoff.** Per the spec's own "Follow-up PR per cluster" framing, these 4 categories (~70 violations) each need a focused refactor PR (method extraction for ExcessiveMethodLength + DI / static-call factory rewrites for StaticAccess + variable renames for LongVariable + variable hoisting for UndefinedVariable). Not a single-build task; tracked alongside the open inventory in `quality-inventory-2026-06-04.md`.
      Open (or-02, 5 Dec): a multi-PR burn-down over the whole codebase, longer than one lane run; left for the debt lanes.
      Progress (or-x5, 5 Dec): phpmd.baseline.xml 476 -> 399 entries. 64 stale entries dropped (ElseExpression, ShortVariable, LongVariable,
      ErrorControlOperator, UnusedFormalParameter whose file no longer has the violation, or no longer exists), and the else
      branches removed in 13 files (TranslationController, MagicSearchHandler, SourceMapper, EntityRecognitionHandler,
      ObjectEventProxyListener, AggregationRunner, FederatedConfigService, ImportService, JsonLdContextService, JsonLdSerializer,
      RegisterResolverService, SchemaRevalidationService, GgmImporter). ElseExpression left in the baseline: MagicMapper,
      AnnotationNotificationDispatcher, RenderObject, AggregationController, FileService (multi-branch, next slice).
      Slice 2 (or-x5, 5 Dec): MissingImport 45 -> 1 outside the baseline (33 files import the classes they instantiate;
      AggregationRunner:2350 left, a multi-line expression). Note: PHPMD auto-loads phpmd.baseline.xml next to phpmd.xml, and with
      it main still reports about 2,100 violations the baseline does not cover (StaticAccess 955, CouplingBetweenObjects 276,
      BooleanArgumentFlag 173, ...), so `composer phpmd` is red on main independent of the baseline size.
      Slice 5 (or-x5, 5 Dec run 8): ElseExpression outside the baseline 30 -> 6. Else branches out of 20 files (match arms,
      mutually exclusive ifs, a local before a readonly property; inline ternaries are banned by phpcs). Left: DeletedController
      (the split adds Cyclomatic/NPath on restoreFound), AdvisoryLockStore x2, ODataService, BagitPayload, AttachTargetSearch,
      OutboundBreaker (each needs a method extracted).
      Slice 6 (or-x5, 5 Dec run 8): ElseExpression outside the baseline 6 -> 1. AttachTargetSearch::identity(),
      BagitPayload::addContent() and AdvisoryLockStore::updateIfUnchanged() extracted; OutboundBreaker and AdvisoryLockStore::acquire
      split into exclusive ifs (AdvisoryLockStore now has no PHPMD finding). Left: DeletedController::restoreFound.
      Slice 7 (or-x5, 5 Dec run 8): UnusedPrivateMethod outside the baseline 24 -> 0. All 24 were false positives (hooks the
      HandlesObjectDeletion trait calls, operator/dialect maps dispatched by name, usort callables, calls on another instance of
      the same class); each carries @SuppressWarnings(PHPMD.UnusedPrivateMethod) with the reason.
      Slice 8 (or-x5, 5 Dec run 8): CountInLoopExpression outside the baseline 13 -> 0. PdfPayloadStripper::namePairs hoists the
      count; the other 12 are paging/growing-result loops whose count changes on every pass, documented with a reasoned
      @SuppressWarnings(PHPMD.CountInLoopExpression).
      Slice 9 (or-x5, 5 Dec run 8): LongVariable outside the baseline 33 -> 28. Three locals and two private properties renamed
      (LeafRegistration, CoreListenerRegistrar, ConnectionHealthReportBuilder, ObjectsController, ConfigPublishTarget). The other
      28 are constructor-promoted or public properties and parameters passed by name; renaming them breaks callers.
      Slices 10-16 (or-x10, 6 Dec): phpmd.baseline.xml 399 -> 385. ElseExpression is gone from the baseline (AggregationController,
      FileService, RenderObject x3, AnnotationNotificationDispatcher x3, MagicMapper: match arms, exclusive ifs, an early return, two
      small helpers); 9 file-level ShortVariable entries dropped after renaming their locals. Outside the baseline (a full `phpmd lib`
      scan of main takes ~24 min in the sandbox and reported 1,976 findings, StaticAccess 943, CouplingBetweenObjects 274,
      BooleanArgumentFlag 168, ExcessiveClassComplexity 143, TooManyMethods 113): MissingImport 4 -> 0, UnusedLocalVariable 1 -> 0,
      ShortVariable 61 -> ~44 (the rest are `$at` and other public parameters passed by name), ErrorControlOperator 25 -> 13 (reasoned
      suppressions on temp-file cleanups, checked copies and regex validators; the bundled-file reads, image/PDF decoders and
      inet_pton are left, removing their @ is a behaviour choice per site).
      Slices 17-20 (or-x10, 6 Dec): ElseExpression is zero inside and outside the baseline (ODataService::entity via recordAndMeta(),
      DeletedController::restoreFound via runRestore(), neither adds a complexity finding). ErrorControlOperator outside 13 -> 10 (three
      bundled-file reads behind is_readable()). UnusedFormalParameter: four interface-fixed files (TimedJob, MarkingStoreInterface,
      IEntity, IOperation) suppressed per method with the reason; phpmd.baseline.xml 385 -> 381. Left there: FileSettingsController
      $apiEndpoint and SchemaMigrationService $startedBy (public signatures).
      Slice 21 (or-x10, 6 Dec): phpmd.baseline.xml 381 -> 154. 227 entries matched nothing any more (methods refactored or split since
      the baseline was written); pruned with `phpmd <every baseline file> text phpmd.xml --update-baseline`, which only removes. PHPMD's
      report over those 185 files is line-for-line identical with the old and the pruned baseline.
      Slices 22-26 (or-x10, 6 Dec): complexity findings outside the baseline, one helper extracted each, code moved verbatim:
      NotificationAnnotationValidator::isWebhookUrlMissing, AggregationRunner::extremum, ObjectsProvider::fileEntries,
      WebhooksController::create, EntityRelationMapper::applyDecisionChanges, MagicRbacHandler::applyRbacFilters (NPath 288),
      DocumentProcessingHandler::anonymize (CC, NPath and length), CredentialBrokerService::loadAdmittedCredential (length);
      FileSettingsController::updateFileSettings answers its five setting-validation exceptions in one multi-catch. Left in the files the
      baseline names: StaticAccess, class-level size/coupling findings, and `$at`/`$isAdmin` public parameters passed by name.
      Slices 1-6 (or-x3, 6 Dec, from the end and middle of cache/or-complexity-outside-baseline-2026-12-06.txt on the state branch;
      #12721 #12729 #12735 #12738 #12743 and this one): 47 methods below the CC/NPath thresholds, one or two helpers extracted each,
      behaviour kept: OwnedWebhookValidator::scope, PersonalStateMigrator::import, FileSettingsHandler::submittedAnonymisation (the
      normalising moved to a new AnonymisationSettingsNormaliser in the Configuration component, so the handler shrinks 988 -> 938 lines
      instead of crossing ExcessiveClassLength), SearchIndexNarrowing::narrow, SchemaCatalogue::catalogueViolation,
      ReferenceCardDeclaration::faults, ReindexSelection::fromRequest, RequestMetricsRecorder::rowsOf, GrantRuleFit::principalOf,
      DetectionPatternRunner::applicable, FilinqPolicyImporter::matchRules, RelatedRowQueryApplier::refuseUnreadableFilterOrSort,
      NotificationsAnnotationInstaller::installSchema, MergeService::reverseMerge, NocoDbConnection::get and ::linked,
      BaseImportRun::withOverrides, AdminQueryExport::firstList, FlowWebhookResponse::check, CodeRunnerClient::answerOf,
      WriteFileNode::planFor, AllErrorsObjectSchema::doValidate, BpmnDiagramLayout::depthsOf, OdtLogo::isSafeSvg and ::pixelSize,
      ImageRegion::fromDetector, GitHubTreeCommitter::isSafePath, OdtFont::unwrapWoff, BagExtractReader::jsonRows, BagBulkLoader::flush,
      ReadRuleResolver::matchFor, RedactionReviewGate::assertMayAnonymise, ReportMetricLevel::thresholds,
      StateDeleteGuardListener::refusingBlock, MaskForm::normaliseEntry, SearchIndexListener::handle, ODataService::entity,
      AccessLinkReader::fileDescriptor, FileHitSearch::search, SearchProviderIdentities::claimsByApp, NoteService::editNote,
      PreviewUrlTemplate::validated, FlowShares::entry, MessageDispatchController::composedEmail, SyncConfigurationsJob::refuseElevation,
      SearchIndexSyncJob::sync, JsonArrayContainment::json, MagicTableIndexer::createOptInIndexes, XlsxSanitizer::removeSheetComments.
      Checked per file: PHPMD against the same file on main drops only these findings, phpcs and phpstan clean, the unit tests naming
      each class green, ComponentDependencyRulesTest at main's 33 edges.
      Slice 7 (or-x3, 6 Dec): ODataQueryTranslator::tokenize (patternToken), PdfReachableSerialiser::serialise (versionOf, xrefTable),
      PdfImageBurner::raster (jpegRaster, pixelRaster), TiffCodec::normalise (bilevel, inverted, paletted).
      Slice 8 (or-x3, 6 Dec): PdfInfoText::unescape (escapeAt, octalAt), TiffCodec::colourModel (isGreyModel, isRgbModel),
      PdfPayloadStripper::stripCatalog (stripActions, stripNames).
      Slice 9 (or-x3, 6 Dec): TiffCodec::decodePage (CC 27, NPath 921600: refuseLayout, refuseEncoding, stripRows, resolutionOf) and
      MiddlewareWiring::register (length: registerRequestGuards, registerErrorMappers, registerApiSurface; the registerMiddleware calls
      diffed line for line, same order). Every finding in cache/or-complexity-outside-baseline-2026-12-06.txt is now gone; a fresh
      complexity scan of lib is the next step for 3.2.
      Slice 10 (or-r1, 11 Dec): `composer phpmd` aborted at lib/Controller/Support/ because pdepend cannot parse the DNF
      property type on ChatStreamTurn::$conversation, so nothing after it in lib/ was scanned. The property is ?Entity, the DNF
      type stays in its docblock. MissingImport out of SchemaDerivedToolProvider, CredentialBrokerService, FlowStepCondition;
      ElseExpression out of FlowWebhookController::seenDelivery (rememberedRunId) and WebhookMapper::updateStatistics.
      Per file against main: FlowWebhookController 4 -> 3, ChatStreamTurn 4 (parse error) -> 0, WebhookMapper 1 -> 0,
      SchemaDerivedToolProvider 5 -> 2, CredentialBrokerService 2 -> 0, FlowStepCondition 1 -> 0. Left: class-level coupling and
      size findings. A whole-tree run takes more than 15 minutes in the cloud sandbox; measure per directory.
      Slice 11 (or-r1, 11 Dec): scanned lib/Service/Flow, lib/Db, lib/Mcp, lib/Controller, lib/BackgroundJob, lib/Listener
      against the baseline. OrganisationController::applyNestedQuotaUpdates CC 14 / NPath 336 (applyNestedQuotaSchema extracted)
      and AuditTrailMapper::tombstoneWhere CountInLoopExpression (windowFull) are gone. Left outside the baseline there:
      MagicBulkHandler::prepareObjectsForDynamicTable length 102 (fixed in slice 12: withRelations), FlowWebhookController constructor 10 parameters,
      MagicObjectDeletionInterface::deleteAllIn boolean flag (interface signature), and class-level StaticAccess/coupling/size.
      Slice 13 (or-r1, 11 Dec): lib/Service subdirectories scanned against the baseline (method-level findings only).
      ObjectSearchResultFormatter::localised CC 12 / NPath 256 gone (decodedLanguageMap, fromLanguageMap). Left there:
      AnonymiqRegionDetector::detect CC 12, ImageRedactionService::runDetector CC 11, PdfImageBurner::raster CC 11 and
      ascii85 CC 11 / NPath 304 (fixed in slice 14: delimiters stripped in two expressions, output identical on 12 edge cases), and BooleanArgumentFlag on AuthorizationColumn, ObjectGrants::claim, createObjectFilesZip, createZip.
      Slice 15 (or-r1, 11 Dec): the three method-level CyclomaticComplexity findings left in lib/Service/File are gone.
      AnonymiqRegionDetector::detect CC 12 (detectorOf, regionsOf, aboutOf; refusals and their order unchanged),
      ImageRedactionService::runDetector CC 11 (detectableImages, answerRegions), PdfImageBurner::raster CC 11 (no new
      method, the class sits at TooManyMethods 25: the JPEG branches are one match, class complexity 97 -> 93). Per file
      against main: AnonymiqRegionDetector 1 -> 0, ImageRedactionService 3 -> 2, PdfImageBurner 3 -> 2 (left: class-level
      coupling/complexity and StaticAccess). 161 unit tests of the three classes green, phpcs and phpstan clean.
      Slice 16 (or-r1, 11 Dec): ExcessiveParameterList on FlowWebhookController's constructor (10) is gone: the distributed
      cache and the durable store a delivery id is remembered in travel as one FlowWebhookDeliveryStores (9 parameters;
      component row beside FlowWebhookCallReaders). ErrorControlOperator on RegisteredRelease::record is gone (is_readable
      before the read). AuthorizationColumn's isSqlite flag carries a reasoned suppression (value object, as FlowSelection).
      Left on purpose: BooleanArgumentFlag on ObjectGrants::claim and the createObjectFilesZip/createZip contracts (interface
      signatures in the modularity area).
      Slice 17 (or-r1, 11 Dec): CyclomaticComplexity on ImportService::bundleSchemaSlugs (10) is gone: the schema entries
      and the objects' `@self.schema` are read by schemaEntrySlugs/objectSchemaSlugs, one filter keeps the non-empty strings.
      Same slugs in the same order on every shape tried; a numeric slug ('10') now comes back as the string the docblock
      promises instead of the int an array key made of it (ImportServiceBundleSchemaSlugsTest). Per file against main 1 -> 0.
      With slices 15-17 and #14817 the method-level findings outside the baseline in lib are gone except the Kernel/Contracts
      ones (AuditEntry ctor, BooleanArgumentFlag on contracts), which sit in the modularity area. The rest is class-level.
      Slices 1-3 (or-x8 run 13, 6 Dec; #13116 #13123 #13126): TooManyFields. IdentifierSchemeRun, SyncRecord, FederatedShare,
      SchemaRun and Source carry a reasoned entity suppression (one property per column, as CaseItem), three baseline entries
      dropped; BulkSaveRun 16 -> 14 fields (BulkSaveTimings); SchemaMapper 16 -> 14 (SchemaRequestMemo). Left outside the
      baseline (cache/or-phpmd-outside-baseline-2026-12-06T07.txt): StoreManifest 17 (flat readonly manifest projection read
      by name), ScheduledReportService 17 and FilesController 19 (injected collaborators), AggregationRunner 19, RenderObject 19,
      SaveObject 42, ObjectService 42; NumberOfChildren on TargetedMigrationStep and LogicNodeBase (base classes by design).
      Slices 4-8 (or-x8 run 14, 6 Dec; #13187 #13189 #13197 #13200 #13221): TooManyFields. A service that copied a bundle's members
      into fields keeps the bundle: ScheduledReportService 17 -> 14 (ScheduledReportOwnerServices), FilesController 19 -> 12
      (FileGuards), AggregationRunner 19 -> 14 (AggregationAccess, AggregationCaller). RenderObject 19 -> 12: eight page-scoped
      memos into RenderPageMemo behind a lazy memo(). StoreManifest is a reasoned suppression (flat readonly projection read by
      name). Left outside the baseline: SaveObject 42 and ObjectService 42, RenderObject TooManyPublicMethods 11, NumberOfChildren x2.
      Slice 9 (or-x8 run 15, 6 Dec): RenderObject TooManyPublicMethods 11 -> 10. visitKey() is private: only the render path
      calls it; its tests reach it by reflection.
      Slice 10 (or-x8 run 15, 6 Dec): NumberOfChildren on TargetedMigrationStep (124) and LogicNodeBase (16) is a reasoned
      class suppression: both are base classes every migration step / logic node extends by design. Left: SaveObject 42 and
      ObjectService 42 fields.
      Slices 11-15 (or-x8 run 16, 6 Dec; #13265 #13266 #13270 #13277 #13282): SaveObject TooManyFields 42 -> 21. Collaborators it
      copied out of its constructor bundle are read through the bundle's own groups ($properties, $values, $tenancy, $records,
      $runtime); the six first-use helpers sit in SaveHelperMemo behind memo(), the cascade state in SaveCascadeState behind
      cascade(). Left: SaveObject 21 (four mappers, the platform four, lookups, per-save flags, the three promoted handlers),
      ObjectService 42.
      Slices 16-17 (or-x8 run 16, 6 Dec; #13297 #13311): ObjectService TooManyFields 42 -> 37, the same pattern: it keeps
      ObjectSearchServices ($search) and ObjectRemovalServices ($removal). ObjectServiceCollaboratorsWiringTest now accepts a leaf
      held inside a final bundle ObjectService keeps whole. Next: the history, shaping, storage and caller groups (autoTransitions
      and userSession are poked by many tests), SaveObject's four mappers (23 test pokes).
      Slices 10-15 (or-x3, 6 Dec; #12774 #12778 #12782 #12784 #12787 and this one): phpmd.baseline.xml 154 -> 67. Fixed in code:
      FileTextController::anonymizeFile CC (anonymizationPlan()), ten long private names renamed, an unused bool default on
      DatabaseIntrospectionService::toSchemaDefinition. Every other file-level entry for ErrorControlOperator, LongVariable (except
      BackendState's public field), ShortVariable, Superglobals, BooleanArgumentFlag and StaticAccess is replaced by a
      @SuppressWarnings on the one method that needs it, with its reason, so a new finding elsewhere in the file shows again. Static
      helpers named in a 'stateless' reason were checked to hold no static property; request-wide frames (WriteCause, AfterCommitQueue,
      SystemOperationContext, OrganisationContext, ReadOnlyStamp, ...) say so. StaticAccess is gone from the baseline. Left (67): the
      class-level WeightedMethodCount, CouplingBetweenObjects, LongClass, TooManyFields/Methods and ExcessivePublicCount entries and BackendState,
      which need classes split, not suppressions.
      Slice (or-x5, 6 Dec run 16): fresh scan of lib on main bdaf8bfe (both PHPMD legs, with the baseline; list in
      cache/or-phpmd-outside-baseline-2026-12-06T07.txt on the state branch): CC/NPath/method length outside the baseline 0, 1,863
      findings in all (StaticAccess 929, CouplingBetweenObjects 274, BooleanArgumentFlag 166, ExcessiveClassComplexity 143,
      TooManyMethods 113, UnusedFormalParameter 49, ShortVariable 40, ShortMethodName 39). UnusedFormalParameter 49 -> 15: the 34 whose
      signature a parent fixes (TimedJob::run, Symfony execute/initialize, IRequest::getUploadedFile, Middleware hooks,
      graphql-php parseLiteral, providers called by name through IntegrationProviderInvoker) carry a reasoned per-method suppression.
      Then 15 -> 1: four private methods lose the parameter (NotificationGroupPreferencesController::refuseRead $userId,
      RevertHandler::revertMarks $reverted, EmbeddingGeneratorHandler::createFireworksGenerator $model, OperationsQueryController::
      auditExport $format, which the outcome already carries); the HandlesObjectDeletion hooks and four closures whose caller fixes
      the arguments carry a reasoned suppression. Left (1): FileSettingsController::testOpenAnonymiserConnection $apiEndpoint, a
      public controller signature (route parameter).
      Superglobals outside the baseline 5 -> 0 (or-x5, 6 Dec run 16): REQUEST_TIME_FLOAT reads (AppWebhookEvents,
      RequestMetricsMiddleware; IRequest has no request start) and IncomingRequestParts, the seam over the raw request (IRequest
      cannot list every header and merges query with body), carry a reasoned per-method suppression.
      ShortVariable 40 -> 0 and ShortMethodName 39 -> 0 (or-x5, 6 Dec run 16): phpmd.xml takes both rules out of the hydra ref and
      re-declares them with hydra's own settings plus named exceptions (`$at`/`$ip`/`$ok`; `of()`/`at()`/`by()`/`in()`/`qb()`), the
      reason in the file, same terms as the StaticAccess exceptions. DECISION (or-x5) in COORDINATOR-QUEUE.md; drop the two blocks once
      hydra-gates carries them.
      LongClassName outside the baseline 11 -> 0 (or-x8, 6 Dec run 12): phpmd.xml takes the rule out of the hydra ref and
      re-declares it with hydra's limit of 40 and `subtract-suffixes` Interface, Exception, ControllerServices (the seven interfaces
      and the exception are 32-34 without the suffix; the five *ControllerServices bundles carry their controller's name). Reason in
      the file; no class renamed. PHPMD over lib/Notifications, lib/Controller/Support, lib/Db and lib/Service/BulkJob drops exactly
      the 7 LongClassName findings there and nothing else; a 53-character probe class still fires.
      ExcessiveParameterList outside the baseline 5 -> 0 (or-x8, 6 Dec run 12; #13037 #13046 #13048 #13052 and this one): each
      constructor takes the two or three collaborators that belong together as one autowired bundle, method bodies unchanged:
      OpenRegisterMetricsProvider (WebhookMetricSources, RequestMetricSources; sample order kept), BaseImportRun (BaseImportExtras),
      SchemaChangeNoticeService (SchemaNoticeLookup), FlowWebhookController (Controller/Support/FlowWebhookCallReaders),
      RecordImportController (Controller/Support/RecordImportTargets). Component-map rows added; the unit tests of each class and
      ControllerServicesWiringTest green; ComponentDependencyRulesTest only main's existing red, no edge from these.
      Progress (or-x14, 6 Dec run 2): measured on main c9e7a3fa over all of lib (9,020 files, 8 chunks): the unused-params leg had 28
      findings past the baseline, all interface- or base-mandated signatures (recorded-job `runRecorded($argument)`, flow node
      `validateConfig`/`requiredRight`, tool providers' `$toolId`, null GDPR providers, example-set row contracts, AnonymisationTarget).
      Each now carries a reasoned method-level `@SuppressWarnings(PHPMD.UnusedFormalParameter)`; the leg reports 0. The last
      LongVariable baseline entry is gone (`BackendState::$recognitionEnabled`, JSON key unchanged): baseline 64 -> 63. The main
      leg is still red past the baseline (~1,700: StaticAccess ~930, CouplingBetweenObjects ~280, BooleanArgumentFlag 170,
      ExcessiveClassComplexity ~140, TooManyMethods ~110); a burn-down per rule of its own.
      Progress (or-x14, 6 Dec run 3): LongVariable past the baseline 23 -> 13. The constructor-bundle fields renamed to the
      name of what they hold (SaveObjectValueHandlers `sourceLanguages`/`translationStatus`/`fieldEncryption`, RenderTranslations
      `translationStatus`, RenderReadExtensions `fieldEncryption`, DocumentRedactionServices `anonymisationLogs`,
      EntityRecognitionBackends `anonymiser`, CompanyLookupControllerServices `openCorporates`, ViewsControllerServices
      `viewPresentation`) and KeywordChunkSearch `unrankedFallback`. All are in-process DTOs autowired by type; no JSON or
      route key changes. Left (13): the sanitization report value objects and PdfRedaction, whose property names are the
      report's JSON keys.
      Progress (or-x14, 6 Dec run 3): BooleanArgumentFlag past the baseline 170 -> 133. The 37 findings on constructors of
      parameter objects (26 classes: *Options, *Request, *Filter, SearchTermLiteral, ImportMapping, NoteEdit, KeywordChunkSearch,
      TranslationSearch) carry a reasoned method-level `@SuppressWarnings(PHPMD.BooleanArgumentFlag)`: a parameter object whose
      flags are named readonly fields is the remedy the rule asks for. Left (133): flags on interface and service method
      signatures; each needs a split method or a parameter object.
      Then 133 -> 97: the 20 interface methods (9 interfaces: MagicMapper's readers/finders/search, permission check and
      enforcement, RenderObject, RegisterService, ObjectTree) whose flags are the query-scope `$_rbac` / `$_multitenancy`
      (with `$includeDeleted` where present) carry the reasoned suppression SchemaMapperInterface already used for the same
      flags. Then 97 -> 69: 26 more value objects whose flagged constructor params are promoted `readonly bool` fields
      (checked per param) get the parameter-object suppression. Then 69 -> 57: five parameter objects with promoted public
      (not readonly) bool fields (DictionaryStopwords, CodedValueRules, HealthResponsePolicy, AggregationLayout,
      ViewAudience), OpenConnectorHttpProvider::flags(), whose four flags are the fields of the outcome row it builds, and
      TranslationSettingsController::update's bound request field: 69 -> 56. Left (56): service, controller and interface method flags (`$hardDelete`, `$force`, `$dryRun`, `$sharedFilesOnly`,
      `$includeDeleted`, ...); each needs a split method or a parameter object, one cluster per PR.
      Progress (or-x14, 6 Dec run 4): BooleanArgumentFlag 56 -> 42. Two flags split away: `FlowMomentMapper::claim($skip)` became
      `claim()` and `claimSkipped()` over one private writer; `FormSubmitter::rescoped($keepOwner)` lost the flag, which changed nothing
      (its only `false` came with an owner reference, and a reference replaces the owner anyway; the test that set it alone is gone).
      Eleven query-scope flags (`$includeDeleted` on the cross-table and row readers, `$includeNullOrg`, `$adminBypassEnabled`,
      `$bypassRbac`, `$systemContext`, RelativeTimeSweep's `$rbac`/`$multitenancy`) carry the query-scope suppression; the
      AllErrorsSchemaParser override keeps opis/json-schema's `$hasRef` signature. Left (42): deletion/write/lock mode flags on the
      MagicMapper interfaces, `$force`/`$dryRun` on import and migration services, request pass-through flags (`$refresh`, `$cascade`,
      `$replace`, `$done`).
      Then 42 -> 29: request and progress values that their one production caller always passes lose their default and become
      plain required arguments (`ImportProgress::report($done)`, `BaseImportRun::queue($trial, $views)`,
      `ExternalRegisterLookup(Interface)::read($refresh)`, `CascadeRestoreService::restore($cascade)`; tests pass them explicitly).
      The Kernel ports and their implementations (`TablePdfRendererInterface`/ExportService `$wholeCells`,
      `PortalPropertyPolicyInterface`/PortalPropertyPolicy `$replace`, StoredFileReader `$sharedFilesOnly`, ObjectFileWriter `$share`,
      UrlFileFetch `$strict`) keep their defaults with a reasoned suppression: other components call them without the flag.
      Then 29 -> 25, the same way: `SyncRecordResolver::resolve($bulk)` (recorded on the resolution row; the controller always
      says), `MigrationService(Interface)::migrateToMagicTable`/`migrateToBlobStorage($batchSize, $dryRun)` (controller and
      command always pass both) and `TimeTrackerLinkService(Interface)::reconcileAllLinks($objectUuid, $dryRun)` (the command
      always passes both) take them as required arguments. Left (25): the MagicMapper storage interfaces' mode flags
      (`$hardDelete`, `$dispatchEvents`, `$failIfExists`, `$break`, `$force`, `$_partialMatch`, `$needsPreUpdateState`; 12, each
      wants a split method across its implementations and callers), configuration import/export `$force`/`$includeObjects` (4),
      `FlowService::run($sync)`, `HandoffService::execute($deferred)`, `OasService::createOas($strict)`, unique-constraint
      `$includeLegacy`, `FileFolderService::getFilesForEntity($sharedFilesOnly)`, `TranslationMapper::search($isOutOfDate)`, BRP
      `lookupFamily($sameAddressOnly)` (2), `ExampleSetInstance::ensure($active)`.
      Then 25 -> 24: `FileService`/`FileFolderServiceInterface::getFilesForEntity($sharedFilesOnly)` is required (FilesProvider now
      says `false`). Then `OasService::createOas($strict)` (a suppressed flag) split into `createOas()` (lenient) and `createStrictOas()`
      (refuses validation errors); `OasController` picks one from `?strict=`, the strict-rejection mocks moved with it.
      Whole-lib count 23 -> 22 (measured): `ExampleSetInstance::ensure($declared, $made, $active)` takes all three (the only caller,
      ExampleSetPrerequisites, already passed them; the tests now say `false`).
      Then `BrpPersonProvider(Interface)::lookupFamily($bsn, $relations, $sameAddressOnly)` (2),
      `TranslationMapper(Interface)::search(...)` and `UniqueConstraintEvaluator(Interface)::constraints(..., $includeLegacy)`
      take every argument explicitly (each production caller already did or now says `false`); the implementations' suppressions
      are gone with the defaults.
      Then MagicMapper: `unlockObjectEntity($entity, $register, $schema, $runUuid, $break)` takes both explicitly;
      `findByRelation($uuid)` lost its two never-read parameters (`$_search`, `$_partialMatch`);
      `ensureTableForRegisterSchema($register, $schema)` plus `rebuildTableForRegisterSchema()` for the one forced caller
      (bulk-upsert recovery of a missing table).
      `deleteObjectsByUuids(..., $hardDelete)` takes the flag explicitly.
      Then 14 -> 0 (or-x14, 7 Dec run 6; measured over every lib/*/ with a one-rule ruleset): `deleteObjectEntity($hardDelete,
      $dispatchEvents)`, `insertObjectEntity($dispatchEvents, $failIfExists)` and `deleteObjectsBySchema($hardDelete)` take every
      flag explicitly on MagicObjectDeletionInterface/MagicObjectWriterInterface and MagicMapper (the production callers already
      did; 93 test calls now say the old defaults). `insert`, `ultraFastBulkSave` and `deleteObjects` keep their optional flags
      with a reasoned suppression (they override QBMapper::insert / AbstractObjectMapper). The configuration import/export `$force`
      and `$includeObjects`, `FlowServiceInterface::run($sync)` and `HandoffServiceInterface::execute($deferred)` carry the same
      reasoned suppression their implementations have (published signatures, passed by name). BooleanArgumentFlag is zero over lib.
      Then (or-x14, 7 Dec run 6; full phpmd.xml over every lib/*/ on main af9713c4: StaticAccess 926, CouplingBetweenObjects 269,
      ExcessiveClassComplexity 144, TooManyMethods 113, TooManyPublicMethods 28, ExcessiveClassLength 20, BooleanArgumentFlag 14,
      LongVariable 13, TooManyFields 2, CyclomaticComplexity 1): CyclomaticComplexity 1 -> 0
      (`RedactionIrreversibilityVerifier::withResiduals` hands its route list to `routesWithTextUnderMark()`); LongVariable 13 -> 0
      (the five sanitisation/redaction report value objects carry a reasoned class suppression: their promoted properties are the
      stored audit result's JSON keys, passed by name). Left outside the baseline: the class-size and coupling rules, StaticAccess,
      and TooManyFields on SaveObject (21) and ObjectService (33).
      Then (or-x14, 7 Dec run 7): ObjectService keeps `ObjectCallerServices` whole instead of unpacking it into four fields
      (user session, user and group managers, token grant source; the user manager was never read): TooManyFields 33 -> 30
      and the `ObjectService::$userManager` phpstan baseline entry is gone. Eight tests that set those fields by reflection
      now set the bundle. ObjectService (30) and SaveObject (21) stay over the limit of 15: each further bundle moves the
      reflection-based setup of dozens of tests.
      Then (or-x14, 7 Dec run 8): StaticAccess 926 -> 400 over lib. phpmd.xml lists 150 stateless function classes (no
      constructor, no property of any kind, only static functions taking every collaborator as an argument, no container,
      global, clock or random lookup; checked per file, five lookalikes and the two classes with static state left out) and
      `\DateTime` (`createFromInterface`/`createFromImmutable`, same terms as the core date classes already listed). The 400
      left are calls into classes with state or a constructor (named constructors on value objects not yet verified, the
      static-state WriteCause and WritePhaseProbe) and vendor statics.
      Then 400 -> 359: fifteen value objects with a private constructor and only readonly state join the named-constructor
      list (BulkActionResult, BrokerIdentity, DraftOwner, the Odt font/logo, the reference/search/team declarations, ...).
      Then 359 -> 297: 25 readonly value objects whose constructor takes only scalar/array readonly fields and whose
      statics are named constructors or argument validators (ListQuery, the break-glass and relationship grant declarations,
      RuleTrace, ...). Left out on purpose: ExpiryDeclaration (a static stamps an entity), the exception classes, and
      static helpers that return a scalar (BaseTable, SearchProviderIdentity, MagicColumnSql).
      Then 297 -> 255 by refactor and two more value objects: LinkedSourceActions' search/optionalString/unlink became
      instance methods (-19, #13656); ReportRowReader's pure field/filter helpers moved to the stateless ReportRowFields
      (-10); CaseCascadeStep (readonly, named constructors) and ExportRequest (with-ers return a clone) join the
      value-object list (-13). Next: WriteCause and SystemOperationContext hold static state by design (a request-scoped
      cause stack); the rest are vendor statics (Uuid, Opis, LLPhant, Sabre) and one-to-three-call classes.
      Then 255 -> 214 (run 9): exception named constructors get their own reasoned block (ODataRefusal,
      CodeRunFailedException, RegisterNotFoundException, ActingHumanRefusedException: each static only builds its own
      instance, so the message and status live in one place; CascadeRestoreRefusedException too), plus eleven readonly
      value objects whose statics are named constructors (GuardResult, MetadataMask, ClassificationLimits, ReindexSelection,
      VtodoSelection, CaseSentryOccasion, AutomationRecordFilter, RegisterExpansion, PublicExportResult, RevertOptions,
      OdtHouseStyle). Left out: FlowTimerAct::of (reads the clock when no moment is passed), GeneratedIdentifierDeclaration
      (one mutable field), DependencyUnavailableException::classOf (returns a string, not an instance).
      Then 214 -> 208: the breaker key format (and its reader classOf) moved out of BreakerRegistry (shared breaker, cache, config) into the
      stateless BreakerKeys; the registry's own key statics delegate, so tests and callers keep working. Tried and dropped:
      the same split for BagAddressLookup's normalisers, which pushes BagBulkLoader to CouplingBetweenObjects 13.
      Then 208 -> 203: SchemaSlugRename's plan readers (isSlugRename, problems, slugOf) moved to the stateless
      SchemaSlugRenamePlan; the rename service's statics delegate. Next: SurveyRecords::placeIn would move to an instance
      call but every caller test mocks SurveyRecords.
      Then 203 -> 200: TextSearchConfiguration's SQL builders (vector, metadataVector, metadataIndexSql, query) moved to
      the stateless TextSearchSql with every caller (SearchIndexStore, MagicSearchHandler, MagicTableIndexer, the GIN
      migration); three method-level StaticAccess suppressions dropped, and TextSearchConfiguration goes from 11 to 7
      public methods (TooManyPublicMethods 28 -> 27).
      Then 200 -> 198: HarvestPipelineService's pure source reads (maxItemsPerRun, guarded, protectedFieldsOf) moved
      to the stateless HarvestSourceRules; HarvestPipelineService 13 -> 10 public methods (TooManyPublicMethods 27 -> 26).
      Cost: SyncRecordResolver's coupling 18 -> 19 (it was already over 13).
      Then ExampleSetViews::uuidFor moved to the stateless ExampleSetViewIds: ExampleSetViews 11 -> 10 public methods
      (TooManyPublicMethods 26 -> 25). Tried and dropped: HardeningPolicy (parseOrigins/isKnown out leaves 11, since
      PHPMD does not count is* methods and baseline/comparator are interface API).
      Then OoxmlPackage's part-name helpers (relsName, resolve) moved to the stateless OoxmlPartNames: OoxmlPackage
      11 -> 9 public methods (TooManyPublicMethods 25 -> 24).
      Then 198 -> 194: SearchFolding and RandomSequenceCode join the value-object list (readonly, scalar constructor,
      statics only read or validate their own arguments).
      Then 194 -> 190: PartyRoleSlotResolver's pure slot readers (slotOf, slotEntriesOf, slotsNamedIn) moved to the
      stateless PartyRoleSlots; the resolver keeps only rolesHeldBy over its injected link reader.
      Then 190 -> 187: OAuth2InstanceHost's host-lock rules moved to the stateless OAuth2InstanceOrigin (static on
      purpose: no caller can inject a host-lock that says yes); OAuth2InstanceHost keeps the interface's origin().
      OAuth2InstanceClient's suppression is gone; CredentialBrokerService's now names what it actually covers
      (OutsideCustody::isOutside, WriteCause).
      Then 187 -> 183: EmailLink::storableMessageId moved off the entity to the stateless Db\RfcMessageIdColumn
      (::storable, MAX_LENGTH; EmailLink::RFC_MESSAGE_ID_LENGTH stays as its alias).
      Then 183 -> 179: ExactMultipleOfKeywordParser::swapInto moved to the stateless ExactMultipleOfParsers (the four
      drafts of ExactDecimalSchemaParser make the swap through it).
      Then 179 -> 176: BaseTable::viewNames moved off the value object to the stateless BaseViewNames::of (the
      Airtable, Baserow and NocoDB readers fill BaseTable::$views through it).
      Then 176 -> 173 (full scan): FlowRunCommit::streamIdFor and ::normaliseMarking moved to the stateless
      FlowRunValues (the commit path, stream walk and marking store reach the same id and marking through it).
      Then 173 -> 171: TaskLeafGuard::notFound is an instance method; TaskNotesController asks the guard it holds.
      Then 171 -> 169: ImportProgress::key is an instance method; RecordImportController asks the store it holds.
      Then 169 -> 167: DetectionPatternValidator::compiled and ::matchAllBounded are instance methods (the second sets
      an ini value, so it is not a pure function); DetectionPatternRunner takes the validator in its constructor.
      Then 167 -> 165: SecretAtRest::isSealed moved to the stateless Db\Support\SealedSecret (with PREFIX; SecretAtRest::PREFIX
      stays as its alias): the webhook delivery and the sealing repair ask it without the crypto service.
      Then (or-x14 run 11) 165 -> 152 (StaticAccess-only scan over lib): ObjectActionDefinition and
      ExpiryDeclaration listed as value objects (private ctor, readonly, no static state); ExplicitReveal's pure readers
      moved to the stateless ExplicitRevealRules (ExplicitReveal keeps the grants and the trusted scope and delegates);
      ExplicitRevealChangeMask listed; InstanceFileCollector::uuidOf to ExportedObjectUuid::of; ObjectSharingEndpoint::notFound
      to HiddenObjectAnswer. Then 152 -> 150: BaseImportFiles::declared to BaseAttachments::declaredIn. Left: FormsAppRows (reads the clock
      and the database), OoxmlPackage::read and BaseExportDocuments::read (read a file), TransferContext::now (the clock).
      Then 150 -> 148: OfficeMediaBurner::handles is an instance method; ImageRedactionService asks the burner it holds.
      Then 148 -> 146: PersonalTokenGrantStore::actorId moved to the stateless PersonalTokenActor::idOf (ACTOR_PREFIX stays as
      its alias); the grants controller and the grant binder name the token without the config-backed store.
      Then 146 -> 145: ProcessDeclarationValidators builds ExpressionDefaultDeclarations itself (what the static
      ExpressionDefaultResolver::validateDeclarations did) instead of reaching it through the evaluator-backed resolver.
      Then 145 -> 144: RecordFileReader::formatOf is an instance method; RecordImportController asks the reader it holds.
      Then 144 -> 143: TokenGrantNarrower::declaresNoRules moved to the stateless NarrowedAuthorization (the narrower
      delegates); PermissionHandler and MagicRbacHandler ask it directly.
      Then 143 -> 142: RelationAnnotationValidator::declarationOf and ::isReferenceProperty moved to the stateless
      RelationPropertyShape (the validator delegates); RelationTypeResolver's class-level StaticAccess suppression is gone.
      Then (helper-keepiq-1, 7 Dec) 142 -> 140: FormsAppRows is an instance over the database its caller holds (status and
      submissionCount are instance methods); FormsProvider and FormLinkService ask the rows they build from their own db, and
      FormLinkService's class-level StaticAccess suppression is gone.
      Then (helper-keepiq-1, 7 Dec) 140 -> 137: TransferContext::now became ::confirmed with the moment passed in (the
      transfer service reads the clock), so TransferContext is a pure readonly VO and is listed; TransferResultProcessor::firstError
      is an instance method the transfer service asks through the pipeline's processor. EdepotTransferService coupling 14 -> 13.
      Then (helper-keepiq-1, 7 Dec) 137 -> 135: OoxmlPackage::read (a file read) moved to the new OoxmlPackageReader, which
      the XLSX and PPTX sanitisers hold like their OoxmlCommonParts; OoxmlPackage takes its parts in a constructor.
      Then (helper-learniq-3, 7 Dec) 135 -> 133: BaseExportDocuments::read (a file read) is an instance method; the Airtable
      and NocoDB base readers hold one (constructor, a fresh one when left out), so `new AirtableBaseReader()` still works.
      Then (helper-learniq-3, 7 Dec) 133 -> 132: ExampleSetTaskDates::refusal takes the current moment (unix seconds) from
      its caller (ExampleSetTasks passes time(), coupling unchanged at 17), so the class reads no clock and is listed;
      ExampleSetTaskClaim's call is no longer a finding. New test pins that the future is measured from the passed moment.
      Then (helper-learniq-3, 7 Dec) 132 -> 131: ExampleSetConfigValue listed as a readonly VO (readonly properties, a ctor of
      an ExampleSetConfigKey and scalars, pure ::kindOf, no static state); ExampleSetInstaller's kindOf call is no longer a finding.
      Then (or-builder-1, 8 Dec; StaticAccess-only scan over lib on main ea23e1d3 confirmed 131) 131 -> 127:
      NlGovConformanceReport reads the rules through the catalogue's instance all() (as NlGovMarker does);
      SchemaCatalogue checks the contact address through EmailFormat::validate on an instance;
      JourneyRepeatingCommit::anyRepeats is an instance method the journey run asks the committer it holds;
      GeneratedIdentifierDeclaration listed as a readonly VO (private scalar ctor, ::fromProperty, no static state).
      Left on purpose: ReadableExportObjects -> ExplicitRevealMasks::maskAll; reaching the stateless ExplicitRevealRules
      instead adds a Configuration -> Core edge that ComponentDependencyRulesTest refuses (needs a Kernel contract).
      Then (or-builder-1, 8 Dec) 127 -> 123: BagBulkLoader's four normaliser calls go to the new stateless
      Service\Bag\BagAddressRecord (the register, schema and withdrawn status and the four part normalisers, moved verbatim;
      BagAddressLookup keeps its constants as aliases and delegates its public normalisers), so the loader couples to one
      class instead of two (coupling stays 12). BagAddressRecordTest pins it.
      Then (or-builder-1, 8 Dec) 123 -> 119: SurveyRecords::placeIn (an unsaved stand-in naming a register) moved to the
      stateless SurveyPlace::inRegister, which SurveyResults (3 calls) and SurveyInvitations reach; placeIn delegates, so its
      callers and the tests that assert on the stand-in's register are unchanged. SurveyPlaceTest pins it.
      Then (or-builder-1, 8 Dec) 119 -> 118: the hierarchy parent reader moved from HierarchyGrantExpander::parentPropertyOf
      into the already-listed stateless AccessDeclarationValidators::hierarchyParentOf (which used to call back into the
      service); parentPropertyOf delegates. HierarchyParentPropertyOfTest pins that both name the same parent.
      Then (or-builder-1, 8 Dec) 118 -> 114: ReferenceFacetConfig::refuseAcrossSchemas, NamedConditionCheck::conditionNodes
      and PdfReachableSerialiser::trailerOf are instance methods (none of the three classes has a constructor or state; the
      callers build one with `new`, as MagicFacetHandler already did for entries()); SearchProviderIdentity listed as a
      readonly VO (scalar ctor, pure ::pairKey).
      Then (or-builder-1, 8 Dec) 114 -> 111: MagicColumnSql listed as a readonly VO (bool ctor, pure ::reordersJsonKeys);
      an object's collaboration resource id moved to the stateless Collaboration\ObjectResourceId (::parse, ::fromObject),
      which ObjectResourceProvider::parse and ObjectCollections::resourceId delegate to and ObjectMembership reaches.
      ObjectResourceIdTest pins it.
      Then (or-builder-1, 8 Dec; StaticAccess-only scan over lib on main fbe86ae5 confirmed 111) 111 -> 105: the JSON-AST
      shape check moved to the stateless Rules\ConditionAst::isWellFormed (ConditionDialect::isWellFormedAst delegates),
      the case-folded glossary match to Translation\GlossaryMatch::contains, the administrative retention's interval to
      Kernel\Contracts\AdministrativeRetentionInterval::of and a report date's moment to Reporting\ReportMoment::of, each
      listed (old static methods delegate, callers unchanged); the original-retention normaliser moved into the already-listed
      AnonymisationSettingsNormaliser (FileSettingsHandler delegates); WalkCollector::examineDay labels the day itself, so
      SlaAddition asks the collector it holds. Left on purpose: RelatedRowQueryApplier -> ReferenceFilterParser::registerOf
      (a split class raises the applier's coupling 27 -> 28; it still constructs the parser); AllErrorsAllOfKeyword::of and
      AllErrorsObjectSchema::of (Opis named constructors, not stateless); the static-state holders (WriteCause,
      SystemOperationContext, AfterCommitQueue, IdentityRewriteScope, NotifyPushListener, WritePhaseProbe).
      Then (or-builder-1, 8 Dec) 105 -> 98: four classes with no constructor, no properties and no static state are listed
      (Db\MapperWiring and AppHost\Bootstrap, static DI registrars like the listed DbRegistrar and AppHostWiring;
      Formats\FormatFactory, which only builds the format validators; Pdf\PdfPayloadStripper, whose instance methods act on
      their arguments only); ArchiveTextExtractor gains the instance questions opens() and handles(), which
      TextExtractionService asks the extractor it holds instead of reaching the class by name three times.
      ArchiveTextExtractorTypesTest pins them against the static type checks.
      Then (or-builder-1, 8 Dec) 98 -> 96: RbacMatchSql::isEqualityValue moved to the stateless Db\MagicMapper\RbacMatchValue
      ::isEquality (the raw-SQL compiler delegates, RbacQueryMatch asks it by name) and AutomationRecordWriter::draft with its
      key and id readers to the stateless Service\AutomationRecordDraft::of (the writer delegates; LifecycleActionRecorder
      calls it), both listed. Tried and left: SchemaChangeNoticeService::note (a split class raised the service's coupling
      18 -> 19); PersonalStateReader::isPreferenceKey (PersonalStateMigrator's coupling is 17 already); instance wrappers for
      the four callers that hold the instance were rejected because their tests mock that collaborator, so a wrapper would
      answer the mock's default.
      Then (or-builder-1, 8 Dec) 96 -> 92, picking callers that referenced the old class only for the static call (so no
      coupling moves): JsonLd\AbsoluteIri::matches (JsonLdContextService::isAbsoluteIriValue delegates; SemanticReference
      Declaration), Authorization\PermissionMatrixCsv (COLUMNS, line and cell escaping; the exporter's COLUMNS aliases it and
      csvLine delegates; PermissionMatrixExport), TextExtraction\EntityCategory::forType (EntityRecognitionHandler::
      getCategoryForType delegates; ImageRedactionService, coupling 25 before and after) and Merge\RoundTripDates::normalise
      (MergeService::normaliseRoundTripDates delegates; SavePathReferenceWriter), all listed.
      Then (or-builder-1, 8 Dec) 92 -> 89: Db\ContentReportCopyHash::of (the copy checksum, out of the ContentReport entity,
      whose hashCopy delegates; ContentReportService coupling 11 -> 12, under the threshold) listed; the duplicate-uuid
      report line is Command\MagicTableTarget::duplicateUuidReport, so UniqueUuidIndexCommand asks the target it holds
      (AddUniqueUuidIndex::duplicateReport delegates); DatabaseConstraintException listed like the other exceptions with a
      pure named constructor. Left: FlowTimerAct::of (reads the clock when no moment is passed), FlowToken (mutable), and
      the callers already over the coupling threshold (FlowWebhookController, CasePlanItemTimers, FilePublishingHandler,
      JourneyRunService, PersonalStateMigrator).
      Then (or-builder-1, 8 Dec; a StaticAccess-only scan over lib on main 1c91464c reports 92) 92 -> 87: RetentionRowScanner
      hands its accept callable on as `$accept(...)` instead of `Closure::fromCallable()` (same Closure; its coupling 14 -> 13;
      RetentionRowScannerGoldenTest gains an invokable-object case), PersonRegisterRun::normalise calls
      `normalizer_normalize()` instead of `Normalizer::normalize()` (intl's function form, guarded by function_exists);
      listed: Rbac\ExplicitRevealMasks (statics only, each hands its arguments to the listed ExplicitRevealRules),
      Configuration\SchemaImportSteps and Form\FormSubmitter (readonly values whose one static is pure: a named
      constructor, and a delegate to the listed DraftOwner). Left: static-state holders (WriteCause, AfterCommitQueue,
      AppWebhookEvents, AppDeclaredVerbs, ExampleSetBackgroundRun, ScriptManifestLoader, NotifyPushListener, WritePhaseProbe),
      named constructors that do I/O (VirtualRegisterSeed::findOrCreate, TaskSubjectLocationBackfill::load,
      EvaluationCorpus::fromDirectory), and third-party static APIs (Symfony Uuid, Opis, GraphQL, LLPhant, Sabre, Guzzle).
      Then (or-builder-1, 8 Dec run 2; StaticAccess scan over lib on main e31c8a0a reports 87) 87 -> 82: five pure statics of
      services with collaborators move to listed stateless classes, the old static delegating so every caller and test keeps
      working: SchemaChangeNote::of (SchemaChangeNoticeService::note), ReferenceRegister::of (ReferenceFilterParser::registerOf),
      WebhookAuthentication::of (TriggerWebhookNode::authenticationOf), AnonymisedCopyName (OriginalCustodyService's copy-name
      trio) and PreferenceKey::matches (PersonalStateReader::isPreferenceKey); the old constants alias the new ones. Each new
      class has a direct test that also pins the old entry point. Left as above, plus Entity::fromRow on QualityAuditFailure,
      View and Watcher (Nextcloud's own named constructor) and FlowExpression (registers its operators once, static state).
      Then (or-builder-1, 8 Dec run 2, full phpmd over lib on main b06b493b: 673 findings) the regressions merged
      since: LongVariable 2 -> 0 (Schema's private configBeforeCheck / authUnchecked), MissingImport 1 -> 0 (RegisterMapper
      imports RuntimeException), ElseExpression 1 -> 0 (SchemaMapper::findMultiple guards each preload), StaticAccess 83 -> 82
      (DeletionMoment::of split out of DeletedFilter::deletedAt for the trash statistics walk, the old static delegating;
      DeletionMomentTest pins both). Left in the small categories: BooleanArgumentFlag 6 (createZip/createObjectFilesZip
      $publishedOnly and findAcrossAllSources $includeDeleted are interface signatures that fleet apps call),
      CredentialSharesToGrantsCommand::execute and AnnotationNotifier::resolveOwnedLink complexity, TooManyFields 3.
      Then (or-builder-1, 8 Dec run 2) those two: CyclomaticComplexity 2 -> 0 and NPathComplexity 1 -> 0.
      CredentialSharesToGrantsCommand::execute hands its closing line to summaryLine() (10/256 -> 8/64);
      AnnotationNotifier::resolveOwnedLink reads an empty link as `(string)$owned === ''` and an absolute one with one
      `^https?://` match (11 -> 9; class complexity 61 -> 59); AnnotationNotifierLinkTest gains the absolute-link case.
- [ ] 3.3 After each category: confirm violation count drops. No `phpmd.baseline.xml` exists — violations are live. Once count reaches 0: fix the `|| echo 'PHPMD not installed, skipping...'` fallback in `composer.json` phpmd script so failures actually fail CI. **Gated on 3.2 reaching zero.** Removing the `|| echo` fallback today would flip CI red on the 52 outstanding violations (per task 3.1 baseline). Tracked alongside 3.2.
      Open (or-02, 5 Dec): a multi-PR burn-down over the whole codebase, longer than one lane run; left for the debt lanes.

## Phase 4 — PHPStan burn-down

- [x] 4.1 Inventory: 1,371 entries / 6,868 lines in `phpstan-baseline.neon`. Grouped by cluster: Controller (504), Service core (380), Db (205), Service/Object (140), Service/File (56), Other (49), BackgroundJob/Cron (20), Migration (6), Aggregation (5), AppInfo (3), Settings (3). See `quality-inventory-2026-06-04.md`.
- [x] 4.2 Burn down per-bucket targeting the common patterns: missing return/param-type declarations; mixed types (specify generic/union); strict-comparison nudges (`==` → `===`); possibly-null dereferences (add null guards). Regenerate baseline after each PR. **Multi-PR burn-down handoff.** The PHPStan baseline carries 1,371 entries across 11 clusters (504 Controller, 380 Service core, 205 Db, 140 Service/Object, etc., per task 4.1). Each cluster needs a focused type-tightening PR; not a single-build task. **Progress 2026-11-25:** `phpstan-baseline.neon` was carrying 1,097 entries, of which 866 no longer matched any reported error and 21 named deleted files (`reportUnmatchedIgnoredErrors` is off, so they never surfaced); 7 counts were too high. Pruned to 210 entries with the reported errors unchanged; `tests/Unit/Architecture/PhpstanBaselinePathsExistTest.php` now refuses an entry whose file is gone.
      Open (or-02, 5 Dec): a multi-PR burn-down over the whole codebase, longer than one lane run; left for the debt lanes.
      Progress (or-x10, 5 Dec): `phpstan-baseline.neon` 209 -> 184 entries. Gone: 15 unused private constants, 8 always-defined or non-nullable left sides of `??`, an unknown `@phpstan-api` tag, an always-false `||` in a migration, 3 return types narrowed (`modulo` float, `buildUnionSelectPart` string, `transformExcelRowToObject` array). Main's 3 findings outside the baseline fixed too. Left: mapper `Entity` generics (~60, `QBMapper` insert/update/delete and magic getters), write-only injected properties (~30, constructor signatures), Files `Node` narrowing, CalDAV/CardDAV backend types.
      Progress (or-x10, 6 Dec): 184 -> 137. The mapper overrides of `insert`/`update`/`delete` now type `@param`/`@return` as their `QBMapper<T>` entity (15 mappers, 31 entries), and 16 entries that matched nothing any more are dropped (CalDAV/CardDAV backend types, SourcesController returns, AuditTrailMapper `setSize`). Found by regenerating the baseline and removing only what the regenerated one no longer has; the base config sets `reportUnmatchedIgnoredErrors: false`, so dead entries are otherwise invisible.
      Progress (or-x10, 6 Dec): 137 -> 101, four real faults found under the baseline and fixed: `openregister:migrate-storage` crashed on `Register`/`Schema::getName()` (no such field); report delivery called Folder methods on a `Node` (a path taken by a file was a fatal); `ReadFileHandler::getFile` and `UpdateFileHandler::updateFile` could hand a folder back through a `File` return type; an object-folder name taken by a file fataled in FolderManagementHandler. Plus `@method` gaps on SearchTrail, EndpointLog, Endpoint, AuditTrail. Next: the 33 `Entity::get/setOrganisation()` entries from OrganisationWriteGuardTrait (needs an organisation-owning interface), write-only injected properties, `createRegisterFolderById`/`createFolderPath` returning `Node`.
      Progress (or-x10, 6 Dec): 95 -> 88. Five injected loggers were never read because their failure paths logged nothing: a 500 from the API token and configuration settings controllers, a failed import URL fetch, a validation run that threw and an undecryptable source auth value now each leave a log line. Three `=== null` checks after a mapper `find()` were dead (it throws `DoesNotExistException`, already answered 404) and are gone. The organisation entries stay: the write guard takes a plain `Entity`, and moving 21 entities onto real accessors changes the magic setter's skip-when-unchanged behaviour, so that needs its own change.
      Progress (or-x10, 6 Dec): 88 -> 84. FIX: `OrganisationController::suspend` read `$organisation` in its catch block to list valid transitions; an unknown uuid left it unassigned and the request died with an Error. It now answers the lookup failure like the other lifecycle actions (two tests). The `callForSeenUsers` callbacks take `IUser` and return true; `NotificationSubscriptionMapper`'s `@template-extends` moved from the file docblock to the class. Deliberately kept: the vectorization endpoints' unreachable returns (the feature is disabled and always throws), OasService's empty endpoint whitelist, MergeController's defensive `NotAuthorizedException` catches.
      Progress (or-x10, 6 Dec): 84 -> 81. CacheHandler holds its distributed caches as `ICache` (what `createDistributed()` returns and all it uses; a plain `ICache` backend would have been a TypeError past its `catch (\Exception)`), and `Schema::setFacets` loses a dead try/catch around `json_decode`. Kept, and correct as written: `Register`/`Schema::__toString` `$this->id ?? 'unknown'` (OCP's `$id` is untyped and null on an unsaved entity); the AuditTrail `setRegister`/`setSchema` string arguments (the integer field type casts them on purpose; changing that is a data decision).
      Progress (or-x10, 6 Dec): 81 -> 76. Write-only injected properties: FileBatchHandler drops three handlers it never used (publish, delete and label go through the FileService it is given), FileVersioningHandler stops keeping the root folder and EmailsController the user session. Left: the `ObjectService` seven and `MagicMapper` handler properties (constructor signatures used by many tests), `UserController::$l10n` and `OpenRegisterAdmin::$l` (their English strings want translating, a backend l10n change), `McpProviderBridge::$agent` (set by `setAgent()` for a feature not wired yet).
      Progress (or-x10, 6 Dec): 76 -> 74. Two in-request caches that were written and never read are gone: `MagicBulkHandler::$tableColumnsCache` (reading it would hand back stale columns after a table is altered in the same request, so the write goes, not the read) and `MagicFacetHandler::$uuidLabelCache` (the field cache is the one read). The uuid-labels golden lost only that key.
      Progress (or-x10, 6 Dec): 74 -> 72. FIX: a file sitting where a register folder belongs was handed back by `createFolderPath()` as the folder; `createRegisterFolderById()` then recorded the file's id on the register and `getRegisterFolderById()` returned a File through a `Folder` return type. The folder lookup now refuses a file with a clear exception (test added), and `createFolderPath`/`createFolder`/`createRegisterFolderById` return `Folder`. Two dead `=== null` checks after `RegisterMapper::find()` and a dead `instanceof Folder` check are gone.
      Progress (or-x10, 6 Dec): 72 -> 63. ComputedFieldHandler keeps a typed reference to its Twig `ArrayLoader` instead of an inline `@var` over `getLoader()`. SchemaMapper's private update helpers and `delete()` document their `Schema` argument (as slice 2 did for the other mappers). Four `isset(...) === false || ... === null` and one `string === null` checks lose their dead half. Kept: FlowTriggerListener's `getObject()` on `Event` (every class in its EVENT_IDS map has it; a typed version would repeat the map).
      Progress (or-x10, 6 Dec): 63 -> 58. FIX: `ValidationHandler::validateAndSaveObjectsBySchema()` left `total` out of its answer when the schema or register did not load (callers page on it); golden re-recorded, `total: 0` the only difference. `SettingsService::getStats()` documents its `{error, message}` failure answer. The seed import passes the schema id as the string its column holds. Dead try/catches around literal arrays in ChatService and ObjectRetentionHandler gone.
      Progress (or-x10, 6 Dec): 58 -> 55. FIX: migration `Version1Date20260325120000` used `OCP\DB\Types::DATETIME_MUTABLE`, a Doctrine constant OCP does not have; on an `openregister_files` table missing `locked_at`/`lock_expires` the upgrade died with an undefined-constant Error. It uses `Types::DATETIME` (the same `datetime` type). `Register::setSchemas()` calls the entity's own `setter()` instead of the magic `parent::setSchemas()`; TenantQuotaMiddleware's `@throws` names the right class. Kept: Sabre `->VEVENT`/`->VTODO` reads (the magic getter also sets the element-list iterator).
      Progress (or-x10, 6 Dec): 55 -> 54. FIX: the file sidebar's "objects using this file" search listed a magic table's columns through `getInner()->createSchemaManager()` (not OCP API) with the unprefixed table name; the schema manager found no such table, answered no columns, and the search skipped every table. The columns now come from one row read through the prefix-aware query builder (an empty table cannot reference the file). Golden fake updated to the new call sequence.
      Progress (or-x10, 6 Dec): 54 -> 53. MagicBulkHandler drops its never-used event dispatcher (bulk writes dispatch no events; MagicMapper keeps its own). Checked and kept, each with its reason: ConfigurationServiceRegistrar's `IContainer` factories (OCP declares `callable(IContainer)` while SettingsService wants `IAppContainer`; the mismatch is OCP's), EndpointsController's `JSONResponse<int, ...>` (it echoes a tested endpoint's status). What remains is mostly the 22 organisation entries (needs real accessors on 21 entities and a decision on the magic setter's skip-when-unchanged behaviour), constructor-signature removals with many test call sites (ObjectService x7, MagicRbacHandler), l10n of two settings strings, Sabre VObject magic reads, and private OC classes.
      Progress (or-x10, 6 Dec): 53 -> 52. MagicRbacHandler stops keeping the user manager it never reads. The ObjectService seven are pinned by ObjectServiceCollaboratorsWiringTest (every bundle field must land in an ObjectService property), so they leave together with their fields in the bundle classes: a change of its own.
      Progress (or-x10, 6 Dec): 52 -> 45. `ExportHandler::exportSchema()` documents `array<string, mixed>` (its hand-copied psalm shape had drifted from `Schema::jsonSerialize()`). Six of the ObjectService seven leave with their bundle fields (`ObjectHistoryServices` audit/revert, `ObjectReadServices` metadata, `ObjectSearchServices` perf, `ObjectShapingServices` data manipulation, `ObjectRuntimeServices` settings); the wiring test counts 32 leaves. `ObjectServiceFactory` still accepts the six so its 32 callers stay as they are. `userManager` stays: `ObjectCallerServices` is shared with PermissionHandler, which reads it.
      Progress (or-x10, 6 Dec): 45 -> 22. The 22 `Entity::get/setOrganisation()` entries were three call sites in
      OrganisationWriteGuardTrait, reported once per composing mapper; they now carry the reasoned inline ignore the trait already used for
      its other `__call` accessors (property_exists() guards each call), so the organisation-owning interface is not needed for them.
      OpenRegisterAdmin drops an IL10N it never read. What is left (22) is deliberate or needs its own change: the two OCP container
      factories, EndpointsController's echoed status generic, MergeController's defensive catches, the disabled vectorization endpoints,
      UserController's untranslated API messages, AuditTrail's string register/schema casts, Register/Schema `__toString`, Sabre VObject
      magic reads, the private OC SecurityException, AttributeToolScanner's defensive reflection catch, OasService's empty whitelist,
      ObjectService::$userManager, McpProviderBridge::$agent, FlowTriggerListener's getObject().
      Slice (or-x5, 6 Dec run 16): 22 -> 21. UserController's never-read IL10N removed (its API messages stay English; a translation
      pass re-adds it). Tried and kept: Register/Schema `$this->id ??` (OCP types Entity::$id int, it is null before insert; an
      inline @var is refused by phpcs, isset() by phpstan), ObjectService::$userManager (ObjectServiceCollaboratorsWiringTest pins
      every bundle leaf to a property), the vectorization stubs (`never` comes from the Kernel ObjectOperationsInterface).
      Progress (or-x14, 6 Dec): `phpstan-baseline.neon` 21 -> 16. The six audit-row writes that handed an object's string register/schema ids to the row's integer columns now go through `AuditTrail::stampObjectScope` (same int conversion the entity setter applied, now typed; AuditTrailStampObjectScopeTest 2), 4 entries gone; the `McpProviderBridge::$agent` entry matched nothing any more (#13426 reads it). Measured with every baseline file dropped: 43 findings, 16 + 5 + 19 + 8 entries cover them. Left in this file on purpose: the `Entity::$id ??` fallbacks in `__toString` (an unsaved entity has no id; `getId()` would throw), the copy of Nextcloud's CORS `SecurityException`, Sabre `Document` magic properties, the container type of the two registrar factories, the empty extended-endpoint whitelist, `ObjectService::$userManager` (wiring test). Then (or-x14, 6 Dec) 18 entries across the baseline files matched no finding any more and are dropped: `phpstan-baseline.neon` 16 -> 15 (ObjectsController unreachable statement), `phpstan-baseline-nc34-ocp.neon` 19 -> 7, `phpstan-baseline-jsonresponse-invariance.neon` 5 -> 0 and deleted with its include, `phpstan-baseline-nc35-ocp.neon` 8 -> 4 (SourcesController return types x3, FileSharingHandler setShareType). Full phpstan still no errors; 26 entries in 3 files left (15 + 7 + 4). `MergeController` dead catch 2 -> 1: `reverseMerge` reads objects with RBAC outside any catch, so its `NotAuthorizedException` catch is live; the merge contract now declares it. The preview's catch stays baselined (preview reads wrap every failure into RuntimeException). `RateLimitMiddleware::isPublicPage` guards `reflect()` with `method_exists` like PublicApiCorsMiddleware (with a reflector built from the interface a public page was rate-limited; test red on the old code), nc34 baseline 7 -> 6, then 6 -> 4 once #13473 fixed the tag-event payload (getTags() holds ids since NC 32).
      Progress (helper-shillinq-3, 7 Dec): 14 -> 4. SettingsService and ValidationOperationsHandler take the PSR `ContainerInterface` they only call `get()` on (the registrar passed an `IContainer`); EndpointsController::test() types its status as `Http::STATUS_*`; `Register`/`Schema::__toString()` read a never-saved id without `??` on a non-nullable property; FlowTriggerListener reads the object only from the event classes that carry one (`objectOf()`); AttributeToolScanner drops a catch that `class_exists()` makes dead; CalendarEventService, CalendarLinkService and TaskVtodoDocument take the first VEVENT/VTODO through `select()` instead of Sabre's magic property. Kept, each with its reason: MergeController::preview()'s NotAuthorizedException catch (MergeControllerRefusalTest pins the 403 for a contract implementation that throws it), the two AuthorizationService entries (NC-private `SecurityException` on the CORS path, pinned by AuthorizationServiceTest) and OasService's empty extended-endpoint whitelist (deliberately empty; a design choice, not a fault).
      Done (or-builder-0, 8 Dec): 4 -> 0. `MergeController::preview()`'s `NotAuthorizedException` catch was dead only to the analyser: the merge contract (`ObjectMergerInterface::previewMerge`) now declares that an implementation may refuse the caller with it, as `reverseMerge` already did (MergeControllerRefusalTest pins the 403). OasService's extended-endpoint loop reads the whitelist through `includedExtendedEndpoints(): list<string>` instead of the literal empty constant; the shipped whitelist stays empty, and `OasServiceExtendedEndpointWhitelistTest` (3) pins that only whitelisted names with an operation are documented (looping over the constant again fails 2 of them). The two `AuthorizationService` entries are not debt: `corsAfterController()` throws Nextcloud's own server-internal CORS `SecurityException` (not in nextcloud/ocp, present in every supported server), so they moved to `phpstan.neon`'s reasoned app ignores beside `OC_User` and `OC\DB\Connection`. Full `phpstan analyse` on the tree: no errors without the file. The two OCP-version files (`phpstan-baseline-nc34-ocp.neon`, `-nc35-ocp.neon`, 4 entries each) are not this baseline: they record API differences between the supported Nextcloud versions, with their reasons in their headers.
- [x] 4.3 Once `phpstan-baseline.neon` reaches 0 lines: delete the file. **Gated on 4.2 reaching zero.** Tracked alongside 4.2.
      Open (or-02, 5 Dec): a multi-PR burn-down over the whole codebase, longer than one lane run; left for the debt lanes.

## Phase 5 — CI integration

- [x] 5.1 CI confirmed: `.forgejo/workflows/pre-merge-check-strict.yaml` runs `composer check:strict` on every PR (PHPCS, PHPMD, PHPStan, Psalm). PR template created at `.forgejo/PULL_REQUEST_TEMPLATE.md` with burn-down checkbox. Note: PHPMD exits 0 due to `|| echo` fallback — needs fixing in 5.2 once violations are cleared.
- [ ] 5.2 Once all baselines are empty: delete `phpmd.baseline.xml` (N/A — never existed) + `phpstan-baseline.neon`, drop the legacy-debt section from `phpcs.xml` (N/A — already absent), and fix the `|| echo 'PHPMD not installed, skipping...'` fallback in `composer.json` phpmd script so PHPMD failures actually fail CI. **Gated on 3.2 + 4.2 reaching zero.** Tracked alongside those.
      Open (or-02, 5 Dec): a multi-PR burn-down over the whole codebase, longer than one lane run; left for the debt lanes.
- [x] 5.3 Add a smoke-test cron that runs `composer check:strict` weekly on `development` to catch silent baseline regression. **Landed** at `.forgejo/workflows/weekly-check-strict.yaml` — runs Mondays at 06:00 UTC against `development` plus `workflow_dispatch` for ad-hoc manual triggers; same `codeberg-small` runner + PHP 8.3 container as the pre-merge gate so the runs surface in the same Actions UI.

## Phase 6 — Documentation

- [x] 6.1 Updated README quality-gates section to add `check:strict` as the authoritative gate command. Quality inventory cross-linked from `docs/development/quality.md`. Historical context preserved in `openspec/changes/openregister-legacy-quality-cleanup/quality-inventory-2026-06-04.md`. Tracking issue remains open until last baseline line removed.
