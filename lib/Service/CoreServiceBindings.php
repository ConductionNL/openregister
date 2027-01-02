<?php

/**
 * CoreServiceBindings: the map of the Core area's service interfaces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\MdiIconSvgInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DerivedTranslationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DocumentStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationCompletenessBatchInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationCompletenessInterface;
use OCA\OpenRegister\Kernel\Contracts\MandateEvidenceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectMergerInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaWriteRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;
use OCA\OpenRegister\Kernel\Contracts\DocumentStoreRootInterface;
use OCA\OpenRegister\Kernel\Contracts\OrganisationObjectCountInterface;
use OCA\OpenRegister\Kernel\Contracts\ShellBootReadsInterface;
use OCA\OpenRegister\Controller\Support\ShellBootReads;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectActivityAuditInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\RemoteRecipientDenialInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNoteAsRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface;
use OCA\OpenRegister\BackgroundJob\CalculationRecomputeQueue;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use OCA\OpenRegister\Service\Aggregation\WidgetAnnotationValidator;
use OCA\OpenRegister\Service\Aggregation\WidgetAnnotationValidatorInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiCapabilitiesService;
use OCA\OpenRegister\Service\ApiVersion\ApiCapabilitiesServiceInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiContractService;
use OCA\OpenRegister\Service\ApiVersion\ApiContractServiceInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionCatalogue;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionCatalogueInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionNegotiator;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionNegotiatorInterface;
use OCA\OpenRegister\Service\Authorization\DeclaredGroupInventoryInterface;
use OCA\OpenRegister\Service\Authorization\DeclaredGroupInventoryService;
use OCA\OpenRegister\Service\Authorization\GrantableRightsIndex;
use OCA\OpenRegister\Service\Authorization\GrantableRightsIndexInterface;
use OCA\OpenRegister\Service\Authorization\GroupReconciler;
use OCA\OpenRegister\Service\Authorization\GroupReconcilerInterface;
use OCA\OpenRegister\Service\Consent\ConsentAnnotationValidator;
use OCA\OpenRegister\Service\Consent\ConsentAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionServiceInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactoryInterface;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkNamesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ReferringObjectsInterface;
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolver;
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralInterface;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\OpenRegister\Service\Deferral\ObjectExtractionDeferral;
use OCA\OpenRegister\Service\Delegation\DelegationConsentService;
use OCA\OpenRegister\Service\Delegation\DelegationConsentServiceInterface;
use OCA\OpenRegister\Service\Delegation\DelegationNotifier;
use OCA\OpenRegister\Service\Delegation\DelegationNotifierInterface;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizer;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use OCA\OpenRegister\Service\ExternalLink\ExternalLinkAnnotationValidator;
use OCA\OpenRegister\Service\ExternalLink\ExternalLinkAnnotationValidatorInterface;
use OCA\OpenRegister\Service\ExternalLink\ExternalLinkResolver;
use OCA\OpenRegister\Service\ExternalLink\ExternalLinkResolverInterface;
use OCA\OpenRegister\Service\Federation\ShareGrantor;
use OCA\OpenRegister\Service\Federation\ShareGrantorInterface;
use OCA\OpenRegister\Service\Geo\PdokGeocoder;
use OCA\OpenRegister\Service\Geo\PdokGeocoderInterface;
use OCA\OpenRegister\Service\Hinge\HingeAnnotationValidator;
use OCA\OpenRegister\Service\Hinge\HingeAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Hinge\InheritedGeoCollector;
use OCA\OpenRegister\Service\Hinge\InheritedGeoCollectorInterface;
use OCA\OpenRegister\Service\Hinge\ListPresentationResolver;
use OCA\OpenRegister\Service\Hinge\ListPresentationResolverInterface;
use OCA\OpenRegister\Service\Hinge\ReferencedByService;
use OCA\OpenRegister\Service\Hinge\ReferencedByServiceInterface;
use OCA\OpenRegister\Service\History\StateHistoryProjector;
use OCA\OpenRegister\Service\History\StateHistoryProjectorInterface;
use OCA\OpenRegister\Service\History\StateHistoryRebuild;
use OCA\OpenRegister\Service\History\StateHistoryRebuildInterface;
use OCA\OpenRegister\Service\History\StateHistoryRecorderInterface;
use OCA\OpenRegister\Service\Interaction\ReadStateService;
use OCA\OpenRegister\Service\Interaction\ReadStateServiceInterface;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextServiceInterface;
use OCA\OpenRegister\Service\JsonLd\JsonLdSerializer;
use OCA\OpenRegister\Service\JsonLd\JsonLdSerializerInterface;
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;
use OCA\OpenRegister\Service\Merge\MasterRecomputeService;
use OCA\OpenRegister\Service\Merge\MergeService;
use OCA\OpenRegister\Service\Merge\ReferenceFinderInterface;
use OCA\OpenRegister\Service\Merge\ReferenceWriterInterface;
use OCA\OpenRegister\Service\Merge\RelationIndexReferenceFinder;
use OCA\OpenRegister\Service\Merge\SavePathReferenceWriter;
use OCA\OpenRegister\Service\Oas\OasETagComputer;
use OCA\OpenRegister\Service\Oas\OasETagComputerInterface;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCA\OpenRegister\Service\Oas\OasRequestValidatorInterface;
use OCA\OpenRegister\Service\Oas\ProblemDetailsBuilder;
use OCA\OpenRegister\Service\Oas\ProblemDetailsBuilderInterface;
use OCA\OpenRegister\Service\Object\ObjectActivityAudit;
use OCA\OpenRegister\Service\Object\ArchiveHandler;
use OCA\OpenRegister\Service\Object\ObjectReadRights;
use OCA\OpenRegister\Service\Object\ReferringObjects;
use OCA\OpenRegister\Service\Sharing\AccessLinkNames;
use OCA\OpenRegister\Service\Object\ArchiveHandlerInterface;
use OCA\OpenRegister\Service\Object\AuthorizationResolutionInterface;
use OCA\OpenRegister\Service\Object\BatchOperationStatus;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\ConflictReport;
use OCA\OpenRegister\Service\Object\ConflictReportInterface;
use OCA\OpenRegister\Service\Object\CorrectionTargets;
use OCA\OpenRegister\Kernel\Contracts\Core\CorrectionTargetsInterface;
use OCA\OpenRegister\Service\Object\DraftActivation;
use OCA\OpenRegister\Service\Object\DraftActivationInterface;
use OCA\OpenRegister\Service\Object\DraftExpiry;
use OCA\OpenRegister\Service\Object\DraftExpiryInterface;
use OCA\OpenRegister\Service\Object\DraftRemovalFrame;
use OCA\OpenRegister\Service\Object\DraftRemovalFrameInterface;
use OCA\OpenRegister\Service\Object\FacetCacheVersion;
use OCA\OpenRegister\Service\Object\FacetCacheVersionInterface;
use OCA\OpenRegister\Service\Object\FileWriteGuard;
use OCA\OpenRegister\Service\Object\FileWriteGuardInterface;
use OCA\OpenRegister\Service\Object\MoveObject;
use OCA\OpenRegister\Service\Object\MoveObjectInterface;
use OCA\OpenRegister\Service\Object\MovedObjectLookup;
use OCA\OpenRegister\Service\Object\MovedObjectLookupInterface;
use OCA\OpenRegister\Service\Object\ObjectCacheInvalidationInterface;
use OCA\OpenRegister\Service\Object\ObjectCacheMaintenanceInterface;
use OCA\OpenRegister\Service\Object\ObjectEntityCacheInterface;
use OCA\OpenRegister\Service\Object\ObjectEventGate;
use OCA\OpenRegister\Service\Object\ObjectEventGateInterface;
use OCA\OpenRegister\Service\Object\ObjectNameWriterInterface;
use OCA\OpenRegister\Service\Object\ObjectReadAccess;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReadAccessInterface as CoreObjectReadAccessInterface;
use OCA\OpenRegister\Service\Object\ObjectNoteAsRights;
use OCA\OpenRegister\Service\Object\ObjectUpdateRights;
use OCA\OpenRegister\Service\Object\ObjectReadersInterface;
use OCA\OpenRegister\Service\Object\ObjectSlugBackfillService;
use OCA\OpenRegister\Service\Object\ObjectSlugBackfillServiceInterface;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\PermissionCacheInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Object\SchemaWriteRights;
use OCA\OpenRegister\Service\Object\PermissionEnforcementInterface;
use OCA\OpenRegister\Service\Object\PermissionExplanationInterface;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\PermissionScopeInterface;
use OCA\OpenRegister\Service\Object\QueryHandler;
use OCA\OpenRegister\Service\Object\QueryHandlerInterface;
use OCA\OpenRegister\Service\Object\RelationAddressRewrite;
use OCA\OpenRegister\Service\Object\RelationAddressRewriteInterface;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RenderObjectInterface;
use OCA\OpenRegister\Service\Object\RetentionDestruction;
use OCA\OpenRegister\Service\Object\RetentionDestructionInterface;
use OCA\OpenRegister\Service\Object\RevertHandler;
use OCA\OpenRegister\Service\Object\RevertHandlerInterface;
use OCA\OpenRegister\Service\Object\RunLockRegistry;
use OCA\OpenRegister\Service\Object\RunLockReleaseInterface;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObjectCascadeInterface;
use OCA\OpenRegister\Service\Object\SaveObjectDefaultsInterface;
use OCA\OpenRegister\Service\Object\SaveObjectInterface;
use OCA\OpenRegister\Service\Object\SaveObjectRelatedUpdateGuardInterface;
use OCA\OpenRegister\Service\Object\SaveObjectRelationScannerInterface;
use OCA\OpenRegister\Service\Object\SaveObjectRunStateInterface;
use OCA\OpenRegister\Service\Object\SaveObjectStreamingInterface;
use OCA\OpenRegister\Service\Object\SaveObjectUpdaterInterface;
use OCA\OpenRegister\Service\Object\SaveObjectWriterInterface;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugTargetInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Service\Object\SchemaUriResolverInterface;
use OCA\OpenRegister\Service\Object\TransitionAuthorizationInterface;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandlerInterface;
use OCA\OpenRegister\Service\Object\UpsertOnKeyHandler;
use OCA\OpenRegister\Service\Object\UpsertOnKeyHandlerInterface;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use OCA\OpenRegister\Service\Object\ObjectWriteValidation;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteValidationInterface;
use OCA\OpenRegister\Service\Object\ValidationErrorResponseInterface;
use OCA\OpenRegister\Service\Object\WriteConstraintValidatorInterface;
use OCA\OpenRegister\Service\Organisation\OrganisationEditAuditorInterface;
use OCA\OpenRegister\Service\Organisation\OrganisationLifecycleAuditor;
use OCA\OpenRegister\Service\Quality\QualityScorer;
use OCA\OpenRegister\Kernel\Contracts\Core\QualityScorerInterface;
use OCA\OpenRegister\Service\Quality\QualityStatisticsService;
use OCA\OpenRegister\Kernel\Contracts\Core\QualityStatisticsServiceInterface;
use OCA\OpenRegister\Service\Quality\UniqueHintWarnings;
use OCA\OpenRegister\Service\Quality\UniqueHintWarningsInterface;
use OCA\OpenRegister\Service\Rbac\AccessReviewGate;
use OCA\OpenRegister\Service\Rbac\AccessReviewGateInterface;
use OCA\OpenRegister\Service\Rbac\AdminGate;
use OCA\OpenRegister\Service\Rbac\AdminGateInterface;
use OCA\OpenRegister\Service\Rbac\AnonymousEnvelope;
use OCA\OpenRegister\Service\Rbac\AnonymousEnvelopeInterface;
use OCA\OpenRegister\Service\Rbac\DefinitionWriteRights;
use OCA\OpenRegister\Service\Rbac\DefinitionWriteRightsInterface;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementModeInterface;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\DenyResolverInterface;
use OCA\OpenRegister\Service\Rbac\DerivedGrantLoginInterface;
use OCA\OpenRegister\Service\Rbac\DerivedGrantStore;
use OCA\OpenRegister\Service\Rbac\DerivedGrantStoreInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker;
use OCA\OpenRegister\Kernel\Contracts\Core\ExplicitRevealTrailMaskerInterface;
use OCA\OpenRegister\Service\Rbac\ExternalGrantLapseNotifier;
use OCA\OpenRegister\Kernel\Contracts\Core\ExternalGrantLapseNotifierInterface;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditor;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditorInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsUpdateAuditInterface;
use OCA\OpenRegister\Service\Rbac\SettingsChangeAuditor;
use OCA\OpenRegister\Service\Rbac\MandateEvidence;
use OCA\OpenRegister\Service\Rbac\MatrixRowKeys;
use OCA\OpenRegister\Service\Rbac\MatrixRowWhere;
use OCA\OpenRegister\Service\Rbac\ObjectAccessReport;
use OCA\OpenRegister\Service\Rbac\ObjectAccessReportInterface;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantResolverInterface as CoreObjectGrantResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AbsoluteIriCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SemanticTypeResolverInterface as CoreSemanticTypeResolverInterface;
use OCA\OpenRegister\Service\Rbac\ObjectGrantsReport;
use OCA\OpenRegister\Service\Rbac\ObjectGrantsReportInterface;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipService;
use OCA\OpenRegister\Service\Rbac\RecordOwnerAssignment;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordOwnerAssignmentInterface;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipServiceInterface;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolverInterface;
use OCA\OpenRegister\Service\Rbac\ObjectSharingService;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRights;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogue;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\PermissionReportScope;
use OCA\OpenRegister\Service\Rbac\PermissionReportScopeInterface;
use OCA\OpenRegister\Service\Rbac\PrincipalReachListerInterface;
use OCA\OpenRegister\Service\Rbac\PrincipalReachService;
use OCA\OpenRegister\Service\Rbac\ProcessRevealAudit;
use OCA\OpenRegister\Service\Rbac\ProcessRevealAuditInterface;
use OCA\OpenRegister\Service\Rbac\ReachRevocationService;
use OCA\OpenRegister\Service\Rbac\ReachRevocationServiceInterface;
use OCA\OpenRegister\Service\Rbac\RevealFlusher;
use OCA\OpenRegister\Service\Rbac\RevealFlusherInterface;
use OCA\OpenRegister\Service\Rbac\SchemaManageGate;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCA\OpenRegister\Service\Rbac\ScopeAudit;
use OCA\OpenRegister\Service\Rbac\ScopeAuditInterface;
use OCA\OpenRegister\Service\Rbac\ViewerReachCheckInterface;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolver;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolverInterface;
use OCA\OpenRegister\Service\Retention\ExpiredObjectStore;
use OCA\OpenRegister\Service\Retention\ExpiredObjectStoreInterface;
use OCA\OpenRegister\Service\Registers\ApplicationConfigurationEvents;
use OCA\OpenRegister\Service\Registers\OrganisationSourceEvents;
use OCA\OpenRegister\Service\Registers\RegisterSchemaEvents;
use OCA\OpenRegister\Service\Registers\RelationFlowEvents;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandler;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandlerInterface;
use OCA\OpenRegister\Service\Registry\RegistryAnnotationValidator;
use OCA\OpenRegister\Service\Registry\RegistryAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Registry\RegistrySubscriptionLifecycleInterface;
use OCA\OpenRegister\Service\Registry\RegistrySubscriptionService;
use OCA\OpenRegister\Service\Registry\RegistrySubscriptionServiceInterface;
use OCA\OpenRegister\Service\Relation\LinkExposure;
use OCA\OpenRegister\Service\Relation\LinkExposureInterface;
use OCA\OpenRegister\Service\Relation\ObjectRelationService;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCA\OpenRegister\Service\Relation\ObjectTreeService;
use OCA\OpenRegister\Service\Relation\ObjectTreeServiceInterface;
use OCA\OpenRegister\Service\Relation\RelationAnnotationValidator;
use OCA\OpenRegister\Service\Relation\RelationAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Relation\RelationGraphService;
use OCA\OpenRegister\Service\Relation\RelationGraphServiceInterface;
use OCA\OpenRegister\Service\Relation\RelationTypeResolver;
use OCA\OpenRegister\Service\Relation\RelationTypeResolverInterface;
use OCA\OpenRegister\Service\SchemaImport\Fetch\NextcloudSchemaFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\FetchedReferenceSource;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceSource;
use OCA\OpenRegister\Service\SchemaImport\Ref\SchemaBoundLookup;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportService;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportServiceInterface;
use OCA\OpenRegister\Service\Schema\PropertyConversionService;
use OCA\OpenRegister\Service\Schema\PropertyConversionServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaBatchMigratorInterface;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaObjectReader;
use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;
use OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration;
use OCA\OpenRegister\Service\Schemas\ExtendingFormDeclarationInterface;
use OCA\OpenRegister\Service\Schemas\ExtendingFormValidatorInterface;
use OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer;
use OCA\OpenRegister\Service\Schemas\FacetResultCacheClearerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FacetResultCacheClearerInterface as CoreFacetResultCacheClearerInterface;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandlerInterface;
use OCA\OpenRegister\Service\Schemas\PropertyVocabulary;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyInterface;
use OCA\OpenRegister\Service\Schemas\ReferenceOptionsReader;
use OCA\OpenRegister\Service\Schemas\ReferenceOptionsReaderInterface;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandler;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaCacheHandlerInterface as CoreSchemaCacheHandlerInterface;
use OCA\OpenRegister\Service\Schemas\SemanticRoleHandler;
use OCA\OpenRegister\Kernel\Contracts\Core\SemanticRoleHandlerInterface;
use OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator;
use OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluatorInterface;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCA\OpenRegister\Service\Serializer\RegisterSerializerInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkActs;
use OCA\OpenRegister\Service\Sharing\AccessLinkActsInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkMintGuardInterface;
use OCA\OpenRegister\Service\Sharing\DeclaredObjectLinkMint;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectAccessLinksInterface;
use OCA\OpenRegister\Service\Sharing\ObjectAccessLinks;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubject;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkSubjectInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeclaredObjectLinkMintInterface;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriverInterface;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolverInterface;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipAnnotationValidator;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolverInterface;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolverInterface;
use OCA\OpenRegister\Service\Vectorization\Strategies\FileVectorizationStrategy;
use OCA\OpenRegister\Service\Vectorization\Strategies\FileVectorizationStrategyInterface;
use OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategy;
use OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategyInterface;
use OCA\OpenRegister\Service\View\ViewObjectQuery;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewObjectQueryInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedOptionsBuilder;
use OCA\OpenRegister\Service\Vocabulary\CodedOptionsBuilderInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedValueGuard;
use OCA\OpenRegister\Service\Vocabulary\CodedValueGuardInterface;
use OCA\OpenRegister\Service\Vocabulary\ConceptDeleteGuard;
use OCA\OpenRegister\Service\Vocabulary\ConceptDeleteGuardInterface;
use OCA\OpenRegister\Service\Vocabulary\ConceptRepository;
use OCA\OpenRegister\Service\Vocabulary\ConceptRepositoryInterface;
use OCA\OpenRegister\Service\Vocabulary\ConceptShapeGuard;
use OCA\OpenRegister\Service\Vocabulary\ConceptShapeGuardInterface;
use OCA\OpenRegister\Service\Vocabulary\VocabularyDeclarationResolver;
use OCA\OpenRegister\Service\Vocabulary\VocabularyDeclarationResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\CurrentTokenGrantInterface;
use OCA\OpenRegister\Kernel\Contracts\PersonalTokenGrantBinderInterface;
use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantBinder;
use OCA\OpenRegister\Kernel\Contracts\Core\FilterPlaceholdersInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolverInterface;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;

/**
 * Interface => service map of the Core area, registered by ServiceRegistrar.
 *
 * Every entry is an alias, so a caller that injects the interface and one
 * that injects the class by name get the same shared instance. Only classes
 * that count to Core are listed here; each other area binds its own classes
 * in its own map.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreServiceBindings {

	/**
	 * The interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		ConditionMatcherInterface::class => ConditionMatcher::class,
		\OCA\OpenRegister\Service\File\PublishedDigestInterface::class => \OCA\OpenRegister\Service\File\PublishedDigestService::class,
		\OCA\OpenRegister\AppHost\Service\AppHostSettingsServiceInterface::class => \OCA\OpenRegister\AppHost\Service\AppHostSettingsService::class,
		\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSeedInterface::class => ObjectSlugHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\RequiredWhenRefusalsInterface::class => \OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\RetentionClockRefusalInterface::class => \OCA\OpenRegister\Service\Deletion\RetentionClockService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ExecutableContentScreenInterface::class => \OCA\OpenRegister\Service\File\ExecutableContentDetector::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupInterface::class => \OCA\OpenRegister\Service\Import\MatchResolver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProvidersInterface::class => \OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry::class,
		\OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistryInterface::class => \OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface::class => \OCA\OpenRegister\Service\Schema\SchemaChangelogRecorder::class,
		\OCA\OpenRegister\Service\Organisation\PromotionServiceInterface::class => \OCA\OpenRegister\Service\Organisation\PromotionService::class,
		\OCA\OpenRegister\Kernel\Contracts\ObjectFileCarrierInterface::class => \OCA\OpenRegister\Service\File\ObjectFileCarrier::class,
		DocumentStoreRootInterface::class => File\DocumentStore::class,
		DocumentStoreInterface::class => File\DocumentStore::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\FormPayloadFindingsInterface::class => \OCA\OpenRegister\Service\Form\FormPayloadFindings::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\FolderBindingCheckInterface::class => File\FolderManagementHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ManagedFoldersInterface::class => File\FolderManagementHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ManagedNodesInterface::class => File\FolderManagementHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ManagedObjectFoldersInterface::class => File\FolderManagementHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ManagedRegisterFoldersInterface::class => File\FolderManagementHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ManagedFolderRootInterface::class => File\FolderManagementHandler::class,
		Organisation\PromotionPackageReaderInterface::class => Organisation\PromotionPackageReader::class,
		\OCA\OpenRegister\Kernel\Contracts\SchemaReadRightInterface::class => \OCA\OpenRegister\Service\Object\SchemaReadRight::class,
		\OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface::class => ActiveOrganisationReader::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface::class
			=> \OCA\OpenRegister\Service\Organisation\EntityOrganisationResolver::class,
		\OCA\OpenRegister\Kernel\Contracts\ObjectAuditSealInterface::class => \OCA\OpenRegister\Db\AuditTrail\ObjectAuditSeal::class,
		ExpiredObjectStoreInterface::class => ExpiredObjectStore::class,
		DerivedTranslationsInterface::class => TranslationStatusService::class,
		RequestLanguagesInterface::class => LanguageService::class,
		LanguageServiceInterface::class => LanguageService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SourceLanguagesInterface::class => TranslationProjectionService::class,
		TranslationProjectionServiceInterface::class => TranslationProjectionService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionInterface::class => TranslationProjectionService::class,
		TranslationStatusServiceInterface::class => TranslationStatusService::class,
		TranslationCompletenessInterface::class => TranslationStatusService::class,
		TranslationCompletenessBatchInterface::class => TranslationStatusService::class,
		\OCA\OpenRegister\Kernel\Contracts\SchemaConfigurationCheckInterface::class => \OCA\OpenRegister\Db\Schema\ConfigurationCheck::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\ApplicationEventsInterface::class => ApplicationConfigurationEvents::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\ConfigurationEventsInterface::class => ApplicationConfigurationEvents::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\OrganisationEventsInterface::class => OrganisationSourceEvents::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface::class => RelationFlowEvents::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\RegisterSchemaEventsInterface::class => RegisterSchemaEvents::class,
		\OCA\OpenRegister\Kernel\Contracts\EntityEvents\SourceEventsInterface::class => OrganisationSourceEvents::class,
		ObjectMergerInterface::class => MergeService::class,
		ObjectNameCacheInterface::class => CacheHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\ObjectNamesByUuidInterface::class => \OCA\OpenRegister\Service\Object\ObjectNamesByUuid::class,
		ObjectOperationsInterface::class => ObjectService::class,
		\OCA\OpenRegister\Kernel\Contracts\NamedUserScopeInterface::class => NamedUserScope::class,
		// The one shared TokenGrantSource (registered in RbacWiring): the alias resolves to that instance.
		CurrentTokenGrantInterface::class => TokenGrantSource::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ConsumerTokenGrantBinderInterface::class => TokenGrantSource::class,
		PersonalTokenGrantBinderInterface::class => PersonalTokenGrantBinder::class,
		\OCA\OpenRegister\Kernel\Contracts\DraftPreviewInterface::class => \OCA\OpenRegister\Service\Object\DraftService::class,
		ObjectActivityAuditInterface::class => ObjectActivityAudit::class,
		\OCA\OpenRegister\Kernel\Contracts\OperatorActionAuditInterface::class => \OCA\OpenRegister\Service\Audit\OperatorActionAudit::class,
		MandateEvidenceInterface::class => MandateEvidence::class,
		AggregationRunnerInterface::class => AggregationRunner::class,
		WidgetAnnotationValidatorInterface::class => WidgetAnnotationValidator::class,
		ApiCapabilitiesServiceInterface::class => ApiCapabilitiesService::class,
		\OCA\OpenRegister\Kernel\Contracts\UploadCeilingInterface::class => ApiCapabilitiesService::class,
		ApiContractServiceInterface::class => ApiContractService::class,
		ApiVersionCatalogueInterface::class => ApiVersionCatalogue::class,
		ApiVersionNegotiatorInterface::class => ApiVersionNegotiator::class,
		DeclaredGroupInventoryInterface::class => DeclaredGroupInventoryService::class,
		GrantableRightsIndexInterface::class => GrantableRightsIndex::class,
		\OCA\OpenRegister\Service\Authorization\ActingHumanGuardInterface::class => \OCA\OpenRegister\Service\Authorization\ActingHumanGuard::class,
		Authorization\AppPasswordIssuerInterface::class => Authorization\NextcloudAppPasswordIssuer::class,
		\OCA\OpenRegister\Kernel\Contracts\ActingHumanRecordInterface::class => \OCA\OpenRegister\Service\Authorization\ActingHumanContext::class,
		LookupReadInterface::class => WriteCauseLookup::class,
		GroupReconcilerInterface::class => GroupReconciler::class,
		\OCA\OpenRegister\Kernel\Contracts\DeclaredGroupsReconcileInterface::class => GroupReconciler::class,
		\OCA\OpenRegister\Kernel\Contracts\DeclaredGroupRightsInterface::class
			=> \OCA\OpenRegister\Service\Authorization\DeclaredGroupRights::class,
		\OCA\OpenRegister\Kernel\Contracts\RuntimeGroupRightsInterface::class
			=> \OCA\OpenRegister\Service\Authorization\RuntimeGroupRights::class,
		ConsentAnnotationValidatorInterface::class => ConsentAnnotationValidator::class,
		DateTimeNormalizerInterface::class => DateTimeNormalizer::class,
		DatabaseIntrospectionServiceInterface::class => DatabaseIntrospectionService::class,
		DbalConnectionFactoryInterface::class => DbalConnectionFactory::class,
		DeferredEntryObjectResolverInterface::class => DeferredEntryObjectResolver::class,
		AccessLinkNamesInterface::class => AccessLinkNames::class,
		ObjectReadRightsInterface::class => ObjectReadRights::class,
		ReferringObjectsInterface::class => ReferringObjects::class,
		ListenerDeferralInterface::class => ListenerDeferralService::class,
		DelegationConsentServiceInterface::class => DelegationConsentService::class,
		DelegationNotifierInterface::class => DelegationNotifier::class,
		DeletedObjectAuthorizerInterface::class => DeletedObjectAuthorizer::class,
		ExternalLinkAnnotationValidatorInterface::class => ExternalLinkAnnotationValidator::class,
		ExternalLinkResolverInterface::class => ExternalLinkResolver::class,
		ShareGrantorInterface::class => ShareGrantor::class,
		// What the sweep job and the user-removal listener ask of the sharer views.
		\OCA\OpenRegister\Kernel\Contracts\Core\SharerViewsEndingInterface::class => \OCA\OpenRegister\Service\Rbac\SharerFolderAccess::class,
		// What federation (FederationShareService) asks of the share checks (Y52).
		\OCA\OpenRegister\Kernel\Contracts\Core\FederationShareGrantorInterface::class => ShareGrantor::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\FederationShareCreatorCheckInterface::class
			=> \OCA\OpenRegister\Service\Federation\ShareCreatorCheck::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\FederationShareLifetimeInterface::class => \OCA\OpenRegister\Service\Federation\ShareLifetime::class,
		FieldEncryptionHandlerInterface::class => FieldEncryptionHandler::class,
		PdokGeocoderInterface::class => PdokGeocoder::class,
		HingeAnnotationValidatorInterface::class => HingeAnnotationValidator::class,
		InheritedGeoCollectorInterface::class => InheritedGeoCollector::class,
		ListPresentationResolverInterface::class => ListPresentationResolver::class,
		ReferencedByServiceInterface::class => ReferencedByService::class,
		StateHistoryProjectorInterface::class => StateHistoryProjector::class,
		StateHistoryRebuildInterface::class => StateHistoryRebuild::class,
		StateHistoryRecorderInterface::class => StateHistoryProjector::class,
		InboundAuthRateLimitInterface::class => SecurityService::class,
		ReadStateServiceInterface::class => ReadStateService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectUnreadMarkerInterface::class => ReadStateService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReadStateCleanupInterface::class => ReadStateService::class,
		JsonLdContextServiceInterface::class => JsonLdContextService::class,
		AbsoluteIriCheckInterface::class => JsonLdContextService::class,
		JsonLdSerializerInterface::class => JsonLdSerializer::class,
		MdiIconSvgInterface::class => MdiIconSvg::class,
		// The settings area reads and stores the accent folding choice through Core's port.
		\OCA\OpenRegister\Kernel\Contracts\Core\AccentFoldingStateInterface::class => \OCA\OpenRegister\Db\MagicMapper\AccentFoldingState::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectSharingEndpointsInterface::class =>
			\OCA\OpenRegister\Controller\Support\ObjectSharingEndpoints::class,
		MasterRecomputeInterface::class => MasterRecomputeService::class,
		// Merge relinking (mdm-merge-relinks-every-reference): the relation index finds each reference, the save path moves it.
		ReferenceFinderInterface::class => RelationIndexReferenceFinder::class,
		ReferenceWriterInterface::class => SavePathReferenceWriter::class,
		OasETagComputerInterface::class => OasETagComputer::class,
		OasRequestValidatorInterface::class => OasRequestValidator::class,
		ProblemDetailsBuilderInterface::class => ProblemDetailsBuilder::class,
		OasServiceInterface::class => OasService::class,
		ArchiveHandlerInterface::class => ArchiveHandler::class,
		AuthorizationResolutionInterface::class => PermissionHandler::class,
		BatchOperationStatusInterface::class => BatchOperationStatus::class,
		CacheHandlerInterface::class => CacheHandler::class,
		ConflictReportInterface::class => ConflictReport::class,
		CorrectionTargetsInterface::class => CorrectionTargets::class,
		DraftActivationInterface::class => DraftActivation::class,
		DraftExpiryInterface::class => DraftExpiry::class,
		DraftRemovalFrameInterface::class => DraftRemovalFrame::class,
		FacetCacheVersionInterface::class => FacetCacheVersion::class,
		FileWriteGuardInterface::class => FileWriteGuard::class,
		MovedObjectLookupInterface::class => MovedObjectLookup::class,
		MoveObjectInterface::class => MoveObject::class,
		ObjectCacheInvalidationInterface::class => CacheHandler::class,
		ObjectCacheMaintenanceInterface::class => CacheHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectCacheAdminInterface::class => CacheHandler::class,
		ObjectEntityCacheInterface::class => CacheHandler::class,
		ObjectEventGateInterface::class => ObjectEventGate::class,
		ObjectNameWriterInterface::class => CacheHandler::class,
		ObjectReadAccessInterface::class => ObjectReadAccess::class,
		CoreObjectReadAccessInterface::class => ObjectReadAccess::class,
		ObjectReadCheckInterface::class => ObjectReadAccess::class,
		ObjectUpdateRightsInterface::class => ObjectUpdateRights::class,
		ObjectNoteAsRightsInterface::class => ObjectNoteAsRights::class,
		CalculationRecomputeQueueInterface::class => CalculationRecomputeQueue::class,
		ObjectReadersInterface::class => PermissionHandler::class,
		ObjectSlugBackfillServiceInterface::class => ObjectSlugBackfillService::class,
		ObjectValidatorInterface::class => ValidateObject::class,
		PermissionCacheInterface::class => PermissionHandler::class,
		PermissionCheckInterface::class => PermissionHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\SchemaReadCheckInterface::class => \OCA\OpenRegister\Service\Object\SchemaReadCheck::class,
		PermissionEnforcementInterface::class => PermissionHandler::class,
		PermissionExplanationInterface::class => PermissionHandler::class,
		PermissionHandlerInterface::class => PermissionHandler::class,
		PermissionScopeInterface::class => PermissionHandler::class,
		QueryHandlerInterface::class => QueryHandler::class,
		RelationAddressRewriteInterface::class => RelationAddressRewrite::class,
		RemoteRecipientDenialInterface::class => PermissionHandler::class,
		RenderObjectInterface::class => RenderObject::class,
		RetentionDestructionInterface::class => RetentionDestruction::class,
		SchemaWriteRightsInterface::class => SchemaWriteRights::class,
		RevertHandlerInterface::class => RevertHandler::class,
		RunLockReleaseInterface::class => RunLockRegistry::class,
		ObjectSlugTargetInterface::class => ObjectSlugHandler::class,
		SaveObjectCascadeInterface::class => SaveObject::class,
		SaveObjectDefaultsInterface::class => SaveObject::class,
		SaveObjectInterface::class => SaveObject::class,
		SaveObjectRelatedUpdateGuardInterface::class => SaveObject::class,
		SaveObjectRelationScannerInterface::class => SaveObject::class,
		SaveObjectRunStateInterface::class => SaveObject::class,
		SaveObjectStreamingInterface::class => SaveObject::class,
		SaveObjectUpdaterInterface::class => SaveObject::class,
		SaveObjectWriterInterface::class => SaveObject::class,
		SchemaTypeConverterInterface::class => SchemaTypeConverter::class,
		StringTypedValuesRestorerInterface::class => SchemaTypeConverter::class,
		SchemaUriResolverInterface::class => ValidateObject::class,
		TransitionAuthorizationInterface::class => PermissionHandler::class,
		TranslationHandlerInterface::class => TranslationHandler::class,
		UpsertOnKeyHandlerInterface::class => UpsertOnKeyHandler::class,
		ValidateObjectInterface::class => ValidateObject::class,
		ObjectWriteValidationInterface::class => ObjectWriteValidation::class,
		ValidationErrorResponseInterface::class => ValidateObject::class,
		WriteConstraintValidatorInterface::class => ValidateObject::class,
		ObjectHandlerAccessInterface::class => ObjectService::class,
		ObjectStreamingSaveInterface::class => ObjectService::class,
		OrganisationEditAuditorInterface::class => OrganisationLifecycleAuditor::class,
		OrganisationAccessInterface::class => OrganisationService::class,
		OrganisationActiveContextInterface::class => OrganisationService::class,
		OrganisationDefaultsInterface::class => OrganisationService::class,
		OrganisationJoinInterface::class => OrganisationService::class,
		OrganisationSystemUserInterface::class => OrganisationService::class,
		OrganisationServiceInterface::class => OrganisationService::class,
		DefaultOrganisationInterface::class => OrganisationService::class,
		ShellBootReadsInterface::class => ShellBootReads::class,
		OrganisationUsageServiceInterface::class => OrganisationUsageService::class,
		OrganisationObjectCountInterface::class => OrganisationUsageService::class,
		PropertyRbacHandlerInterface::class => PropertyRbacHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\PropertyReadRulesInterface::class => \OCA\OpenRegister\Service\Rbac\PropertyReadRules::class,
		\OCA\OpenRegister\Kernel\Contracts\SchemaPermissionCheckInterface::class
			=> \OCA\OpenRegister\Service\Rbac\SchemaPermissionCheck::class,
		\OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface::class => \OCA\OpenRegister\Service\Rbac\ReadPurposeCheck::class,
		\OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface::class
			=> \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class,
		\OCA\OpenRegister\Kernel\Contracts\PortalPropertyPolicyInterface::class => \OCA\OpenRegister\Service\Schemas\PortalPropertyPolicy::class,
		QualityScorerInterface::class => QualityScorer::class,
		QualityStatisticsServiceInterface::class => QualityStatisticsService::class,
		UniqueHintWarningsInterface::class => UniqueHintWarnings::class,
		AccessReviewGateInterface::class => AccessReviewGate::class,
		AdminGateInterface::class => AdminGate::class,
		AnonymousEnvelopeInterface::class => AnonymousEnvelope::class,
		DefinitionWriteRightsInterface::class => DefinitionWriteRights::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaAuthorizationRulesInterface::class => \OCA\OpenRegister\Service\Rbac\SchemaAuthorizationRules::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface::class => \OCA\OpenRegister\Service\Federation\CreatorPropertyFilter::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DefinitionManageRightsInterface::class => DefinitionWriteRights::class,
		DenyEnforcementModeInterface::class => DenyEnforcementMode::class,
		DenyResolverInterface::class => DenyResolver::class,
		DerivedGrantLoginInterface::class => DerivedGrantStore::class,
		DerivedGrantStoreInterface::class => DerivedGrantStore::class,
		ExplicitRevealInterface::class => ExplicitReveal::class,
		ExplicitRevealTrailMaskerInterface::class => ExplicitRevealTrailMasker::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\AuditExportFormatterInterface::class => \OCA\OpenRegister\Service\LogExportFormatter::class,
		ExternalGrantLapseNotifierInterface::class => ExternalGrantLapseNotifier::class,
		GrantChangeAuditorInterface::class => GrantChangeAuditor::class,
		SettingsUpdateAuditInterface::class => SettingsChangeAuditor::class,
		MatrixRowKeys::class => MatrixRowWhere::class,
		ObjectAccessReportInterface::class => ObjectAccessReport::class,
		ObjectGrantResolverInterface::class => ObjectGrantResolver::class,
		CoreObjectGrantResolverInterface::class => ObjectGrantResolver::class,
		ObjectGrantsReportInterface::class => ObjectGrantsReport::class,
		ObjectOwnershipServiceInterface::class => ObjectOwnershipService::class,
		RecordOwnerAssignmentInterface::class => RecordOwnerAssignment::class,
		ObjectScopeResolverInterface::class => ObjectScopeResolver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaReferenceResolverInterface::class
			=> \OCA\OpenRegister\Service\Object\SaveObject\RelationCascadeHandler::class,
		ObjectSharingServiceInterface::class => ObjectSharingService::class,
		OrganisationSpecialRightsInterface::class => OrganisationSpecialRights::class,
		PermissionCatalogueInterface::class => PermissionCatalogue::class,
		PermissionReportScopeInterface::class => PermissionReportScope::class,
		PrincipalReachListerInterface::class => PrincipalReachService::class,
		ProcessRevealAuditInterface::class => ProcessRevealAudit::class,
		ReachRevocationServiceInterface::class => ReachRevocationService::class,
		RevealFlusherInterface::class => RevealFlusher::class,
		SchemaManageGateInterface::class => SchemaManageGate::class,
		ScopeAuditInterface::class => ScopeAudit::class,
		ViewerReachCheckInterface::class => ViewerReachResolver::class,
		ViewerReachResolverInterface::class => ViewerReachResolver::class,
		RegisterResolverServiceInterface::class => RegisterResolverService::class,
		RegisterCacheHandlerInterface::class => RegisterCacheHandler::class,
		RegisterSchemaLinkageRepairServiceInterface::class => RegisterSchemaLinkageRepairService::class,
		RegisterScopedSchemaResolverInterface::class => RegisterScopedSchemaResolver::class,
		RegisterServiceInterface::class => RegisterService::class,
		RegistryAnnotationValidatorInterface::class => RegistryAnnotationValidator::class,
		RegistrySubscriptionLifecycleInterface::class => RegistrySubscriptionService::class,
		RegistrySubscriptionServiceInterface::class => RegistrySubscriptionService::class,
		LinkExposureInterface::class => LinkExposure::class,
		ObjectRelationServiceInterface::class => ObjectRelationService::class,
		ObjectTreeServiceInterface::class => ObjectTreeService::class,
		RelationAnnotationValidatorInterface::class => RelationAnnotationValidator::class,
		RelationGraphServiceInterface::class => RelationGraphService::class,
		RelationTypeResolverInterface::class => RelationTypeResolver::class,
		PropertyConversionServiceInterface::class => PropertyConversionService::class,
		SchemaBatchMigratorInterface::class => SchemaMigrationService::class,
		SchemaMigrationServiceInterface::class => SchemaMigrationService::class,
		SchemaObjectReaderInterface::class => SchemaObjectReader::class,
		SchemaRevalidatorInterface::class => SchemaRevalidationService::class,
		SchemaImportServiceInterface::class => SchemaImportService::class,
		SchemaFetchTransport::class => NextcloudSchemaFetchTransport::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface::class => \OCA\OpenRegister\Service\Shacl\ShapesBodyCheck::class,
		ReferenceSource::class => FetchedReferenceSource::class,
		BoundSchemaLookup::class => SchemaBoundLookup::class,
		ExtendingFormDeclarationInterface::class => ExtendingFormDeclaration::class,
		ExtendingFormValidatorInterface::class => ExtendingFormDeclaration::class,
		FacetResultCacheClearerInterface::class => FacetResultCacheClearer::class,
		CoreFacetResultCacheClearerInterface::class => FacetResultCacheClearer::class,
		PropertyValidatorHandlerInterface::class => PropertyValidatorHandler::class,
		PropertyVocabularyInterface::class => PropertyVocabulary::class,
		ReferenceOptionsReaderInterface::class => ReferenceOptionsReader::class,
		SchemaCacheHandlerInterface::class => SchemaCacheHandler::class,
		CoreSchemaCacheHandlerInterface::class => SchemaCacheHandler::class,
		SemanticRoleHandlerInterface::class => SemanticRoleHandler::class,
		UniqueConstraintEvaluatorInterface::class => UniqueConstraintEvaluator::class,
		ObjectSearchResultFormatterInterface::class => ObjectSearchResultFormatter::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SearchResultEntryFormatterInterface::class => ObjectSearchResultFormatter::class,
		SemanticTypeResolverInterface::class => SemanticTypeResolver::class,
		CoreSemanticTypeResolverInterface::class => SemanticTypeResolver::class,
		RegisterSerializerInterface::class => RegisterSerializer::class,
		SharedMasterDataServiceInterface::class => SharedMasterDataService::class,
		AccessLinkActsInterface::class => AccessLinkActs::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\HeldAccessLinksInterface::class => \OCA\OpenRegister\Service\Sharing\HeldAccessLinks::class,
		AccessLinkMintGuardInterface::class => AccessLinkMintGuard::class,
		AccessLinkServiceInterface::class => AccessLinkService::class,
		ObjectAccessLinksInterface::class => ObjectAccessLinks::class,
		AccessLinkSubjectInterface::class => AccessLinkSubject::class,
		DeclaredObjectLinkMintInterface::class => DeclaredObjectLinkMint::class,
		SharePrincipalDeriverInterface::class => SharePrincipalDeriver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface::class => SharePrincipalDeriver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface::class => \OCA\OpenRegister\Service\Delegation\DelegationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ShareExpiryInterface::class => \OCA\OpenRegister\Service\Federation\ShareLifetime::class,
		SourceRecordResolverInterface::class => SourceRecordResolver::class,
		SurvivorshipAnnotationValidatorInterface::class => SurvivorshipAnnotationValidator::class,
		SurvivorshipResolverInterface::class => SurvivorshipResolver::class,
		TrustTierResolverInterface::class => TrustTierResolver::class,
		TenantLifecycleServiceInterface::class => TenantLifecycleService::class,
		TenantTransitionsInterface::class => TenantLifecycleService::class,
		TenantLogRedactorInterface::class => TenantLogRedactor::class,
		UrnServiceInterface::class => UrnService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\UrnInstanceInterface::class => UrnService::class,
		FileVectorizationStrategyInterface::class => FileVectorizationStrategy::class,
		ObjectVectorizationStrategyInterface::class => ObjectVectorizationStrategy::class,
		ViewObjectQueryInterface::class => ViewObjectQuery::class,
		CodedOptionsBuilderInterface::class => CodedOptionsBuilder::class,
		CodedValueGuardInterface::class => CodedValueGuard::class,
		ConceptDeleteGuardInterface::class => ConceptDeleteGuard::class,
		ConceptRepositoryInterface::class => ConceptRepository::class,
		ConceptShapeGuardInterface::class => ConceptShapeGuard::class,
		VocabularyDeclarationResolverInterface::class => VocabularyDeclarationResolver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\VocabularyLabelsInterface::class => \OCA\OpenRegister\Service\Vocabulary\VocabularyLabels::class,
		PlaceholderResolverInterface::class => PlaceholderResolver::class,
		FilterPlaceholdersInterface::class => PlaceholderResolver::class,
		PropertySearchProfileInterface::class => PropertySearchProfile::class,
		// The object listing the Search geo endpoints reshape (X10, search.md S4c).
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectListingInterface::class
			=> \OCA\OpenRegister\Controller\ObjectsController::class,
		\OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface::class => SemanticProviderCatalogue::class,
		\OCA\OpenRegister\Contract\IdentifierMatchInterface::class
			=> \OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchService::class,
		\OCA\OpenRegister\Service\Operations\ReindexSelectionServiceInterface::class
			=> \OCA\OpenRegister\Service\Operations\ReindexSelectionService::class,
		\OCA\OpenRegister\Kernel\Contracts\FieldEnvelopeOpenerInterface::class
			=> \OCA\OpenRegister\Service\FieldEncryptionHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\ObjectIndexInvalidatorInterface::class
			=> \OCA\OpenRegister\Db\ObjectIndexMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\SearchSchemaNarrowingInterface::class
			=> \OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexNarrowing::class,
		// The Core ports of core.md section 3.2 (X17): one Core class each, same shared instance as its existing aliases.
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface::class => \OCA\OpenRegister\Service\Object\ObjectWrites::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectRunLocksInterface::class => \OCA\OpenRegister\Service\Object\ObjectWrites::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectSchemaValidatorInterface::class => \OCA\OpenRegister\Service\Object\ObjectWrites::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface::class => \OCA\OpenRegister\Service\Object\DraftFinder::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface::class => \OCA\OpenRegister\Service\Deletion\DestructionServices::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectRenderingInterface::class => \OCA\OpenRegister\Service\Object\RenderObject::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface::class => ListenerDeferralService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ProcessRevealAuditInterface::class => ProcessRevealAudit::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface::class => \OCA\OpenRegister\BackgroundJob\ForwardedJobRunner::class,
		// The GraphQL object reads and writes the generated schema (Search) resolves its fields with.
		\OCA\OpenRegister\Kernel\Contracts\Core\GraphQLObjectResolverInterface::class => \OCA\OpenRegister\Service\GraphQL\GraphQLResolver::class,
		\OCA\OpenRegister\Kernel\Contracts\ObjectExtractionDeferralInterface::class => ObjectExtractionDeferral::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface::class => \OCA\OpenRegister\Service\Object\PermissionHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuthorizationRulesInterface::class => \OCA\OpenRegister\Service\Object\PermissionHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectPermissionCacheInterface::class => \OCA\OpenRegister\Service\Object\PermissionHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectPermissionCheckInterface::class => \OCA\OpenRegister\Service\Object\PermissionHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReadDecisionsInterface::class => \OCA\OpenRegister\Service\Object\PermissionHandler::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface::class => \OCA\OpenRegister\Service\PropertyRbacHandler::class,
		// The ordering date a schema declares for its results, which the platform search provider (Search) reads.
		\OCA\OpenRegister\Kernel\Contracts\Core\SearchResultOrderDateInterface::class => \OCA\OpenRegister\Service\Search\SearchResultDeclarations::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface::class => \OCA\OpenRegister\Service\Rbac\ObjectGrants::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface::class => ViewerReachResolver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ViewShareRulesInterface::class => \OCA\OpenRegister\Service\Rbac\ViewShareResolver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\AnonymousRedactionInterface::class => AnonymousEnvelope::class,
		// The organisations an example set finds, creates and removes (Configuration asks).
		\OCA\OpenRegister\Kernel\Contracts\Core\ExampleOrganisationsInterface::class => \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\RevealInterface::class => \OCA\OpenRegister\Service\Rbac\ExplicitReveal::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\RetentionDeclarationCheckInterface::class =>
			\OCA\OpenRegister\Service\Schemas\RetentionAnnotationValidator::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\RequestSecurityInterface::class => SecurityService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface::class => OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyActiveOrganisationInterface::class => OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyMembershipInterface::class => OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyUserOrganisationsInterface::class => OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenancyLookupInterface::class => OrganisationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface::class => RegisterScopedSchemaResolver::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangeClassifierInterface::class => \OCA\OpenRegister\Service\Schema\SchemaVersioningService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogInterface::class => \OCA\OpenRegister\Service\Schema\SchemaVersioningService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaVersioningInterface::class => \OCA\OpenRegister\Service\Schema\SchemaVersioningService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaMigrationRunsInterface::class => \OCA\OpenRegister\Service\Schema\SchemaMigrationService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaApplicationMoveInterface::class => \OCA\OpenRegister\Service\Schema\SchemaApplicationMove::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface::class => \OCA\OpenRegister\Service\ApiVersion\ApiVersions::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DeclaredGroupCollectorInterface::class => \OCA\OpenRegister\Service\Authorization\RbacGroupCollector::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DeclaredGroupProvisionerInterface::class => \OCA\OpenRegister\Service\Authorization\GroupProvisioner::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ProblemDetailsInterface::class => ProblemDetailsBuilder::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface::class => \OCA\OpenRegister\Service\View\ViewAlertDeclarations::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface::class => DbalConnectionFactory::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface::class => DatabaseIntrospectionService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface::class => \OCA\OpenRegister\Service\Dbal\QueryPreviewService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\AdhocAggregationInterface::class => AggregationRunner::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\NamedAggregationInterface::class => AggregationRunner::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ConsentEnvelopeEvaluatorInterface::class
			=> \OCA\OpenRegister\Service\Consent\ConsentEnvelopeEvaluator::class,
	];
}//end class
