<?php

/**
 * OpenRegister SaveObject Handler
 *
 * Handler class responsible for persisting objects to the database.
 * This handler provides methods for:
 * - Creating and updating object entities
 * - Managing object metadata (creation/update timestamps, UUIDs)
 * - Handling object relations and nested objects
 * - Processing file attachments and uploads
 * - Maintaining audit trails (user tracking)
 * - Setting default values and properties
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Service\WritePhaseProbe;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Service\ObjectSource\SourcedObjectUpdate;
use OCA\OpenRegister\Service\ObjectSource\WritableObjectSourceProvider;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedPass;
use OCA\OpenRegister\Service\RecordUpdate;
use OCA\OpenRegister\Service\Authorization\ActingHumanGuardInterface;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Service\Object\SaveObject\SlugRequest;
use Adbar\Dot;
use DateTime;
use Exception;
use JsonSerializable;
use OCA\OpenRegister\Service\ProtectedCarryForward;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\PropertyWriteCheck;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\SharedMasterDataRefusal;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\SharedMasterDataRefusalOptions;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\DuplicateBlockedException;
use OCA\OpenRegister\Exception\ObjectExistsException;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\PropertyWriteNotAuthorizedException;
use OCA\OpenRegister\Exception\SharedMasterDataWriteException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Formats\UuidFormat;
use OCA\OpenRegister\Service\DeclaredRow;
use OCA\OpenRegister\Service\Object\SaveObject\CascadeRun;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords;
use OCA\OpenRegister\Service\Object\SaveObject\CascadeItem;
use OCA\OpenRegister\Service\Object\SaveObject\CascadeRules;
use OCA\OpenRegister\Service\Object\SaveObject\DefaultValueContext;
use OCA\OpenRegister\Service\Object\SaveObject\EmptyValues;
use OCA\OpenRegister\Service\Object\SaveObject\ImageObjectForm;
use OCA\OpenRegister\Service\Object\SaveObject\InverseRelations;
use OCA\OpenRegister\Service\Object\SaveObject\InverseWriteBack;
use OCA\OpenRegister\Service\Object\SaveObject\InverseRelationWrite;
use OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectFileProperties;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectFileWrite;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectImage;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveCall;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveFlags;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectCreation;
use OCA\OpenRegister\Service\Object\SaveObject\NestedHealTarget;
use OCA\OpenRegister\Service\Object\SaveObject\UpdatePreparation;
use OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission;
use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectUpdateRun;
use OCA\OpenRegister\Service\Object\SaveObject\OutdatedTranslations;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceAdminBypass;
use OCA\OpenRegister\Service\Rbac\AdminGate;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceEvents;
use OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceFilterGuard;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceValidator;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack;
use OCA\OpenRegister\Service\Object\SaveObject\SaveHelperMemo;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCascadeState;
use OCA\OpenRegister\Service\Object\SaveObject\SaveLookups;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices;
use OCA\OpenRegister\Kernel\Contracts\Core\FolderBindingCheckInterface;
use OCA\OpenRegister\Service\Object\SaveObject\LifecycleSeed;
use OCA\OpenRegister\Service\Object\SaveObject\SharedWriteAttempt;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSourceChange;
use OCA\OpenRegister\Service\Object\SaveObject\FolderBind;
use OCA\OpenRegister\Service\Object\SaveObject\NestedObjectTarget;
use OCA\OpenRegister\Service\Object\SaveObject\NestedSaveTransaction;
use OCA\OpenRegister\Service\Object\SaveObject\ReferencePropertyRun;
use OCA\OpenRegister\Service\Object\SaveObject\RelationScanRun;
use OCA\OpenRegister\Service\Object\SaveObject\RelationScanner;
use OCA\OpenRegister\Service\Object\SaveObject\StreamRun;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectWriting;
use OCA\OpenRegister\Service\Object\SaveObject\SaveVerdict;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugStore;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;
use OCA\OpenRegister\Service\Organisation\OrganisationFromProperty;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Quality\UniqueHintChecker;
use OCA\OpenRegister\Service\Quality\UniqueHintCandidate;
use OCA\OpenRegister\Service\Quality\UniqueHintScope;
use OCA\OpenRegister\Kernel\Contracts\CreateCandidate;
use OCA\OpenRegister\Kernel\Contracts\CreateGuardInterface;
use OCA\OpenRegister\Service\SharedMasterDataService;
use OCA\OpenRegister\Service\TenantLogRedactor;
use OCA\OpenRegister\Kernel\Contracts\Core\TmloServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FolderAccessCheck;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use InvalidArgumentException;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionDefaultsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\Object\RouteUrlTemplate;
use LogicException;

/**
 * Individual Object Save/Create/Update Handler
 *
 * SPECIALIZED HANDLER OVERVIEW:
 * This handler is responsible for the detailed business logic of saving individual objects.
 * It handles complex object relationships, cascading operations, validation coordination,
 * file processing, and metadata hydration for single object operations.
 *
 * KEY RESPONSIBILITIES:
 * - Individual object creation and updates with full relationship handling
 * - Pre-validation cascading for inversedBy properties (nested object creation)
 * - Post-save writeBack operations for bidirectional relations
 * - Object metadata hydration (name, description, summary, image extraction)
 * - File property processing and validation
 * - Schema-based default value assignment and slug generation
 * - Audit trail creation and lifecycle event handling
 *
 * RELATIONSHIP HANDLING:
 * - Handles inversedBy properties by creating related objects before main object validation
 * - Manages writeBack operations to maintain bidirectional relationship integrity
 * - Supports both single object relations and array-based relations
 * - Resolves schema references and creates related objects automatically
 *
 * INTEGRATION WITH ObjectService:
 * - Called by ObjectService for individual object operations (createFromArray, updateFromArray)
 * - Used by bulk operations for complex relation handling and cascading
 * - Provides hydrateObjectMetadata for bulk metadata processing
 * - Handles individual object preparation in bulk scenarios
 *
 * ⚠️ IMPORTANT: Do NOT confuse with ObjectService!
 * - SaveObject = Individual object detailed business logic and relations
 * - ObjectService = High-level orchestration, bulk operations, context management
 *
 * PERFORMANCE CONSIDERATIONS:
 * - Optimized for individual object processing with full feature set
 * - For bulk operations, ObjectService uses optimized paths + selective SaveObject integration
 * - Metadata hydration methods are designed for both individual and bulk use
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Service\Objects
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @since 1.0.0 Initial SaveObject implementation
 * @since 1.3.0 Added relationship cascading and writeBack operations
 * @since 1.8.0 Enhanced metadata hydration and file processing
 * @since 2.0.0 Optimized for integration with bulk operations
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Object save logic requires comprehensive relationship handling
 * @SuppressWarnings(PHPMD.TooManyMethods)           Many methods required for full object save functionality
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex cascading and relation logic
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Requires many service and mapper dependencies
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 * @SuppressWarnings(PHPMD.LongVariable)
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declared-initial-lifecycle-state-applied-on-create
 * @spec openspec/specs/objects-crud/spec.md#requirement-partial-object-updates-are-protected-against-lost-updates
 */
class SaveObject implements SaveObjectInterface {
	private const URL_PATH_IDENTIFIER = 'openregister.objects.show';

	/**
	 * The helpers a save writes through: version stamps, the nested-save transaction,
	 * the own-identifier property and the reference event dispatcher. Built in the constructor
	 * from the collaborators already passed in.
	 *
	 * @var SaveObjectWriting
	 */
	private readonly SaveObjectWriting $writing;

	/**
	 * Decides object slugs (#4037), built from the mappers already passed in.
	 *
	 * @var ObjectSlugHandler
	 */
	private ObjectSlugHandler $slugHandler;

	/**
	 * The helpers built on first use (reference checks, relation scan, defaults, orphan guard). Read it through memo().
	 *
	 * @var SaveHelperMemo|null
	 */
	private ?SaveHelperMemo $memo = null;

	/**
	 * Finds and keeps the schemas and registers of a save; built on first use.
	 *
	 * @var SaveLookups|null
	 */
	private ?SaveLookups $lookups = null;



	/**
	 * How the most recently completed `saveObject()` actually resolved.
	 *
	 * One of `created`, `updated`, `unchanged`, or null before the first save.
	 * `saveObject()` returns an ObjectEntity, which carries no verdict — an
	 * updated row and a created one are indistinguishable in the return value —
	 * so a batching caller had to GUESS from whether the input carried a uuid.
	 * That guess is wrong in both directions: a row supplying a uuid for an
	 * object that does not exist yet is a CREATE reported as an update, and a
	 * write that changed nothing is an UPDATE reported as a change.
	 *
	 * Both terminal paths already hold the answer at no extra cost —
	 * `handleObjectUpdate()` clones the pre-update state for the audit trail —
	 * so this records it instead of re-deriving it. It is deliberately written
	 * at the very END of each path: a cascade descendant runs INSIDE that path
	 * and sets its own verdict first, so the outermost frame's write is the one
	 * that survives, which is the frame the caller asked about.
	 *
	 * Per-request, single-slot and read immediately after the call that set it.
	 * Nothing may hold it across saves.
	 *
	 * The record now lives in SaveVerdict, with the dry-run flag below; read it through verdict().
	 *
	 * @var SaveVerdict|null
	 */
	private ?SaveVerdict $verdict = null;


	/**
	 * How deep the schema graph is followed when tables are healed before a nested save.
	 */
	private const NESTED_HEAL_DEPTH = 8;

	/**
	 * The app setting that turns the one-transaction-per-write off: `0` writes each statement in its own commit, as before.
	 */
	public const WRITE_TRANSACTION_SETTING = 'object_write_transaction';

	/**
	 * Collaborator, taken from the services bundle.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $objectEntityMapper;

	/**
	 * Collaborator, taken from the services bundle.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $unifiedObjectMapper;

	/**
	 * The property and value handlers, taken from the services bundle.
	 *
	 * @var SaveObjectHandlers
	 */
	private readonly SaveObjectHandlers $handlers;


	/**
	 * Collaborator, taken from the services bundle.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Record collaborators (audit trail, settings, archival metadata, user activity), the services bundle's own group.
	 *
	 * @var SaveObjectRecords
	 */
	private readonly SaveObjectRecords $records;

	/**
	 * The register and schema mappers, taken from the services bundle.
	 *
	 * @var SchemaCatalogInterface
	 */
	private readonly SchemaCatalogInterface $catalog;

	/**
	 * Collaborator, taken from the services bundle.
	 *
	 * @var IURLGenerator
	 */
	private readonly IURLGenerator $urlGenerator;

	/**
	 * Tenancy collaborators (organisations, groups, app config), the services bundle's own group.
	 *
	 * @var SaveObjectTenancy
	 */
	private readonly SaveObjectTenancy $tenancy;

	/**
	 * Runtime collaborators (cache, object sources, flow run, container), the services bundle's own group.
	 *
	 * @var SaveObjectRuntime
	 */
	private readonly SaveObjectRuntime $runtime;

	/**
	 * Collaborator, taken from the services bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;


	/**
	 * Constructor for SaveObject handler.
	 *
	 * The access guards are taken directly; every other collaborator comes in
	 * the services bundle and is kept on its own typed property.
	 *
	 * @param SaveObjectServices           $services                Mappers, records, runtime, handlers, platform and tenancy.
	 * @param PropertyRbacHandlerInterface $propertyRbacHandler     Property-level RBAC handler.
	 * @param PermissionHandlerInterface   $permissionHandler       Checks the caller's create rights for each nested object a cascade create
	 * @param FolderBindingCheckInterface  $folderManagementHandler Checks a folder the caller supplies before the object is bound to it.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-flagged-properties-are-encrypted-on-save
	 */
	public function __construct(
		SaveObjectServices $services,
		private readonly PropertyRbacHandlerInterface $propertyRbacHandler,
		private readonly PermissionHandlerInterface $permissionHandler,
		private readonly FolderBindingCheckInterface $folderManagementHandler,
	) {
		$mappers = $services->persistence->mappers;
		$this->records = $services->persistence->records;
		$this->runtime = $services->persistence->runtime;
		$this->handlers = $services->handlers;
		$platform = $services->platform;
		$this->tenancy = $services->tenancy;
		$this->objectEntityMapper = $mappers->catalog->tables();
		$this->unifiedObjectMapper = $mappers->unifiedObjectMapper;
		$this->catalog = $mappers->catalog;
		$this->userSession = $platform->userSession;
		$this->urlGenerator = $platform->urlGenerator;
		$this->logger = $platform->logger;

		$slugLog = new ObjectSlugLog(logger: $this->logger);
		$this->slugHandler = new ObjectSlugHandler(
			store: new ObjectSlugStore(magicMapper: $this->objectEntityMapper, registerMapper: $this->catalog->registers(), log: $slugLog),
			source: new ObjectSlugSource(hydrator: $this->handlers->properties->metaHydrationHandler),
			log: $slugLog
		);
		$this->writing = new SaveObjectWriting(nestedSave: new NestedSaveTransaction(db: $platform->db), dispatcher: $platform->eventDispatcher);
	}//end __construct()

	/**
	 * Take the UUID and the `@self` metadata out of the incoming data, honouring the schema's own identifier property.
	 *
	 * @param array       $data   The incoming object data.
	 * @param mixed       $schema The schema the object is saved under.
	 * @param string|null $uuid   The UUID the caller named, if any.
	 *
	 * @return array{0: mixed, 1: array, 2: array} The UUID, the `@self` metadata and the remaining data.
	 */
	private function splitOwnIdentity(array $data, mixed $schema, ?string $uuid): array {
		$split = $this->writing->ownId->splitFor(schema: $schema);

		return $split($data, fn (array $fields): array => self::splitSelfData(data: $fields, uuid: $uuid));
	}//end splitOwnIdentity()

	/**
	 * The verdict of the running save, built on first use.
	 *
	 * @return SaveVerdict The verdict.
	 */
	private function verdict(): SaveVerdict {
		return ($this->verdict ??= new SaveVerdict());
	}//end verdict()

	/**
	 * Refuse a write into a register or schema this organisation only consumes.
	 *
	 * Design D-2 is the argument: read-only to the consumer is a property of
	 * the resolution, not of a screen. The read path hands a consumer the
	 * holder's code list, so the write path is where "and you cannot change it"
	 * has to be true, and the message names the holder so the caseworker knows
	 * who to ask.
	 *
	 * 🔴 THE REFUSAL IS RECORDED. A cross-entity write attempt on a shared back
	 * office is exactly the fact an auditor asks about later, and a 403 that
	 * leaves no trace cannot answer them. It goes on the audit trail of the
	 * organisation that attempted it, and the log line that accompanies it
	 * carries the organisation UUID and a pseudonymous actor reference
	 * (REQ-SLE-003), never a name.
	 *
	 * The recording is best-effort and the refusal is not: an audit write that
	 * fails still leaves the write refused. A refusal that could be turned off
	 * by breaking the audit table would be no refusal at all.
	 *
	 * @param ObjectWriteTarget $target The register and schema being written, and the uuid when the caller named one.
	 *
	 * @return void
	 *
	 * @throws SharedMasterDataWriteException When the acting organisation only consumes the resource.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 * @spec openspec/specs/tenant-isolation-audit/spec.md#requirement-a-log-line-names-the-tenant-pseudonymously-and-never-carries-a-secret-req-sle-003
	 */
	private function refuseSharedMasterDataWrite(ObjectWriteTarget $target): void {
		$resolver = $this->resolveSharedMasterDataService();
		if ($resolver === null) {
			return;
		}

		$activeOrgUuids = $this->shareGuardOrganisations();
		if ($activeOrgUuids === []) {
			return;
		}

		$this->assertWritableOrRecordRefusal(resolver: $resolver, target: $target, activeOrgUuids: $activeOrgUuids);
	}//end refuseSharedMasterDataWrite()

	/**
	 * Refuse a write on a resource the acting organisations only consume, and record the refusal first.
	 *
	 * @param SharedMasterDataService $resolver       The shared master data resolver.
	 * @param ObjectWriteTarget       $target         The register and schema being written.
	 * @param array<int, string>      $activeOrgUuids The acting user's organisations, never empty.
	 *
	 * @return void
	 *
	 * @throws SharedMasterDataWriteException When the acting organisation only consumes the resource.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	private function assertWritableOrRecordRefusal(SharedMasterDataService $resolver, ObjectWriteTarget $target, array $activeOrgUuids): void {
		try {
			$this->assertTargetWritable(resolver: $resolver, target: $target, activeOrgUuids: $activeOrgUuids);
		} catch (SharedMasterDataWriteException $refusal) {
			$this->recordSharedMasterDataRefusal(
				refusal: $refusal,
				attempt: new SharedWriteAttempt(target: $target, sourceOrganisation: ($activeOrgUuids[0] ?? null))
			);

			throw $refusal;
		}//end try
	}//end assertWritableOrRecordRefusal()

	/**
	 * Ask the shared master data guard whether the target's register and schema rows accept this write.
	 *
	 * @param SharedMasterDataService $resolver       The shared master data guard.
	 * @param ObjectWriteTarget       $target         The register and schema being written.
	 * @param array<int, string>      $activeOrgUuids The caller's active organisations.
	 *
	 * @return void
	 *
	 * @throws SharedMasterDataWriteException When either row is shared and not writable.
	 */
	private function assertTargetWritable(SharedMasterDataService $resolver, ObjectWriteTarget $target, array $activeOrgUuids): void {
		$resolver->assertWritable(
			row: new DeclaredRow(table: SharedMasterDataService::REGISTERS, id: $target->registerId),
			activeOrgUuids: $activeOrgUuids
		);
		$resolver->assertWritable(
			row: new DeclaredRow(table: SharedMasterDataService::SCHEMAS, id: $target->schemaId),
			activeOrgUuids: $activeOrgUuids
		);
	}//end assertTargetWritable()

	/**
	 * The caller's active organisations, as the shared master data guard reads them.
	 *
	 * No resolvable organisation means no share can be consumed, so there is
	 * nothing for the guard to refuse: an unreadable answer is an empty list.
	 * The ordinary tenancy checks downstream still apply.
	 *
	 * @return array The active organisation uuids, or an empty list.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	private function shareGuardOrganisations(): array {
		try {
			return $this->tenancy->organisationService->getUserActiveOrganisations();
		} catch (\Throwable $e) {
			return [];
		}
	}//end shareGuardOrganisations()

	/**
	 * Record one refused cross-entity write, on the audit trail and in the log.
	 *
	 * @param SharedMasterDataWriteException $refusal The refusal.
	 * @param SharedWriteAttempt             $attempt Where the write was aimed, and the organisation that attempted it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-isolation-audit/spec.md#requirement-a-log-line-names-the-tenant-pseudonymously-and-never-carries-a-secret-req-sle-003
	 */
	private function recordSharedMasterDataRefusal(
		SharedMasterDataWriteException $refusal,
		SharedWriteAttempt $attempt,
	): void {
		$redactor = $this->tenantLogRedactor();
		$context  = $this->sharedRefusalContext(refusal: $refusal, attempt: $attempt);

		$line = $redactor->line(context: $context);
		if ($line !== null) {
			$this->logger->warning(
				'[SaveObject] Refused a write to shared master data held by another organisation',
				$line
			);
		}

		$this->auditSharedRefusal(refusal: $refusal, context: $context);
	}//end recordSharedMasterDataRefusal()

	/**
	 * The redactor that keeps tenant identities pseudonymous in log lines and audit context.
	 *
	 * @return TenantLogRedactor
	 */
	private function tenantLogRedactor(): TenantLogRedactor {
		return new TenantLogRedactor(appConfig: $this->tenancy->appConfig);
	}//end tenantLogRedactor()

	/**
	 * The id of the session user, null when there is none.
	 *
	 * @return string|null
	 */
	private function sessionActorId(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end sessionActorId()

	/**
	 * The (unredacted) context of one refused cross-entity write, the actor already pseudonymous.
	 *
	 * @param SharedMasterDataWriteException $refusal The refusal.
	 * @param SharedWriteAttempt             $attempt Where the write was aimed, and the organisation that attempted it.
	 *
	 * @return array<string, mixed>
	 */
	private function sharedRefusalContext(SharedMasterDataWriteException $refusal, SharedWriteAttempt $attempt): array {
		$target = $attempt->target;

		return [
			'type' => 'shared_master_data_write_denied',
			'sourceOrganisation' => $attempt->sourceOrganisation,
			'holderOrganisation' => $refusal->getHolderUuid(),
			'resourceType' => $refusal->getResourceType(),
			'register' => $target->registerId,
			'schema' => $target->schemaId,
			'objectUuid' => $target->uuid,
			'actor' => $this->tenantLogRedactor()->pseudonym(userId: $this->sessionActorId()),
		];
	}//end sharedRefusalContext()

	/**
	 * Record one refused cross-entity write on the audit trail, best effort.
	 *
	 * @param SharedMasterDataWriteException $refusal The refusal.
	 * @param array<string, mixed>           $context The refusal's context from sharedRefusalContext().
	 *
	 * @return void
	 */
	private function auditSharedRefusal(SharedMasterDataWriteException $refusal, array $context): void {
		$actorId = $this->sessionActorId();

		try {
			$this->records->auditTrailMapper->recordSharedMasterDataRefusal(
				refusal: $this->sharedRefusalRecord(refusal: $refusal, context: $context, actorId: $actorId)
			);
		} catch (\Throwable $e) {
			// Best effort by design: see the docblock on refuseSharedMasterDataWrite(). The
			// write is refused whether or not the record could be written, and the log line
			// already carries the fact.
			$this->logger->warning(
				'[SaveObject] Could not record a shared master data refusal on the audit trail',
				['file' => __FILE__, 'line' => __LINE__, 'cause' => $e::class]
			);
		}//end try
	}//end auditSharedRefusal()

	/**
	 * The audit record of one refused cross-entity write, with the context redacted and the actor pseudonymised.
	 *
	 * @param SharedMasterDataWriteException $refusal The refusal.
	 * @param array<string, mixed>           $context The refusal's context from sharedRefusalContext().
	 * @param string|null                    $actorId The acting user.
	 *
	 * @return SharedMasterDataRefusal
	 *
	 * @spec openspec/specs/tenant-isolation-audit/spec.md#requirement-a-log-line-names-the-tenant-pseudonymously-and-never-carries-a-secret-req-sle-003
	 */
	private function sharedRefusalRecord(SharedMasterDataWriteException $refusal, array $context, ?string $actorId): SharedMasterDataRefusal {
		$redactor = $this->tenantLogRedactor();
		$options  = new SharedMasterDataRefusalOptions(
			context: $redactor->redact(context: $context),
			target: new AuditedObject(register: $context['register'], schema: $context['schema'], objectUuid: $context['objectUuid']),
			actor: new NamedActor(id: $actorId, name: $redactor->pseudonym(userId: $actorId))
		);

		return new SharedMasterDataRefusal(
			holderOrganisation: $refusal->getHolderUuid(),
			sourceOrganisation: ($context['sourceOrganisation'] ?? ''),
			resourceType: $refusal->getResourceType(),
			options: $options
		);
	}//end sharedRefusalRecord()

	/**
	 * A service from the injected app container, or null when there is no container,
	 * it cannot provide the service (logged at debug), or it answers something else.
	 *
	 * @param class-string<T> $id    The class or interface to ask for.
	 * @param string          $label The name the debug line gives the service.
	 *
	 * @return T|null
	 *
	 * @template T of object
	 */
	private function containerService(string $id, string $label): ?object {
		try {
			$service = $this->runtime->container?->get($id);
		} catch (\Throwable $e) {
			$this->logger->debug('[SaveObject] ' . $label . ' not available: ' . $e->getMessage());
			return null;
		}

		if ($service instanceof $id) {
			return $service;
		}

		return null;
	}//end containerService()

	/**
	 * Resolve the shared master data service from the app container, or null.
	 *
	 * Lazily, through the INJECTED container and never the global server, for
	 * the reason spelled out on resolveRetentionService() below: a global
	 * lookup here autowires a mapper cycle that ate 19 GB in a unit-test run.
	 *
	 * @return SharedMasterDataService|null The resolver, or null when unavailable.
	 */
	private function resolveSharedMasterDataService(): ?SharedMasterDataService {
		return $this->containerService(id: SharedMasterDataService::class, label: 'SharedMasterDataService');
	}//end resolveSharedMasterDataService()

	/**
	 * Resolve the retention service from the app container, or null when there is none.
	 *
	 * The retention service is resolved lazily instead of being constructor-injected
	 * because its dependency graph reaches back into the object mappers this handler
	 * already owns. It goes through the injected app container, never the global
	 * server: the global container knows nothing about this app's registrations
	 * outside a booted Nextcloud, so a lookup there autowires an unbounded
	 * MagicMapper -> SettingsService -> ValidationOperationsHandler -> ValidateObject
	 * cycle. That cycle ate 19 GB in a unit-test run on 2026-09-08.
	 *
	 * It is asked as the Core port RecordRetentionStampsInterface, which carries the
	 * four calls a save makes; the retention service (Compliance) answers it.
	 *
	 * @return RecordRetentionStampsInterface|null The service, or null when unavailable
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-objects-must-carry-mdto-compliant-archival-metadata-in-the-retention-field
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-calculate-archiefactiedatum-using-configurable-afleidingswijzen
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-areas-reference-only-lower-areas
	 */
	private function resolveRetentionService(): ?RecordRetentionStampsInterface {
		return $this->containerService(id: RecordRetentionStampsInterface::class, label: 'RetentionService');
	}//end resolveRetentionService()

	/**
	 * Get sub-objects created during cascade operations.
	 *
	 * Returns an array of sub-objects indexed by their UUID, suitable for
	 * inclusion in the parent object's @self.objects property.
	 *
	 * @return array<string, array> Sub-objects indexed by UUID
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function getCreatedSubObjects(): array {
		return $this->cascade()->createdSubObjects;
	}//end getCreatedSubObjects()

	/**
	 * Clear the created sub-objects cache.
	 *
	 * Should be called before processing a new parent object to ensure
	 * sub-objects from previous operations are not included.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function clearCreatedSubObjects(): void {
		$this->cascade()->createdSubObjects = [];
	}//end clearCreatedSubObjects()

	/**
	 * Clear all request-scoped caches.
	 *
	 * Should be called at the start of a new top-level save operation to ensure
	 * caches from previous operations don't interfere. This clears:
	 * - Created sub-objects cache
	 * - Schema entity cache
	 * - Register entity cache
	 * - Schema reference cache
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function clearAllCaches(): void {
		$this->cascade()->createdSubObjects = [];
		$this->lookups()->clear();
	}//end clearAllCaches()

	/**
	 * What the cascades of the running save collect; a handler made without its constructor gets an empty one.
	 *
	 * @return SaveCascadeState The cascade state.
	 */
	private function cascade(): SaveCascadeState {
		return $this->memo()->cascade ??= new SaveCascadeState();
	}//end cascade()

	/**
	 * The helpers built on first use; a handler made without its constructor gets an empty memo.
	 *
	 * @return SaveHelperMemo The memo.
	 */
	private function memo(): SaveHelperMemo {
		return $this->memo ??= new SaveHelperMemo();
	}//end memo()

	/**
	 * The saves in flight on this handler.
	 *
	 * @return SaveCallStack
	 */
	private function saveCalls(): SaveCallStack {
		return $this->memo()->saveCalls ??= new SaveCallStack();
	}//end saveCalls()

	/**
	 * The schema and register lookups of this save handler.
	 *
	 * @return SaveLookups
	 */
	private function lookups(): SaveLookups {
		return $this->lookups ??= new SaveLookups(schemaMapper: $this->catalog->schemas(), registerMapper: $this->catalog->registers());
	}//end lookups()

	/**
	 * The inverse relation writer of this save handler.
	 *
	 * @return InverseRelations
	 */
	private function inverseRelations(): InverseRelations {
		return new InverseRelations(objects: $this->objectEntityMapper, schemas: $this->catalog->schemas(), logger: $this->logger);
	}//end inverseRelations()

	/**
	 * The write-back of this save handler.
	 *
	 * @return InverseWriteBack
	 */
	private function inverseWriteBack(): InverseWriteBack {
		return new InverseWriteBack(
			objects: $this->objectEntityMapper,
			saver: $this,
			lookups: $this->lookups(),
			urls: $this->urlGenerator
		);
	}//end inverseWriteBack()

	/**
	 * What counts as empty for this save handler.
	 *
	 * @return EmptyValues
	 */
	private function emptyValues(): EmptyValues {
		return new EmptyValues(urls: $this->urlGenerator);
	}//end emptyValues()

	/**
	 * The outdated-translation check of this save handler.
	 *
	 * @return OutdatedTranslations
	 */
	private function outdatedTranslations(): OutdatedTranslations {
		return new OutdatedTranslations(
			translations: $this->handlers->values->translationHandler,
			projection: $this->handlers->values->sourceLanguages,
			status: $this->handlers->values->translationStatus,
			logger: $this->logger
		);
	}//end outdatedTranslations()

	/**
	 * The file properties of this save handler.
	 *
	 * @return ObjectFileProperties
	 */
	private function objectFiles(): ObjectFileProperties {
		return new ObjectFileProperties(files: $this->handlers->properties->filePropertyHandler, objects: $this->objectEntityMapper, logger: $this->logger);
	}//end objectFiles()

	/**
	 * Store the file properties of a created object; the call's data gets the file ids.
	 *
	 * @param ObjectSaveCall $call        The save call.
	 * @param ObjectEntity   $savedEntity The created object.
	 *
	 * @return ObjectEntity The object, updated when a file property was processed.
	 */
	private function storeCreatedFileProperties(ObjectSaveCall $call, ObjectEntity $savedEntity): ObjectEntity {
		$write = new ObjectFileWrite();
		$write->entity = $savedEntity;
		$write->data = $call->data;
		$write->register = $call->register;
		$write->schema = $call->schema;

		try {
			return $this->objectFiles()->storeForCreate(write: $write);
		} finally {
			$call->data = $write->data;
		}
	}//end storeCreatedFileProperties()

	/**
	 * The organisation resolver: `@self.organisation` from the property a schema names.
	 *
	 * Built here rather than injected: it needs nothing this pipeline does not
	 * already hold, and the constructor is at its parameter budget.
	 *
	 * @return OrganisationFromProperty The resolver.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-a-schema-can-derive-an-objects-organisation-from-a-property-req-oop-001
	 */
	private function organisationFromProperty(): OrganisationFromProperty {
		return new OrganisationFromProperty(
			organisations: $this->tenancy->organisationService,
			userSession: $this->userSession,
			groupManager: $this->tenancy->groupManager
		);
	}//end organisationFromProperty()

	/**
	 * The relation scanner of this save handler.
	 *
	 * @return RelationScanner
	 */
	private function relationScanner(): RelationScanner {
		return $this->memo()->relationScanner ??= new RelationScanner(urls: $this->urlGenerator);
	}//end relationScanner()

	/**
	 * The schema defaults of this save handler.
	 *
	 * @return PropertyDefaults
	 */
	private function propertyDefaults(): PropertyDefaults {
		return $this->memo()->propertyDefaults ??= new PropertyDefaults(hydration: $this->handlers->properties->metaHydrationHandler, urls: $this->urlGenerator);
	}//end propertyDefaults()

	/**
	 * The reference existence check of this save handler, with its request-long verdicts.
	 *
	 * @return ReferenceExistence
	 */
	private function referenceExistence(): ReferenceExistence {
		return $this->memo()->referenceExistence ??= new ReferenceExistence(
			lookups: $this->lookups(),
			saveCalls: $this->saveCalls(),
			mapper: $this->unifiedObjectMapper,
			events: new ReferenceEvents(dispatcher: $this->writing->dispatcher, logger: $this->logger)
		);
	}//end referenceExistence()

	/**
	 * The reference validator of this save handler.
	 *
	 * @return ReferenceValidator
	 */
	private function referenceValidator(): ReferenceValidator {
		return $this->memo()->referenceValidator ??= new ReferenceValidator(
			existence: $this->referenceExistence(),
			filter: new ReferenceFilterGuard(lookups: $this->lookups(), mapper: $this->unifiedObjectMapper),
			events: new ReferenceEvents(dispatcher: $this->writing->dispatcher, logger: $this->logger),
			logger: $this->logger
		);
	}//end referenceValidator()

	/**
	 * Get a cached schema by ID, or fetch and cache it.
	 *
	 * @param int|string $schemaId The schema ID to look up
	 *
	 * @return Schema The schema entity
	 *
	 * @throws DoesNotExistException If schema not found
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function getCachedSchema(int|string $schemaId): Schema {
		return $this->lookups()->schema(schemaId: $schemaId);
	}//end getCachedSchema()

	/**
	 * Get a cached register by ID, or fetch and cache it.
	 *
	 * @param int|string $registerId The register ID to look up
	 *
	 * @return Register The register entity
	 *
	 * @throws DoesNotExistException If register not found
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function getCachedRegister(int|string $registerId): Register {
		return $this->lookups()->register(registerId: $registerId);
	}//end getCachedRegister()

	/**
	 * Track a created sub-object for inclusion in @self.objects.
	 *
	 * This method is called by CascadingHandler when creating related objects
	 * during pre-validation cascading.
	 *
	 * @param string $uuid The UUID of the created sub-object
	 * @param array $objectData The serialized object data
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function trackCreatedSubObject(string $uuid, array $objectData): void {
		$this->cascade()->createdSubObjects[$uuid] = $objectData;
	}//end trackCreatedSubObject()

	/**
	 * Resolves a schema reference to a schema ID.
	 *
	 * This method handles various types of schema references:
	 * - Direct ID/UUID: "34", "21aab6e0-2177-4920-beb0-391492fed04b"
	 * - JSON Schema path references: "#/components/schemas/Contactgegevens"
	 * - URL references: "http://example.com/api/schemas/34"
	 * - Slug references: "contactgegevens"
	 *
	 * For path and URL references, it extracts the last part and matches against schema slugs (case-insensitive).
	 *
	 * @param string $reference The schema reference to resolve
	 * @param mixed  $register  The register the reference is resolved for; a slug is matched among its schemas
	 *                          first. Null scopes nothing.
	 *
	 * @return null|numeric-string The resolved schema ID or null if not found
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function resolveSchemaReference(string $reference, mixed $register = null): ?string {
		return $this->lookups()->schemaId(reference: $reference, register: $register);
	}//end resolveSchemaReference()

	/**
	 * Scans an object for relations (UUIDs and URLs) and returns them in dot notation
	 *
	 * This method now also checks schema properties for relation types:
	 * - Properties with type 'text' and format 'uuid', 'uri', or 'url'
	 * - Properties with type 'object' that contain string values (always treated as relations)
	 * - Properties with type 'array' of objects that contain string values
	 *
	 * @param array $data The object data to scan
	 * @param string $prefix The current prefix for dot notation (used in recursion)
	 * @param Schema|null $schema The schema to check property definitions against
	 *
	 * @return array Array of relations with dot notation paths as keys and UUIDs/URLs as values
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function scanForRelations(array $data, string $prefix = '', ?Schema $schema = null): array {
		return $this->relationScanner()->scan(data: $data, scan: new RelationScanRun(prefix: $prefix, schema: $schema));
	}//end scanForRelations()

	/**
	 * Hydrates object metadata fields based on schema configuration.
	 *
	 * This method uses the schema configuration to set metadata fields on the object entity
	 * based on the object data. It supports:
	 * - Simple field mapping using dot notation paths (e.g., 'contact.email', 'title')
	 * - Twig-like concatenation for combining multiple fields (e.g., '{{ voornaam }} {{ tussenvoegsel }} {{ achternaam }}')
	 * - All metadata fields: name, description, summary, image, slug
	 *
	 * Schema configuration example:
	 * ```json
	 * {
	 *   "objectNameField": "{{ voornaam }} {{ tussenvoegsel }} {{ achternaam }}",
	 *   "objectDescriptionField": "beschrijving",
	 *   "objectSummaryField": "beschrijvingKort",
	 *   "objectImageField": "afbeelding",
	 *   "objectSlugField": "naam"
	 * }
	 * ```
	 *
	 * This method is public to support both individual saves and bulk save operations.
	 * During bulk imports, it's called from SaveObjects for each object to ensure consistent
	 * metadata extraction across all import paths.
	 *
	 * @param ObjectEntity $entity The entity to hydrate
	 * @param Schema $schema The schema containing the configuration
	 *
	 * @see website/docs/developers/import-flow.md for complete import flow documentation
	 * @see website/docs/core/schema.md for schema configuration details
	 *
	 * @return void
	 *
	 * @psalm-return   void
	 * @phpstan-return void
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex metadata extraction from multiple sources
	 * @SuppressWarnings(PHPMD.NPathComplexity)       Multiple field types and formats require branching
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Comprehensive metadata hydration logic
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function hydrateObjectMetadata(ObjectEntity $entity, Schema $schema): void {
		$field = ($schema->getConfiguration()['objectImageField'] ?? null);
		$objectData = $entity->getObject();

		// Delegate simple metadata extraction (name, description, summary, slug) to handler.
		$this->handlers->properties->metaHydrationHandler->hydrateObjectMetadata(entity: $entity, schema: $schema);

		if ($field !== null) {
			$value = $this->handlers->properties->metaHydrationHandler->getValueFromPath(data: $objectData, path: $field);
			(new ObjectImage(logger: $this->logger))->apply(object: $entity, value: $value);
		}
	}//end hydrateObjectMetadata()

	/**
	 * Applies defaults with defaultBehavior: "always" BEFORE validation.
	 *
	 * This method is called from ObjectService before validation to ensure that
	 * computed/derived properties with defaultBehavior: "always" are set before
	 * validation runs. This allows properties like "dienstType" to be automatically
	 * populated from "type" even when the payload contains an invalid value.
	 *
	 * @param Schema $schema The schema containing property definitions.
	 * @param array $data The object data to transform.
	 *
	 * @return array The transformed data with "always" defaults applied.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function applyAlwaysDefaults(Schema $schema, array $data): array {
		return $this->propertyDefaults()->always(schema: $schema, data: $data);
	}//end applyAlwaysDefaults()

	/**
	 * Evaluate the schema's expression defaults for an object being CREATED.
	 *
	 * Called from ObjectService beside {@see self::applyAlwaysDefaults()} and
	 * for the same reason: a derived value has to exist before validation, or
	 * a property that is both required and derived can never be created.
	 *
	 * CREATE ONLY. A default is what a value starts as. Re-deriving it on every
	 * update would silently overwrite what a caseworker typed, which is a
	 * calculation and is a different annotation.
	 *
	 * The expressions are the rules engine's work (Processes): this handler asks
	 * the Core port {@see ExpressionDefaultsInterface}, resolved from the
	 * injected app container rather than taken as a constructor parameter,
	 * because adding one would change the positional form ten unit tests
	 * construct this class by. A container that cannot serve the port fails
	 * loudly; only a hand-built handler with no container at all derives nothing.
	 *
	 * @param Schema $schema The schema being written against.
	 * @param array<string, mixed> $data The object being created.
	 *
	 * @return array<string, mixed> The object with the derived defaults written onto it.
	 *
	 * @throws \RuntimeException When an expression cannot be evaluated; the create is refused (HTTP 422).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function applyExpressionDefaults(Schema $schema, array $data): array {
		if ($this->runtime->container === null) {
			return $data;
		}

		$defaults = $this->runtime->container->get(ExpressionDefaultsInterface::class);
		if ($defaults instanceof ExpressionDefaultsInterface === false) {
			throw new LogicException('The expression defaults port is bound to ' . get_debug_type($defaults));
		}

		return $defaults->apply(schema: $schema, data: $data);
	}//end applyExpressionDefaults()

	/**
	 * Auto-seed the lifecycle field from the parent on the CREATE path.
	 *
	 * When the schema declares an object-form `x-openregister-lifecycle.initial`
	 * (`{ from, field }`) and the lifecycle field is absent/null/empty, this
	 * resolves the parent reference from `data[initial.from]`, loads the parent
	 * through the standard read path (RBAC + multitenancy apply), and sets the
	 * lifecycle field to the parent's `initial.field` value. It runs BEFORE
	 * schema validation so a `required` lifecycle `$ref` field passes on a
	 * seeded create. Called from ObjectService only on the create path — never
	 * on update.
	 *
	 * Rules (design: `initial` object-form + auto-seed on create):
	 * - Empty-field-only: an explicitly provided value is NEVER overwritten.
	 * - Fail-soft no-op (debug log) when the parent ref is empty, the parent
	 *   cannot be loaded, or the parent's `initial.field` value is empty.
	 * - The legacy literal-string `initial` form is NOT auto-seeded (no static
	 *   behaviour change).
	 * - Dispatches no `ObjectTransitionedEvent` — this is initialisation.
	 *
	 * @param Schema $schema The schema whose annotation drives the seed.
	 * @param array $data The incoming object data (create payload).
	 *
	 * @return array The data, with the lifecycle field seeded when applicable.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function seedLifecycleFieldOnCreate(Schema $schema, array $data): array {
		return (new LifecycleSeed(mapper: $this->unifiedObjectMapper, logger: $this->logger))->apply(schema: $schema, data: $data);
	}//end seedLifecycleFieldOnCreate()

	/**
	 * Apply property default values to a data array (for use in bulk save paths).
	 *
	 * This is the public counterpart to setDefaultValues() that can work without
	 * an ObjectEntity. It applies defaults based on defaultBehavior settings and
	 * renders templates using MetadataHydrationHandler's processTwigLikeTemplate().
	 *
	 * @param Schema $schema The schema containing property definitions.
	 * @param array $data The object data to apply defaults to.
	 *
	 * @return array The data with defaults applied.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function applyPropertyDefaults(Schema $schema, array $data): array {
		return $this->propertyDefaults()->applying(schema: $schema, data: $data);
	}//end applyPropertyDefaults()

	/**
	 * Cascade objects from the data to separate objects.
	 *
	 * This method processes object properties that have schema references ($ref) and determines
	 * whether they should be cascaded as separate objects or kept as nested data.
	 *
	 * Objects are cascaded (saved separately) only if they have both:
	 * - $ref: Schema reference
	 * - inversedBy: Relation configuration
	 *
	 * Objects with only $ref (like nested objects with objectConfiguration.handling: "nested-object")
	 * are kept as-is in the data and not cascaded.
	 *
	 * TODO: Move writeBack, removeAfterWriteBack, and inversedBy from items property to configuration property
	 *
	 * @param CascadeRun $run    The cascade pass: the parent object entity, the object data to
	 *                           process and the parent's stored data when its schema opted into
	 *                           orphan cleanup, else empty.
	 * @param Schema     $schema The schema of the parent object
	 *
	 * @return array The processed data with cascaded objects removed
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 */
	private function cascadeObjects(CascadeRun $run, Schema $schema): array {
		try {
			$properties = $schema->getSchemaArray($this->urlGenerator)['properties'] ?? [];
		} catch (Exception $e) {
			return $run->data;
		}

		$this->cascadeProperties(run: $run, properties: $properties);

		return $run->data;
	}//end cascadeObjects()

	/**
	 * Cascade the object properties of a schema, then its array properties, into the run's data.
	 *
	 * @param CascadeRun           $run        The cascade pass; its data is rewritten in place.
	 * @param array<string, mixed> $properties The schema's property definitions.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeRules is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function cascadeProperties(CascadeRun $run, array $properties): void {
		// Single object properties first, then array properties, as each pass rewrites the data.
		$objectProperties = array_filter($properties, fn (array $property) => CascadeRules::isObjectProperty(property: $property));
		$arrayObjProps = array_filter($properties, fn (array $property) => CascadeRules::isArrayProperty(property: $property));
		foreach ($objectProperties as $property => $definition) {
			$run->property = $property;
			$run->definition = $definition;
			$this->cascadeObjectProperty(run: $run);
		}

		foreach ($arrayObjProps as $property => $definition) {
			$run->property = $property;
			$run->definition = $definition;
			$this->cascadeArrayProperty(run: $run);
		}
	}//end cascadeProperties()

	/**
	 * Cascade the single object of the run's property into its own object.
	 *
	 * A failing cascade leaves the property as it was, except when the caller
	 * is not authorized, which is rethrown.
	 *
	 * @param CascadeRun $run The cascade pass, on the property to cascade.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not create the nested object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cascadeObjectProperty(CascadeRun $run): void {
		$propValue = $run->data[$run->property] ?? null;
		if (self::isCascadableObjectValue(value: $propValue) === false) {
			return;
		}

		$objectData = self::objectDataOf(value: $propValue);

		// Skip if the object is effectively empty (only contains empty values).
		if ($this->emptyValues()->isEmptyObject(object: $objectData) === true) {
			return;
		}

		$this->cascadePropertyObject(run: $run, objectData: $objectData);
	}//end cascadeObjectProperty()

	/**
	 * Whether a property value can hold a nested object: set, not empty, an array or an object.
	 *
	 * @param mixed $value The property value.
	 *
	 * @return bool True when the value is worth cascading.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function isCascadableObjectValue(mixed $value): bool {
		return $value !== null && empty($value) === false
			&& (is_array($value) === true || is_object($value) === true);
	}//end isCascadableObjectValue()

	/**
	 * A nested object value as an array.
	 *
	 * @param array|object $value The property value.
	 *
	 * @return array The object data.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function objectDataOf(array|object $value): array {
		if (is_object($value) === true) {
			return (array)$value;
		}

		return $value;
	}//end objectDataOf()

	/**
	 * Cascade the run's single nested object and store the result in the property.
	 *
	 * @param CascadeRun $run        The cascade pass, on the property to cascade.
	 * @param array      $objectData The nested object.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not create the nested object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeRules is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function cascadePropertyObject(CascadeRun $run, array $objectData): void {
		try {
			$createdUuid = $this->cascadeSingleObject(
				target: new NestedObjectTarget(parent: $run->parent, definition: $run->definition),
				object: $objectData
			);
			CascadeRules::applySingleResult(run: $run, createdUuid: $createdUuid);
		} catch (NotAuthorizedException $e) {
			throw $e;
		} catch (Exception $e) {
			// Continue with other properties even if one fails.
			$this->warnPropertyCascadeFailed(run: $run, error: $e);
		}
	}//end cascadePropertyObject()

	/**
	 * Log a failed cascade of an object property; the save continues with the other properties.
	 *
	 * @param CascadeRun $run   The cascade pass, on the failed property.
	 * @param Exception  $error The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function warnPropertyCascadeFailed(CascadeRun $run, Exception $error): void {
		$this->logger->warning(
			message: '[SaveObject] Cascade of an object property failed, continuing with the other properties',
			context: [
				'property' => $run->property,
				'exception' => $error->getMessage(),
			]
		);
	}//end warnPropertyCascadeFailed()

	/**
	 * Cascade the objects of the run's array property, and queue what the parent no longer references.
	 *
	 * @param CascadeRun $run The cascade pass, on the property to cascade.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not create a nested object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeRules is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function cascadeArrayProperty(CascadeRun $run): void {
		if (is_array($run->data[$run->property] ?? null) === false) {
			return;
		}

		CascadeRules::classifyArray(run: $run);

		// Handle empty array: clean up all related objects and continue.
		if (empty($run->data[$run->property]) === true) {
			$this->queueOrphans(run: $run, uuids: $run->oldUuids);
			$run->data[$run->property] = [];
			return;
		}

		$this->cascadeArrayItems(run: $run);
	}//end cascadeArrayProperty()

	/**
	 * Cascade the objects of the run's non-empty array property and store the result.
	 *
	 * @param CascadeRun $run The cascade pass, on the array property.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not create a nested object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cascadeArrayItems(CascadeRun $run): void {
		try {
			$createdUuids = $this->cascadeMultipleObjects(
				target: new NestedObjectTarget(parent: $run->parent, definition: $run->definition),
				propData: $run->data[$run->property]
			);
			$this->applyArrayCascadeResult(run: $run, createdUuids: $createdUuids);
		} catch (NotAuthorizedException $e) {
			throw $e;
		} catch (Exception $e) {
			// Continue with other properties even if one fails.
			$this->warnArrayCascadeFailed(run: $run, error: $e);
		}
	}//end cascadeArrayItems()

	/**
	 * Store the created UUIDs in the array property: as related references, or in place of the inline objects.
	 *
	 * @param CascadeRun $run          The cascade pass, on the array property.
	 * @param string[]   $createdUuids The UUIDs of the newly created objects.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeRules is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function applyArrayCascadeResult(CascadeRun $run, array $createdUuids): void {
		if ($run->isRelated === true) {
			$this->applyRelatedCascadeResult(run: $run, createdUuids: $createdUuids);
			return;
		}

		CascadeRules::applyArrayResult(run: $run, createdUuids: $createdUuids);
	}//end applyArrayCascadeResult()

	/**
	 * Log a failed cascade of an array property; the save continues with the other properties.
	 *
	 * @param CascadeRun $run   The cascade pass, on the failed property.
	 * @param Exception  $error The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function warnArrayCascadeFailed(CascadeRun $run, Exception $error): void {
		$this->logger->warning(
			message: '[SaveObject] Cascade of an array property failed, continuing with the other properties',
			context: [
				'property' => $run->property,
				'exception' => $error->getMessage(),
			]
		);
	}//end warnArrayCascadeFailed()

	/**
	 * Queue references of the run's property for orphan cleanup after the parent is saved.
	 *
	 * @param CascadeRun $run   The cascade pass, on the array property.
	 * @param string[]   $uuids The references the parent no longer holds.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function queueOrphans(CascadeRun $run, array $uuids): void {
		if (empty($uuids) === true) {
			return;
		}

		$this->cascade()->pendingOrphans[(string)$run->parent->getUuid()][] = [
			$uuids,
			$this->orphanScope(objectEntity: $run->parent, definition: $run->definition),
		];
	}//end queueOrphans()

	/**
	 * Store related-object references in the parent: the identifiers passed through plus the ones just created.
	 *
	 * The cascade of a list returns only newly created UUIDs, so existing
	 * identifiers (standard, dashless, prefixed or numeric) are kept from the
	 * incoming data. Stored references that are no longer held are queued as
	 * orphans.
	 *
	 * @param CascadeRun $run          The cascade pass, on the array property.
	 * @param string[]   $createdUuids The UUIDs of the newly created objects.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeItem is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function applyRelatedCascadeResult(CascadeRun $run, array $createdUuids): void {
		$existingUuids = array_filter(
			$run->data[$run->property] ?? [],
			fn ($item) => is_string($item) === true && CascadeItem::isObjectIdentifier(value: $item) === true
		);

		$run->data[$run->property] = array_values(array_unique(array_merge($existingUuids, $createdUuids)));

		if (empty($run->oldUuids) === false) {
			$this->queueOrphans(
				run: $run,
				uuids: self::removedReferences(old: $run->oldUuids, kept: $run->data[$run->property])
			);
		}
	}//end applyRelatedCascadeResult()

	/**
	 * Cascade multiple objects from an array of objects in the data.
	 *
	 * @param NestedObjectTarget $target   The parent object and the definition of the property to add the objects to.
	 * @param array              $propData The data in the property.
	 *
	 * @return string[] Array of UUIDs of created objects
	 *
	 * @throws Exception
	 *
	 * @psalm-return list<string>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)         Uuid::isValid is standard Symfony UID pattern
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cascadeMultipleObjects(NestedObjectTarget $target, array $propData): array {
		$objectsToCreate = self::nestedObjectsToCreate(propData: $propData);
		$definition = CascadeRules::itemsDefinition(property: $target->definition);
		if ($objectsToCreate === [] || $definition === null) {
			return [];
		}

		// Create each sub-object using optimized cascadeSingleObject(): request-scoped
		// schema/register caching, silent mode, inverse relations via inversedBy.
		$createdUuids = [];
		foreach ($objectsToCreate as $object) {
			$uuid = $this->cascadeListItem(target: new NestedObjectTarget(parent: $target->parent, definition: $definition), object: $object);
			if ($uuid !== null) {
				$createdUuids[] = $uuid;
			}
		}

		return $createdUuids;
	}//end cascadeMultipleObjects()

	/**
	 * The inline objects of a list property that are to be created.
	 *
	 * A map is no list and creates nothing; existing ids need no cascade.
	 *
	 * @param array $propData The data in the property.
	 *
	 * @return array The candidate objects that are not plain ids, keys kept.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeItem is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function nestedObjectsToCreate(array $propData): array {
		if (array_is_list($propData) === false) {
			return [];
		}

		$validObjects = array_filter($propData, fn ($object): bool => CascadeItem::isCandidate(object: $object));

		return array_filter($validObjects, fn ($object): bool => is_string($object) === false);
	}//end nestedObjectsToCreate()

	/**
	 * Cascade one object of a list; a failure other than a refusal is logged and creates nothing.
	 *
	 * @param NestedObjectTarget $target The parent object and the items definition.
	 * @param mixed              $object The nested object.
	 *
	 * @return string|null The created uuid, or null.
	 *
	 * @throws NotAuthorizedException When the caller may not create the nested object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cascadeListItem(NestedObjectTarget $target, mixed $object): string|null {
		try {
			return $this->cascadeSingleObject(target: $target, object: $object);
		} catch (NotAuthorizedException $e) {
			throw $e;
		} catch (Exception $e) {
			// Continue with other objects even if one fails.
			$this->logger->warning(
				message: '[SaveObject] Cascade of a nested object failed, continuing with the others',
				context: [
					'exception' => $e->getMessage(),
				]
			);
			return null;
		}
	}//end cascadeListItem()

	/**
	 * Where the sub-objects of a cascading property live, and how one names its parent.
	 *
	 * @param ObjectEntity $objectEntity The parent object.
	 * @param array        $definition   The property definition.
	 *
	 * @return array{register: Register|null, schema: Schema|null, inverse: string|null, parent: string|null} Null when unresolved.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function orphanScope(ObjectEntity $objectEntity, array $definition): array {
		$subSchema   = $this->orphanSubSchema(objectEntity: $objectEntity, definition: $definition);
		$subRegister = null;
		if ($objectEntity->getRegister() !== null) {
			$subRegister = $this->getCachedRegister(registerId: $objectEntity->getRegister());
		}

		return [
			'register' => $subRegister,
			'schema' => $subSchema,
			'inverse' => $definition['items']['inversedBy'] ?? $definition['inversedBy'] ?? null,
			'parent' => $objectEntity->getUuid(),
		];
	}//end orphanScope()

	/**
	 * The schema of a cascading property's sub-objects, or null when its reference does not resolve.
	 *
	 * @param ObjectEntity $objectEntity The parent object.
	 * @param array        $definition   The property definition.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function orphanSubSchema(ObjectEntity $objectEntity, array $definition): ?Schema {
		$subSchemaRef = $definition['items']['$ref'] ?? $definition['$ref'] ?? null;
		if ($subSchemaRef === null) {
			return null;
		}

		$subSchemaId = $this->resolveSchemaReference(reference: $subSchemaRef, register: $objectEntity->getRegister());
		if ($subSchemaId === null) {
			return null;
		}

		return $this->getCachedSchema(schemaId: $subSchemaId);
	}//end orphanSubSchema()

	/**
	 * Cascade a single object form an object in the source data
	 *
	 * @param NestedObjectTarget $target The parent object and the definition of the property the cascaded object is found in
	 * @param array              $object The object to cascade
	 *
	 * @return string|null The UUID of the created object, or null if no object was created
	 *
	 * @throws Exception
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cascadeSingleObject(NestedObjectTarget $target, array $object): string|null {
		if ($this->isCascadableSingleObject(target: $target, object: $object) === false) {
			return null;
		}

		$object = self::withParentReference(target: $target, object: $object);
		$object = self::withoutNestedIdentity(definition: $target->definition, object: $object);
		$savedObject = $this->saveNestedObject(target: $target, object: $object);

		return $this->recordCreatedSubObject(savedObject: $savedObject);
	}//end cascadeSingleObject()

	/**
	 * Whether a nested object can be cascaded: the property names a schema, the
	 * object carries data, and the parent has a uuid to be referenced by.
	 *
	 * @param NestedObjectTarget $target The parent object and the property definition.
	 * @param array              $object The object to cascade.
	 *
	 * @return bool True when the object is to be created.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeItem is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function isCascadableSingleObject(NestedObjectTarget $target, array $object): bool {
		// Validate that we have the necessary configuration.
		if (isset($target->definition['$ref']) === false) {
			return false;
		}

		// Skip if object is empty or doesn't contain actual data.
		if (empty($object) === true || CascadeItem::hasOnlyEmptyId(object: $object) === true) {
			return false;
		}

		return empty($target->parent->getUuid()) === false;
	}//end isCascadableSingleObject()

	/**
	 * Point the nested object back at its parent, when the property declares an inverse relation.
	 *
	 * Only set inversedBy if it's configured (for relation-based cascading).
	 *
	 * @param NestedObjectTarget $target The parent object and the property definition.
	 * @param array              $object The object to cascade.
	 *
	 * @return array The object, with the parent reference when inversedBy is set.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeItem is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function withParentReference(NestedObjectTarget $target, array $object): array {
		$inversedBy = $target->definition['inversedBy'] ?? null;
		if ($inversedBy === null) {
			return $object;
		}

		$object[$inversedBy] = CascadeItem::withParentReference(
			current: $object[$inversedBy] ?? null,
			parentId: $target->parent->getUuid()
		);

		return $object;
	}//end withParentReference()

	/**
	 * Strip every identity a nested inline object carries, so it is always created.
	 *
	 * The save would take its `id` or `@self.id` as the row to write onto, looked
	 * up past the read filters. Without an inverse relation the whole `@self` goes.
	 *
	 * @param array $definition The property definition.
	 * @param array $object     The object to cascade.
	 *
	 * @return array The object without `id`, `@self.id` and `@self.uuid`.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function withoutNestedIdentity(array $definition, array $object): array {
		unset($object['id']);
		if (is_array($object['@self'] ?? null) === true) {
			unset($object['@self']['id'], $object['@self']['uuid']);
		}

		if (($definition['inversedBy'] ?? null) === null) {
			unset($object['@self']);
		}

		return $object;
	}//end withoutNestedIdentity()

	/**
	 * Save a nested object in its register and schema, once the caller may create it there.
	 *
	 * Use silent mode for cascaded sub-objects to improve performance.
	 * This skips audit trail creation for each sub-object, reducing database writes.
	 * The parent object's audit trail still captures the overall operation.
	 *
	 * @param NestedObjectTarget $target The parent object and the property definition.
	 * @param array              $object The prepared nested object.
	 *
	 * @return ObjectEntity The saved sub-object.
	 *
	 * @throws Exception When the schema reference does not resolve, or the caller may not create the object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeItem is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function saveNestedObject(NestedObjectTarget $target, array $object): ObjectEntity {
		$register = CascadeItem::register(definition: $target->definition, parentRegister: $target->parent->getRegister());
		$schemaId = $this->authorizedCascadeSchemaId(definition: $target->definition, register: $register);
		return $this->saveObject(
			data: $object,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: $schemaId),
				policy: new SavePolicy(silent: true)
			)
		);
	}//end saveNestedObject()

	/**
	 * Resolve the property's schema reference and check the caller may create in it.
	 *
	 * @param array $definition The property definition.
	 * @param mixed $register   The register the nested object is saved in.
	 *
	 * @return string The resolved schema id.
	 *
	 * @throws Exception When the schema reference does not resolve.
	 * @throws NotAuthorizedException When the caller may not create the nested object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function authorizedCascadeSchemaId(array $definition, mixed $register): string {
		// Resolve schema reference to actual schema ID.
		$schemaId = $this->resolveSchemaReference(reference: $definition['$ref'], register: $register);
		if ($schemaId === null) {
			throw new Exception("Invalid schema reference: {$definition['$ref']}");
		}

		$this->assertMayCascadeCreate(schema: $this->getCachedSchema(schemaId: $schemaId), register: self::cascadeRegisterId(register: $register));

		return $schemaId;
	}//end authorizedCascadeSchemaId()

	/**
	 * The register id the create-rights check takes: a scalar register as a string, anything else null.
	 *
	 * @param mixed $register The resolved register.
	 *
	 * @return string|null The register id.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function cascadeRegisterId(mixed $register): string|null {
		if (is_int($register) === true || is_string($register) === true) {
			return (string)$register;
		}

		return null;
	}//end cascadeRegisterId()

	/**
	 * Track a created sub-object for inclusion in @self.objects.
	 *
	 * This allows the parent response to include the full sub-object data.
	 *
	 * @param ObjectEntity $savedObject The saved sub-object.
	 *
	 * @return string|null Its uuid.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function recordCreatedSubObject(ObjectEntity $savedObject): string|null {
		$savedUuid = $savedObject->getUuid();
		if ($savedUuid !== null) {
			$this->cascade()->createdSubObjects[$savedUuid] = $savedObject->jsonSerialize();
		}

		return $savedUuid;
	}//end recordCreatedSubObject()

	/**
	 * Deletes orphaned related objects that are no longer referenced by the parent.
	 *
	 * When a schema sets `orphanCleanup` and a parent stops referencing some
	 * sub-objects, the sub-objects the parent owns are soft-deleted. A property without
	 * an inverse relation holds plain pointers, so nothing is deleted for it, and a
	 * row that may not be deleted only loses the reference.
	 *
	 * @param string[] $orphanedUuids References the stored parent held and no longer holds.
	 * @param array $scope The scope orphanScope() answers.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function deleteOrphanedRelatedObjects(array $orphanedUuids, array $scope): void {
		$register = $scope['register'];
		$schema = $scope['schema'];
		if ($register === null || $schema === null || $scope['inverse'] === null) {
			return;
		}

		foreach ($orphanedUuids as $uuid) {
			$this->deleteOrphanedRelatedObject(uuid: $uuid, scope: $scope);
		}
	}//end deleteOrphanedRelatedObjects()

	/**
	 * Soft-delete one orphaned related object; a missing row is skipped and a failure only logged.
	 *
	 * Log but continue: a cleanup failure must not block the parent update.
	 *
	 * @param string $uuid  The reference the parent no longer holds.
	 * @param array  $scope The complete orphan scope.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function deleteOrphanedRelatedObject(string $uuid, array $scope): void {
		try {
			$this->softDeleteOrphanIfOwned(uuid: $uuid, scope: $scope);
		} catch (DoesNotExistException $e) {
			// Object already deleted or doesn't exist, nothing to clean up.
		} catch (Exception $e) {
			$this->warnOrphanDeleteFailed(uuid: $uuid, error: $e);
		}
	}//end deleteOrphanedRelatedObject()

	/**
	 * Log an orphan that could not be deleted; the parent update goes on.
	 *
	 * @param string    $uuid  The reference that was to be deleted.
	 * @param Exception $error The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function warnOrphanDeleteFailed(string $uuid, Exception $error): void {
		$this->logger->warning(
			message: '[SaveObject] Failed to delete orphaned related object',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $uuid,
				'error' => $error->getMessage(),
			]
		);
	}//end warnOrphanDeleteFailed()

	/**
	 * Find the orphan and soft-delete it when the guard lets it go.
	 *
	 * @param string $uuid  The reference the parent no longer holds.
	 * @param array  $scope The complete orphan scope.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the row is gone.
	 * @throws Exception When the lookup, the guard or the update fails otherwise.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function softDeleteOrphanIfOwned(string $uuid, array $scope): void {
		$orphanedObject = $this->findOrphan(uuid: $uuid, scope: $scope);
		if ($this->orphanMayBeDeleted(orphan: $orphanedObject, scope: $scope + ['uuid' => $uuid]) === false) {
			return;
		}

		$this->softDeleteOrphan(orphan: $orphanedObject, scope: $scope);
		$this->logOrphanDeleted(uuid: $uuid);
	}//end softDeleteOrphanIfOwned()

	/**
	 * The orphaned row, looked up past the read filters and excluding deleted rows.
	 *
	 * @param string $uuid  The reference the parent no longer holds.
	 * @param array  $scope The complete orphan scope.
	 *
	 * @return ObjectEntity The row.
	 *
	 * @throws DoesNotExistException When the row is gone.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function findOrphan(string $uuid, array $scope): ObjectEntity {
		return $this->objectEntityMapper->find(
			identifier: $uuid,
			register: $scope['register'],
			schema: $scope['schema'],
			includeDeleted: false,
			_rbac: false,
			_multitenancy: false
		);
	}//end findOrphan()

	/**
	 * Log a soft-deleted orphan.
	 *
	 * @param string $uuid The reference that was deleted.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function logOrphanDeleted(string $uuid): void {
		$this->logger->info(
			message: '[SaveObject] Soft-deleted orphaned related object',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $uuid,
			]
		);
	}//end logOrphanDeleted()

	/**
	 * Soft delete: set deletion metadata and update (consistent with DeleteObject).
	 *
	 * The guard admits only a signed-in caller.
	 *
	 * @param ObjectEntity $orphan The orphan the guard let go.
	 * @param array        $scope  The complete orphan scope.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function softDeleteOrphan(ObjectEntity $orphan, array $scope): void {
		$deletionData = [
			'deletedBy' => $this->userSession->getUser()?->getUID(),
			'deletedAt' => (new DateTime())->format(DateTime::ATOM),
			'objectId' => $orphan->getUuid(),
			'reason' => 'orphaned-related-object',
		];
		$orphan->setDeleted($deletionData);

		$this->objectEntityMapper->update(
			entity: $orphan,
			register: $scope['register'],
			schema: $scope['schema']
		);
	}//end softDeleteOrphan()

	/**
	 * Soft-delete what a parent's save left orphaned, once the parent is saved.
	 *
	 * @param string $parent The parent's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function settleOrphans(string $parent): void {
		foreach (($this->cascade()->pendingOrphans[$parent] ?? []) as [$orphanedUuids, $scope]) {
			$this->deleteOrphanedRelatedObjects(orphanedUuids: $orphanedUuids, scope: $scope);
		}

		unset($this->cascade()->pendingOrphans[$parent]);
	}//end settleOrphans()

	/**
	 * The stored references a save no longer keeps, compared in one normal form.
	 *
	 * @param string[] $old  The stored references.
	 * @param array    $kept The references the save keeps.
	 *
	 * @return string[] The removed references.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private static function removedReferences(array $old, array $kept): array {
		$keptKeys = array_map(self::referenceKey(...), array_filter($kept, 'is_string'));

		return array_values(
			array_filter($old, static fn (string $uuid): bool => in_array(self::referenceKey(reference: $uuid), $keptKeys, true) === false)
		);
	}//end removedReferences()

	/**
	 * One normal form of a uuid reference: lower case, no dashes, no `id-` style prefix.
	 *
	 * @param string $reference The reference.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private static function referenceKey(string $reference): string {
		$pattern = '/^[a-z]+-([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})$/';

		return str_replace('-', '', preg_replace($pattern, '$1', strtolower($reference)));
	}//end referenceKey()

	/**
	 * Whether a row the parent stopped referencing is its own and may be deleted.
	 *
	 * The row must be the referenced uuid itself (the lookup also matches slugs and
	 * uris) and must name the parent through the inverse property, otherwise the
	 * reference was a plain pointer to a row with a life of its own.
	 *
	 * @param ObjectEntity $orphan The row that was found.
	 * @param array        $scope  The orphan scope, plus the referenced `uuid`.
	 *
	 * @return bool True when the row may be soft-deleted.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function orphanMayBeDeleted(ObjectEntity $orphan, array $scope): bool {
		$namesParent = (array)($orphan->getObject()[$scope['inverse']] ?? []);
		if ($orphan->getUuid() !== $scope['uuid'] || in_array($scope['parent'], $namesParent, true) === false) {
			return false;
		}

		$guard = $this->memo()->orphanGuard ??= new OrphanDeletionGuard(
			objectMapper: $this->objectEntityMapper,
			permissionHandler: $this->permissionHandler,
			userSession: $this->userSession,
			container: $this->runtime->container
		);

		return $guard->allows(row: $orphan, table: new RegisterSchema(register: $scope['register'], schema: $scope['schema']));
	}//end orphanMayBeDeleted()

	/**
	 * Fills in missing schema properties with null for an object being updated.
	 *
	 * The magic mapper performs partial updates (only columns present in the data
	 * are SET in SQL). When a property is removed from the object data, the
	 * corresponding column is NOT touched. This method ensures all schema-defined
	 * properties are present in the data, with missing ones set to null, so the
	 * magic mapper will explicitly NULL them in the database.
	 *
	 * @param array $data The object data (may have missing properties).
	 * @param int|string $schemaId The schema ID to look up properties.
	 *
	 * @return array The data with all schema properties present (missing ones set to null).
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function fillMissingSchemaPropertiesWithNull(array $data, int|string $schemaId): array {
		try {
			$schema = $this->getCachedSchema(schemaId: $schemaId);
			$schemaObject = $schema->getSchemaArray($this->urlGenerator);
			$properties = $schemaObject['properties'] ?? [];
		} catch (Exception $e) {
			return $data;
		}

		foreach (array_keys($properties) as $propertyName) {
			if (array_key_exists($propertyName, $data) === false) {
				$data[$propertyName] = null;
			}
		}

		return $data;
	}//end fillMissingSchemaPropertiesWithNull()

	/**
	 * Saves an object.
	 *
	 * @param array             $data          The object data to save.
	 * @param ObjectSaveOptions $options       The register and schema, the UUID of the object to update, the
	 *                                         uploaded files, the save policy (silent, validation, insert-only,
	 *                                         duplicate override) and the actor (acting user, owner, unowned).
	 *                                         Its `extend` list and the policy's `validation` choice are not
	 *                                         read here: this handler neither renders nor skips validation.
	 * @param ObjectSaveGuards  $guards        Whether RBAC and multitenancy apply and whether the object is
	 *                                         persisted (default: all three, a normal write).
	 *
	 * @return ObjectEntity The saved object entity.
	 *
	 * @throws Exception If there is an error during save.
	 * @throws InvalidArgumentException When the options name no schema.
	 * @throws ObjectExistsException When the policy is insert-only and the identifier is already taken.
	 * @throws DuplicateBlockedException When the schema declares `onCreate: "block"`, the candidate
	 *         strongly matches a stored object, and the caller may not override.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function saveObject(array $data, ObjectSaveOptions $options, ObjectSaveGuards $guards = new ObjectSaveGuards()): ObjectEntity {
		$schema = $options->target->schema;
		if ($schema === null) {
			throw new InvalidArgumentException('An object save names the schema it validates against');
		}

		$call = $this->newSaveCall(data: $data, schema: $schema, options: $options, guards: $guards);
		$this->takeDedupOverrideFromBody(call: $call);
		$this->readClientCauseAttempt(call: $call);

		// Resolve schema and register to entity objects.
		[$call->schema, $call->schemaId, $call->register, $call->registerId] = $this->resolveSchemaAndRegister(
			schema: $schema,
			register: $options->target->register
		);

		return $this->saveInNestedTransaction(call: $call);
	}//end saveObject()

	/**
	 * The save call of one object: its own identity split from the data, the uploaded files put in, and the flags.
	 *
	 * @param array             $data    The object data to save.
	 * @param mixed             $schema  The schema the save validates against.
	 * @param ObjectSaveOptions $options The save's options.
	 * @param ObjectSaveGuards  $guards  The save's guards and the stored row, when known.
	 *
	 * @return ObjectSaveCall
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function newSaveCall(array $data, mixed $schema, ObjectSaveOptions $options, ObjectSaveGuards $guards): ObjectSaveCall {
		// Extract UUID and @self metadata from data, then put the uploaded files in.
		[$uuid, $selfData, $data] = $this->splitOwnIdentity(data: $data, schema: $schema, uuid: $options->uuid);
		$data = $this->injectUploadedFiles(data: $data, uploadedFiles: $options->uploadedFiles);

		$call = new ObjectSaveCall();
		$call->flags = $this->saveFlags(options: $options, guards: $guards);
		$call->data = $data;
		$call->selfData = $selfData;
		$call->uuid = $uuid;
		$call->stored = $guards->stored;

		return $call;
	}//end newSaveCall()

	/**
	 * The flags of one save, read from its options and guards.
	 *
	 * @param ObjectSaveOptions $options The save's policy and actor.
	 * @param ObjectSaveGuards  $guards  Whether RBAC and multitenancy apply and whether the object is persisted.
	 *
	 * @return ObjectSaveFlags The flags the save runs with.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function saveFlags(ObjectSaveOptions $options, ObjectSaveGuards $guards): ObjectSaveFlags {
		$flags = new ObjectSaveFlags();
		$flags->rbac = $guards->rbac;
		$flags->multitenancy = $guards->multitenancy;
		$flags->persist = $guards->persist;
		$flags->silent = $options->policy->silent;
		$flags->currentUser = $options->actor->currentUser;
		$flags->failIfExists = $options->policy->failIfExists;
		$flags->unowned = $options->actor->unowned;
		$flags->dedupOverride = $options->policy->dedupOverride;
		$flags->owner = $options->actor->owner;
		$flags->organisation = $options->actor->organisation;

		return $flags;
	}//end saveFlags()

	/**
	 * Save an object; a persisting save runs as one transaction.
	 *
	 * A failing later step (the audit row, a relation, a nested object) then
	 * undoes the row and everything the same save wrote before it, and the
	 * save commits once instead of once per statement. Work queued for after
	 * the commit (the deferred object-event job) runs only once it committed.
	 *
	 * @param ObjectSaveCall $call The resolved save call.
	 *
	 * @return ObjectEntity The saved object entity.
	 *
	 * @throws \Throwable Whatever the save throws, after its writes are rolled back.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function saveInNestedTransaction(ObjectSaveCall $call): ObjectEntity {
		try {
			return $this->writing->nestedSave->run(
				opens: $this->opensWriteTransaction(call: $call),
				heal: function () use ($call): void {
					$this->healWriteTables(call: $call);
				},
				save: fn (): ObjectEntity => $this->saveResolvedObject(call: $call)
			);
		} catch (\Throwable $e) {
			$this->forgetCascadeOnceClosed();

			throw $e;
		}
	}//end saveInNestedTransaction()

	/**
	 * Forget the sub-objects and orphans a failed save queued, once no outer save transaction is still open.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function forgetCascadeOnceClosed(): void {
		if ($this->writing->nestedSave->isOpen() === false) {
			$this->cascade()->createdSubObjects = [];
			$this->cascade()->pendingOrphans = [];
		}
	}//end forgetCascadeOnceClosed()

	/**
	 * Whether this save opens the write transaction when none is open yet.
	 *
	 * Every persisting save to a table of this app does; a save to an external
	 * object source does not, since those rows are not written on this connection.
	 * `object_write_transaction=0` keeps the earlier rule: only a save that writes
	 * nested objects, or runs inside a system operation, opens one.
	 *
	 * @param ObjectSaveCall $call The resolved save call.
	 *
	 * @return bool True when the save runs in its own transaction.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function opensWriteTransaction(ObjectSaveCall $call): bool {
		if ($this->writesNestedObjects(call: $call) === true || $this->isSystemWrite(call: $call) === true) {
			return true;
		}

		if ($this->persistsToOwnTable(call: $call) === false) {
			return false;
		}

		return $this->tenancy->appConfig?->getValueString('openregister', self::WRITE_TRANSACTION_SETTING, '1') !== '0';
	}//end opensWriteTransaction()

	/**
	 * Whether a save persists into an OpenRegister table: it persists, has a schema, and the schema has no external object source.
	 *
	 * @param ObjectSaveCall $call The resolved save call.
	 *
	 * @return bool True when the save writes rows on this connection.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function persistsToOwnTable(ObjectSaveCall $call): bool {
		return $call->flags->persist !== false && $call->schema !== null && $call->schema->getObjectSource() === null;
	}//end persistsToOwnTable()

	/**
	 * Create or sync the tables a save writes to, before its transaction opens.
	 *
	 * DDL commits an open transaction on MySQL and MariaDB. A save with nested
	 * objects heals every table its cascade reaches; any other save only its own.
	 *
	 * @param ObjectSaveCall $call The resolved save call.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	private function healWriteTables(ObjectSaveCall $call): void {
		if ($this->writesNestedObjects(call: $call) === true) {
			$this->healNestedSaveTables(call: $call);
			return;
		}

		if ($call->register !== null && $call->schema !== null && $call->flags->persist === true) {
			$this->objectEntityMapper->ensureTableForRegisterSchema(register: $call->register, schema: $call->schema);
		}
	}//end healWriteTables()

	/**
	 * Whether a save persists inside a system operation, whose audit row is written in the same transaction.
	 *
	 * @param ObjectSaveCall $call The resolved save call.
	 *
	 * @return bool True for a persisting save while a system operation runs.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function isSystemWrite(ObjectSaveCall $call): bool {
		return $call->flags->persist === true && (new SystemOperationContext())->isActive() === true;
	}//end isSystemWrite()

	/**
	 * Whether a save writes its audit row: never when audit trails are off, always inside a system operation, else unless silent.
	 *
	 * A system operation withholds the lifecycle events, so its audit row is
	 * the only record of the write; `silent` does not skip it there.
	 *
	 * @param bool $silent Whether the save asked to skip its audit row.
	 *
	 * @return bool True when the audit row is written.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The silent flag follows the save API
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function writesAuditRow(bool $silent): bool {
		if ($this->isAuditTrailsEnabled() === false) {
			return false;
		}

		return $silent === false || (new SystemOperationContext())->isActive() === true;
	}//end writesAuditRow()

	/**
	 * Whether a save carries a property whose objects cascade into rows of their own.
	 *
	 * @param ObjectSaveCall $call The resolved save call.
	 *
	 * @return bool True when the save persists and its data holds a cascading property.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function writesNestedObjects(ObjectSaveCall $call): bool {
		if ($this->persistsToOwnTable(call: $call) === false) {
			return false;
		}

		foreach ($call->schema->getProperties() as $name => $definition) {
			if (array_key_exists((string)$name, $call->data) === true && self::isCascadingDefinition(definition: $definition) === true) {
				return true;
			}
		}

		return false;
	}//end writesNestedObjects()

	/**
	 * Whether a property definition cascades its objects, as a single object or a list.
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return bool True for a cascading property.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeRules is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function isCascadingDefinition(mixed $definition): bool {
		if (is_array($definition) === false || isset($definition['type']) === false) {
			return false;
		}

		return CascadeRules::isObjectProperty(property: $definition) === true
			|| CascadeRules::isArrayProperty(property: $definition) === true;
	}//end isCascadingDefinition()

	/**
	 * Create or sync the tables a nested save writes to, before its transaction opens.
	 *
	 * @param ObjectSaveCall $call The resolved save call.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function healNestedSaveTables(ObjectSaveCall $call): void {
		if ($call->register === null || $call->schema === null) {
			return;
		}

		$healed = [];
		$target = new NestedHealTarget(table: new RegisterSchema(register: $call->register, schema: $call->schema));
		$this->healNestedSaveTable(target: $target, healed: $healed);
	}//end healNestedSaveTables()

	/**
	 * Create or sync one register+schema table, then the tables its cascading properties write to.
	 *
	 * A reference that does not resolve is skipped here; the save itself reports it.
	 *
	 * @param NestedHealTarget    $target The register and schema, and how far from the saved object's schema they are.
	 * @param array<string, true> $healed The tables healed so far, by register and schema id.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeItem is a stateless helper over its arguments; there is nothing to inject. CascadeRules
	 * is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function healNestedSaveTable(NestedHealTarget $target, array &$healed): void {
		$key = $target->key();
		if (isset($healed[$key]) === true || $target->depth > self::NESTED_HEAL_DEPTH) {
			return;
		}

		$healed[$key] = true;
		$this->objectEntityMapper->ensureTableForRegisterSchema(register: $target->register, schema: $target->schema);

		foreach ($target->schema->getProperties() as $definition) {
			$nested = $this->nestedHealTarget(target: $target, definition: $definition);
			if ($nested !== null) {
				$this->healNestedSaveTable(target: $nested, healed: $healed);
			}
		}
	}//end healNestedSaveTable()

	/**
	 * The register and schema one cascading property of the target writes to.
	 *
	 * A reference that does not resolve yields none; the save itself reports it.
	 *
	 * @param NestedHealTarget $target     The register and schema whose property this is.
	 * @param mixed            $definition The property definition.
	 *
	 * @return NestedHealTarget|null The nested target, or null for a property that cascades nowhere resolvable.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeItem is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function nestedHealTarget(NestedHealTarget $target, mixed $definition): ?NestedHealTarget {
		$itemDefinition = self::cascadingItemDefinition(definition: $definition);
		if ($itemDefinition === []) {
			return null;
		}

		try {
			return $this->resolvedHealTarget(target: $target, itemDefinition: $itemDefinition);
		} catch (\Throwable $e) {
			return null;
		}
	}//end nestedHealTarget()

	/**
	 * Resolve the register and schema a cascading item definition writes to.
	 *
	 * @param NestedHealTarget     $target         The register and schema whose property this is.
	 * @param array<string, mixed> $itemDefinition The item definition, naming a `$ref`.
	 *
	 * @return NestedHealTarget|null The nested target, or null when the reference does not resolve.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeItem is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function resolvedHealTarget(NestedHealTarget $target, array $itemDefinition): ?NestedHealTarget {
		$registerRef = CascadeItem::register(definition: $itemDefinition, parentRegister: $target->register->getId());
		$schemaId    = $this->resolveSchemaReference(reference: $itemDefinition['$ref'], register: $registerRef);
		if ($schemaId === null || (is_int($registerRef) === false && is_string($registerRef) === false)) {
			return null;
		}

		return $target->nested(register: $this->getCachedRegister(registerId: $registerRef), schema: $this->getCachedSchema(schemaId: $schemaId));
	}//end resolvedHealTarget()

	/**
	 * The definition of the objects a cascading property holds, when it names a `$ref`.
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return array<string, mixed> The item definition (the property itself for a single object), or [] when there is none.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeRules is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function cascadingItemDefinition(mixed $definition): array {
		if (self::isCascadingDefinition(definition: $definition) === false) {
			return [];
		}

		$itemDefinition = $definition;
		if ($definition['type'] === 'array') {
			$itemDefinition = CascadeRules::itemsDefinition(property: $definition);
		}

		if ($itemDefinition === null || is_string($itemDefinition['$ref'] ?? null) === false) {
			return [];
		}

		return $itemDefinition;
	}//end cascadingItemDefinition()

	/**
	 * Take the duplicate-override flag off the body before anything reads it as data.
	 *
	 * It is an instruction about this write, not a property, and leaving it in
	 * would fail schema validation on every schema that never declared it. The
	 * policy it belongs to is enforced on the create branch.
	 *
	 * There are two ways in, and both are needed. The PARAMETER is how the HTTP
	 * path gets here: `ObjectsController` strips every `_`-prefixed key from the
	 * body before it reaches saveObject(), so a flag sent only in the body would
	 * be gone by now. The BODY KEY is how a service-layer caller gets here: an
	 * import, a migration or a background job hands saveObject() an array and
	 * has no request to read a parameter from.
	 *
	 * @param ObjectSaveCall $call The save call; its data loses the key.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-areas-reference-only-lower-areas
	 */
	private function takeDedupOverrideFromBody(ObjectSaveCall $call): void {
		if (array_key_exists(CreateGuardInterface::OVERRIDE_KEY, $call->data) === false) {
			return;
		}

		if (filter_var($call->data[CreateGuardInterface::OVERRIDE_KEY], FILTER_VALIDATE_BOOLEAN) === true) {
			$call->flags->dedupOverride = true;
		}

		unset($call->data[CreateGuardInterface::OVERRIDE_KEY]);
	}//end takeDedupOverrideFromBody()

	/**
	 * Read the client-cause mark from the object's `@self`.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-every-audit-entry-names-the-cause-of-the-write-req-rcn-001
	 */
	private function readClientCauseAttempt(ObjectSaveCall $call): void {
		$call->flags->clientCauseAttempt = (($call->selfData[WriteCause::CLIENT_ATTEMPT_KEY] ?? false) === true);
	}//end readClientCauseAttempt()

	/**
	 * Note a client-cause attempt against the object this save wrote.
	 *
	 * Runs before that object's audit row is built, and only for the save the
	 * mark came in on: an object cascaded from it is a save of its own.
	 *
	 * @param ObjectSaveCall $call   The save call.
	 * @param ObjectEntity   $object The object it wrote.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-every-audit-entry-names-the-cause-of-the-write-req-rcn-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause is a request-wide frame stack every writer shares by design; an injected instance
	 * would split it.
	 */
	private function noteClientCauseAttempt(ObjectSaveCall $call, ObjectEntity $object): void {
		if ($call->flags->clientCauseAttempt === true) {
			(new WriteCause())->noteClientAttempt(objectUuid: (string)$object->getUuid());
		}
	}//end noteClientCauseAttempt()

	/**
	 * Save an object once its register and schema are resolved.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return ObjectEntity The saved object entity.
	 *
	 * @throws Exception If there is an error during save.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function saveResolvedObject(ObjectSaveCall $call): ObjectEntity {
		$this->guardSharedMasterData(call: $call);
		$this->guardActingHuman(call: $call);

		// Read-only projection guard: a schema served from an external source
		// (x-openregister-object-source) is read-only unless its provider opts
		// in to write-through (dbal-virtual-registers-crud), which re-verifies
		// its backing source's writable flag live and fails closed.
		$delegated = $this->objectSourceWrite(call: $call);
		if ($delegated !== null) {
			return $delegated;
		}

		$this->prepareLocalSave(call: $call);

		$existingObject = $this->existingObjectForSave(call: $call);
		if ($existingObject !== null) {
			return $this->updateExistingForSave(call: $call, existingObject: $existingObject);
		}

		return $this->createNewForSave(call: $call);
	}//end saveResolvedObject()

	/**
	 * Normalise a locally stored save's translations, then refuse it on property authorization or the classification floor.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function prepareLocalSave(ObjectSaveCall $call): void {
		$this->normalizeCallTranslations(call: $call);
		$this->guardPropertyAuthorization(call: $call);
		$this->guardClassificationFloor(call: $call);
	}//end prepareLocalSave()

	/**
	 * Hand a persisting write on a schema served from an external source to that source.
	 *
	 * A dry run cannot preview such a write, so it is refused. Without persist the
	 * save goes on locally, as before.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return ObjectEntity|null The entity the source wrote, or null when the save goes on locally.
	 *
	 * @throws Exception When a dry run would write to an external source.
	 */
	private function objectSourceWrite(ObjectSaveCall $call): ?ObjectEntity {
		$objectSource = $call->schema->getObjectSource();
		if ($objectSource === null) {
			return null;
		}

		if ($this->verdict()->previewing === true) {
			throw new Exception('A dry run cannot preview a write to a schema served from an external source.');
		}

		if ($call->flags->persist === true) {
			return $this->delegateObjectSourceWrite(call: $call, objectSource: $objectSource);
		}

		return null;
	}//end objectSourceWrite()

	/**
	 * Refuse a persisting, multitenant write to a register or schema this organisation only consumes.
	 *
	 * Shared master data guard (REQ-SLE-001, design D-2): a register or
	 * schema this organisation only CONSUMES is read-only to it. It is a
	 * property of the RESOURCE being written, decided before anything is
	 * prepared, validated or persisted.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function guardSharedMasterData(ObjectSaveCall $call): void {
		$writes = ($call->flags->persist === true || $this->verdict()->previewing === true);
		if ($writes === true && (new OrganisationContext())->multitenancy(requested: $call->flags->multitenancy) === true) {
			$this->refuseSharedMasterDataWrite(
				target: new ObjectWriteTarget(registerId: $call->registerId, schemaId: $call->schemaId, uuid: $call->uuid)
			);
		}
	}//end guardSharedMasterData()

	/**
	 * Refuse a persisting machine write that names no human it may act for.
	 *
	 * The guard is resolved lazily from the injected container, like the shared
	 * master data guard above; without a container (a hand-built handler) there
	 * is nothing to ask, and the guard is off by default anyway.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\ActingHumanRefusedException When the write must name a human and does not, or may not act for them.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	private function guardActingHuman(ObjectSaveCall $call): void {
		if ($call->flags->persist === false) {
			return;
		}

		$guard = $this->containerService(id: ActingHumanGuardInterface::class, label: 'ActingHumanGuard');
		$guard?->assertMayWrite(schema: $call->schema);
	}//end guardActingHuman()

	/**
	 * Normalize translatable properties (wrap simple values under default language).
	 *
	 * @param ObjectSaveCall $call The save call; its data is replaced.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function normalizeCallTranslations(ObjectSaveCall $call): void {
		$call->data = $this->handlers->values->translationHandler->normalizeTranslationsForSave(
			objectData: $call->data,
			scope: new TranslationScope(schema: $call->schema, register: $call->register),
			stored: $this->storedDataForTranslationTarget(call: $call)
		);
	}//end normalizeCallTranslations()

	/**
	 * The stored object's data, when this save updates an existing object with translatable properties.
	 *
	 * Writing one language must keep the others: without the stored languages a
	 * translation save replaced the source language, and a PATCH was refused
	 * because it carries the stored language maps of the properties it leaves alone.
	 * A save WITHOUT a target language needs them too: a client that read the
	 * object (each translatable property rendered as one string) and writes it
	 * back, changing only another field, replaced every language map with that
	 * one string, so the other languages were lost.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return array The stored data, or an empty array.
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	private function storedDataForTranslationTarget(ObjectSaveCall $call): array {
		if ($this->hasTranslatableTarget(call: $call) === false) {
			return [];
		}

		try {
			$existing = $this->findStoredObject(call: $call);
		} catch (\Throwable $e) {
			return [];
		}

		if (strcasecmp((string) $existing->getUuid(), (string) $call->uuid) !== 0) {
			return [];
		}

		return $existing->getObject();
	}//end storedDataForTranslationTarget()

	/**
	 * Whether the call names an object of a schema with translatable properties.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return bool True when there is a stored target whose translations can be lost.
	 */
	private function hasTranslatableTarget(ObjectSaveCall $call): bool {
		if ($call->uuid === null || $call->schema === null) {
			return false;
		}

		return $this->handlers->values->translationHandler->getTranslatableProperties(schema: $call->schema) !== [];
	}//end hasTranslatableTarget()

	/**
	 * Refuse properties the caller may not write, when RBAC applies and the schema guards properties.
	 *
	 * Skip when _rbac is false (internal/system calls bypass all authorization).
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function guardPropertyAuthorization(ObjectSaveCall $call): void {
		if ($call->flags->rbac === true && (new PropertyAuthorization())->hasAny(properties: $call->schema->getProperties()) === true) {
			$this->refuseUnauthorizedProperties(call: $call);
		}
	}//end guardPropertyAuthorization()

	/**
	 * Refuse a save that sets a classification below the object's declared floor.
	 *
	 * Runs whatever the RBAC flag: the floor is a property of the record, not of
	 * the caller, so a system write may not lower it either.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return void
	 *
	 * @throws ValidationException When the label ranks below the floor.
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-write-may-raise-a-classification-and-not-lower-it-below-its-floor
	 */
	private function guardClassificationFloor(ObjectSaveCall $call): void {
		// The mapper is reached only when a floor sits behind a reference, so a
		// schema without one never touches it. Only a reference to an object
		// that does not exist reads as "no floor"; any other failure propagates
		// and refuses the save, so a database error cannot lower a classification.
		$guard = new ClassificationFloorGuard(
			referencedData: function (string $reference): ?array {
				try {
					return $this->unifiedObjectMapper->find(identifier: $reference, _rbac: false, _multitenancy: false)->getObject();
				} catch (DoesNotExistException) {
					return null;
				}
			}
		);
		$guard->refuseBelowFloor(schema: $call->schema, data: $call->data);
	}//end guardClassificationFloor()

	/**
	 * Refuse a save that modifies properties the caller may not write.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return void
	 *
	 * @throws PropertyWriteNotAuthorizedException When the incoming data touches a property the caller may not modify.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function refuseUnauthorizedProperties(ObjectSaveCall $call): void {
		$unauthorizedProps = $this->propertyRbacHandler->getUnauthorizedProperties(
			write: new PropertyWriteCheck(
				schema: $call->schema,
				request: $this->propertyAccessRequestFor(call: $call),
				incoming: $call->data
			)
		);

		if (empty($unauthorizedProps) === false) {
			throw new PropertyWriteNotAuthorizedException(properties: array_values($unauthorizedProps));
		}
	}//end refuseUnauthorizedProperties()

	/**
	 * The stored record and the create-or-update state the property rules are asked about.
	 *
	 * A save without a uuid, or with a uuid that matches no stored object, is a create.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return PropertyAccessRequest The stored data (empty on a create) and whether it is a create.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function propertyAccessRequestFor(ObjectSaveCall $call): PropertyAccessRequest {
		if ($call->uuid === null) {
			return new PropertyAccessRequest(object: [], isCreate: true);
		}

		// For updates, get existing object data for matching.
		$envelope = $this->storedMatchEnvelope(call: $call);

		return new PropertyAccessRequest(object: ($envelope ?? []), isCreate: ($envelope === null));
	}//end propertyAccessRequestFor()

	/**
	 * The match envelope of the stored object a save names, or null when there is none.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return array|null The stored object's match envelope.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function storedMatchEnvelope(ObjectSaveCall $call): ?array {
		try {
			// The mapper's find() throws DoesNotExistException rather than returning null.
			return $this->unifiedObjectMapper->find(
				identifier: $call->uuid,
				register: $call->register,
				schema: $call->schema,
				_rbac: false,
				_multitenancy: false
			)->getMatchEnvelope();
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end storedMatchEnvelope()

	/**
	 * The stored object a save updates, or null when the save creates.
	 *
	 * Whether a write creates is decided here, by the stored row alone: nothing a
	 * caller sends says so.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return ObjectEntity|null The object to update.
	 *
	 * @throws ObjectExistsException When failIfExists is set and the identifier is already taken.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function existingObjectForSave(ObjectSaveCall $call): ?ObjectEntity {
		if ($call->uuid === null) {
			return null;
		}

		$this->logSaveLookup(
			call: $call,
			message: '[SaveObject] UUID provided, checking for existing object'
		);

		$existingObject = $this->findAndValidateExistingObject(call: $call);

		if ($existingObject !== null) {
			$this->refuseExistingWhenInsertOnly(call: $call, existingObject: $existingObject);
		}

		return $existingObject;
	}//end existingObjectForSave()

	/**
	 * Log a step of the existing-object lookup of a save.
	 *
	 * @param ObjectSaveCall $call    The save call.
	 * @param string         $message The log message.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function logSaveLookup(ObjectSaveCall $call, string $message): void {
		$this->logger->debug(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $call->uuid,
				'register' => $call->register?->getId(),
				'schema' => $call->schema?->getId(),
			]
		);
	}//end logSaveLookup()

	/**
	 * Refuse the write when the caller claims an identifier that already exists.
	 *
	 * INSERT-ONLY GUARD (openregister#2210). The default is an upsert: an
	 * existing identifier is updated, silently and successfully. A caller that
	 * is CLAIMING something (a lock, a slot, a lease, a queue position) opts in
	 * with failIfExists and gets a 409 instead. Opt-in, because there is no way
	 * to discover from the code which callers depend on the silent upsert.
	 *
	 * This guard is a fast path, not what makes the claim safe: under
	 * concurrency N callers can all pass it having found nothing. The
	 * arbitration that closes the race lives in
	 * MagicMapper::saveObjectToRegisterSchemaTable(), which refuses both the
	 * update branch and a losing INSERT when this flag is set
	 * (openregister#2215). Do not remove that guard on the assumption that this
	 * one covers it.
	 *
	 * @param ObjectSaveCall $call           The save call.
	 * @param ObjectEntity   $existingObject The stored object the identifier names.
	 *
	 * @return void
	 *
	 * @throws ObjectExistsException When failIfExists is set.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function refuseExistingWhenInsertOnly(ObjectSaveCall $call, ObjectEntity $existingObject): void {
		$context = ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $call->uuid, 'objectId' => $existingObject->getId()];
		if ($call->flags->failIfExists === true) {
			$this->logger->debug(
				message: '[SaveObject] Existing object found and failIfExists is set, refusing the write',
				context: $context
			);
			throw new ObjectExistsException(
				message: sprintf('An object with identifier "%s" already exists.', (string)$call->uuid),
				uuid: (string)$call->uuid
			);
		}

		$this->logger->debug(message: '[SaveObject] Existing object found, proceeding with UPDATE', context: $context);
	}//end refuseExistingWhenInsertOnly()

	/**
	 * Push the in-flight save onto the call stack and enter the cascade scope.
	 *
	 * Cascade descendants detect cycles back to ancestors through the call
	 * stack in `validateReferences()`. The caller pops the frame and leaves the
	 * scope in a finally block.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return string|null The frame key to pop, or null when no frame was pushed.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function enterSaveFrame(ObjectSaveCall $call): ?string {
		$frameKey = $this->saveCalls()->push(
			frame: new SaveCallFrame(
				schemaSlug: ((string)($call->schema->getSlug() ?? $call->schema->getId())),
				uuid: (string)$call->uuid,
				register: self::frameRegister(register: $call->register)
			)
		);
		$this->enterCascadeScope(_rbac: $call->flags->rbac);

		return $frameKey;
	}//end enterSaveFrame()

	/**
	 * Update the stored object a save names, inside its save frame.
	 *
	 * @param ObjectSaveCall $call           The save call.
	 * @param ObjectEntity   $existingObject The stored object.
	 *
	 * @return ObjectEntity The updated object entity.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function updateExistingForSave(ObjectSaveCall $call, ObjectEntity $existingObject): ObjectEntity {
		$this->noteClientCauseAttempt(call: $call, object: $existingObject);
		$frameKey = $this->enterSaveFrame(call: $call);
		try {
			$call->selfData = $this->selfDataForUpdate(selfData: $call->selfData, _rbac: $call->flags->rbac);
			return $this->handleObjectUpdate(call: $call, existingObject: $existingObject);
		} finally {
			$this->leaveCascadeScope();
			$this->saveCalls()->pop(key: $frameKey);
		}
	}//end updateExistingForSave()

	/**
	 * Create a new object, under the schema's create-time duplicate policy.
	 *
	 * CREATE-TIME DUPLICATE POLICY (dedup-check-before-create). It runs on the
	 * SAVE path and not only in the check endpoint, so an import, a script or
	 * an integration is stopped all the same. It is NOT gated on $_rbac: the
	 * controller sets that off for every administrator, and an administrator is
	 * no more entitled to a second copy of a record than anyone else. Nothing
	 * happens unless the schema declares `onCreate: "block"`.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return ObjectEntity The created object entity.
	 *
	 * @throws DuplicateBlockedException When a blocking duplicate match stands.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function createNewForSave(ObjectSaveCall $call): ObjectEntity {
		$dedupPolicy = $this->resolveDedupCreatePolicy();
		$dedupOverriddenMatches = $this->guardDuplicateCreate(policy: $dedupPolicy, call: $call);

		$this->recordUniqueHints(call: $call);

		$frameKey = $this->enterSaveFrame(call: $call);
		try {
			$created = $this->handleObjectCreation(call: $call);

			// An override is only on record once the object it overrode for
			// exists, so this runs after the write and never before it.
			$this->recordDuplicateOverride(policy: $dedupPolicy, call: $call, created: $created, matches: $dedupOverriddenMatches);

			return $created;
		} finally {
			$this->leaveCascadeScope();
			$this->saveCalls()->pop(key: $frameKey);
		}
	}//end createNewForSave()

	/**
	 * Ask the duplicate policy whether the create may go ahead; a blocking match throws.
	 *
	 * @param CreateGuardInterface|null $policy The duplicate policy, null when none is installed.
	 * @param ObjectSaveCall            $call   The save call.
	 *
	 * @return array The matches an override was requested for, empty without a policy.
	 *
	 * @throws DuplicateBlockedException When a blocking duplicate match stands.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function guardDuplicateCreate(?CreateGuardInterface $policy, ObjectSaveCall $call): array {
		if ($policy === null) {
			return [];
		}

		return $policy->guardCreate(
			candidate: new CreateCandidate(
				register: $call->registerId,
				schema: $call->schemaId,
				data: $call->data,
				overrideRequested: $call->flags->dedupOverride
			)
		);
	}//end guardDuplicateCreate()

	/**
	 * Put a duplicate override on record for a created object, when one was requested and the save persists.
	 *
	 * @param CreateGuardInterface|null $policy  The duplicate policy, null when none is installed.
	 * @param ObjectSaveCall            $call    The save call.
	 * @param ObjectEntity              $created The created object.
	 * @param array                     $matches The matches the override was requested for.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function recordDuplicateOverride(?CreateGuardInterface $policy, ObjectSaveCall $call, ObjectEntity $created, array $matches): void {
		if ($policy !== null && count($matches) > 0 && $call->flags->persist === true) {
			$policy->recordOverride(object: $created, matches: $matches);
		}
	}//end recordDuplicateOverride()

	/**
	 * Record the soft-uniqueness warnings of a create.
	 *
	 * SOFT UNIQUENESS, the create half: it never refuses, it records a warning
	 * the controller puts on the response beside the created object.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function recordUniqueHints(ObjectSaveCall $call): void {
		$uniqueHints = $this->resolveUniqueHintChecker();
		if ($uniqueHints === null) {
			return;
		}

		$uniqueHints->check(
			configuration: ($call->schema->getConfiguration() ?? []),
			candidate: new UniqueHintCandidate(
				scope: new UniqueHintScope(register: $call->registerId, schema: $call->schemaId),
				data: $call->data,
				selfUuid: null
			)
		);
	}//end recordUniqueHints()

	/**
	 * The register identifier a save call frame records.
	 *
	 * @param Register|null $register The register being written to.
	 *
	 * @return string|null The register id, or null when there is none.
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	private static function frameRegister(?Register $register): ?string {
		if ($register?->getId() === null) {
			return null;
		}

		return (string)$register->getId();
	}//end frameRegister()

	/**
	 * Record the permission mode of a save whose cascades are about to run.
	 *
	 * Paired with leaveCascadeScope() in a finally. A nested object created
	 * inside the scope is checked for create rights unless an enclosing save
	 * runs with RBAC off.
	 *
	 * @param bool $_rbac Whether the enclosing save applies RBAC.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) RBAC flag follows the save API
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function enterCascadeScope(bool $_rbac): void {
		$this->cascade()->cascadeScopes[] = $_rbac;
	}//end enterCascadeScope()

	/**
	 * Close the scope opened by the matching enterCascadeScope().
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function leaveCascadeScope(): void {
		array_pop($this->cascade()->cascadeScopes);
	}//end leaveCascadeScope()

	/**
	 * Refuse a nested object the caller may not create.
	 *
	 * A cascade creates every nested inline object as a new row of the
	 * property's target schema, so the caller needs create rights there,
	 * just as for a direct create. Skipped only when an enclosing save runs
	 * with RBAC off. With no enclosing save the check runs.
	 *
	 * @param Schema      $schema   The schema the nested object is created in.
	 * @param string|null $register The register it is created in, when known.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not create objects in the schema.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function assertMayCascadeCreate(Schema $schema, ?string $register = null): void {
		$this->permissionHandler->checkPermission(
			schema: $schema,
			action: 'create',
			options: new PermissionCheckOptions(register: $register),
			_rbac: in_array(needle: false, haystack: $this->cascade()->cascadeScopes, strict: true) === false
		);
	}//end assertMayCascadeCreate()

	/**
	 * Refuse a write to a related object the caller may not update.
	 *
	 * @param ObjectEntity $target The stored object about to be written.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not update it.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md#requirement-req-ots-004-reads-admit-the-default-organisations-shipped-configuration
	 */
	#[\Override]
	public function assertMayUpdateRelated(ObjectEntity $target): void {
		$rbac = in_array(needle: false, haystack: $this->cascade()->cascadeScopes, strict: true) === false;
		$this->checkRelatedUpdatePermission(target: $target, rbac: $rbac);

		// The read filter admits the Default Organisation's shipped configuration
		// from any organisation; writing back into it stays with that organisation.
		if ($rbac === true && $this->objectEntityMapper->readsOnlyAsShippedConfiguration(row: $target) === true) {
			throw new NotAuthorizedException(message: 'You may not change this object.');
		}
	}//end assertMayUpdateRelated()

	/**
	 * Check the caller's schema-level update permission on a related object.
	 *
	 * @param ObjectEntity $target The related object the cascade would write.
	 * @param bool         $rbac   Whether role-based access control applies.
	 *
	 * @return void
	 *
	 * @throws \Exception When the caller may not update the object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function checkRelatedUpdatePermission(ObjectEntity $target, bool $rbac): void {
		$register = $target->getRegister();
		if ($register !== null) {
			$register = (string)$register;
		}

		$this->permissionHandler->checkPermission(
			schema: $this->getCachedSchema(schemaId: (string)$target->getSchema()),
			action: 'update',
			options: new PermissionCheckOptions(objectOwner: $target->getOwner(), object: $target, register: $register),
			_rbac: $rbac
		);
	}//end checkRelatedUpdatePermission()

	/**
	 * Resolve the soft-uniqueness checker from the app container, or null when
	 * there is none.
	 *
	 * Lazily resolved for the same cycle reason {@see resolveDedupCreatePolicy()}
	 * is: the checker reads through `ObjectService`, which owns this very
	 * handler, so constructor injection would close the loop and the container
	 * would refuse to build either end of it.
	 *
	 * @return UniqueHintChecker|null The checker, or null when unavailable.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-nominated-property-warns-when-its-value-already-exists-req-dmd-004
	 */
	private function resolveUniqueHintChecker(): ?UniqueHintChecker {
		return $this->containerService(id: UniqueHintChecker::class, label: 'UniqueHintChecker');
	}//end resolveUniqueHintChecker()

	/**
	 * Resolve the create-time duplicate policy from the app container, or null
	 * when there is none.
	 *
	 * Lazily resolved for the same reason {@see resolveRetentionService()} is:
	 * the policy reuses `DuplicateDetectionService`, which reads candidates
	 * through `ObjectService`, which owns this very handler. Constructor
	 * injection would close that loop and Nextcloud's container would refuse
	 * to build either end of it. Going through the INJECTED app container
	 * rather than the global server is what keeps the lookup bounded: the
	 * global container knows nothing of this app's registrations and would
	 * autowire the cycle instead of failing.
	 *
	 * It is asked as the Kernel port CreateGuardInterface, which the duplicate
	 * policy (Search) binds in its own wiring.
	 *
	 * @return CreateGuardInterface|null The policy, or null when unavailable.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-schema-declares-what-a-strong-match-does-at-create
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-areas-reference-only-lower-areas
	 */
	private function resolveDedupCreatePolicy(): ?CreateGuardInterface {
		return $this->containerService(id: CreateGuardInterface::class, label: 'DedupCreatePolicy');
	}//end resolveDedupCreatePolicy()

	/**
	 * Takes `@self` and the identifier out of the data.
	 *
	 * @param array       $data The object data.
	 * @param string|null $uuid The UUID the caller gave, if any.
	 *
	 * @return array{0: string|null, 1: array, 2: array} [uuid, selfData, data without `@self` and `id`]
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function splitSelfData(array $data, string|null $uuid): array {
		// Extract @self metadata.
		$selfData = self::selfBlockOf(data: $data);

		// Use @self.id as UUID if no UUID is provided.
		if ($uuid === null) {
			$uuid = self::embeddedIdentifier(selfData: $selfData, data: $data);
		}

		// Normalize empty string to null.
		if ($uuid === '') {
			$uuid = null;
		}

		// Remove the @self property from the data.
		unset($data['@self']);
		unset($data['id']);

		return [$uuid, $selfData, $data];
	}//end splitSelfData()

	/**
	 * The data's `@self` block when it is an array, else an empty block.
	 *
	 * @param array $data The object data.
	 *
	 * @return array The `@self` block.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function selfBlockOf(array $data): array {
		if (($data['@self'] ?? null) !== null && is_array($data['@self']) === true) {
			return $data['@self'];
		}

		return [];
	}//end selfBlockOf()

	/**
	 * The identifier the data carries: `@self.id`, else the top-level `id`, else null.
	 *
	 * @param array $selfData The `@self` block.
	 * @param array $data     The object data.
	 *
	 * @return string|null The identifier as text (a number is read as its text), or null when absent or not a scalar.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function embeddedIdentifier(array $selfData, array $data): ?string {
		$identifier = ($selfData['id'] ?? $data['id'] ?? null);
		if (is_int($identifier) === true || is_float($identifier) === true) {
			return (string) $identifier;
		}

		if (is_string($identifier) === false) {
			return null;
		}

		return $identifier;
	}//end embeddedIdentifier()

	/**
	 * Injects uploaded files into the object data.
	 *
	 * @param array      $data          The object data.
	 * @param array|null $uploadedFiles The uploaded files, if any.
	 *
	 * @return array The data with the uploaded files in it.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function injectUploadedFiles(array $data, ?array $uploadedFiles): array {
		if ($uploadedFiles === null || empty($uploadedFiles) === true) {
			return $data;
		}

		return $this->handlers->properties->filePropertyHandler->processUploadedFiles(
			uploadedFiles: $uploadedFiles,
			data: $data
		);
	}//end injectUploadedFiles()

	/**
	 * Resolve schema and register to entity objects with their IDs.
	 *
	 * @param Schema|int|string $schema Schema parameter
	 * @param Register|int|string|null $register Register parameter
	 *
	 * @return array{0: Schema, 1: int, 2: Register, 3: int} [schema, schemaId, register, registerId]
	 *
	 * @throws Exception If schema or register cannot be resolved
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function resolveSchemaAndRegister(
		Schema|int|string $schema,
		Register|int|string|null $register,
	): array {
		[$schema, $schemaId] = $this->lookups()->schemaWithId(schema: $schema);
		[$register, $registerId] = $this->lookups()->registerWithId(register: $register);

		return [$schema, $schemaId, $register, $registerId];
	}//end resolveSchemaAndRegister()

	/**
	 * Find and validate existing object by UUID.
	 *
	 * RBAC and multitenancy are always off for this internal lookup, so that
	 * validating the stored object never fails on the caller's permissions;
	 * the caller's access to the write is decided elsewhere.
	 *
	 * @param ObjectSaveCall $call The save call: the object UUID, and the optional register and schema for magic mapper routing.
	 *
	 * @return ObjectEntity|null Existing object or null if not found.
	 *
	 * @throws Exception If object is locked by another user.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function findAndValidateExistingObject(ObjectSaveCall $call): ObjectEntity|null {
		$uuid = (string)$call->uuid;
		try {
			$existingObject = $this->findStoredObject(call: $call);

			// An explicit uuid names the row of that uuid only. The lookup also
			// matches ids, slugs and uris; a row found that way is another row,
			// so the write is a create under the given uuid.
			if (strcasecmp((string) $existingObject->getUuid(), $uuid) !== 0) {
				return null;
			}

			$this->refuseLockedByAnother(existingObject: $existingObject);
			$this->refuseArchivedOrFrozen(existingObject: $existingObject);
			$this->refusePreservedContentWrite(existingObject: $existingObject, schema: $call->schema);

			return $existingObject;
		} catch (DoesNotExistException $e) {
			// Object not found, will create new one.
			return null;
		}//end try
	}//end findAndValidateExistingObject()

	/**
	 * The stored object the save call's uuid names, looked up past RBAC and multitenancy.
	 *
	 * @param ObjectSaveCall $call The save call: the object UUID, register and schema.
	 *
	 * @return ObjectEntity The stored object.
	 *
	 * @throws DoesNotExistException When no object matches.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function findStoredObject(ObjectSaveCall $call): ObjectEntity {
		// One lookup per save: the translation merge and the update share it.
		// Only a row or a miss is kept; any other failure is tried again.
		if ($call->storedRow !== null) {
			return $call->storedRow;
		}

		if ($call->storedMiss !== null) {
			throw $call->storedMiss;
		}

		$call->storedRow = (self::knownStoredObject(call: $call) ?? $this->lookUpStoredObject(call: $call));
		return $call->storedRow;
	}//end findStoredObject()

	/**
	 * Look the save call's object up in the mapper, past RBAC and multitenancy; a miss is kept on the call.
	 *
	 * RBAC and multitenancy are always off for this internal lookup, to avoid
	 * permission errors when validating an existing object.
	 *
	 * @param ObjectSaveCall $call The save call: the object UUID, register and schema.
	 *
	 * @return ObjectEntity The stored object.
	 *
	 * @throws DoesNotExistException When no object matches.
	 */
	private function lookUpStoredObject(ObjectSaveCall $call): ObjectEntity {
		try {
			return $this->objectEntityMapper->find(
				identifier: (string)$call->uuid,
				register: $call->register,
				schema: $call->schema,
				includeDeleted: false,
				_rbac: false,
				_multitenancy: false
			);
		} catch (DoesNotExistException $e) {
			$call->storedMiss = $e;
			throw $e;
		}
	}//end lookUpStoredObject()

	/**
	 * A copy of the row the caller already found, when it is the row this save's lookup would find.
	 *
	 * The caller (ObjectService) found the row once to judge the write. That row is
	 * reused only when it is the live row of this uuid in this register and schema;
	 * otherwise the save looks it up itself. A copy is handed out because an update
	 * changes the row in place (openregister#21028).
	 *
	 * @param ObjectSaveCall $call The save call: the uuid, register, schema and the caller's row.
	 *
	 * @return ObjectEntity|null A copy of the caller's row, or null to look it up.
	 *
	 * @spec exclude Performance only: the same row the lookup would return, without a second query.
	 */
	private static function knownStoredObject(ObjectSaveCall $call): ?ObjectEntity {
		$stored = $call->stored;
		if ($stored === null || $call->uuid === null) {
			return null;
		}

		if (self::isLiveRowOfCall(stored: $stored, call: $call) === false) {
			return null;
		}

		return clone $stored;
	}//end knownStoredObject()

	/**
	 * Whether the caller's row is the live row of the call's uuid, register and schema.
	 *
	 * @param ObjectEntity   $stored The row the caller already found.
	 * @param ObjectSaveCall $call   The save call: the uuid, register and schema.
	 *
	 * @return bool True when the row has the call's uuid, sits in its register and schema, and is not deleted.
	 *
	 * @spec exclude Performance only: the same row the lookup would return, without a second query.
	 */
	private static function isLiveRowOfCall(ObjectEntity $stored, ObjectSaveCall $call): bool {
		return strcasecmp((string) $stored->getUuid(), (string) $call->uuid) === 0
			&& self::inScopeOfCall(stored: $stored, call: $call) === true
			&& empty($stored->getDeleted()) === true;
	}//end isLiveRowOfCall()

	/**
	 * Whether the row sits in the call's register and schema; a call without one accepts any.
	 *
	 * @param ObjectEntity   $stored The row the caller already found.
	 * @param ObjectSaveCall $call   The save call: the register and schema.
	 *
	 * @return bool True when neither the register nor the schema rules the row out.
	 *
	 * @spec exclude Performance only: the same row the lookup would return, without a second query.
	 */
	private static function inScopeOfCall(ObjectEntity $stored, ObjectSaveCall $call): bool {
		$registerFits = ($call->register === null || (string) $stored->getRegister() === (string) $call->register->getId());
		$schemaFits   = ($call->schema === null || (string) $stored->getSchema() === (string) $call->schema->getId());

		return $registerFits === true && $schemaFits === true;
	}//end inScopeOfCall()

	/**
	 * Refuse a write to an object another user or run holds the lock on.
	 *
	 * Check if object is locked - prevent updates on locked objects.
	 *
	 * This guard NEVER FIRED before the run-scoped-locking change. It
	 * read the holder from `$lockData['userId']`, and
	 * `ObjectEntity::lock()` has always written it under `user`, so
	 * `$lockOwner` was invariably null and the `!== null` test
	 * short-circuited every time. Every lock taken since the endpoint
	 * shipped was decorative on this path. It is fixed by delegating
	 * to the one production predicate instead of re-spelling the
	 * comparison here, which is what went wrong in the first place.
	 *
	 * WHICH RUN IS WRITING, not just which user. A run-scoped lock
	 * refuses every caller but the holding run, so a guard that omits
	 * the run identity refuses THE RUN THAT TOOK THE LOCK: a flow
	 * locks a case at one step and is turned away by its own lock at
	 * the next. Ambient rather than a parameter because the write is
	 * routinely several calls deep in code that has never heard of
	 * flows; absent, it reads as a person, which is the fail-closed
	 * answer a run lock already gives.
	 *
	 * A TYPED refusal, not a plain `Exception`. The message is unchanged,
	 * but the type is what lets a caller answer 423 instead of falling
	 * into a generic 500 — which is what PATCH and POST-patch did for a
	 * payload that was otherwise valid. The holder travels on the
	 * exception rather than being re-derived at each catch site.
	 *
	 * @param ObjectEntity $existingObject The stored object.
	 *
	 * @return void
	 *
	 * @throws LockedException When someone else holds the lock.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) LockedException is built through its named constructor.
	 */
	private function refuseLockedByAnother(ObjectEntity $existingObject): void {
		$currentUser = $this->userSession->getUser();
		$currentUserId = null;
		if ($currentUser !== null) {
			$currentUserId = $currentUser->getUID();
		}

		$callerRun = $this->runtime->runContext?->currentRunUuid();
		if ($existingObject->isLockedBySomeoneElse(userId: $currentUserId, runUuid: $callerRun) === true) {
			throw LockedException::forObject($existingObject);
		}
	}//end refuseLockedByAnother()

	/**
	 * Refuse a data write to an archived or frozen object.
	 *
	 * The archive and the freeze refuse the write here, at the one
	 * choke point every data write to an existing object already
	 * passes through. Put anywhere further out — in a controller, say —
	 * and a flow, an import or a cascade would each need its own copy
	 * of the check, which is how a guard ends up holding one door of
	 * four.
	 *
	 * Neither refusal applies to the reversal or to the retention
	 * machinery: `unarchive()`, `unfreeze()`, a destruction date and a
	 * legal hold are all written through the mapper's dedicated
	 * metadata paths and never reach `saveObject()`. That is deliberate.
	 * An archive that quietly disabled `retention-management` would be
	 * the opposite of what an archive is for.
	 *
	 * @param ObjectEntity $existingObject The stored object.
	 *
	 * @return void
	 *
	 * @throws ObjectStateWriteException When the object is archived or frozen.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectStateWriteException is built through its named constructor.
	 */
	private function refuseArchivedOrFrozen(ObjectEntity $existingObject): void {
		if ($existingObject->isArchived() === true) {
			throw ObjectStateWriteException::archived($existingObject);
		}

		if ($existingObject->isFrozen() === true) {
			throw ObjectStateWriteException::frozen($existingObject);
		}
	}//end refuseArchivedOrFrozen()

	/**
	 * Refuse a content write to an object in the preservation (statisch) regime.
	 *
	 * The preservation regime is enforced only where the object's schema offers
	 * it ({@see \OCA\OpenRegister\Db\Schema::isPreservationEnabled()}), so a
	 * schema that does not declare `x-openregister-preserve` behaves exactly as
	 * before and the regime is opt-in (REQ-APS-006, backwards compatible). A
	 * preserved object refuses writes to its own content; its references stay
	 * resolvable and it stays readable, because resolving a reference and
	 * reading the object do not pass through this write path.
	 *
	 * @param ObjectEntity $existingObject The object being written.
	 * @param Schema|null  $schema         The object's schema, when the save call carries it.
	 *
	 * @return void
	 *
	 * @throws ObjectStateWriteException When the object is preserved and its schema offers the regime.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-preservation-regime-sits-between-active-and-transferred-req-aps-006
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectStateWriteException is built through its named constructor.
	 */
	private function refusePreservedContentWrite(ObjectEntity $existingObject, ?Schema $schema): void {
		if ($schema === null || $schema->isPreservationEnabled() === false) {
			return;
		}

		if ($existingObject->isPreserved() === true) {
			throw ObjectStateWriteException::preserved($existingObject);
		}
	}//end refusePreservedContentWrite()

	/**
	 * The `@self` an update works from: a version the caller carries counts only for a trusted caller.
	 *
	 * An app's seed objects carry their shipped version in `@self.version`, and
	 * an update takes it when it is higher than the stored one, so the next
	 * import reads the seed as current (ObjectVersionHandler::advanceVersion()).
	 * A caller judged by RBAC could send any higher version through the object
	 * API, and a seed that reads as newer than every later shipped version
	 * never receives the app's fix. So `@self.version` is dropped from the
	 * update of a caller whose RBAC applies, and that update bumps the patch
	 * like any other. The importer, an administrator and a system caller save
	 * with RBAC off and keep it.
	 *
	 * @param array<string, mixed> $selfData The `@self` the caller sent.
	 * @param bool                 $_rbac    Whether the save is judged for a signed-in caller.
	 *
	 * @return array<string, mixed> The `@self` the update uses.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors saveObject()'s own RBAC flag.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function selfDataForUpdate(array $selfData, bool $_rbac): array {
		if ($_rbac === true) {
			unset($selfData['version']);
		}

		return $selfData;
	}//end selfDataForUpdate()

	/**
	 * Handle update of existing object.
	 *
	 * The old state is captured BEFORE prepareObjectForUpdate modifies the
	 * entity: event dispatching needs the old status. Not persisting means
	 * nothing reached storage, so for a batching caller the row changed nothing.
	 *
	 * @param ObjectSaveCall $call           The save call: register, schema, data, `@self` data and flags.
	 * @param ObjectEntity   $existingObject Existing object to update
	 *
	 * @return ObjectEntity Updated object
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function handleObjectUpdate(ObjectSaveCall $call, ObjectEntity $existingObject): ObjectEntity {
		self::refuseArchivedUpdate(existingObject: $existingObject);
		$this->recordUpdateUniqueHints(call: $call, existingObject: $existingObject);
		$oldObject = self::snapshotOf(object: $existingObject);
		$oldObjectData = $oldObject->getObject();
		$preparedObject = $this->prepareUpdatedObject(call: $call, existingObject: $existingObject);
		$this->decideUpdateSlug(call: $call, prepared: $preparedObject, stored: $oldObject);
		$preparedObject = $this->classifiedForRetention(call: $call, prepared: $preparedObject, previousData: $oldObjectData);
		if ($call->flags->persist === false) {
			$this->recordUnpersistedOutcome(prepared: $preparedObject, stored: $oldObjectData);
			return $preparedObject;
		}

		return $this->persistUpdate(call: $call, prepared: $preparedObject, oldObject: $oldObject);
	}//end handleObjectUpdate()

	/**
	 * Decide the slug of an updated object once, here: a stored one is frozen.
	 *
	 * The update in updateObject() does not decide it again; `@self` is gone from the data there (#4037).
	 *
	 * @param ObjectSaveCall $call     The save call, for the sent data and schema.
	 * @param ObjectEntity   $prepared The prepared object.
	 * @param ObjectEntity   $stored   The snapshot of the stored object.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function decideUpdateSlug(ObjectSaveCall $call, ObjectEntity $prepared, ObjectEntity $stored): void {
		$sent = new ObjectPayload(data: $call->data, selfData: $call->selfData);
		$this->decideSlug(
			request: new SlugRequest(entity: $prepared, schema: $call->schema, clientSlug: $sent->clientSlug()),
			stored: $stored->getSlug()
		);
	}//end decideUpdateSlug()

	/**
	 * The prepared object after its retention classification, when retention is available.
	 *
	 * A record that changes its own selectielijst category (DECISIONS row 48)
	 * is refused when that category has no row, re-derived while it is still
	 * active, and refused once it has been nominated.
	 *
	 * @param ObjectSaveCall       $call         The save call, for the schema.
	 * @param ObjectEntity         $prepared     The prepared object.
	 * @param array<string, mixed> $previousData The stored object's data.
	 *
	 * @return ObjectEntity The classified object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function classifiedForRetention(ObjectSaveCall $call, ObjectEntity $prepared, array $previousData): ObjectEntity {
		$retentionService = $this->resolveRetentionService();
		if ($retentionService === null) {
			return $prepared;
		}

		return $retentionService->applyClassification(
			update: new RecordUpdate(object: $prepared, schema: $call->schema, previousData: $previousData)
		);
	}//end classifiedForRetention()

	/**
	 * Write the prepared update, settle orphans and record the save outcome.
	 *
	 * The outcome is recorded AFTER the write, so a cascade descendant saved inside
	 * updateObject() cannot leave its outcome behind as this frame's answer. The
	 * strict array comparison errs toward `updated` (a reordered property reads as
	 * a change), never toward `unchanged`, the bucket a caller acts on by skipping work.
	 *
	 * @param ObjectSaveCall $call      The save call: register, schema, data and flags.
	 * @param ObjectEntity   $prepared  The prepared object.
	 * @param ObjectEntity   $oldObject The snapshot of the stored object.
	 *
	 * @return ObjectEntity The updated object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function persistUpdate(ObjectSaveCall $call, ObjectEntity $prepared, ObjectEntity $oldObject): ObjectEntity {
		$updatedObject = $this->updateObject(
			update: new StoredObjectUpdate(register: $call->register, schema: $call->schema, data: $call->data, existingObject: $prepared),
			options: new ObjectUpdateOptions(silent: $call->flags->silent, oldObject: $oldObject)
		);
		$this->settleOrphans(parent: (string)$prepared->getUuid());
		$this->verdict()->outcome = self::updateOutcome(updated: $updatedObject, old: $oldObject);

		return $updatedObject;
	}//end persistUpdate()

	/**
	 * A copy of an object whose data array is copied too, so later changes
	 * to the original cannot reach it through a shared reference.
	 *
	 * @param ObjectEntity $object The object as stored.
	 *
	 * @return ObjectEntity The snapshot.
	 */
	private static function snapshotOf(ObjectEntity $object): ObjectEntity {
		$data = $object->getObject();
		$snapshot = clone $object;
		$snapshot->setObject($data);

		return $snapshot;
	}//end snapshotOf()

	/**
	 * Record the outcome of an update that was not persisted.
	 *
	 * Nothing reached storage, so for a batching caller the row changed
	 * nothing; a preview compares the prepared data with what is stored.
	 *
	 * @param ObjectEntity         $prepared The prepared object.
	 * @param array<string, mixed> $stored   The stored data before the update.
	 *
	 * @return void
	 */
	private function recordUnpersistedOutcome(ObjectEntity $prepared, array $stored): void {
		$this->verdict()->outcome = 'unchanged';
		if ($this->verdict()->previewing === true) {
			$this->verdict()->outcome = self::previewUpdateOutcome(prepared: $prepared->getObject(), stored: $stored);
		}
	}//end recordUnpersistedOutcome()

	/**
	 * Refuse to modify a destroyed or transferred object.
	 *
	 * Both vocabularies are known: GAP A4 moved the stored spelling to English
	 * and stored data is not migrated, so already-destroyed records in an
	 * existing install still carry the Dutch value.
	 *
	 * @param ObjectEntity $existingObject The stored object.
	 *
	 * @return void
	 *
	 * @throws Exception With code 409 when the archival status forbids changes.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function refuseArchivedUpdate(ObjectEntity $existingObject): void {
		$archStatus = ($existingObject->getRetention() ?? [])['archiefstatus'] ?? null;
		$immutableMap = [
			'vernietigd' => 'OBJECT_DESTROYED',
			'destroyed' => 'OBJECT_DESTROYED',
			'overgebracht' => 'OBJECT_TRANSFERRED',
			'transferred' => 'OBJECT_TRANSFERRED',
		];

		if ($archStatus !== null && isset($immutableMap[$archStatus]) === true) {
			throw new Exception(
				'Cannot modify object: archival status is ' . $archStatus . ' (error: ' . $immutableMap[$archStatus] . ')',
				409
			);
		}
	}//end refuseArchivedUpdate()

	/**
	 * Record the soft-uniqueness warnings of an update, excluding the object itself from its matches.
	 *
	 * SOFT UNIQUENESS, the update half: a create-only check would let every
	 * duplicate in through an edit. Re-saving a record that already holds the
	 * value stays silent.
	 *
	 * @param ObjectSaveCall $call           The save call.
	 * @param ObjectEntity   $existingObject The stored object.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function recordUpdateUniqueHints(ObjectSaveCall $call, ObjectEntity $existingObject): void {
		$uniqueHints = $this->resolveUniqueHintChecker();
		if ($uniqueHints === null) {
			return;
		}

		$uniqueHints->check(
			configuration: ($call->schema->getConfiguration() ?? []),
			candidate: new UniqueHintCandidate(
				scope: new UniqueHintScope(register: $call->register->getId(), schema: $call->schema->getId()),
				data: $call->data,
				selfUuid: ((string)$existingObject->getUuid())
			)
		);
	}//end recordUpdateUniqueHints()

	/**
	 * Prepare the stored object with the update, after dropping orphans a previous pass queued for it.
	 *
	 * @param ObjectSaveCall $call           The save call.
	 * @param ObjectEntity   $existingObject The stored object.
	 *
	 * @return ObjectEntity The prepared object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function prepareUpdatedObject(ObjectSaveCall $call, ObjectEntity $existingObject): ObjectEntity {
		unset($this->cascade()->pendingOrphans[(string)$existingObject->getUuid()]);

		return $this->prepareObjectForUpdate(
			preparation: new UpdatePreparation(
				existingObject: $existingObject,
				schema: $call->schema,
				payload: new ObjectPayload(data: $call->data, selfData: $call->selfData),
				currentUser: $call->flags->currentUser
			)
		);
	}//end prepareUpdatedObject()

	/**
	 * The verdict of a persisted update.
	 *
	 * @param ObjectEntity $updated The object after the write.
	 * @param ObjectEntity $old     The object before the write.
	 *
	 * @return string `unchanged` or `updated`.
	 */
	private static function updateOutcome(ObjectEntity $updated, ObjectEntity $old): string {
		return self::previewUpdateOutcome(prepared: $updated->getObject(), stored: $old->getObject());
	}//end updateOutcome()

	/**
	 * The verdict of an update from the data it would store and the data stored now.
	 *
	 * Strict, like the persisted verdict: anything that is not identical,
	 * including a reordered property, is `updated`, never `unchanged`.
	 *
	 * @param array<string, mixed>|null $prepared The data the update stores, or would store.
	 * @param array<string, mixed>|null $stored   The data stored before it.
	 *
	 * @return string `unchanged` or `updated`.
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	private static function previewUpdateOutcome(?array $prepared, ?array $stored): string {
		if ($prepared === $stored) {
			return 'unchanged';
		}

		return 'updated';
	}//end previewUpdateOutcome()

	/**
	 * Handle creation of new object.
	 *
	 * @param ObjectSaveCall $call The save call: register, schema, data, `@self` data and flags.
	 *
	 * @return ObjectEntity Created object
	 *
	 * @throws Exception If file processing fails
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	private function handleObjectCreation(ObjectSaveCall $call): ObjectEntity {
		$preparedObject = $this->prepareNewObject(call: $call);

		// If not persisting, return the prepared object. A dry run says what the write would have been.
		if ($call->flags->persist === false) {
			return $this->unsavedCreation(preparedObject: $preparedObject);
		}

		// Save the object to database FIRST (so it gets an ID).
		$savedEntity = $this->insertCreated(call: $call, preparedObject: $preparedObject);

		// Capture the MAPPER's verdict for this row NOW: file-property processing
		// and inverse-relation maintenance below write OTHER objects, after which
		// getLastWriteAction() answers about one of those rows. The mapper is the
		// authority, not this method's name: a concurrent writer can land the row
		// between the service lookup and the insert, and the mapper then took its
		// UPDATE branch on what this path calls a create (#2212/#2217).
		$mapperWriteAction = $this->unifiedObjectMapper->getLastWriteAction();

		$savedEntity = $this->recordCreated(call: $call, savedEntity: $savedEntity);

		$this->updateInverseRelationsOfCreated(call: $call, savedEntity: $savedEntity);

		// Published last, from the verdict captured right after THIS row's insert,
		// so the cascade and inverse-relation saves above cannot be mistaken for it.
		$this->verdict()->outcome = 'created';
		if ($mapperWriteAction === 'update') {
			$this->verdict()->outcome = 'updated';
		}

		return $savedEntity;
	}//end handleObjectCreation()

	/**
	 * Store a created object's name and file properties, write its audit row, then announce it.
	 *
	 * The insert held the created event back (insertCreated): it is announced after the audit
	 * row, so a listener that saves this same object on create (an on-create flow step) cannot
	 * write its update row before the create row. A failure on the way still announces it.
	 *
	 * Called right after the insert, so the mapper's last write action is still this row's.
	 *
	 * @param ObjectSaveCall $call        The save call.
	 * @param ObjectEntity   $savedEntity The inserted object.
	 *
	 * @return ObjectEntity The object with its stored file properties.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	private function recordCreated(ObjectSaveCall $call, ObjectEntity $savedEntity): ObjectEntity {
		$inserted    = $savedEntity;
		$writeAction = $this->unifiedObjectMapper->getLastWriteAction();
		try {
			$this->cacheSavedName(savedEntity: $savedEntity);
			$savedEntity = $this->storeCreatedFileProperties(call: $call, savedEntity: $savedEntity);
			(new WritePhaseProbe())->mark('sv:FILEPROPS');
			$this->auditCreation(call: $call, savedEntity: $savedEntity, writeAction: $writeAction);
		} finally {
			$this->unifiedObjectMapper->announceDeferredInsert(inserted: $inserted);
		}

		return $savedEntity;
	}//end recordCreated()

	/**
	 * A create that is not persisted: the prepared object, and on a dry run the outcome it would have had.
	 *
	 * @param ObjectEntity $preparedObject The prepared, unsaved object.
	 *
	 * @return ObjectEntity The same object.
	 */
	private function unsavedCreation(ObjectEntity $preparedObject): ObjectEntity {
		if ($this->verdict()->previewing === true) {
			$this->verdict()->outcome = 'created';
		}

		return $preparedObject;
	}//end unsavedCreation()

	/**
	 * Insert a prepared new object.
	 *
	 * @param ObjectSaveCall $call           The save call.
	 * @param ObjectEntity   $preparedObject The prepared object.
	 *
	 * @return ObjectEntity The inserted object, with its id.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	private function insertCreated(ObjectSaveCall $call, ObjectEntity $preparedObject): ObjectEntity {
		(new WritePhaseProbe())->mark('sv:pre-insert');
		$this->unifiedObjectMapper->deferNextInsertAnnouncement();
		$savedEntity = $this->unifiedObjectMapper->insert(
			entity: $preparedObject,
			register: $call->register,
			schema: $call->schema,
			failIfExists: $call->flags->failIfExists
		);
		(new WritePhaseProbe())->mark('sv:INSERT');

		return $savedEntity;
	}//end insertCreated()

	/**
	 * Maintain the bidirectional relations of a created object.
	 *
	 * Skipped in silent mode (cascaded sub-objects): the parent handles the
	 * relationship, and cascadeSingleObject already set the inversedBy property
	 * before saving.
	 *
	 * @param ObjectSaveCall $call        The save call.
	 * @param ObjectEntity   $savedEntity The created object.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	private function updateInverseRelationsOfCreated(ObjectSaveCall $call, ObjectEntity $savedEntity): void {
		if ($call->flags->silent === true) {
			return;
		}

		$this->inverseRelations()->update(saved: $savedEntity, write: new InverseRelationWrite(register: $call->register, schema: $call->schema));
		(new WritePhaseProbe())->mark('sv:INVERSE-RELATIONS');
	}//end updateInverseRelationsOfCreated()

	/**
	 * A new object entity for a create, prepared and with its archival metadata, not yet persisted.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return ObjectEntity The prepared object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function prepareNewObject(ObjectSaveCall $call): ObjectEntity {
		// Prepare the object for creation (WITHOUT file processing yet).
		$preparedObject = $this->prepareObjectForCreation(
			objectEntity: $this->newObjectEntity(call: $call),
			creation: new ObjectCreation(schema: $call->schema, payload: new ObjectPayload(data: $call->data, selfData: $call->selfData), flags: $call->flags)
		);

		return $this->applyArchivalOnCreate(schema: $call->schema, preparedObject: $preparedObject);
	}//end prepareNewObject()

	/**
	 * A new, empty object entity in the call's register and schema, stamped now.
	 *
	 * @param ObjectSaveCall $call The save call.
	 *
	 * @return ObjectEntity The entity, with the call's uuid when it names one.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function newObjectEntity(ObjectSaveCall $call): ObjectEntity {
		$objectEntity = new ObjectEntity();
		$objectEntity->setRegister((string)$call->registerId);
		$objectEntity->setSchema((string)$call->schemaId);
		$objectEntity->setCreated(new DateTime());
		$objectEntity->setUpdated(new DateTime());
		$this->records->userActivity?->stamp(object: $objectEntity);

		if ($call->uuid !== null) {
			$objectEntity->setUuid($call->uuid);
		}

		return $objectEntity;
	}//end newObjectEntity()

	/**
	 * Apply the schema's archival metadata to a new object, when retention is available.
	 *
	 * A per-object selectielijst category that names no row is the caller's
	 * error and is refused; any other failure to apply metadata is logged.
	 *
	 * @param Schema       $schema         The object's schema.
	 * @param ObjectEntity $preparedObject The prepared object.
	 *
	 * @return ObjectEntity The object with its archival metadata.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyArchivalOnCreate(Schema $schema, ObjectEntity $preparedObject): ObjectEntity {
		$retentionService = $this->resolveRetentionService();
		if ($retentionService === null) {
			return $preparedObject;
		}

		$retentionService->guardClassificationOverride(schema: $schema, data: $preparedObject->getObject());

		return $this->archivalMetadataOrUnchanged(retentionService: $retentionService, schema: $schema, preparedObject: $preparedObject);
	}//end applyArchivalOnCreate()

	/**
	 * The object with its archival metadata, or unchanged (and logged) when applying it fails.
	 *
	 * @param RecordRetentionStampsInterface $retentionService The retention service.
	 * @param Schema                         $schema           The object's schema.
	 * @param ObjectEntity                   $preparedObject   The prepared object.
	 *
	 * @return ObjectEntity The object with its archival metadata, or the prepared object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function archivalMetadataOrUnchanged(
		RecordRetentionStampsInterface $retentionService,
		Schema $schema,
		ObjectEntity $preparedObject
	): ObjectEntity {
		try {
			return $retentionService->applyArchivalMetadata($preparedObject, $schema);
		} catch (\Throwable $e) {
			$this->logger->debug('[SaveObject] Skipping archival metadata: ' . $e->getMessage());
			return $preparedObject;
		}
	}//end archivalMetadataOrUnchanged()

	/**
	 * Put a saved object's name in the name cache, scoped to its organisation (SEC-CTRL-2).
	 *
	 * @param ObjectEntity $savedEntity The saved object.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cacheSavedName(ObjectEntity $savedEntity): void {
		$savedName = $savedEntity->getName();
		$savedUuid = $savedEntity->getUuid();
		if ($savedUuid !== null && $savedName !== null && trim($savedName) !== '') {
			$this->runtime->cacheHandler->setObjectName(
				identifier: $savedUuid,
				name: $savedName,
				organisation: $savedEntity->getOrganisation()
			);
		}
	}//end cacheSavedName()

	/**
	 * Write the audit trail of a create, unless silent or audit trails are off.
	 *
	 * The action comes from the mapper, not from this path's name: when the
	 * mapper took its UPDATE branch the entry is an update, never a second
	 * create (#2212/#2217). A genuine create keeps `old: null`.
	 *
	 * @param ObjectSaveCall $call        The save call.
	 * @param ObjectEntity   $savedEntity The saved object.
	 * @param string         $writeAction The mapper's verdict captured right after this row's insert,
	 *                                    before file properties wrote other rows.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
	 */
	private function auditCreation(ObjectSaveCall $call, ObjectEntity $savedEntity, string $writeAction): void {
		if ($this->writesAuditRow(silent: $call->flags->silent) === false) {
			return;
		}

		$action = null;
		if ($writeAction === 'update') {
			$action = 'update';
		}

		$this->noteClientCauseAttempt(call: $call, object: $savedEntity);
		$log = $this->records->auditTrailMapper->recordChange(change: new AuditedChange(old: null, new: $savedEntity, action: $action));

		$savedEntity->setLastLog($log->jsonSerialize());
		(new WritePhaseProbe())->mark('sv:AUDIT');
	}//end auditCreation()

	/**
	 * Prepares an object for creation by applying all necessary transformations.
	 *
	 * @param ObjectEntity   $objectEntity The object entity to prepare.
	 * @param ObjectCreation $creation     The schema of the object, the object data with its @self
	 *                                     metadata, and the save flags: the explicit acting user for
	 *                                     `@self.folder` access checks (forwarded to setSelfMetadata),
	 *                                     whether to stamp the system identity even when a session
	 *                                     exists, an explicit owner, such as a draft's scope value
	 *                                     (decision 195), and a trusted organisation.
	 *
	 * @return ObjectEntity The prepared object entity.
	 *
	 * @throws Exception If there is an error during preparation.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex preparation with multiple transformations
	 * @SuppressWarnings(PHPMD.NPathComplexity)       Multiple optional configuration paths
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Comprehensive preparation requires extended logic
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeRun is a stateless helper over its arguments; there is nothing to inject.
	 * ReferencePropertyRun is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function prepareObjectForCreation(ObjectEntity $objectEntity, ObjectCreation $creation): ObjectEntity {
		$this->stampNewObjectSelf(objectEntity: $objectEntity, creation: $creation);
		$preparedData = $this->fillNewObjectData(objectEntity: $objectEntity, creation: $creation);
		$this->linkNewObject(objectEntity: $objectEntity, schema: $creation->schema);
		$this->attributeNewObject(objectEntity: $objectEntity, creation: $creation);
		$objectEntity->setRelations($this->preparedDataRelations(data: $preparedData, schema: $creation->schema));

		return $objectEntity;
	}//end prepareObjectForCreation()

	/**
	 * Set a new object's `@self` metadata, requested expiry, first version and identity.
	 *
	 * An opted-in schema stores `@self.expires` (expired-object-sweep); this save
	 * already runs behind the update check. The version sequence starts here.
	 * Nothing wrote it before, so on the magic tables (which carry no column
	 * default) every object read back a NULL version, and on the legacy table
	 * every object read back the same `0.0.1` forever. See ObjectVersionHandler.
	 *
	 * @param ObjectEntity   $objectEntity The new object.
	 * @param ObjectCreation $creation     The creation: schema, payload and flags.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function stampNewObjectSelf(ObjectEntity $objectEntity, ObjectCreation $creation): void {
		$selfData = $creation->payload->selfData;
		$this->setSelfMetadata(objectEntity: $objectEntity, submission: new SelfSubmission(selfData: $selfData, actingUser: $creation->flags->currentUser));
		$this->handlers->values->expiry?->stampRequestedExpiry(schema: $creation->schema, object: $objectEntity, selfData: $selfData);
		$this->writing->versions->stampInitialVersion(entity: $objectEntity);
		$this->stampNewIdentity(objectEntity: $objectEntity);
	}//end stampNewObjectSelf()

	/**
	 * Prepare a new object's data, check its references, set it and decide the name and slug.
	 *
	 * References are validated for properties with `validateReference: true`. The
	 * name and description are hydrated from the schema configuration, and the slug
	 * is decided after that, with the uuid known (#4037).
	 *
	 * @param ObjectEntity   $objectEntity The new object.
	 * @param ObjectCreation $creation     The creation: schema, payload and flags.
	 *
	 * @return array The prepared data.
	 *
	 * @throws Exception If there is an error during preparation.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeRun and ReferencePropertyRun are stateless helpers over their arguments; there is nothing to inject.
	 */
	private function fillNewObjectData(ObjectEntity $objectEntity, ObjectCreation $creation): array {
		$schema = $creation->schema;
		$preparedData = $this->prepareCascadeData(run: CascadeRun::forObject(parent: $objectEntity, data: $creation->payload->data), schema: $schema);
		$this->validateReferences(schema: $schema, run: ReferencePropertyRun::forSave(data: $preparedData, register: $objectEntity->getRegister()));
		$objectEntity->setObject($preparedData);
		$this->hydrateNewObjectMetadata(objectEntity: $objectEntity, schema: $schema);
		$this->decideSlug(
			request: new SlugRequest(entity: $objectEntity, schema: $schema, clientSlug: $creation->payload->clientSlug()),
			stored: null
		);

		return $preparedData;
	}//end fillNewObjectData()

	/**
	 * Fill a new object's linked entity columns and TMLO defaults.
	 *
	 * Nc* property references populate the linked entity metadata columns, and the
	 * TMLO archival defaults apply when the register has TMLO enabled.
	 *
	 * @param ObjectEntity $objectEntity The new object.
	 * @param Schema       $schema       The schema of the object.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function linkNewObject(ObjectEntity $objectEntity, Schema $schema): void {
		$this->handlers->properties->linkedEntityHandler->extractAndPopulate($objectEntity, $schema);
		$this->populateTmloDefaults(objectEntity: $objectEntity, schema: $schema);
	}//end linkNewObject()

	/**
	 * Give a new object its owner and its organisation.
	 *
	 * @param ObjectEntity   $objectEntity The new object.
	 * @param ObjectCreation $creation     The schema, the payload with its @self metadata and the save flags.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function attributeNewObject(ObjectEntity $objectEntity, ObjectCreation $creation): void {
		// Set owner from the active user session, or fall back to the system
		// identifier when no session is active. See applyOwnerAttribution()
		// for the system-context contract (openregister#1617).
		$this->applyOwnerAttribution(objectEntity: $objectEntity, flags: $creation->flags);

		// Take the organisation from the property the schema names, when it names
		// one (object-organisation-from-a-property). Before the fallback below on
		// purpose: for such a schema the property IS the organisation, and falling
		// back to the caller's active one is the disagreement the annotation removes.
		$this->organisationFromProperty()->apply(object: $objectEntity, schema: $creation->schema, selfData: $creation->payload->selfData);

		// Set organisation from active organisation if not already set.
		// setSelfMetadata() (called above) only accepted a client-supplied @self.organisation
		// value when the caller was admin or a verified member of that organisation (SB1 fix).
		// If setOrganisation() was NOT called there (non-member caller, or no @self.organisation
		// provided at all), stamp the caller's active organisation here as the authoritative value.
		// An organisation from trusted server code (SaveActor::$organisation) wins over all of it.
		$this->applyNewObjectOrganisation(objectEntity: $objectEntity, trusted: $creation->flags->organisation);
	}//end attributeNewObject()

	/**
	 * Give a new object its uuid (unless the caller set one) and its URI.
	 *
	 * @param ObjectEntity $objectEntity The new object.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RouteUrlTemplate is a stateless helper over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
	 */
	private function stampNewIdentity(ObjectEntity $objectEntity): void {
		// Set UUID if provided, otherwise generate a new one.
		if ($objectEntity->getUuid() === null) {
			$objectEntity->setUuid(Uuid::v4()->toRfc4122());
		}

		$objectEntity->setUri($this->identityUri(objectEntity: $objectEntity));
	}//end stampNewIdentity()

	/**
	 * The absolute URI of an object, from its register, schema and uuid.
	 *
	 * A new uuid misses the router's URL cache, which would load the whole
	 * route table for it on every create: it is built from a cached template.
	 *
	 * @param ObjectEntity $objectEntity The object, with its uuid set.
	 *
	 * @return string The absolute URI.
	 */
	private function identityUri(ObjectEntity $objectEntity): string {
		return $this->urlGenerator->getAbsoluteURL(
			RouteUrlTemplate::link(
				urls: $this->urlGenerator,
				route: self::URL_PATH_IDENTIFIER,
				params: [
					'register' => $objectEntity->getRegister(),
					'schema' => $objectEntity->getSchema(),
					'id' => $objectEntity->getUuid(),
				]
			)
		);
	}//end identityUri()

	/**
	 * Hydrate a new object's name and description from the schema, a failure raised as a mismatch.
	 *
	 * @param ObjectEntity $objectEntity The new object, its data set.
	 * @param Schema       $schema       The object's schema.
	 *
	 * @return void
	 *
	 * @throws Exception When hydration fails.
	 */
	private function hydrateNewObjectMetadata(ObjectEntity $objectEntity, Schema $schema): void {
		try {
			$this->hydrateObjectMetadata(entity: $objectEntity, schema: $schema);
		} catch (Exception $e) {
			// CRITICAL FIX: Hydration failures indicate schema/data mismatch - don't suppress!
			$mismatchHint = 'This indicates a mismatch between object data and schema configuration.';
			throw new Exception('Object metadata hydration failed: ' . $e->getMessage() . '. ' . $mismatchHint, 0, $e);
		}//end try
	}//end hydrateNewObjectMetadata()

	/**
	 * Stamp the organisation of a new object.
	 *
	 * An organisation from trusted server code wins: a federation share pins
	 * the share's organisation, and its token request has no user, so
	 * setSelfMetadata() rightly drops a `@self.organisation` it cannot verify.
	 * Otherwise an organisation already set (an accepted `@self.organisation`
	 * or the schema's organisation property) stays, and an object with none
	 * gets the caller's active (or the default) organisation.
	 *
	 * @param ObjectEntity $objectEntity The new object.
	 * @param string|null  $trusted      The organisation from trusted server code, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function applyNewObjectOrganisation(ObjectEntity $objectEntity, ?string $trusted): void {
		if ((string) $trusted !== '') {
			$objectEntity->setOrganisation($trusted);
			return;
		}

		if ((string) $objectEntity->getOrganisation() === '') {
			$objectEntity->setOrganisation($this->tenancy->organisationService->getOrganisationForNewEntity());
		}
	}//end applyNewObjectOrganisation()

	/**
	 * Attribute owner on a freshly created object entity.
	 *
	 * When an `IUserSession` user is active, owner is set to the user's UID
	 * (legacy behaviour, unchanged for logged-in writes).
	 *
	 * When no user session is active — cron jobs, background workers, internal
	 * service calls like openconnector's `CallService::call()` — owner is set
	 * to the configured system identifier instead of being left empty.
	 * Rows persisted with empty `_owner` are invisible to the REST list path's
	 * RBAC filter even for admins, which is the bug fixed by openregister#1617.
	 *
	 * A pre-existing non-empty `_owner` value (e.g. set explicitly by the
	 * caller via @self metadata) is honoured and not overwritten by the
	 * system-context fallback.
	 *
	 * `$_unowned` is the ONE way to opt out, and it is a service-level argument
	 * that no REST caller can reach — the controllers never forward it, so a
	 * request cannot ask to be anonymised.
	 *
	 * WHY IT EXISTS. An application can accept a genuinely anonymous submission
	 * — a citizen reporting a pothole on a public portal, with no account and
	 * no ownership — and until now the row was still stamped with whatever
	 * Nextcloud user happened to hold a session in that browser. Measured on a
	 * portaliq portal: the same anonymous form stored `_owner = __system__` when
	 * posted by `curl` and `_owner = admin` when posted from a browser holding
	 * an admin cookie, while the page it was submitted from told the visitor the
	 * submission was "niet aan een account gekoppeld". A caller could not fix it
	 * from its side, because this method overrides a caller-set owner whenever
	 * there is a session.
	 *
	 * EXPLICITLY OWNED. `$_owner` is the other service-level argument: a caller
	 * that asserted who owns a new object, such as a portal subject's draft
	 * owned by `portal:<subjectRef>` (decision 195, see DraftOwner), names
	 * it here. No controller forwards it either.
	 *
	 * @param ObjectEntity    $objectEntity Entity being prepared for creation.
	 * @param ObjectSaveFlags $flags        Its `unowned` stamps the system identity even when a session exists;
	 *                                      its `owner` is an explicit owner that wins over the session and the
	 *                                      system identity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	private function applyOwnerAttribution(ObjectEntity $objectEntity, ObjectSaveFlags $flags = new ObjectSaveFlags()): void {
		$owner = ($this->attributedOwner(_unowned: $flags->unowned, _owner: $flags->owner) ?? $this->ownerWithoutSession(objectEntity: $objectEntity));
		if ($owner !== null) {
			$objectEntity->setOwner($owner);
		}
	}//end applyOwnerAttribution()

	/**
	 * The owner a new object gets from the write itself: the explicit owner, the system identity, or the session user.
	 *
	 * @param bool        $_unowned Stamp the system identity even when a session exists.
	 * @param string|null $_owner   An explicit owner; wins over the session and the system identity.
	 *
	 * @return string|null The owner, or null when there is no session and nothing was asked for.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function attributedOwner(bool $_unowned, string|null $_owner): string|null {
		if ($_owner !== null && $_owner !== '') {
			return $_owner;
		}

		// DELIBERATELY UNOWNED. The system identifier rather than an empty
		// string: rows persisted with an empty `_owner` are invisible to the
		// REST list path's RBAC filter even for admins (openregister#1617), so
		// "no owner" has to mean the system, not nobody.
		if ($_unowned === true) {
			return $this->tenancy->organisationService->getSystemUserId();
		}

		return $this->userSession->getUser()?->getUID();
	}//end attributedOwner()

	/**
	 * The owner a new object gets when there is no session: the system identity, unless it already has one.
	 *
	 * @param ObjectEntity $objectEntity Entity being prepared for creation.
	 *
	 * @return string|null The system identity, or null to keep the owner it has.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function ownerWithoutSession(ObjectEntity $objectEntity): ?string {
		// No user session — only fall back to the system identifier when
		// owner is genuinely missing (empty or null). An explicit non-empty
		// owner (e.g. set by the caller) is preserved.
		$currentOwner = $objectEntity->getOwner();
		if ($currentOwner === null || $currentOwner === '') {
			return $this->tenancy->organisationService->getSystemUserId();
		}

		return null;
	}//end ownerWithoutSession()

	/**
	 * Prepares an object for update by applying all necessary transformations.
	 *
	 * Relations are set here once, from the prepared data; they are not updated
	 * again elsewhere, since a duplicate call would overwrite them after the
	 * write-back removes properties.
	 *
	 * @param UpdatePreparation $preparation The stored object, its schema, the updated data with its @self metadata,
	 *                                       and the explicit acting user for `@self.folder` access checks.
	 *
	 * @return ObjectEntity The prepared object entity.
	 *
	 * @throws Exception If there is an error during preparation.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function prepareObjectForUpdate(UpdatePreparation $preparation): ObjectEntity {
		$cleared = $this->propertyDefaults()->clearedRequired(schema: $preparation->schema, data: $preparation->payload->data);
		if ($cleared !== []) {
			throw new ValidationException(message: 'A required property cannot be cleared: '.implode(separator: ', ', array: $cleared));
		}

		$existingObject = $preparation->existingObject;
		$preparedData   = $this->preparedUpdateData(preparation: $preparation);
		$existingObject->setObject($preparedData);
		$this->applyUpdateMetadata(preparation: $preparation);
		$existingObject->setRelations($this->preparedDataRelations(data: $preparedData, schema: $preparation->schema));

		return $existingObject;
	}//end prepareObjectForUpdate()

	/**
	 * The update's data, cascaded, reference-checked, with omitted write-only values
	 * carried forward and absent schema properties filled with null.
	 *
	 * The stored record as property rules see it is taken before this request's
	 * `@self` is stamped onto the entity, and the pre-update data snapshot before
	 * prepareCascadeData runs (its preCacheParentName writes the incoming data back
	 * into the entity, so reading it afterwards would yield the new data and break
	 * the "skip validation when reference unchanged" check).
	 *
	 * Omitted write-only values are carried forward from the stored object
	 * (openregister#463): the read boundary strips writeOnly from every response,
	 * so a GET/edit/PUT round-trip re-sends a body without the secret it was never
	 * shown. This must run AFTER prepareCascadeData (where FieldEncryptionHandler
	 * encrypts; the stored value is ciphertext, restoring earlier would
	 * double-encrypt) and BEFORE the null-fill (after which an omitted secret is
	 * indistinguishable from one explicitly cleared). It is skipped when nothing
	 * was omitted, like the read path's schemaHasWriteOnlyRule() gate.
	 *
	 * PUT semantics: missing schema properties become null, because the magic
	 * mapper only issues SET clauses for properties present in the data.
	 *
	 * @param UpdatePreparation $preparation The stored object, its schema and the update payload.
	 *
	 * @return array<string, mixed> The prepared data.
	 *
	 * @throws Exception If cascading or reference validation fails.
	 */
	private function preparedUpdateData(UpdatePreparation $preparation): array {
		$storedRecord = $preparation->existingObject->getMatchEnvelope();
		$this->stampUpdateSelf(preparation: $preparation);
		$oldData          = $preparation->existingObject->getObject();
		$omittedWriteOnly = $this->omittedCarryForwardPaths(preparation: $preparation, storedRecord: $storedRecord);
		$preparedData     = $this->cascadeUpdateData(preparation: $preparation, oldData: $oldData);
		if (empty($omittedWriteOnly) === false) {
			$preparedData = $this->propertyRbacHandler->restoreWriteOnlyValues(
				prepared: $preparedData,
				omitted: new OmittedWriteOnly(stored: $oldData, paths: $omittedWriteOnly)
			);
		}

		return $this->fillMissingSchemaPropertiesWithNull(data: $preparedData, schemaId: $preparation->schema->getId());
	}//end preparedUpdateData()

	/**
	 * Cascade the update's data and validate its references, skipping references whose value did not change.
	 *
	 * @param UpdatePreparation    $preparation The stored object, its schema and the update payload.
	 * @param array<string, mixed> $oldData     The object's data before this update.
	 *
	 * @return array<string, mixed> The cascaded data.
	 *
	 * @throws Exception If cascading or reference validation fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CascadeRun is a stateless helper over its arguments; there is nothing to inject.
	 * ReferencePropertyRun is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function cascadeUpdateData(UpdatePreparation $preparation, array $oldData): array {
		$existingObject = $preparation->existingObject;
		$preparedData   = $this->prepareCascadeData(
			run: CascadeRun::forObject(parent: $existingObject, data: $preparation->payload->data),
			schema: $preparation->schema
		);

		$referenceRun          = ReferencePropertyRun::forSave(data: $preparedData, register: $existingObject->getRegister());
		$referenceRun->oldData = $oldData;
		$this->validateReferences(schema: $preparation->schema, run: $referenceRun);

		return $preparedData;
	}//end cascadeUpdateData()

	/**
	 * Hydrate name and description, apply the property-named organisation, link Nc* entities and validate TMLO.
	 *
	 * The organisation rule is the same as on create: the property the schema
	 * names decides, so an update that moves the property moves the object's rights.
	 *
	 * @param UpdatePreparation $preparation The stored object (with its prepared data set), its schema and `@self` data.
	 *
	 * @return void
	 *
	 * @throws Exception If TMLO validation fails.
	 */
	private function applyUpdateMetadata(UpdatePreparation $preparation): void {
		$existingObject = $preparation->existingObject;
		$schema         = $preparation->schema;
		$selfData       = $preparation->payload->selfData;

		$this->hydrateObjectMetadata(entity: $existingObject, schema: $schema);
		$this->organisationFromProperty()->apply(object: $existingObject, schema: $schema, selfData: $selfData);
		$this->handlers->properties->linkedEntityHandler->extractAndPopulate($existingObject, $schema);
		$this->validateTmloOnUpdate(existingObject: $existingObject, selfData: $selfData);
	}//end applyUpdateMetadata()

	/**
	 * Stamp this request's `@self` metadata, the requested expiry and the advanced version onto the stored object.
	 *
	 * @param UpdatePreparation $preparation The stored object, its schema, the `@self` data and the acting user.
	 *
	 * @return void
	 */
	private function stampUpdateSelf(UpdatePreparation $preparation): void {
		// Set @self metadata properties.
		$existingObject = $preparation->existingObject;
		$selfData       = $preparation->payload->selfData;

		$this->setSelfMetadata(objectEntity: $existingObject, submission: new SelfSubmission(selfData: $selfData, actingUser: $preparation->currentUser));
		$this->handlers->values->expiry?->stampRequestedExpiry(schema: $preparation->schema, object: $existingObject, selfData: $selfData);

		// A save is a patch. Bumped here rather than after the write so the
		// value the audit trail copies onto its own `version` column is the
		// version this save produced, not the one it replaced. A higher
		// version the save carries (a re-imported seed object) is taken
		// instead, so the next import sees the seed as current.
		$carriedVersion = null;
		if (is_scalar($selfData['version'] ?? null) === true) {
			$carriedVersion = (string)$selfData['version'];
		}

		$this->writing->versions->advanceVersion(entity: $existingObject, carried: $carriedVersion);
	}//end stampUpdateSelf()

	/**
	 * The stored values an update carries forward because the payload omits them: write-only
	 * locations, and properties the writer may not read or may not update.
	 *
	 * @param UpdatePreparation    $preparation  The schema and the incoming data.
	 * @param array<string, mixed> $storedRecord The stored record as property rules see it.
	 *
	 * @return list<string> The omitted paths.
	 */
	private function omittedCarryForwardPaths(UpdatePreparation $preparation, array $storedRecord): array {
		// Detect which declared write-only locations this payload OMITS, so the stored
		// values can be carried forward below instead of being nulled (openregister#463).
		// This runs on the RAW $data on purpose: prepareCascadeData's setDefaultValues()
		// applies a property's `default` when the key is absent, which would materialize
		// an omitted key and hide the omission from this check.
		$omittedWriteOnly = $this->propertyRbacHandler->collectOmittedWriteOnlyPaths(
			schema: $preparation->schema,
			incoming: $preparation->payload->data
		);

		$omittedProtected = $this->omittedProtectedPaths(preparation: $preparation, storedRecord: $storedRecord);

		return array_values(array_unique(array_merge($omittedWriteOnly, $omittedProtected)));
	}//end omittedCarryForwardPaths()

	/**
	 * The properties an update omits that the writer may not read or may not update.
	 *
	 * A property the writer may not read was stripped from what they were
	 * shown, so omitting it is not a request to clear it (openregister#4170);
	 * one they may not update cannot be cleared by omission either, since that
	 * is the write the property rule refuses. Both are carried forward. The
	 * rules are asked of the stored record; the values come from $oldData.
	 *
	 * @param UpdatePreparation    $preparation  The schema and the incoming data.
	 * @param array<string, mixed> $storedRecord The stored record as property rules see it.
	 *
	 * @return array The omitted protected paths.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function omittedProtectedPaths(UpdatePreparation $preparation, array $storedRecord): array {
		return $this->propertyRbacHandler->collectOmittedProtectedProperties(
			update: new ProtectedCarryForward(
				schema: $preparation->schema,
				incoming: $preparation->payload->data,
				stored: $storedRecord
			)
		);
	}//end omittedProtectedPaths()

	/**
	 * The relations of an object's prepared data, a failure raised as a relation-processing error.
	 *
	 * @param array<string, mixed> $data   The prepared data.
	 * @param Schema               $schema The object's schema.
	 *
	 * @return array The relations.
	 *
	 * @throws Exception When relation processing fails.
	 */
	private function preparedDataRelations(array $data, Schema $schema): array {
		try {
			return $this->scanForRelations(data: $data, prefix: '', schema: $schema);
		} catch (Exception $e) {
			// CRITICAL FIX: Relation processing failures indicate serious data integrity issues!
			$hint = 'This indicates invalid relation data or schema configuration problems.';
			throw new Exception('Object relations processing failed: ' . $e->getMessage() . '. ' . $hint, 0, $e);
		}//end try
	}//end preparedDataRelations()

	/**
	 * Decide and set an entity's slug: frozen when it has one, otherwise unique in its register+schema (#4037).
	 *
	 * @param SlugRequest $request The entity (hydrated and with its uuid), its schema and the slug the client sent.
	 * @param string|null $stored  The slug stored before this save (null on create).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-object-slug-once-set-must-not-be-changed-by-a-later-save
	 */
	private function decideSlug(SlugRequest $request, ?string $stored): void {
		$this->slugHandler->applyOnSave(
			request: $request,
			originalSlug: $stored
		);
	}//end decideSlug()

	/**
	 * The slug handler this save pipeline uses, so the bulk path shares one instance.
	 *
	 * @return ObjectSlugHandler The handler.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	#[\Override]
	public function getSlugHandler(): ObjectSlugHandler {
		return $this->slugHandler;
	}//end getSlugHandler()

	/**
	 * Sets @self metadata properties on an object entity.
	 *
	 * @param ObjectEntity   $objectEntity The object entity to set metadata on.
	 * @param SelfSubmission $submission   The @self metadata and the explicit acting user for the `@self.folder`
	 *                                     access check (the session user when null).
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FolderBind is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function setSelfMetadata(ObjectEntity $objectEntity, SelfSubmission $submission): void {
		$selfData = $submission->selfData;
		$this->applyClientSelfData(objectEntity: $objectEntity, selfData: $selfData);
		$this->bindSelfFolder(objectEntity: $objectEntity, bind: FolderBind::fromSelfData(selfData: $selfData, actingUser: $submission->actingUser));
		self::applySelfGeo(objectEntity: $objectEntity, selfData: $selfData);
		// SECURITY (wave-11 WF1): TMLO fields (@self.tmlo) must NOT be accepted verbatim
		// from client input on CREATE.  The destruction pipeline keys off archiefstatus;
		// a client-submitted {"archiefstatus":"vernietigd"} would mark an object as
		// destruction-eligible bypassing the validated state machine.  populateTmloDefaults()
		// (called after this method) will apply the correct system defaults including
		// resetting archiefstatus to 'actief' for new objects, overriding any client value.
		// On UPDATE, validateTmloOnUpdate() enforces the allowed transition matrix.
		// Therefore: strip @self.tmlo entirely here; let populateTmloDefaults() own it.
		// (No setTmlo() call — the field is intentionally omitted).
	}//end setSelfMetadata()

	/**
	 * Applies the client-writable @self fields that need no folder: owner refusal, status and organisation.
	 *
	 * The slug is not set here any more: ObjectSlugHandler::applyOnSave()
	 * decides it after hydration, so the freeze and uniqueness rules see
	 * the client slug and the stored one together (#4037).
	 *
	 * SECURITY (wave-7 CRITICAL C2): owner must NOT be set from the client-supplied
	 * `@self` input. The sole authoritative setter is applyOwnerAttribution() which
	 * stamps the session user's UID (or the configured system identifier for
	 * background jobs) AFTER this method returns. Accepting an owner value here
	 * would allow any caller to forge object ownership:
	 * - For authenticated REST requests applyOwnerAttribution() would override it,
	 * but the defence-in-depth is still worthwhile.
	 * - For background / system contexts (no IUserSession user) applyOwnerAttribution
	 * only fills in owner when it is empty, so a client-supplied value would
	 * persist — that is the actual attack vector closed by this change.
	 *
	 * SILENTLY DROPPING IT IS NOT ENOUGH. A write that asks for an owner it
	 * may not have was accepted with a 2xx and a different owner stored, so
	 * the caller was told its request succeeded when the one thing it asked
	 * for did not happen. It is now REFUSED, and the refusal names the
	 * endpoint that does change an owner. See refuseOwnerClaim().
	 *
	 * Decision 180: `@self.status`. A client may create an object as a
	 * draft and keep it one; it may not turn a saved object into a draft,
	 * and only the form submit (after full validation) may leave draft.
	 *
	 * @param ObjectEntity $objectEntity The object entity to set metadata on.
	 * @param array        $selfData     The @self metadata.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When @self names an owner the caller may not set.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyClientSelfData(ObjectEntity $objectEntity, array $selfData): void {
		$this->refuseOwnerClaim(objectEntity: $objectEntity, selfData: $selfData);
		$objectEntity->setStatus((new DraftStatusPolicy())->resolveStatus(entity: $objectEntity, selfData: $selfData));
		$this->applyClientOrganisation(objectEntity: $objectEntity, selfData: $selfData);
	}//end applyClientSelfData()

	/**
	 * Applies `@self.organisation` when the caller is an admin or a member of that organisation.
	 *
	 * SECURITY (wave-11 SB1 / wave-12 Fix 3): organisation must only be accepted from
	 * `@self` when the caller is an admin or has verified membership in that organisation.
	 * Blindly applying a client-supplied organisation UUID allows any authenticated
	 * user to plant data inside another tenant's view (cross-tenant data injection).
	 *
	 * Wave-12 closed SB1 with an admin-ONLY gate; this lineage later widened the
	 * allow-list to admins OR verified members of the requested organisation. That
	 * widening does not reopen SB1: hasAccessToOrganisation() verifies the caller
	 * actually belongs to the target organisation, so a caller can still never plant
	 * data in a tenant they are not a member of — which is the vector SB1 describes.
	 * The admin arm delegates to wave-12's callerIsAdmin() helper, which is the same
	 * session-user + IGroupManager check this lineage had inlined, additionally
	 * hardened against IGroupManager throwing.
	 *
	 * Non-member callers silently fall through; prepareObjectForCreation() will
	 * stamp the caller's active organisation via getOrganisationForNewEntity().
	 *
	 * @param ObjectEntity $objectEntity The object entity to set the organisation on.
	 * @param array        $selfData     The @self metadata.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyClientOrganisation(ObjectEntity $objectEntity, array $selfData): void {
		if (empty($selfData['organisation']) === true) {
			return;
		}

		if ($this->callerIsAdmin() === true
			|| $this->tenancy->organisationService->hasAccessToOrganisation($selfData['organisation']) === true
		) {
			$objectEntity->setOrganisation($selfData['organisation']);
		}
	}//end applyClientOrganisation()

	/**
	 * Binds the folder @self asks for, after the access check when it names a folder id.
	 *
	 * @param ObjectEntity    $objectEntity The object entity to set the folder on.
	 * @param FolderBind|null $bind         The requested bind, or null when @self names no folder.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function bindSelfFolder(ObjectEntity $objectEntity, FolderBind|null $bind): void {
		// Without this a user-supplied @self.folder would be dropped silently,
		// bypassing the self-folder access control.
		if ($bind === null) {
			return;
		}

		$objectEntity->setFolder($this->checkedFolderValue(objectEntity: $objectEntity, bind: $bind));
	}//end bindSelfFolder()

	/**
	 * The folder value to store: a new numeric folder id after the acting user's access check, as its canonical
	 * integer string; anything else as given.
	 *
	 * Only a bare positive integer (`ctype_digit`, so "42.5", "4e2" or "+42" cannot be truncated to another node) is
	 * checked. A value equal to the stored folder is not a bind: OpenRegister wrote it and ensureObjectFolder()
	 * re-validates it as a managed folder, which sits in nobody's own mount. The acting user is passed on so this
	 * check and the lazy-init check in createObjectFolderById use the same identity.
	 *
	 * @param ObjectEntity $objectEntity The object entity the folder is bound to.
	 * @param FolderBind   $bind         The requested bind.
	 *
	 * @return string The folder value to store.
	 *
	 * @throws \OCA\OpenRegister\Exception\FolderAccessDeniedException When the acting user cannot read the folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function checkedFolderValue(ObjectEntity $objectEntity, FolderBind $bind): string {
		$folderValue  = $bind->folder;
		$storedFolder = (string)($objectEntity->getFolder() ?? '');
		if (ctype_digit($folderValue) === false || ($storedFolder !== '' && $storedFolder === $folderValue)) {
			return $folderValue;
		}

		$this->folderManagementHandler->assertFolderIsAccessible(
			check: new FolderAccessCheck(folderId: $folderValue, currentUser: $bind->actingUser, objectEntity: $objectEntity)
		);

		return (string)(int)$folderValue;
	}//end checkedFolderValue()

	/**
	 * Applies @self.geo, the object's geographical metadata.
	 *
	 * @param ObjectEntity $objectEntity The object entity to set the geo on.
	 * @param array        $selfData     The @self metadata.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function applySelfGeo(ObjectEntity $objectEntity, array $selfData): void {
		// Propagate @self.geo — the object's geographical metadata (a GeoJSON-ish
		// array rendered/edited by map widgets, e.g. CnObjectGeoWidget). Unlike
		// organisation/tmlo this is plain descriptive data driving no security or
		// lifecycle decisions, so it is client-writable. An explicit null clears it.
		if (array_key_exists('geo', $selfData) === true) {
			$geoValue = $selfData['geo'];
			if ($geoValue === null || is_array($geoValue) === true) {
				$objectEntity->setGeo($geoValue);
			}
		}
	}//end applySelfGeo()

	/**
	 * Refuse a write that asks for an owner the acting user may not take.
	 *
	 * OWNERSHIP IS DERIVED FROM THE AUTHENTICATED ACTOR, NEVER CLAIMED BY A
	 * CALLER. A caller that can set the owner can grant itself edit rights on
	 * somebody else's record, because the owner is admitted unconditionally by
	 * every enforcement path. So an ordinary save cannot move the owner, and a
	 * save that tries is refused rather than quietly accepted: the previous
	 * behaviour answered 2xx while storing a different owner, which reads as
	 * success and is not.
	 *
	 * WHAT IS ALLOWED THROUGH, and why each one has to be:
	 *
	 *  - A value equal to the ACTING USER. Nothing moves, so there is nothing to
	 *    refuse.
	 *  - A value equal to the STORED owner. Every read emits `@self.owner`, so the
	 *    ordinary GET-edit-PUT round trip sends it straight back; refusing that
	 *    would break every consuming app for asking for no change at all.
	 *  - A NON-STRING value. A read can render the owner as an expanded user
	 *    object, and sending that back is the same echo as above.
	 *  - ANY value when there is no session user. A background job, an import or a
	 *    migration has no acting user to derive an owner from, and the owner it
	 *    carries is the one being restored. This path is unauthenticated by
	 *    construction and is not reachable from a request.
	 *
	 * @param ObjectEntity $objectEntity The entity being written; its stored owner on an update, empty on a create.
	 * @param array $selfData The caller's `@self` block.
	 *
	 * @throws NotAuthorizedException When the write asks for a different owner.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	private function refuseOwnerClaim(ObjectEntity $objectEntity, array $selfData): void {
		$requested = self::requestedOwner(selfData: $selfData);
		if ($requested === null || $this->mayNameOwner(objectEntity: $objectEntity, requested: $requested) === true) {
			return;
		}

		throw new NotAuthorizedException(
			message: 'An owner cannot be set through a save. Use the ownership endpoint to hand a record over.'
		);
	}//end refuseOwnerClaim()

	/**
	 * Whether a save may name this owner: no signed-in actor, the actor itself, or the stored owner unchanged.
	 *
	 * @param ObjectEntity $objectEntity The entity being written.
	 * @param string       $requested    The owner the caller's `@self` block names.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	private function mayNameOwner(ObjectEntity $objectEntity, string $requested): bool {
		$actor = $this->userSession->getUser()?->getUID();
		if ($actor === null || $requested === $actor) {
			return true;
		}

		return self::isStoredOwner(objectEntity: $objectEntity, requested: $requested);
	}//end mayNameOwner()

	/**
	 * The owner a `@self` block asks for: a non-empty string, else null (absent, or an echoed non-string value).
	 *
	 * @param array $selfData The caller's `@self` block.
	 *
	 * @return string|null The requested owner.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	private static function requestedOwner(array $selfData): string|null {
		if (array_key_exists('owner', $selfData) === false) {
			return null;
		}

		$requested = $selfData['owner'];
		if (is_string($requested) === false || $requested === '') {
			return null;
		}

		return $requested;
	}//end requestedOwner()

	/**
	 * Whether the requested owner is the owner already stored (the GET-edit-PUT echo).
	 *
	 * @param ObjectEntity $objectEntity The entity being written.
	 * @param string       $requested    The requested owner.
	 *
	 * @return bool True when nothing would move.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	private static function isStoredOwner(ObjectEntity $objectEntity, string $requested): bool {
		$stored = $objectEntity->getOwner();

		return $stored !== null && $stored !== '' && $requested === $stored;
	}//end isStoredOwner()

	/**
	 * Resolve whether the current session user is in the admin group.
	 *
	 * Used as the gate for accepting `@self.organisation` overrides on write
	 * (Wave-12 Fix 3). Returns false when:
	 *  - no session user (anonymous / background);
	 *  - no IGroupManager was injected (legacy DI in tests);
	 *  - IGroupManager raises an exception.
	 *
	 * @return bool True when the current caller is an admin.
	 */
	private function callerIsAdmin(): bool {
		$user = $this->userSession->getUser();
		if ($user === null || $this->tenancy->groupManager === null) {
			return false;
		}

		try {
			return $this->tenancy->groupManager->isAdmin($user->getUID());
		} catch (\Throwable $e) {
			return false;
		}
	}//end callerIsAdmin()

	/**
	 * Populate TMLO defaults on a new object if the register has TMLO enabled.
	 *
	 * Client-supplied @self.tmlo is intentionally NOT accepted here (wave-11 WF1 fix).
	 * All TMLO fields on CREATE are system-managed defaults applied by the archival metadata port.
	 * On UPDATE, validateTmloOnUpdate() enforces the allowed transition matrix instead.
	 *
	 * @param ObjectEntity $objectEntity The object entity being created
	 * @param Schema $schema The schema for TMLO defaults
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function populateTmloDefaults(ObjectEntity $objectEntity, Schema $schema): void {
		$register = $this->tmloRegisterOf(objectEntity: $objectEntity);
		if ($register === null) {
			return;
		}

		// SECURITY (wave-11 WF1): Do NOT seed TMLO from client-supplied @self.tmlo on CREATE.
		// The destruction pipeline keys off archiefstatus; a client-submitted
		// {"archiefstatus":"vernietigd"} would bypass the validated state machine and
		// mark the object destruction-eligible immediately.  On CREATE, all TMLO fields
		// are system-managed defaults set by tmloService->populateDefaults() below.
		// On UPDATE, the separate validateTmloOnUpdate() path enforces the transition matrix.
		// Validate field values before populating (entity may have leftover TMLO from a prior
		// update path; ensure they are valid before stamping defaults).
		$this->assertStoredTmloValid(objectEntity: $objectEntity);

		$this->records->tmloService->populateDefaults($objectEntity, new RegisterSchema(register: $register, schema: $schema));
	}//end populateTmloDefaults()

	/**
	 * The object's register when it has TMLO enabled, else null (no register, or one that does not resolve).
	 *
	 * @param ObjectEntity $objectEntity The object entity being created.
	 *
	 * @return Register|null The TMLO-enabled register.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function tmloRegisterOf(ObjectEntity $objectEntity): Register|null {
		$registerId = $objectEntity->getRegister();
		if ($registerId === null) {
			return null;
		}

		try {
			$register = $this->getCachedRegister(registerId: (int)$registerId);
		} catch (Exception $e) {
			return null;
		}

		if ($this->records->tmloService->isTmloEnabled($register) === false) {
			return null;
		}

		return $register;
	}//end tmloRegisterOf()

	/**
	 * Refuse leftover TMLO values on the entity that do not validate, before defaults are stamped.
	 *
	 * @param ObjectEntity $objectEntity The object entity being created.
	 *
	 * @return void
	 *
	 * @throws Exception If the stored TMLO values do not validate.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function assertStoredTmloValid(ObjectEntity $objectEntity): void {
		$currentTmlo = $objectEntity->getTmlo();
		if (is_array($currentTmlo) === false || empty($currentTmlo) === true) {
			return;
		}

		$this->assertTmloFieldValues(tmlo: $currentTmlo);
	}//end assertStoredTmloValid()

	/**
	 * Refuse TMLO field values that do not validate.
	 *
	 * @param array $tmlo The TMLO values.
	 *
	 * @return void
	 *
	 * @throws Exception If TMLO validation fails.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function assertTmloFieldValues(array $tmlo): void {
		$errors = $this->records->tmloService->validateFieldValues($tmlo);
		if (empty($errors) === false) {
			throw new Exception('TMLO validation failed: ' . implode('; ', $errors));
		}
	}//end assertTmloFieldValues()

	/**
	 * Validate TMLO metadata on an object update (status transitions and field values).
	 *
	 * @param ObjectEntity $existingObject The existing object being updated
	 * @param array $selfData The @self metadata from the request
	 *
	 * @return void
	 *
	 * @throws Exception If TMLO validation fails
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function validateTmloOnUpdate(ObjectEntity $existingObject, array $selfData): void {
		// Only validate if TMLO data was provided in the update.
		if (array_key_exists('tmlo', $selfData) === false || is_array($selfData['tmlo']) === false) {
			return;
		}

		$newTmlo = $selfData['tmlo'];

		// Validate field values.
		$this->assertTmloFieldValues(tmlo: $newTmlo);

		// Validate status transition if archiefstatus is changing.
		$this->assertTmloTransition(existingObject: $existingObject, newTmlo: $newTmlo);

		// Update the TMLO field on the entity.
		$existingObject->setTmlo(array_merge(($existingObject->getTmlo() ?? []), $newTmlo));
	}//end validateTmloOnUpdate()

	/**
	 * Refuse an archiefstatus change the transition matrix does not allow.
	 *
	 * @param ObjectEntity $existingObject The existing object being updated.
	 * @param array        $newTmlo        The TMLO values the update sends.
	 *
	 * @return void
	 *
	 * @throws Exception If the status transition is not allowed.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function assertTmloTransition(ObjectEntity $existingObject, array $newTmlo): void {
		$oldTmlo = $existingObject->getTmlo();
		$oldStatus = ($oldTmlo['archiefstatus'] ?? TmloServiceInterface::ARCHIEFSTATUS_ACTIEF);
		$newStatus = ($newTmlo['archiefstatus'] ?? null);
		if ($newStatus === null || $newStatus === $oldStatus) {
			return;
		}

		// Merge old TMLO with new for complete validation context.
		$mergedTmlo = array_merge(($oldTmlo ?? []), $newTmlo);
		$transitionErrors = $this->records->tmloService->validateStatusTransition($mergedTmlo, $oldStatus);
		if (empty($transitionErrors) === false) {
			throw new Exception('TMLO status transition failed: ' . implode('; ', $transitionErrors));
		}
	}//end assertTmloTransition()

	/**
	 * Validate reference existence for all properties with validateReference: true.
	 *
	 * Operator-controlled admin bypass: an admin with the bypass flag on (default
	 * true) skips this, so admins can repair broken cross-references during
	 * migrations or bulk imports. `occ config:app:set openregister
	 * reference_validation_admin_bypass --value=false` enforces it for every user.
	 *
	 * @param Schema               $schema The schema containing property definitions.
	 * @param ReferencePropertyRun $run    The data, register and previous data of the write.
	 *
	 * @return void
	 *
	 * @throws ValidationException If a referenced object does not exist.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function validateReferences(Schema $schema, ReferencePropertyRun $run): void {
		if ($this->referenceAdminBypass()->applies() === false) {
			$this->referenceValidator()->validate(schema: $schema, run: $run);
		}
	}//end validateReferences()

	/**
	 * Clear the request-scoped reference-existence cache.
	 *
	 * Provided for long-running CLI processes (e.g. background jobs that
	 * iterate over hundreds of objects) that should not let cached
	 * verdicts leak across logical request boundaries.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	#[\Override]
	public function clearReferenceValidationCache(): void {
		$this->referenceExistence()->forget();
	}//end clearReferenceValidationCache()

	/**
	 * Read and clear the verdict the last completed save published.
	 *
	 * A single-slot handover, read exactly once by the row that caused it. The
	 * clear-on-read is what stops a row that reaches neither terminal path from
	 * being classified with the PREVIOUS row's answer — a stale verdict is
	 * indistinguishable from a real one, where a null falls through to a
	 * fallback derived from the row in hand.
	 *
	 * A METHOD rather than a bare property read, deliberately. Reading the
	 * property inline defeats static analysis: PHPStan sees the slot set to null
	 * just before `saveObject()` is called, does not track that the callee
	 * writes it, and concludes the `unchanged` branch is unreachable — which is
	 * how a live branch gets reported as dead code and then deleted. The
	 * declared `?string` return states the contract that is actually true.
	 *
	 * @return string|null `created`, `updated`, `unchanged`, or null when unset.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function consumeLastSaveOutcome(): ?string {
		$outcome = $this->verdict()->outcome;

		$this->verdict()->outcome = null;

		return $outcome;
	}//end consumeLastSaveOutcome()

	/**
	 * Streaming bulk-upsert primitive — closes 2c on the
	 * `reference-existence-validation` change.
	 *
	 * Iterates `$rows` one-at-a-time through the standard
	 * `saveObject()` write path (NOT through MagicMapper's
	 * ultraFastBulkSave) so the request-scoped reference-validation
	 * cache is engaged for every row. The cache reduces per-row
	 * reference checks to O(1) lookup against the in-memory map for
	 * the second-and-subsequent occurrences of any given target UUID,
	 * eliminating the N×M database round-trips that the unstreamed
	 * bulk path incurs.
	 *
	 * The returned `BatchOperationStatus` aggregates per-row
	 * outcomes (created/updated/unchanged/failed) plus reference-
	 * cache hit/miss counters, suitable for surfacing as a job
	 * dashboard entry, a streaming response body, or telemetry.
	 *
	 * Failure isolation: per-row exceptions are caught and recorded
	 * on the status; the batch continues. Callers that need
	 * fail-fast semantics can iterate the `failed` array on the
	 * returned status and abort early.
	 *
	 * Out of scope (this is the prerequisite, not the feature):
	 * async dispatch of the streaming loop. Async post-save
	 * re-validation is sequenced after this primitive lands and is
	 * tracked separately.
	 *
	 * @param StreamingSave $save The register and schema context of the batch, its rows (each the shape
	 *                            `saveObject` accepts) and an optional pre-existing status for callers
	 *                            that accumulate across multiple calls.
	 *
	 * @return BatchOperationStatus
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	#[\Override]
	public function saveObjectsStreaming(StreamingSave $save): BatchOperationStatus {
		$status = ($save->status ?? new BatchOperationStatus());
		$status->start();

		$run = self::newStreamRun(save: $save, status: $status);

		// Position in the submitted batch. A failed create has no UUID yet, so
		// this is the only thing that lets a caller identify the row it lost
		// (issue #2778). Counted rather than read from the key because $rows is
		// an iterable and may be a generator.
		foreach ($save->rows as $row) {
			$run->rowIndex++;
			$run->row = $row;
			$this->saveCountedStreamRow(run: $run, status: $status);
		}

		$status->complete();
		return $status;
	}//end saveObjectsStreaming()

	/**
	 * The run state of a streamed batch, before its first row.
	 *
	 * @param StreamingSave        $save   The register and schema context of the batch.
	 * @param BatchOperationStatus $status The status the batch reports into.
	 *
	 * @return StreamRun
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function newStreamRun(StreamingSave $save, BatchOperationStatus $status): StreamRun {
		$run = new StreamRun();
		$run->register = $save->register;
		$run->schema = $save->schema;
		$run->status = $status;
		$run->dryRun = $save->dryRun;

		return $run;
	}//end newStreamRun()

	/**
	 * Save the run's current row and add its reference-cache use to the batch status.
	 *
	 * @param StreamRun            $run    The run state, holding the current row.
	 * @param BatchOperationStatus $status The status the batch reports into.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function saveCountedStreamRow(StreamRun $run, BatchOperationStatus $status): void {
		$cacheBefore = $this->referenceExistence()->verdictCount();
		$this->saveStreamRow(run: $run);
		$this->recordReferenceCacheUse(status: $status, cacheBefore: $cacheBefore);
	}//end saveCountedStreamRow()

	/**
	 * Save one streamed row and record its outcome, or its failure without stopping the batch.
	 *
	 * @param StreamRun $run The batch, on one row.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function saveStreamRow(StreamRun $run): void {
		try {
			$rowData = [];
			if (is_array($run->row) === true) {
				$rowData = $run->row;
			}

			// Clear the slot first: a row that reaches neither terminal path must
			// not be classified with the PREVIOUS row's verdict.
			$this->verdict()->outcome = null;
			$target = new ObjectFindTarget(register: $run->register, schema: $run->schema);
			$entity = $this->saveStreamedObject(run: $run, data: $rowData, target: $target);
			$this->recordStreamOutcome(run: $run, uuid: (string)$entity->getUuid());
		} catch (Exception $e) {
			$this->recordStreamRowFailure(run: $run, error: $e);
		}//end try
	}//end saveStreamRow()

	/**
	 * Record a streamed row that threw as failed and log it.
	 *
	 * @param StreamRun $run   The batch, on the failed row.
	 * @param Exception $error The exception the row's save threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	private function recordStreamRowFailure(StreamRun $run, Exception $error): void {
		$rowUuid = self::streamRowUuid(row: $run->row);
		$run->status->recordFailed(
			failure: new RowFailure(uuid: $rowUuid, message: $error->getMessage(), exceptionClass: $error::class, index: $run->rowIndex)
		);

		$this->logStreamRowFailure(rowUuid: $rowUuid, rowIndex: $run->rowIndex, error: $error);
	}//end recordStreamRowFailure()

	/**
	 * Log a streaming row that failed, with its uuid and index.
	 *
	 * @param string|null $rowUuid  The row's uuid, when it carries one.
	 * @param int         $rowIndex The row's index in the stream.
	 * @param Exception   $error    Why the row failed.
	 *
	 * @return void
	 *
	 * @spec exclude Refactoring: split out of recordStreamRowFailure() for unit size, no behaviour change.
	 */
	private function logStreamRowFailure(?string $rowUuid, int $rowIndex, Exception $error): void {
		$this->logger->warning(
			message: '[SaveObject] saveObjectsStreaming row failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $rowUuid,
				'index' => $rowIndex,
				'error' => $error->getMessage(),
			]
		);
	}//end logStreamRowFailure()

	/**
	 * Save one streamed row; in a dry run, prepare and check it without writing.
	 *
	 * The dry-run marker covers this one row only and is cleared however the
	 * save ends, so a row that throws cannot leave the next save previewing.
	 *
	 * @param StreamRun            $run    The batch, on one row.
	 * @param array<string, mixed> $data   The row's object data.
	 * @param ObjectFindTarget     $target The register and schema of the batch.
	 *
	 * @return ObjectEntity The saved object, or in a dry run the prepared one.
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	private function saveStreamedObject(StreamRun $run, array $data, ObjectFindTarget $target): ObjectEntity {
		$this->verdict()->previewing = $run->dryRun;
		try {
			return $this->saveObject(
				data: $data,
				options: new ObjectSaveOptions(target: $target),
				guards: new ObjectSaveGuards(persist: $run->dryRun === false)
			);
		} finally {
			$this->verdict()->previewing = false;
		}
	}//end saveStreamedObject()

	/**
	 * Record a saved row as created, updated or unchanged, from the save path's own verdict.
	 *
	 * The verdict is not guessed from the input: a row supplying a uuid for an
	 * object that does not exist yet is a create, and a write that changed
	 * nothing is unchanged. Only when the verdict is unset (a `persist: false`
	 * prepare reaching neither terminal path) does the old heuristic apply,
	 * so a row is never dropped from the totals.
	 *
	 * @param StreamRun $run  The batch, on one row.
	 * @param string    $uuid The saved object's UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function recordStreamOutcome(StreamRun $run, string $uuid): void {
		$outcome = ($this->consumeLastSaveOutcome() ?? self::guessedStreamOutcome(row: $run->row));
		if ($outcome === 'created') {
			$run->status->recordCreated(uuid: $uuid);
		}

		if ($outcome === 'updated') {
			$run->status->recordUpdated(uuid: $uuid);
		}

		if ($outcome === 'unchanged') {
			$run->status->recordUnchanged(uuid: $uuid);
		}
	}//end recordStreamOutcome()

	/**
	 * The outcome guessed from a row's shape: updated when it carries an identifier, else created.
	 *
	 * @param mixed $row The input row.
	 *
	 * @return string The guessed outcome.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function guessedStreamOutcome(mixed $row): string {
		$hadUuid = (
			is_array($row) === true
			&& (isset($row['@self']['id']) === true
			|| isset($row['id']) === true
			|| isset($row['uuid']) === true)
		);
		if ($hadUuid === true) {
			return 'updated';
		}

		return 'created';
	}//end guessedStreamOutcome()

	/**
	 * The identifier a failed row carries, or null when it carries no string identifier.
	 *
	 * @param mixed $row The input row.
	 *
	 * @return string|null The identifier.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function streamRowUuid(mixed $row): ?string {
		if (is_array($row) === false) {
			return null;
		}

		$rowUuid = ($row['@self']['id'] ?? $row['id'] ?? $row['uuid'] ?? null);
		if (is_string($rowUuid) === false) {
			return null;
		}

		return $rowUuid;
	}//end streamRowUuid()

	/**
	 * Count a row's reference checks as cache misses (the cache grew) or one hit (it did not).
	 *
	 * Comparing the cache size before and after the row is a cheap proxy.
	 *
	 * @param BatchOperationStatus $status      The batch status.
	 * @param int                  $cacheBefore The reference cache size before the row.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function recordReferenceCacheUse(BatchOperationStatus $status, int $cacheBefore): void {
		$delta = ($this->referenceExistence()->verdictCount() - $cacheBefore);
		if ($delta <= 0) {
			$status->recordReferenceCacheHit();
			return;
		}

		for ($i = 0; $i < $delta; $i++) {
			$status->recordReferenceCacheMiss();
		}
	}//end recordReferenceCacheUse()

	/**
	 * Whether the current user skips reference validation.
	 *
	 * @return ReferenceAdminBypass The bypass decision.
	 */
	private function referenceAdminBypass(): ReferenceAdminBypass {
		return new ReferenceAdminBypass(
			adminGate: new AdminGate(userSession: $this->userSession, groupManager: $this->tenancy->groupManager),
			appConfig: $this->tenancy->appConfig
		);
	}//end referenceAdminBypass()

	/**
	 * Prepares the run's object data by applying all necessary transformations.
	 *
	 * The name cache is filled with the parent object's name before cascading, so
	 * that sub-objects (e.g., koppelingen) resolving relation fields (e.g.,
	 * {{ moduleA }}) through the name template find the parent's name even though
	 * the parent has not been persisted yet. Without this, cascaded sub-objects
	 * fall back to showing the raw UUID as the name.
	 *
	 * @param CascadeRun $run    The pass: the object entity as parent, and the object data.
	 * @param Schema     $schema The schema of the object.
	 *
	 * @return array The prepared object data.
	 *
	 * @throws Exception If there is an error during preparation.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function prepareCascadeData(CascadeRun $run, Schema $schema): array {
		$objectEntity = $run->parent;
		$data = $this->incomingCascadeData(run: $run, schema: $schema);
		$this->preCacheParentName(run: $run, schema: $schema);
		$data = $this->cascadeAndWriteBack(run: $run, schema: $schema, data: $data);

		return $this->finishedCascadeData(objectEntity: $objectEntity, schema: $schema, data: $data);
	}//end prepareCascadeData()

	/**
	 * The run's incoming data, sanitized and with images in object form, set on the run.
	 *
	 * Empty strings are sanitized after validation but before cascading, so they
	 * cause no issues downstream. An image is stored in its object form, whichever
	 * form it was sent in. Removed references are only cleaned up when the schema
	 * opts in; the stored data is read before the name pre-cache overwrites the
	 * entity's data with the incoming data.
	 *
	 * @param CascadeRun $run    The pass: the object entity as parent, and the object data.
	 * @param Schema     $schema The schema of the object.
	 *
	 * @return array The incoming data.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function incomingCascadeData(CascadeRun $run, Schema $schema): array {
		$data = $this->sanitizedForCascade(data: $run->data, schema: $schema);
		$data = (new ImageObjectForm())->apply(data: $data, properties: $schema->getProperties());

		$run->data = $data;
		if (($schema->getConfiguration()['orphanCleanup'] ?? false) === true) {
			$run->stored = $run->parent->getObject();
		}

		return $data;
	}//end incomingCascadeData()

	/**
	 * The data after cascading its nested objects and writing inverse relations back.
	 *
	 * Both steps write OTHER objects, so a dry run skips them and keeps the nested
	 * values as they were sent.
	 *
	 * @param CascadeRun $run    The pass, its data set to the incoming data.
	 * @param Schema     $schema The schema of the object.
	 * @param array      $data   The incoming data.
	 *
	 * @return array The data, with nested objects replaced by their references.
	 *
	 * @throws Exception If a cascaded save fails.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cascadeAndWriteBack(CascadeRun $run, Schema $schema, array $data): array {
		if ($this->verdict()->previewing === true) {
			return $data;
		}

		$writeBack = new CascadeRun();
		$writeBack->parent = $run->parent;
		$writeBack->data = $this->cascadeObjects(run: $run, schema: $schema);

		return $this->inverseWriteBack()->write(run: $writeBack, schema: $schema);
	}//end cascadeAndWriteBack()

	/**
	 * The data with defaults and computed values filled in and flagged properties encrypted.
	 *
	 * Properties flagged `x-openregister-encrypted: true` (field-level-object-encryption)
	 * are encrypted LAST, before the entity is persisted: every transform before it
	 * (cascading, defaults, computed fields) needs the plaintext value, and nothing
	 * after it does. Relation scanning treats an opaque ciphertext string like any
	 * other non-reference scalar, and the mapper insert/update writes exactly what it
	 * is given. Schema validation already ran on plaintext upstream in
	 * ObjectService::saveObject(), before this handler is ever invoked.
	 *
	 * @param ObjectEntity $objectEntity The object being saved.
	 * @param Schema       $schema       The schema of the object.
	 * @param array        $data         The cascaded data.
	 *
	 * @return array The finished data.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DefaultValueContext is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function finishedCascadeData(ObjectEntity $objectEntity, Schema $schema, array $data): array {
		$data = $this->propertyDefaults()->forSave(
			schema: $schema,
			context: DefaultValueContext::ofSave(objectEntity: $objectEntity, data: $data)
		);
		$data = $this->computedOnSave(data: $data, schema: $schema);
		if ($this->handlers->values->fieldEncryption !== null) {
			$data = $this->handlers->values->fieldEncryption->encryptProperties(data: $data, schema: $schema);
		}

		return $data;
	}//end finishedCascadeData()

	/**
	 * The object data with empty values sanitized, before any cascading.
	 *
	 * @param array  $data   The object data.
	 * @param Schema $schema The schema of the object.
	 *
	 * @return array The sanitized data.
	 *
	 * @throws Exception When sanitization fails: that means invalid data, never suppressed.
	 */
	private function sanitizedForCascade(array $data, Schema $schema): array {
		try {
			return $this->emptyValues()->sanitize(data: $data, schema: $schema);
		} catch (Exception $e) {
			// CRITICAL FIX: Sanitization failures indicate serious data problems - don't suppress!
			$part1 = 'Object data sanitization failed: ' . $e->getMessage();
			$part2 = '. This indicates invalid or corrupted object data that cannot be processed safely.';
			throw new Exception($part1 . $part2, 0, $e);
		}
	}//end sanitizedForCascade()

	/**
	 * The object data with its computed fields of evaluateOn 'save' evaluated.
	 *
	 * Computes values from Twig expressions and stores them in the object data.
	 *
	 * @param array  $data   The object data.
	 * @param Schema $schema The schema of the object.
	 *
	 * @return array The data with its computed fields.
	 */
	private function computedOnSave(array $data, Schema $schema): array {
		if ($this->handlers->properties->computedFieldHandler->hasComputedProperties($schema) === false) {
			return $data;
		}

		return $this->handlers->properties->computedFieldHandler->evaluateComputedFields(
			data: $data,
			pass: new ComputedPass(schema: $schema, evaluateOn: 'save')
		);
	}//end computedOnSave()

	/**
	 * Pre-populate the name cache with the parent object's name before cascading.
	 *
	 * When a parent object (e.g., an applicatie) is being created with nested sub-objects
	 * (e.g., koppelingen), the sub-objects may reference the parent via inversedBy fields.
	 * The sub-object's name template (e.g., "{{ moduleA }} → {{ moduleB }}") needs to
	 * resolve the parent's UUID to a human-readable name. Since the parent hasn't been
	 * persisted yet, the name cache won't contain its name, causing the template to
	 * fall back to the raw UUID.
	 *
	 * This method computes the parent's name from its data and schema configuration,
	 * then stores it in the cache so sub-objects can resolve it during cascading.
	 *
	 * @param CascadeRun $run    The pass: the parent object entity (with UUID already set) and its data.
	 * @param Schema     $schema The parent object's schema.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function preCacheParentName(CascadeRun $run, Schema $schema): void {
		$objectEntity = $run->parent;
		$data = $run->data;
		$uuid = $objectEntity->getUuid();
		if ($uuid === null) {
			return;
		}

		// Temporarily set the object data so hydrateObjectMetadata can extract the name.
		$objectEntity->setObject($data);

		if ($this->hydratesParentName(objectEntity: $objectEntity, schema: $schema) === false) {
			return;
		}

		$this->cacheParentName(objectEntity: $objectEntity, data: $data);
	}//end preCacheParentName()

	/**
	 * Hydrate the parent's metadata so its name is known; a failure is logged and caches nothing.
	 *
	 * @param ObjectEntity $objectEntity The parent, holding the incoming data.
	 * @param Schema       $schema       The parent object's schema.
	 *
	 * @return bool True when hydration succeeded.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function hydratesParentName(ObjectEntity $objectEntity, Schema $schema): bool {
		try {
			$this->handlers->properties->metaHydrationHandler->hydrateObjectMetadata(entity: $objectEntity, schema: $schema);
			return true;
		} catch (\Exception $e) {
			// Non-critical: if hydration fails, cascaded sub-objects will fall back to UUID.
			$this->logNameHydrationFailed(uuid: (string)$objectEntity->getUuid(), error: $e);
			return false;
		}
	}//end hydratesParentName()

	/**
	 * Log a failed name pre-cache.
	 *
	 * @param string     $uuid  The parent's uuid.
	 * @param \Exception $error The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function logNameHydrationFailed(string $uuid, \Exception $error): void {
		$this->logger->debug(
			message: '[SaveObject] Pre-cache name hydration failed, sub-objects may show UUID names',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $uuid,
				'error' => $error->getMessage(),
			]
		);
	}//end logNameHydrationFailed()

	/**
	 * Cache the parent's name, with its owning organisation, when it has one.
	 *
	 * SEC-CTRL-2 step 2: pre-cached parent names carry their owning organisation
	 * so the shared name cache can never disclose them across tenants.
	 *
	 * @param ObjectEntity $objectEntity The hydrated parent.
	 * @param array        $data         The incoming data.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cacheParentName(ObjectEntity $objectEntity, array $data): void {
		$parentOrganisation = $objectEntity->getOrganisation();
		$name = self::cacheableParentName(name: $objectEntity->getName(), data: $data);
		if ($name === null) {
			return;
		}

		$this->runtime->cacheHandler->setObjectName(
			identifier: (string)$objectEntity->getUuid(),
			name: $name,
			organisation: $parentOrganisation
		);
	}//end cacheParentName()

	/**
	 * The hydrated name when it is not blank, else the trimmed `naam` field, else null.
	 *
	 * Also try the 'naam' field as a fallback (common in Dutch schemas).
	 * This covers cases where objectNameField is not configured but naam exists in data.
	 *
	 * @param string|null $name The hydrated name.
	 * @param array       $data The incoming data.
	 *
	 * @return string|null The name to cache.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function cacheableParentName(string|null $name, array $data): string|null {
		if ($name !== null && trim($name) !== '') {
			return $name;
		}

		if (isset($data['naam']) === false) {
			return null;
		}

		$naam = trim((string)$data['naam']);
		if ($naam === '') {
			return null;
		}

		return $naam;
	}//end cacheableParentName()

	/**
	 * Updates an existing object.
	 *
	 * @param StoredObjectUpdate  $update  The register, schema, new data and the stored object to update.
	 * @param ObjectUpdateOptions $options Silent mode and the original object before changes.
	 *
	 * @return ObjectEntity The updated object entity.
	 *
	 * @throws Exception If there is an error during update.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function updateObject(
		StoredObjectUpdate $update,
		ObjectUpdateOptions $options = new ObjectUpdateOptions(),
	): ObjectEntity {
		$existingObject = $update->existingObject;
		$run            = $this->updateRunFor(update: $update, options: $options);

		$updatedEntity = $this->persistObjectUpdate(run: $run, existingObject: $existingObject);
		$this->outdatedTranslations()->flag(run: $run, updated: $updatedEntity);
		$this->recordObjectUpdate(run: $run, updatedEntity: $updatedEntity);
		$updatedEntity = $this->objectFiles()->storeForUpdate(run: $run, updated: $updatedEntity);

		// Bidirectional relations; skipped in silent mode (cascaded sub-objects) for performance.
		if ($options->silent === false) {
			$this->inverseRelations()->update(saved: $updatedEntity, write: new InverseRelationWrite(register: $run->register, schema: $run->schema));
		}

		return $updatedEntity;
	}//end updateObject()

	/**
	 * The run state of one update: options, the old object, the data without `@self` and `id`, and the resolved register and schema.
	 *
	 * @param StoredObjectUpdate  $update  The register, schema, new data and the stored object to update.
	 * @param ObjectUpdateOptions $options Silent mode, origin, marks and the original object before changes.
	 *
	 * @return ObjectUpdateRun The run.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function updateRunFor(StoredObjectUpdate $update, ObjectUpdateOptions $options): ObjectUpdateRun {
		$data = $update->data;
		$run  = self::optionsRun(update: $update, options: $options);

		if (($data['@self'] ?? null) !== null && is_array($data['@self']) === true) {
			$run->selfData = $data['@self'];
		}

		unset($data['@self']);
		$run->register = $this->updateRegister(register: $update->register);
		$run->schema   = $this->updateSchema(schema: $update->schema);
		$run->data     = $this->writing->ownId->withoutIdentifier(data: $data, schema: $run->schema);

		return $run;
	}//end updateRunFor()

	/**
	 * A new update run carrying the caller's options and the object as it was before the update.
	 *
	 * @param StoredObjectUpdate  $update  The update.
	 * @param ObjectUpdateOptions $options The caller's options.
	 *
	 * @return ObjectUpdateRun The run, without register, schema or data yet.
	 *
	 * @spec exclude Refactoring: split out of updateRunFor() for unit size, no behaviour change.
	 */
	private static function optionsRun(StoredObjectUpdate $update, ObjectUpdateOptions $options): ObjectUpdateRun {
		$run         = new ObjectUpdateRun();
		$run->silent = $options->silent;
		$run->origin = $options->origin;
		$run->marks  = $options->marks;

		// Prefer the caller's oldObject (handleObjectUpdate): a clone taken here may
		// already hold data prepareObjectForUpdate changed in place.
		$run->oldObject = ($options->oldObject ?? clone $update->existingObject);

		return $run;
	}//end optionsRun()

	/**
	 * The register of an update, loaded when given by id.
	 *
	 * @param Register|int|string $register The register, or its id.
	 *
	 * @return Register The register.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function updateRegister(Register|int|string $register): Register {
		if ($register instanceof Register) {
			return $register;
		}

		return $this->catalog->registers()->find(id: (int)$register, _multitenancy: false);
	}//end updateRegister()

	/**
	 * The schema of an update, loaded when given by id.
	 *
	 * @param Schema|int|string $schema The schema, or its id.
	 *
	 * @return Schema The schema.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function updateSchema(Schema|int|string $schema): Schema {
		if ($schema instanceof Schema) {
			return $schema;
		}

		return $this->catalog->schemas()->find(id: (int)$schema, _multitenancy: false);
	}//end updateSchema()

	/**
	 * Prepare the stored object with the update and write it through the unified mapper.
	 *
	 * The old object goes along so events detect status changes accurately.
	 *
	 * @param ObjectUpdateRun $run            The update call.
	 * @param ObjectEntity    $existingObject The stored object.
	 *
	 * @return ObjectEntity The updated entity.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function persistObjectUpdate(ObjectUpdateRun $run, ObjectEntity $existingObject): ObjectEntity {
		[$registerId, $schemaId] = [$run->register->getId(), $run->schema->getId()];
		$preparedObject = $this->preparedUpdate(run: $run, existingObject: $existingObject);
		$this->stampUpdate(preparedObject: $preparedObject, registerId: $registerId, schemaId: $schemaId);

		$this->logger->debug(
			message: '[SaveObject] Updating object using MagicMapper',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $preparedObject->getUuid()]
		);

		return $this->unifiedObjectMapper->update(
			entity: $preparedObject,
			register: $run->register,
			schema: $run->schema,
			oldEntity: $run->oldObject
		);
	}//end persistObjectUpdate()

	/**
	 * The stored object with the update applied and its archive date recalculated.
	 *
	 * @param ObjectUpdateRun $run            The update run.
	 * @param ObjectEntity    $existingObject The stored object.
	 *
	 * @return ObjectEntity The prepared object.
	 *
	 * @spec exclude Refactoring: split out of persistObjectUpdate() for unit size, no behaviour change.
	 */
	private function preparedUpdate(ObjectUpdateRun $run, ObjectEntity $existingObject): ObjectEntity {
		$preparedObject = $this->prepareObjectForUpdate(
			preparation: new UpdatePreparation(
				existingObject: $existingObject,
				schema: $run->schema,
				payload: new ObjectPayload(data: $run->data, selfData: $run->selfData)
			)
		);

		return $this->recalculateArchiveDate(run: $run, preparedObject: $preparedObject);
	}//end preparedUpdate()

	/**
	 * Stamp a prepared object with its register, schema, update time and the acting user's activity.
	 *
	 * @param ObjectEntity    $preparedObject The prepared object.
	 * @param int|string|null $registerId     The register id, read before preparation.
	 * @param int|string|null $schemaId       The schema id, read before preparation.
	 *
	 * @return void
	 *
	 * @spec exclude Refactoring: split out of persistObjectUpdate() for unit size, no behaviour change.
	 */
	private function stampUpdate(ObjectEntity $preparedObject, int|string|null $registerId, int|string|null $schemaId): void {
		$preparedObject->setRegister((string)$registerId);
		$preparedObject->setSchema((string)$schemaId);
		$preparedObject->setUpdated(new DateTime());
		$this->records->userActivity?->stamp(object: $preparedObject);
	}//end stampUpdate()

	/**
	 * Recalculate the archive action date when a source property changed, when retention is available.
	 *
	 * @param ObjectUpdateRun $run            The update call.
	 * @param ObjectEntity    $preparedObject The object prepared for the update.
	 *
	 * @return ObjectEntity The object with its archive action date recalculated.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function recalculateArchiveDate(ObjectUpdateRun $run, ObjectEntity $preparedObject): ObjectEntity {
		$retentionService = $this->resolveRetentionService();
		if ($retentionService === null) {
			return $preparedObject;
		}

		try {
			return $retentionService->recalculateActionDate(
				new RecordUpdate(object: $preparedObject, schema: $run->schema, previousData: $run->oldObject->getObject())
			);
		} catch (\Throwable $e) {
			$this->logger->debug('[SaveObject] Skipping archive action date recalculation: ' . $e->getMessage());
			return $preparedObject;
		}
	}//end recalculateArchiveDate()

	/**
	 * Log the update and write its audit trail, unless silent or audit trails are off.
	 *
	 * The log is debug: a routine update is the noise floor, and a failed
	 * update logs on its own path.
	 *
	 * @param ObjectUpdateRun $run           The update call.
	 * @param ObjectEntity    $updatedEntity The updated entity.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function recordObjectUpdate(ObjectUpdateRun $run, ObjectEntity $updatedEntity): void {
		$this->logger->debug(
			message: '[SaveObject] Object updated successfully',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'app' => 'openregister',
				'uuid' => $updatedEntity->getUuid(),
			]
		);

		if ($this->writesAuditRow(silent: $run->silent) === true) {
			$log = $this->auditUpdate(run: $run, updatedEntity: $updatedEntity);
			$updatedEntity->setLastLog($log->jsonSerialize());
		}
	}//end recordObjectUpdate()

	/**
	 * Write the audit row of an update: an edit as before, an update with an
	 * origin (a revert) under that origin as its action, with its markers.
	 *
	 * @param ObjectUpdateRun $run           The update call.
	 * @param ObjectEntity    $updatedEntity The updated entity.
	 *
	 * @return AuditRecordInterface&JsonSerializable The audit row.
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	private function auditUpdate(ObjectUpdateRun $run, ObjectEntity $updatedEntity): AuditRecordInterface&JsonSerializable {
		return $this->records->auditTrailMapper->recordChange(
			change: new AuditedChange(old: $run->oldObject, new: $updatedEntity, action: $run->origin, details: new AuditedChangeDetails(marks: $run->marks))
		);
	}//end auditUpdate()

	/**
	 * Check if audit trails are enabled in the settings
	 *
	 * @return bool True if audit trails are enabled, false otherwise
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function isAuditTrailsEnabled(): bool {
		try {
			$retentionSettings = $this->records->settingsService->getRetentionSettingsOnly();
			return $retentionSettings['auditTrailsEnabled'] ?? true;
		} catch (Exception $e) {
			// If we can't get settings, default to enabled for safety.
			$this->logger->warning(
				message: '[SaveObject] Failed to check audit trails setting, defaulting to enabled',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return true;
		}
	}//end isAuditTrailsEnabled()

	/**
	 * Delegate a persisting save on an object-source schema to its writable provider.
	 *
	 * The v1 read-only rejection is preserved for every case that is not an
	 * explicit, currently-valid opt-in: annotation `readOnly` missing or not
	 * `false`, provider missing or not writable, register unresolvable. The
	 * provider itself re-verifies the backing source's writable flag at write
	 * time (fail closed), so a stale annotation can never authorize a write.
	 *
	 * @param ObjectSaveCall $call The save call: the resolved register, the sourced schema, the
	 *                            object data, the object id (null for creates) and the silent flag.
	 * @param array<string, mixed> $objectSource The `x-openregister-object-source` annotation.
	 *
	 * @return ObjectEntity The written virtual object as returned by the provider.
	 *
	 * @throws \RuntimeException When the schema is not writable (v1 rejection).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function delegateObjectSourceWrite(ObjectSaveCall $call, array $objectSource): ObjectEntity {
		$provider = $this->writableObjectSourceProvider(call: $call, objectSource: $objectSource);
		$source   = self::sourcedTableFor(call: $call, objectSource: $objectSource);

		if ($call->uuid === null || $call->uuid === '') {
			$entity = $provider->insert(source: $source, data: $call->data);
			$this->recordObjectSourceAudit(change: new ObjectSourceChange(action: 'create', old: null, new: $entity), silent: $call->flags->silent);
			return $entity;
		}

		$old = $provider->find(source: $source, id: $call->uuid);
		$entity = $provider->update(source: $source, update: new SourcedObjectUpdate(id: $call->uuid, data: $call->data));
		$this->recordObjectSourceAudit(change: new ObjectSourceChange(action: 'update', old: $old, new: $entity), silent: $call->flags->silent);

		return $entity;
	}//end delegateObjectSourceWrite()

	/**
	 * The writable provider of an explicit, currently-valid write opt-in; the v1 read-only rejection otherwise.
	 *
	 * @param ObjectSaveCall       $call         The save call: the resolved register and the sourced schema.
	 * @param array<string, mixed> $objectSource The `x-openregister-object-source` annotation.
	 *
	 * @return WritableObjectSourceProvider The provider.
	 *
	 * @throws \RuntimeException When the schema is not writable (v1 rejection).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function writableObjectSourceProvider(ObjectSaveCall $call, array $objectSource): WritableObjectSourceProvider {
		$provider = null;
		if ($this->runtime->objectSourceRegistry !== null) {
			$provider = $this->runtime->objectSourceRegistry->get((string)$objectSource['provider']);
		}

		$writableOptIn = (($objectSource['readOnly'] ?? true) === false);
		$writable = ($provider instanceof WritableObjectSourceProvider);
		if ($writableOptIn === false || $writable === false || $call->register instanceof Register === false) {
			throw self::readOnlyProjectionRefusal(call: $call, objectSource: $objectSource);
		}

		return $provider;
	}//end writableObjectSourceProvider()

	/**
	 * The v1 rejection of a write to a read-only object-source projection.
	 *
	 * @param ObjectSaveCall       $call         The save call: the sourced schema.
	 * @param array<string, mixed> $objectSource The `x-openregister-object-source` annotation.
	 *
	 * @return RuntimeException The rejection.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private static function readOnlyProjectionRefusal(ObjectSaveCall $call, array $objectSource): RuntimeException {
		return new RuntimeException(
			sprintf(
				'Schema "%s" is a read-only projection of object-source provider "%s"; writes are not allowed.',
				(string)$call->schema->getSlug(),
				$objectSource['provider']
			)
		);
	}//end readOnlyProjectionRefusal()

	/**
	 * The register, the sourced schema and the annotation's `config` block, as the provider takes them.
	 *
	 * @param ObjectSaveCall       $call         The save call: the resolved register and the sourced schema.
	 * @param array<string, mixed> $objectSource The `x-openregister-object-source` annotation.
	 *
	 * @return SourcedTable The sourced table.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private static function sourcedTableFor(ObjectSaveCall $call, array $objectSource): SourcedTable {
		return new SourcedTable(
			table: new RegisterSchema(register: $call->register, schema: $call->schema),
			config: ($objectSource['config'] ?? [])
		);
	}//end sourcedTableFor()

	/**
	 * Record an audit-trail row for an external write (best effort, design D6).
	 *
	 * An audit failure must never mask a successful external write; it degrades
	 * to a structured secret-free warning.
	 *
	 * @param ObjectSourceChange $change What the external write changed, and as which action.
	 * @param bool               $silent Whether audit creation is suppressed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function recordObjectSourceAudit(ObjectSourceChange $change, bool $silent): void {
		if ($silent === true) {
			return;
		}

		try {
			$this->records->auditTrailMapper->recordChange(change: new AuditedChange(old: $change->old, new: $change->new, action: $change->action));
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[SaveObject] audit trail for external ' . $change->action . ' on uuid ' . ((string)$change->new->getUuid())
					.' could not be recorded: ' . $e->getMessage(),
				['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end recordObjectSourceAudit()
}//end class
