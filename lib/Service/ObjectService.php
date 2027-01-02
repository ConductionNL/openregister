<?php

/**
 * OpenRegister ObjectService
 *
 * Service class for managing objects in the OpenRegister application.
 *
 * This service acts as a facade for the various object handlers,
 * coordinating operations between them and maintaining state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Objects
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\MagicMapper\BulkUpsertCommand;
use OCA\OpenRegister\Formats\UuidFormat;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Kernel\Contracts\ObjectMigration;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaTeardownInterface;
use OCA\OpenRegister\Service\Object\OwnIdProperty;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\ClientWrite;
use OCA\OpenRegister\Service\Object\SystemOwnedProperties;
use OCA\OpenRegister\Service\Rbac\MaskedWrite;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessingReadsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SaveBoundaryInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Contract\BulkSaveOptions as PublishedBulkSaveOptions;
use OCA\OpenRegister\Contract\LockRequest as PublishedLockRequest;
use OCA\OpenRegister\Contract\ObjectDeletion as PublishedObjectDeletion;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectPatch as PublishedObjectPatch;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\OpenRegister\Contract\SaveActor as PublishedSaveActor;
use OCA\OpenRegister\Contract\SavePolicy as PublishedSavePolicy;
use OCA\OpenRegister\Contract\UnlockRequest as PublishedUnlockRequest;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Exception;
use RuntimeException;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Service\Hinge\LensResolver;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Search\ContentSnippetFinder;
use OCA\OpenRegister\Service\Search\SearchSnippetAttacher;
use OCA\OpenRegister\Service\Search\SnippetBuilder;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\DraftCaller;
use OCA\OpenRegister\Service\Object\DraftCallerRule;
use OCA\OpenRegister\Service\Object\DraftStatusPolicy;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeleteRowRules;
use OCA\OpenRegister\Service\Object\DeletionCaller;
use OCA\OpenRegister\Service\Object\DeletionLookup;
use OCA\OpenRegister\Service\Object\DeletionOptions;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\DeletionGraph\ReadableDeletionAnalysis;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ObjectDeleteRequest;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ObjectFindScope;
use OCA\OpenRegister\Service\Object\ReadScope;
use OCA\OpenRegister\Service\Object\ObjectSaveRun;
use OCA\OpenRegister\Service\Object\SaveTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\Object\SchemaRevalidation;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectValidationVerdict;
use OCA\OpenRegister\Service\Object\ObjectSaveCheck;
use OCA\OpenRegister\Service\Object\ObjectSaveChecks;
use OCA\OpenRegister\Service\Object\SampleValidationErrors;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Service\Object\RenderRequest;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Object\BatchOperationStatus;
use OCA\OpenRegister\Service\Object\SaveObjectInterface;
use OCA\OpenRegister\Service\ObjectServiceMapperAdapter;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use OCA\OpenRegister\Service\Object\WriteConstraintCheck;
use OCA\OpenRegister\Service\Geo\GeoJsonGeometryValidator;
use OCA\OpenRegister\Service\Object\ResultNameCollector;
use OCA\OpenRegister\Service\Object\LockHandler;
use OCA\OpenRegister\Service\Object\RetentionDestruction;
use OCA\OpenRegister\Service\Object\ObjectDateValues;
use OCA\OpenRegister\Service\Object\PatchDataMerge;
use OCA\OpenRegister\Service\Object\RelationHandler;
use OCA\OpenRegister\Service\Object\RelationLookup;
use OCA\OpenRegister\Service\Object\CrudHandler;
use OCA\OpenRegister\Service\Object\ObjectSourcePageReader;
use OCA\OpenRegister\Service\Object\ObjectSourceQuery;
use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Service\Object\ObjectListRequest;
use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use OCA\OpenRegister\Service\Object\ValidationHandler;
use OCA\OpenRegister\Service\Object\NotSuppliedHandler;
use OCA\OpenRegister\Service\Object\RepeatingGroupValidator;
use OCA\OpenRegister\Exception\AppendOnlyException;
use OCA\OpenRegister\Exception\ReadOnlyTypeException;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\SharedMasterDataWriteException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Exception\SchemaSlugCounts;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCP\AppFramework\Db\DoesNotExistException as OcpDoesNotExistException;
use OCP\IUser;
use OCP\IUserSession;
use OCA\OpenRegister\Service\Object\SaveAccessRequest;
use OCA\OpenRegister\Service\SharedMasterDataService;
use OCP\AppFramework\IAppContainer;
use OCA\OpenRegister\Service\Object\SearchTrailRecorder;
use Opis\JsonSchema\ValidationResult;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Service\Object\BulkCacheInvalidator;
use OCA\OpenRegister\Service\Object\FacetCacheVersionInterface;
use OCA\OpenRegister\Service\Object\DraftSubject;
use OCA\OpenRegister\Service\Object\ObjectCacheInvalidator;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\SavedObjectScope;
use OCA\OpenRegister\Service\Object\SavedScopeIds;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use Closure;
use Error;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectAccessServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectCallerServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectPlatformServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectQueryServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectReadServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectRemovalServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectSearchServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectWriteServices;
use TypeError;

/**
 * Primary Object Management Service for OpenRegister
 *
 * ARCHITECTURE OVERVIEW:
 * This is the main orchestration service that coordinates object operations across the application.
 * It acts as a high-level facade that delegates specific operations to specialized handlers while
 * managing application state, context, and cross-cutting concerns like RBAC, caching, and validation.
 *
 * KEY RESPONSIBILITIES:
 * - Object lifecycle management (find, create, update, delete operations)
 * - Bulk operations orchestration with performance optimizations
 * - Register and Schema context management
 * - RBAC and multi-tenancy enforcement
 * - Search, pagination, and faceting capabilities
 * - Event coordination and audit trail management
 *
 * HANDLER DELEGATION:
 * - Individual object CRUD → SaveObject handler
 * - Bulk operations → Internal optimized methods + SaveObject for complex cases
 * - Validation → ValidateObject handler
 * - Rendering → RenderObject handler
 * - File operations → FileService
 *
 * PERFORMANCE FEATURES:
 * - Comprehensive schema analysis and caching
 * - Memory-optimized bulk operations with pass-by-reference
 * - Single-pass inverse relation processing
 * - Batch database operations
 *
 * ⚠️ IMPORTANT: Do NOT confuse with SaveObject handler!
 * - ObjectService = High-level orchestration and bulk operations
 * - SaveObject = Individual object save/create/update logic with relations handling
 *
 * CODE METRICS JUSTIFICATION:
 * This service is intentionally larger (~2,500 lines) as it serves as the primary facade/coordinator
 * for 54+ public API methods. The size is appropriate because:
 * - It's a FACADE pattern - orchestrates calls to 17+ specialized handlers
 * - All business logic has been extracted to handlers (55% reduction from original)
 * - Remaining code is coordination logic, state management, and context handling
 * - Each public method is appropriately sized (<150 lines) for coordination
 * - Further reduction would require service splitting (architectural change vs refactoring)
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @since 1.0.0 Initial ObjectService implementation
 * @since 1.5.0 Added bulk operations and performance optimizations
 * @since 2.0.0 Added comprehensive schema analysis and memory optimization
 * @since 2.1.0 Refactored to handler architecture, extracted business logic (55% reduction)
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Facade pattern for object operations requires comprehensive coordination
 * @SuppressWarnings(PHPMD.TooManyMethods)           Many methods required to expose full object management API
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     Public API facade requires many public entry points
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex object lifecycle management
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Requires coordination with many specialized handlers
 * @SuppressWarnings(PHPMD.ExcessivePublicCount)     Public API requires many entry points
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)      Boolean flags for RBAC and multitenancy
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 * @SuppressWarnings(PHPMD.LongVariable)
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-partial-object-updates-are-protected-against-lost-updates
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declared-initial-lifecycle-state-applied-on-create
 */
class ObjectService implements ObjectOperationsInterface, ObjectServiceInterface, ObjectStreamingSaveInterface, ObjectHandlerAccessInterface
{

    /**
     * Why a transferred object refuses a write.
     */
    private const TRANSFERRED_MESSAGE = DeleteRowRules::TRANSFERRED_MESSAGE;

    /**
     * The current register context.
     *
     * @var Register|null
     */
    private ?Register $currentRegister = null;

    /**
     * The current schema context.
     *
     * @var Schema|null
     */
    private ?Schema $currentSchema = null;

    /**
     * The raw schema identifier the last {@see setSchema()} call was given.
     *
     * Kept so a LATER {@see setRegister()} can re-resolve it inside the register
     * the caller named. Null whenever the current schema came from an entity or a
     * context restore, both of which are already resolved and must not be
     * re-matched.
     *
     * @var int|string|null
     */
    private int | string | null $currentSchemaRef = null;

    /**
     * The shared register-scoped schema resolver.
     *
     * Built here rather than injected: it is a stateless collaborator over the
     * `RegisterMapper` + `SchemaMapper` this class already holds, so constructing
     * it directly keeps every existing unit test — all of which mock those two
     * mappers — exercising the REAL resolution path instead of a mock of the very
     * thing under test.
     *
     * @var RegisterScopedSchemaResolver
     */
    private readonly RegisterScopedSchemaResolver $scopedSchemaResolver;

    /**
     * Clears the caches that outlive a save, constructed on first use.
     *
     * @var ObjectCacheInvalidator|null
     */
    private ?ObjectCacheInvalidator $cacheInvalidator = null;

    /**
     * Clears the collection caches after a bulk write, constructed on first use.
     *
     * @var BulkCacheInvalidator|null
     */
    private ?BulkCacheInvalidator $bulkCacheInvalidator = null;

    /**
     * The current object context.
     *
     * @var ObjectEntity|null
     */
    private ?ObjectEntity $currentObject = null;

    /**
     * Request-scoped cache of resolved uuid → (register, schema) contexts.
     *
     * When a uuid is read under a stale URL scope, the scoped lookup misses and
     * find() falls back to an expensive cross-table search (openregister#1520 —
     * that fallback is deliberate and must keep working). Within one request the
     * same uuid is often resolved repeatedly (relation resolution, inverse
     * rendering), and each resolution used to re-miss the scoped path and re-run
     * the cross-table scan. This cache remembers the object's true register and
     * schema after the first successful resolution so subsequent lookups go
     * straight to the right magic table. It is a plain array property, so it
     * lives exactly as long as this service instance (one request).
     *
     * @var array<string, array{register: Register|null, schema: Schema}>
     */
    private array $uuidScopeCache = [];

    /**
     * The row-by-row repeating-group validator, constructed on first use.
     *
     * Not injected. Both validators below are pure and have no
     * dependencies of their own, which is what makes constructing them here
     * safe: there is no wiring that can be missing, so there is no
     * configuration under which the enforcement quietly stops running.
     *
     * @var RepeatingGroupValidator|null
     */
    private ?RepeatingGroupValidator $repeatingGroupValidator = null;

    /**
     * The recorded-incompleteness handler, constructed on first use.
     *
     * @var NotSuppliedHandler|null
     */
    private ?NotSuppliedHandler $notSuppliedHandler = null;

    /**
     * Removal collaborators (delete, cascade, merge, migrate), the write bundle's own group.
     *
     * @var ObjectRemovalServices
     */
    private ObjectRemovalServices $removal;

    /**
     * Storage collaborators (object folders, cache handler, object sources), the platform bundle's own group.
     *
     * @var ObjectStorageServices
     */
    private readonly ObjectStorageServices $storage;

    /**
     * Read collaborators (get, render, relations), the query bundle's own group.
     *
     * @var ObjectReadServices
     */
    private readonly ObjectReadServices $read;

    /**
     * Collaborator taken from the authorisation bundle.
     *
     * @var PermissionHandlerInterface
     */
    private readonly PermissionHandlerInterface $permissionHandler;

    /**
     * Collaborator taken from the save bundle.
     *
     * @var SaveObjectInterface
     */
    private SaveObjectInterface $saveHandler;

    /**
     * Collaborator taken from the save bundle.
     *
     * @var SaveObjects
     */
    private SaveObjects $saveObjectsHandler;

    /**
     * Search collaborators (search query, query, facets), the query bundle's own group.
     *
     * @var ObjectSearchServices
     */
    private readonly ObjectSearchServices $search;

    /**
     * Collaborator taken from the save bundle.
     *
     * @var ValidateObjectInterface
     */
    private ValidateObjectInterface $validateHandler;

    /**
     * Collaborator taken from the history bundle.
     *
     * @var LockHandler
     */
    private LockHandler $lockHandler;

    /**
     * Collaborator taken from the shaping bundle.
     *
     * @var UtilityHandler
     */
    private readonly UtilityHandler $utilityHandler;

    /**
     * Collaborator taken from the save bundle.
     *
     * @var ValidationHandler
     */
    private ValidationHandler $validationHandler;

    /**
     * Collaborator taken from the mappers bundle.
     *
     * @var RegisterMapperInterface
     */
    private readonly RegisterMapperInterface $registerMapper;

    /**
     * Collaborator taken from the mappers bundle.
     *
     * @var SchemaMapperInterface
     */
    private readonly SchemaMapperInterface $schemaMapper;

    /**
     * Collaborator taken from the mappers bundle.
     *
     * @var MagicMapperInterface
     */
    private readonly MagicMapperInterface $objectMapper;

    /**
     * The caller bundle, kept whole: user session, user and group managers, token grant source.
     *
     * @var ObjectCallerServices
     */
    private readonly ObjectCallerServices $caller;

    /**
     * Collaborator taken from the authorisation bundle.
     *
     * @var OrganisationServiceInterface
     */
    private readonly OrganisationServiceInterface $organisationService;

    /**
     * Collaborator taken from the runtime bundle.
     *
     * @var LoggerInterface
     */
    private readonly LoggerInterface $logger;

    /**
     * Collaborator taken from the shaping bundle.
     *
     * @var DateTimeNormalizer
     */
    private readonly DateTimeNormalizer $dateTimeNormalizer;

    /**
     * Collaborator taken from the runtime bundle.
     *
     * @var IAppContainer
     */
    private readonly IAppContainer $container;

    /**
     * Collaborator taken from the history bundle.
     *
     * @var SaveBoundaryInterface|null
     */
    private ?SaveBoundaryInterface $autoTransitions;

    /**
     * The properties the write bundle fills. Not readonly: they are filled once, either by the constructor or
     * on first use from the deferred bundle ({@see self::__get()}), and never reassigned.
     */
    private const WRITE_PROPERTIES = [
        'removal',
        'saveHandler',
        'saveObjectsHandler',
        'validateHandler',
        'lockHandler',
        'validationHandler',
        'autoTransitions',
    ];

    /**
     * Builds the write bundle on the first use of a write property; null once built, or when it came built.
     *
     * @var Closure(): ObjectWriteServices|null
     */
    private ?Closure $deferredWrite = null;

    /**
     * Constructor for ObjectService.
     *
     * The collaborators arrive in four bundles; each is unpacked into its own
     * property here, except the caller bundle, which is kept whole. The write
     * bundle may arrive as a factory (the container registers one): its
     * properties are then filled on first use, so a read never builds the save,
     * removal and history handlers.
     *
     * @param ObjectWriteServices|Closure $write Save, removal and history handlers, or a factory of them.
     * @param ObjectQueryServices         $query    Read, search and shaping handlers.
     * @param ObjectAccessServices        $access   Caller identity and authorisation.
     * @param ObjectPlatformServices      $platform Mappers, storage and runtime services.
     */
    public function __construct(
        ObjectWriteServices|Closure $write,
        ObjectQueryServices $query,
        ObjectAccessServices $access,
        ObjectPlatformServices $platform
    ) {
        $this->takeWrite(write: $write);
        $this->takeQuery(query: $query);
        $this->takeAccess(access: $access);
        $this->takePlatform(platform: $platform);
        $this->finishConstruction();
    }//end __construct()

    /**
     * Build the scoped schema resolver over the mappers just taken, and log that construction completed.
     *
     * @return void
     */
    private function finishConstruction(): void
    {
        $this->scopedSchemaResolver = new RegisterScopedSchemaResolver(
            registerMapper: $this->registerMapper,
            schemaMapper: $this->schemaMapper
        );

        $this->logger->debug(
            message: '[ObjectService] ObjectService constructor completed.',
            context: ['file' => __FILE__, 'line' => __LINE__]
        );
    }//end finishConstruction()

    /**
     * Keep the read, search and shaping collaborators of the query bundle.
     *
     * @param ObjectQueryServices $query The query collaborators.
     *
     * @return void
     */
    private function takeQuery(ObjectQueryServices $query): void
    {
        $this->read               = $query->read;
        $this->search             = $query->search;
        $this->utilityHandler     = $query->shaping->utilityHandler;
        $this->dateTimeNormalizer = $query->shaping->dateTimeNormalizer;
    }//end takeQuery()

    /**
     * Keep the permission, caller and organisation collaborators of the access bundle.
     *
     * @param ObjectAccessServices $access The access collaborators.
     *
     * @return void
     */
    private function takeAccess(ObjectAccessServices $access): void
    {
        $this->permissionHandler   = $access->authorisation->permissionHandler;
        $this->caller              = $access->caller;
        $this->organisationService = $access->authorisation->organisationService;
    }//end takeAccess()

    /**
     * Keep the storage, mappers, logger and container of the platform bundle.
     *
     * @param ObjectPlatformServices $platform The platform collaborators.
     *
     * @return void
     */
    private function takePlatform(ObjectPlatformServices $platform): void
    {
        $this->storage        = $platform->storage;
        $this->registerMapper = $platform->mappers->registerMapper;
        $this->schemaMapper   = $platform->mappers->schemaMapper;
        $this->objectMapper   = $platform->mappers->objectMapper;
        $this->logger         = $platform->runtime->logger;
        $this->container      = $platform->runtime->container;
    }//end takePlatform()

    /**
     * Fill the write properties now, or leave them unset until first use when the bundle is a factory.
     *
     * @param ObjectWriteServices|Closure $write The bundle, or a factory of it.
     *
     * @return void
     */
    private function takeWrite(ObjectWriteServices|Closure $write): void
    {
        if ($write instanceof ObjectWriteServices) {
            $this->assignWrite(write: $write);
            return;
        }

        // An unset typed property sends its first read to __get(), which builds the bundle.
        foreach (self::WRITE_PROPERTIES as $property) {
            unset($this->$property);
        }

        $this->deferredWrite = $write;
    }//end takeWrite()

    /**
     * Fill the write properties from the bundle.
     *
     * @param ObjectWriteServices $write The bundle.
     *
     * @return void
     */
    private function assignWrite(ObjectWriteServices $write): void
    {
        $this->removal = $write->removal;
        $this->saveHandler = $write->save->saveHandler;
        $this->saveObjectsHandler = $write->save->saveObjectsHandler;
        $this->validateHandler = $write->save->validateHandler;
        $this->lockHandler = $write->history->lockHandler;
        $this->validationHandler = $write->save->validationHandler;
        $this->autoTransitions = $write->history->autoTransitions;
    }//end assignWrite()

    /**
     * Build the deferred write bundle on the first read of one of its properties from this class.
     *
     * Only a write property, only while it is still deferred, and only from inside ObjectService: any other
     * read is refused as PHP refuses reading a private property.
     *
     * @param string $name The property read.
     *
     * @return mixed The property's value.
     *
     * @throws Error For any other property, or a read from outside this class.
     */
    public function __get(string $name): mixed
    {
        $factory = $this->deferredWrite;
        $caller  = (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['class'] ?? '');
        if ($factory === null || in_array($name, self::WRITE_PROPERTIES, true) === false || is_a($caller, self::class, true) === false) {
            throw new Error('Cannot access private property '.self::class.'::$'.$name);
        }

        $this->deferredWrite = null;
        $this->assignWrite(write: $factory());
        return $this->$name;
    }//end __get()

    /**
     * The id of the register this service is set to, or null when none is set.
     *
     * @return string|null The register id.
     */
    private function currentRegisterId(): ?string
    {
        $id = $this->currentRegister?->getId();
        if ($id === null) {
            return null;
        }

        return (string) $id;
    }//end currentRegisterId()

    /**
     * Run a callable as a trusted system operation.
     *
     * For app-initiated maintenance that legitimately runs without a user
     * session — repair steps triggered from web requests, event listeners
     * reacting to webcron-created objects, boot-time migrations. Inside the
     * callable, RBAC treats the caller as a trusted system principal
     * (mirroring the existing CLI-cron trust) instead of denying every write
     * as anonymous. The elevation is scoped strictly to the callable and is
     * released even when it throws.
     *
     * Only pass operations whose inputs originate from code or the app's own
     * shipped data — never wrap handling of user-supplied request data.
     *
     * 🔴 REACHABILITY BOUNDARY (ADR-099). This is code-initiated only. It MUST
     * NOT be reachable from:
     *
     *  - a flow node,
     *  - a tool invoked by an agent,
     *  - the handling of an inbound request.
     *
     * The reason is not that those callers are untrusted in principle — it is
     * that all three carry user-authored definitions or user-supplied input, and
     * that this method is sitting right next to every place a missing identity
     * makes something fail. An escape hatch that turns a refusal into a success
     * gets taken. Where an identity cannot be resolved the correct outcome is a
     * refusal naming what is missing; escalating to a userless principal instead
     * answers a different question than the one that was asked.
     *
     * The legitimate callers are installation, migration, repair, and seeding of
     * the application's own shipped data — work that genuinely has no user to
     * act for, because a schema migration runs on nobody's behalf.
     *
     * Enforcement is structural first (the service is not injected into node,
     * tool or endpoint classes) and a gate second. `SystemOperationContextBoundaryTest`
     * pins the current call-site set so that adding one is a deliberate act with
     * a visible diff rather than an accident.
     *
     * @param callable $operation The trusted operation to execute.
     *
     * @return mixed Whatever the callable returns.
     *
     * @spec openspec/specs/delegated-identity/spec.md
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function runAsSystem(callable $operation)
    {
        // NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
        return (new SystemOperationContext())->run($operation);
    }//end runAsSystem()

    /**
     * Run a callable as a NAMED user, with that user's RBAC and multitenancy.
     *
     * The opposite of runAsSystem(): this narrows rather than elevates. It
     * exists because the read side of the query layer has no acting-user
     * parameter at all — `findAll()` and everything under it resolve the
     * subject from the session, and the two handlers that build the RBAC and
     * organisation predicates (MagicRbacHandler, MagicOrganizationHandler) read
     * `IUserSession::getUser()` directly at roughly a dozen points. A caller who
     * has an explicit user in hand therefore has nowhere to put it.
     *
     * Threading a `?IUser` through would mean changing about twenty signatures
     * across six layers plus OrganisationService and its UID-keyed caches, and
     * missing any one of them yields a query that silently disagrees with the
     * others. Setting the session subject for the duration of the call moves
     * every one of those readers in lockstep instead, including the caches,
     * which are keyed by UID and so stay correct by construction.
     *
     * This is the pattern the background jobs already use — see
     * ActorForwardedJob, which sets the actor, runs, and restores in a
     * `finally` so a cron process never carries one job's identity into the
     * next. Restoring the PREVIOUS user rather than clearing means nesting
     * composes correctly.
     *
     * This does not grant anything. If the named user cannot see a row, neither
     * can the callable, also when the caller runs inside a system-operation scope:
     * that scope is lifted for the callable.
     *
     * 🔴 `setVolatileActiveUser()`, NOT `setUser()`. The two differ in one way
     * that matters here: `setUser()` also writes `user_id` into the PHP session,
     * and `lib/base.php` starts a real session on every request but
     * `status.php`. A `finally` covers a throw, but not a fatal and not an
     * `exit()` — so with `setUser()` a dying request leaves the acting identity
     * written into the caller's session, and the response carries a session
     * cookie for it. `setVolatileActiveUser()` (Nextcloud 29.0+; every fleet app
     * declares `min-version="32"`) sets the active user and nothing else, so
     * there is no persisted state to leak in the first place. The restore below
     * is then a correctness measure for the rest of THIS request rather than the
     * only thing standing between a scope and a hijacked session.
     *
     * This is a workaround for a missing parameter, not the end state. ADR-099
     * keeps threading an acting user through the query layer as the target and
     * records why it is not reachable in one change.
     *
     * @param IUser    $user      The user to act as.
     * @param callable $operation The operation to execute as that user.
     *
     * @return mixed Whatever the callable returns.
     *
     * @spec openspec/specs/delegated-identity/spec.md
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function runAs(IUser $user, callable $operation)
    {
        $previousUser = $this->caller->userSession->getUser();
        $this->caller->userSession->setVolatileActiveUser($user);

        try {
            // A system scope would otherwise answer every check for the named user.
            return (new SystemOperationContext())->suspend($operation);
        } finally {
            // ALWAYS restore, including on a throw, so a long-lived process
            // (cron worker, queue runner) never leaks this identity forward.
            // Restore the PREVIOUS user rather than clearing, so that a nested
            // scope returns control to its immediate caller's identity and not
            // to nobody.
            $this->caller->userSession->setVolatileActiveUser($previousUser);
        }
    }//end runAs()

    /**
     * Run a callable AS AN ANONYMOUS CALLER, whatever the session holds.
     *
     * The narrowing counterpart of runAs(): the subject is cleared instead of
     * replaced. Every reader of `IUserSession::getUser()` in the RBAC and
     * organisation layers then sees no user — no admin bypass, no `_owner`
     * grant, no group rules, no `inheritFromPublic` widening — and only the
     * `public` group's rules decide what comes back. The permission caches
     * are keyed by UID and so stay correct by construction, as with runAs().
     *
     * Clearing the subject is not enough on its own. Two guards trust a call
     * WITHOUT a user: the CLI bypass in the RBAC filters and
     * {@see SystemOperationContext}. Under occ or PHPUnit an empty session
     * would therefore be judged as the system, which is the opposite of what
     * is asked. {@see AnonymousEvaluationContext} closes both doors for the
     * duration of the call.
     *
     * A THIRD thing decides access without living on the session: the grant
     * an API token carries ({@see TokenGrantSource}, bound by
     * AuthorizationService before it sets a user). PermissionHandlerInterface consults
     * it ahead of even the admin and owner bypasses, so a request that
     * authenticated with a scoped token would be judged as nobody INTERSECTED
     * WITH THAT TOKEN'S GRANT — narrower than the public answer, and narrower
     * by something the public caller has no way to reproduce. Fail-closed, so
     * never a leak; but this endpoint's contract is that every caller gets the
     * SAME answer, and "same" is broken by narrowing just as surely as by
     * widening. The grant is therefore suspended for the duration too. It is a
     * ceiling on what its holder may do, and inside this scope there is no
     * holder for it to apply to.
     *
     * This exists for public endpoints whose contract is uniform visibility —
     * OpenCatalogi's `/api/search` (SCH-PFTS-001, WOO-536) — where a signed-in
     * administrator must see exactly what an anonymous caller sees. It is a
     * server-side primitive only: nothing in the request can switch it on or
     * off (WOO-578). It restores the previous subject in a `finally`, so
     * nesting composes and a throw never leaks the cleared identity forward.
     *
     * INCOGNITO MODE, NOT setVolatileActiveUser(null). In `Session::getUser()`,
     * a null active user means "not resolved yet", not "no user": the next
     * getUser() re-reads `user_id` from the PHP session and hands back the same
     * signed-in user, so the scope would be a no-op exactly where it must bite
     * (runAs() escapes this only because it writes a NON-null user).
     * `OC_User::isIncognitoMode()` is checked FIRST in getUser() and returns null
     * unconditionally; core uses it to serve a public link while a session exists
     * (ShareController, PublicAuth, BearerAuth). The volatile clear stays as well,
     * so the memoised copy does not survive the scope either. Both are ALWAYS
     * restored, including on a throw (see runAs()), to their PREVIOUS state rather
     * than switched off, so nesting inside a genuinely incognito request composes.
     *
     * @param callable $operation The operation to execute as an anonymous caller.
     *
     * @return mixed Whatever the callable returns.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) Nextcloud offers incognito mode only through OC_User; there is no
     * public API for it.
     */
    #[\Override]
    public function runAsAnonymous(callable $operation)
    {
        $previousIncognito = \OC_User::isIncognitoMode();
        $previousUser      = $this->caller->userSession->getUser();

        \OC_User::setIncognitoMode(true);
        $this->caller->userSession->setVolatileActiveUser(null);

        try {
            return $this->runWithoutTokenGrant(operation: $operation);
        } finally {
            $this->caller->userSession->setVolatileActiveUser($previousUser);
            \OC_User::setIncognitoMode($previousIncognito);
        }
    }//end runAsAnonymous()

    /**
     * Run a callable in an anonymous evaluation context with the request's token grant suspended.
     *
     * The token grant is per-request state on a DI service, not on the session,
     * so neither incognito mode nor the volatile-user clear reaches it.
     * TokenGrantSource restores it in its own `finally`, so the two scopes unwind
     * independently and a throw in either still leaves the request as it found it.
     * `?? null` rather than `=== null`: several unit tests build this service with
     * newInstanceWithoutConstructor(), which leaves every promoted property
     * UNINITIALISED; reading one with `===` raises "must not be accessed before
     * initialization", while `??` answers without throwing.
     *
     * @param callable $operation The operation to execute.
     *
     * @return mixed Whatever the callable returns.
     */
    private function runWithoutTokenGrant(callable $operation): mixed
    {
        $grantSource = ($this->caller->tokenGrantSource ?? null);
        if ($grantSource === null) {
            return (new AnonymousEvaluationContext())->run($operation);
        }

        return $grantSource->runWithoutGrant(
            static fn () => (new AnonymousEvaluationContext())->run($operation)
        );
    }//end runWithoutTokenGrant()

    /**
     * Run a callable acting for one organisation, as a caller who is not a Nextcloud user.
     *
     * For code that serves callers outside Nextcloud's user base, such as a
     * portal account whose organisation the app verified from a signed session
     * or claim. Inside the callable:
     *
     * - the organisation is the caller's organisation for every tenancy
     *   decision: the organisation filter (with its parent chain and shared
     *   master data), the `$organisation` token in read rules, and the
     *   organisation stamped on new objects;
     * - the callable runs as {@see runAsAnonymous()}: the session user, an API
     *   token's grant and the system scope do not apply, so with RBAC on only
     *   `public` rules decide;
     * - the organisation filter cannot be switched off: `_multitenancy: false`,
     *   the admin bypass and rules marked `crossOrganisation` do not widen it.
     *
     * Only PHP code can open the context; nothing in a request can. It is
     * restored when the callable ends, also on a throw, and nested contexts
     * apply the innermost organisation.
     *
     * @param string   $organisationUuid The organisation to act for.
     * @param callable $operation        The operation to run.
     *
     * @return mixed Whatever the callable returns.
     *
     * @throws InvalidArgumentException When the organisation does not exist or is not active.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function runForOrganisation(string $organisationUuid, callable $operation)
    {
        if ($this->organisationService->findContextOrganisation(uuid: $organisationUuid) === null) {
            throw new InvalidArgumentException(
                message: 'Cannot act for organisation "'.$organisationUuid.'": it does not exist or is not active.'
            );
        }

        return (new OrganisationContext())->run(
            $organisationUuid,
            fn () => $this->runAsAnonymous(operation: $operation)
        );
    }//end runForOrganisation()

    /**
     * Run a callable acting for one organisation, as the named app, without a Nextcloud user.
     *
     * Like runForOrganisation(), with one addition: inside the callable a create that
     * the `public` rules refuse is also decided by the schema's rules for the
     * principal `app:<appId>`. A destination app grants that principal on its own
     * schema (`"create": ["app:portaliq"]`) to accept another app's writes into a
     * schema that is closed to the public; withdrawing the grant closes the door.
     *
     * Only create is admitted this way. Reads, updates and deletes are decided
     * exactly as in runForOrganisation(): the session user, an API token's grant
     * and the system scope do not apply, and the organisation filter always does.
     * The system scope is never used, so the boundary of runAsSystem() (ADR-099)
     * is unchanged.
     *
     * @param string   $appId            The Nextcloud app id that acts.
     * @param string   $organisationUuid The organisation to act for.
     * @param callable $operation        The operation to run.
     *
     * @return mixed Whatever the callable returns.
     *
     * @throws InvalidArgumentException When the app id is invalid, or the organisation does not exist or is not active.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) AppPrincipalContext is the static scope helper.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function runForOrganisationAsApp(string $appId, string $organisationUuid, callable $operation)
    {
        if (AppPrincipalContext::isValidAppId(appId: $appId) === false) {
            throw new InvalidArgumentException(
                message: 'Cannot act as app "'.$appId.'": it is not a valid app id.'
            );
        }

        return $this->runForOrganisation(
            organisationUuid: $organisationUuid,
            operation: static fn () => AppPrincipalContext::run($appId, $operation)
        );
    }//end runForOrganisationAsApp()

    /**
     * Set the current register context.
     *
     * @param Register|string|int $register The register object or its ID/UUID
     *
     * @return static Returns self for method chaining
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function setRegister(Register | string | int $register): static
    {
        if (is_string($register) === true || is_int($register) === true) {
            // Resolve the identifier through the mapper. RegisterMapper::find()
            // already provides request-scoped caching (findCache) and supports
            // numeric IDs, UUIDs, and slugs via orX(id, uuid, slug). RBAC and
            // multi-tenancy checks are bypassed: if the user has access to the
            // object, they should be able to access its register.
            $register = $this->registerMapper->find(
                id: $register,
                _rbac: false,
                _multitenancy: false
            );
        }

        $this->currentRegister = $register;

        // ORDER-INDEPENDENCE. `setSchema()` can only scope when a register is
        // already set, so the chain `setSchema($s)->setRegister($r)` resolved the
        // schema against the WHOLE INSTANCE and the register never functioned as a
        // boundary — while reading exactly like the correct order. That inversion
        // is not rare: it is the shape of the copy-pasted `validateObject()` helper
        // in ~24 link controllers and of every resolution in FilesController, i.e.
        // most of the endpoints that take a `{register}/{schema}` path.
        //
        // Re-resolving the pending ref here makes the boundary hold whichever way
        // round the two setters are called, in ONE place, instead of requiring
        // every call site to remember an ordering nothing enforces.
        $this->consumePendingSchemaRef(register: $register);

        return $this;
    }//end setRegister()

    /**
     * Re-resolve a pending schema ref inside the register that was just set.
     *
     * @param Register $register The register now in context.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function consumePendingSchemaRef(Register $register): void
    {
        if ($this->currentSchemaRef === null) {
            return;
        }

        // SINGLE USE. The pending ref belongs to the setSchema() call that
        // created it, and is consumed by the FIRST setRegister() that
        // follows. Clearing it here is what keeps this instance-level state
        // from leaking across unrelated operations: ObjectService is reused
        // for many calls in one process, so a ref left behind by an
        // operation that set a schema and never set a register would be
        // re-resolved against the NEXT caller's register and refuse it.
        // Measured on the shared instance after this scoping landed: a
        // pipelinq repair step seeding `trustConfiguration` was told
        // `posJournalEntryOutbound` is not carried by its register — a slug
        // from an entirely different operation.
        $pendingRef             = $this->currentSchemaRef;
        $this->currentSchemaRef = null;

        // A REF THAT DOES NOT BELONG HERE MUST NOT TAKE THIS CALLER DOWN.
        //
        // Single use bounded the damage to ONE victim. It did not stop the
        // victim being an app that never touched the ref: the pending slug
        // is handed to the first setRegister() that follows, whoever that
        // is, and re-resolving it inside a register that has never heard of
        // it THREW — out of a method whose caller only asked to name its own
        // register.
        //
        // Measured on the development instance 2026-08-27: every public
        // read of a portaliq portal failed with `Schema slug "application"
        // is not carried by register "portaliq"`. The portal served its
        // shell and answered 404 for its own site, menus, pages and
        // glossary — a whole app's public surface down, over a slug it does
        // not own and never asked for. The same failure is recorded above
        // for openconnector and for a pipelinq repair step, so this is the
        // third app to be taken out by a fourth app's leftovers.
        //
        // So a ref that cannot be resolved inside THIS register is dropped
        // rather than thrown on. What is NOT dropped is the consequence: the
        // schema context is cleared with it, so a caller that really did
        // chain `setSchema('typo')->setRegister($r)` still fails — at its
        // operation, with "no schema context", instead of silently reading
        // whichever table a stale context last pointed at. Substituting a
        // wrong-but-plausible schema is the one outcome worse than throwing.
        try {
            $this->currentSchema = $this->scopedSchemaResolver->resolveSchemaWithin(register: $register, schemaRef: $pendingRef);
        } catch (\Throwable $e) {
            $this->currentSchema = null;

            // `$pendingRef` is `int|string` here — `$currentSchemaRef` is
            // `int|string|null` and the null is already excluded above — so
            // the scalar test could only ever be true and the gettype()
            // fallback was unreachable. A defaulted read that can never
            // default reads as a handled edge case that does not exist.
            $this->logDiscardedSchemaRef(pendingRef: (string) $pendingRef, reason: $e);
        }
    }//end consumePendingSchemaRef()

    /**
     * Log a pending schema ref that the current register does not carry.
     *
     * @param string     $pendingRef The discarded ref.
     * @param \Throwable $reason     Why it did not resolve.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function logDiscardedSchemaRef(string $pendingRef, \Throwable $reason): void
    {
        $this->logger->warning(
            message: '[ObjectService] Discarded a pending schema ref that this register does not carry',
            context: [
                'pendingSchemaRef' => $pendingRef,
                'register'         => ($this->currentRegister?->getSlug() ?? (string) $this->currentRegister?->getId()),
                'reason'           => $reason->getMessage(),
                'note'             => 'The ref was left on this shared service by an earlier, unrelated call. '
                    .'If YOUR call chained setSchema()->setRegister(), the schema is now unset and your '
                    .'operation will fail with a missing schema context rather than read the wrong table.',
            ]
        );
    }//end logDiscardedSchemaRef()

    /**
     * Set the current schema context.
     *
     * @param Schema|string|int $schema The schema object or its ID/UUID
     *
     * @return static Returns self for method chaining
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function setSchema(Schema | string | int $schema): static
    {
        // Remember the raw ref so a LATER setRegister() can re-resolve it inside
        // the register the caller names — see setRegister(). An entity argument is
        // already resolved and clears the pending ref.
        $this->currentSchemaRef = null;

        if (is_string($schema) === true || is_int($schema) === true) {
            $this->currentSchemaRef = $schema;
            $schema = $this->resolveSchemaRef(schemaRef: $schema);
        }

        $this->currentSchema = $schema;
        return $this;
    }//end setSchema()

    /**
     * Resolve a schema identifier inside the current register, or globally without one.
     *
     * REGISTER-SCOPED RESOLUTION. SchemaMapper::find() resolves a slug by
     * LOWER(slug) GLOBALLY across every register and app, returning whichever row
     * its tie-break orders first. Naming a register makes it a BOUNDARY: a caller
     * that supplied one must never be served a schema from outside it, so a scoped
     * miss throws instead of falling through. This used to fall back, and the
     * comment called that "transparent". It was not: measured 2026-08-16, register
     * `document` resolved the shared slug `anonymizationLink` to a schema with no
     * table under that register, so slug reads returned EMPTY while real rows sat
     * in the register's own table, indistinguishable from "no objects". The
     * boundary holds for EVERY identifier form (slug, numeric id, uuid) via the
     * shared RegisterScopedSchemaResolver; measured 2026-08-21, `TimeEntry` had
     * resolved to planix's schema instead of hrmq's by id. Callers with no
     * register still resolve globally.
     *
     * @param string|int $schemaRef The schema's id, uuid or slug.
     *
     * @return Schema The resolved schema.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the schema does not exist.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function resolveSchemaRef(string|int $schemaRef): Schema
    {
        if ($this->currentRegister === null) {
            return $this->findSchemaGlobally(schemaRef: $schemaRef);
        }

        return $this->resolveSchemaInCurrentRegister(schemaRef: $schemaRef);
    }//end resolveSchemaRef()

    /**
     * Resolve a schema identifier inside the current register, and drop the pending ref.
     *
     * THE PENDING REF HAS ALREADY DONE ITS JOB HERE. It exists for exactly one
     * case: `setSchema($s)` called before any register is known, so that a LATER
     * `setRegister($r)` can re-resolve $s inside $r. Here a register was already
     * set and the resolution was scoped by it. Leaving the ref set leaks
     * instance-level state across unrelated operations: ObjectService is shared
     * for the whole request, so the NEXT caller's setRegister() re-resolved a
     * finished operation's slug inside a register that never heard of it, and
     * refused that caller. Measured 2026-08-27: buildiq's Application::boot()
     * left `application` pending on every request, so portaliq's PortalResolver
     * was told `Schema slug "application" is not carried by register "portaliq"`
     * and every public portal page 404'd (the same leak reached buildiq and
     * hermiq on the cron path). #2803 cleared the ref on the save path; this is
     * the read path.
     *
     * @param string|int $schemaRef The schema's id, uuid or slug.
     *
     * @return Schema The resolved schema.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the register does not carry the schema.
     */
    private function resolveSchemaInCurrentRegister(string|int $schemaRef): Schema
    {
        $schema = $this->scopedSchemaResolver->resolveSchemaWithin(
            register: $this->currentRegister,
            schemaRef: $schemaRef
        );
        $this->currentSchemaRef = null;

        return $schema;
    }//end resolveSchemaInCurrentRegister()

    /**
     * Resolve a schema identifier across the whole instance.
     *
     * @param string|int $schemaRef The schema's id, uuid or slug.
     *
     * @return Schema The resolved schema.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the schema does not exist.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function findSchemaGlobally(string|int $schemaRef): Schema
    {
        // Resolve the identifier through the mapper. SchemaMapper::find()
        // already provides request-scoped caching (findCache) and supports
        // numeric IDs, UUIDs, and slugs via orX(id, uuid, slug).
        try {
            // Stays global: reached only when no register is set; with one, resolveSchemaRef() scopes the slug
            // first.
            return $this->schemaMapper->find(
                id: $schemaRef,
                _rbac: false,
                _multitenancy: false
            );
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            $this->logSchemaNotFound(schemaRef: $schemaRef, reason: $e);

            // Rethrow the DoesNotExistException so NC's framework dispatcher
            // converts it to a 404 response. Wrapping in ValidationException
            // causes a 500 instead because ValidationException is generic.
            throw $e;
        }//end try
    }//end findSchemaGlobally()

    /**
     * Log a schema identifier that resolves to nothing.
     *
     * @param string|int $schemaRef The schema's id, uuid or slug.
     * @param \Throwable $reason    The lookup failure.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function logSchemaNotFound(string|int $schemaRef, \Throwable $reason): void
    {
        $this->logger->error(
            message: '[ObjectService] Schema not found during setSchema()',
            context: [
                'file'              => __FILE__,
                'line'              => __LINE__,
                'schema_identifier' => $schemaRef,
                'error'             => $reason->getMessage(),
                'trace'             => $reason->getTraceAsString(),
            ]
        );
    }//end logSchemaNotFound()

    /**
     * Drop any schema ref still pending from an earlier, unrelated call.
     *
     * WHY EVERY OPERATION MUST DO THIS FIRST.
     *
     * `setSchema()` leaves a raw ref so a LATER `setRegister()` can re-resolve
     * it inside the register the caller names. That makes the two setters
     * order-independent, which is the point — but the ref is instance state on
     * a service reused for many calls in one process, so it outlives the chain
     * that created it.
     *
     * Making it SINGLE-USE (#2792) bounded the damage to one victim instead of
     * many; it did not remove the victim. The ref is still handed to the FIRST
     * `setRegister()` that follows, whoever that turns out to be. Measured on
     * development 2026-08-22: a leaked `synchronization_contract` ref was
     * re-resolved inside a flow's own target register — a register that had
     * never heard of it — and failed `object-write` mid-run.
     *
     * A pending ref belongs to the fluent chain that created it. An operation
     * that supplies its own scope through its arguments is by definition a new
     * chain, so it starts by discarding whatever was left behind. Callers that
     * really do chain (`setSchema($s)->setRegister($r)`) are unaffected: no
     * operation runs between the two setters.
     *
     * @return void
     *
     * @spec exclude Context hygiene shared by every entry point; no business rule of its own.
     */
    private function discardPendingSchemaRef(): void
    {
        $this->currentSchemaRef = null;
    }//end discardPendingSchemaRef()

    /**
     * Put back the scope an entry point found, after it resolved its own.
     *
     * THE CONTRACT THIS ESTABLISHES.
     *
     * `setRegister()` / `setSchema()` are the CALLER'S way of anchoring this
     * shared service, and they are meant to persist: the fluent pattern
     * `setRegister($r)->setSchema($s)` followed by `findAll()` is how a dozen
     * controllers scope a read, and nothing here changes that.
     *
     * An entry point that takes `register:` / `schema:` ARGUMENTS is a different
     * thing. It is scoping ITSELF, for the duration of one operation, and the
     * scope belongs to that operation — not to whoever calls next. Leaving it
     * behind turns a write into an invisible `setRegister()`/`setSchema()` on a
     * service instance that is reused for the whole request (and, under `occ`,
     * for a whole `upgrade` run).
     *
     * WHY THIS IS NOT HYPOTHETICAL. `find()` has restored its context in a
     * `finally` since BUG-OBJ-13 (openregister#1520). `saveObject()` never did,
     * and openregister#3408 is what that costs: `ImportCredentialBrokerRegister`
     * saved two example objects through
     * `saveObject(register: credential-broker, schema: brokeredcredential)`, and
     * four repair steps later `MigrateRegisterFlowsToTable` — whose own read was
     * unscoped — inherited that pair and copied two `brokeredcredential`
     * examples into `openregister_flows` as flows. Deterministically, on every
     * install and every `occ upgrade`, with no error anywhere.
     *
     * That defect was fixed at its call site. This is the same fix at the source,
     * so the next unscoped reader after a write inherits NOTHING rather than
     * inheriting the write's scope.
     *
     * WHERE THIS IS CALLED FROM. Every entry point that resolves a scope from
     * its own arguments, in a `finally` so a throw restores too: `saveObject()`,
     * `saveObjects()`, `saveObjectsStreaming()`, `patchObject()`,
     * `deleteObject()` and `findSilent()`. `find()` predates this helper and
     * keeps its own inline restore, documented at BUG-OBJ-13.
     *
     * @param Register|null $register The register context to put back.
     * @param Schema|null   $schema   The schema context to put back.
     *
     * @return void
     *
     * @spec exclude Context hygiene shared by every scoping entry point; no business rule of its own.
     */
    private function restoreScopeContext(?Register $register, ?Schema $schema): void
    {
        $this->currentRegister = $register;
        $this->currentSchema   = $schema;
        // The pending ref is CLEARED rather than restored, exactly as find()
        // does: the restored schema is an already-resolved ENTITY, so a
        // surviving raw ref would only give the next setRegister() something
        // unrelated to re-resolve.
        $this->currentSchemaRef = null;
    }//end restoreScopeContext()

    /**
     * Run an operation and put the caller's register and schema back afterwards.
     *
     * @param callable $operation The operation to run.
     *
     * @return mixed Whatever the operation returns.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function preservingScope(callable $operation): mixed
    {
        $previousRegister = $this->currentRegister;
        $previousSchema   = $this->currentSchema;

        try {
            return $operation();
        } finally {
            $this->restoreScopeContext(register: $previousRegister, schema: $previousSchema);
        }
    }//end preservingScope()

    /**
     * Set whichever half of the register and schema context the caller named.
     *
     * @param Register|string|int|null $register The register, if named.
     * @param Schema|string|int|null   $schema   The schema, if named.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function applyScope(Register | string | int | null $register, Schema | string | int | null $schema): void
    {
        if ($register !== null) {
            $this->setRegister(register: $register);
        }

        if ($schema !== null) {
            $this->setSchema(schema: $schema);
        }
    }//end applyScope()

    /**
     * Get the register entity resolved by the last setRegister() call.
     *
     * Exposes the already-resolved entity so callers (e.g. controllers that
     * resolved slugs via setRegister()) can reuse it instead of re-fetching
     * the same register from the database.
     *
     * @return Register|null The current register entity, or null when no register context is set.
     *
     * @spec exclude Context getter exposing the entity resolved by setRegister(); no business rule.
     */
    #[\Override]
    public function getCurrentRegisterEntity(): ?Register
    {
        return $this->currentRegister;
    }//end getCurrentRegisterEntity()

    /**
     * Get the schema entity resolved by the last setSchema() call.
     *
     * Exposes the already-resolved entity so callers (e.g. controllers that
     * resolved slugs via setSchema()) can reuse it instead of re-fetching
     * the same schema from the database.
     *
     * @return Schema|null The current schema entity, or null when no schema context is set.
     *
     * @spec exclude Context getter exposing the entity resolved by setSchema(); no business rule.
     */
    #[\Override]
    public function getCurrentSchemaEntity(): ?Schema
    {
        return $this->currentSchema;
    }//end getCurrentSchemaEntity()

    /**
     * Set the current object context.
     *
     * @param ObjectEntity|string|int $object The object entity or its ID/UUID
     *
     * @return static Returns self for method chaining
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function setObject(ObjectEntity | string | int $object): static
    {
        if (is_string($object) === true || is_int($object) === true) {
            $object = $this->findInCurrentContext(identifier: $object);
        }

        $this->currentObject = $object;
        return $this;
    }//end setObject()

    /**
     * Look up an object by ID or UUID: in the register and schema context when
     * both are set (routes to magic tables for better performance), else
     * without that context.
     *
     * @param string|int $identifier The object's ID or UUID.
     *
     * @return ObjectEntity The object.
     */
    private function findInCurrentContext(string|int $identifier): ObjectEntity
    {
        if ($this->currentRegister !== null && $this->currentSchema !== null) {
            return $this->objectMapper->find(
                identifier: $identifier,
                register: $this->currentRegister,
                schema: $this->currentSchema
            );
        }

        return $this->objectMapper->find($identifier);
    }//end findInCurrentContext()

    /**
     * Whether a sample record would be accepted, without saving it.
     *
     * Runs what a save runs before it writes: the save defaults, the declared
     * bounds, the schema validation (when the schema validates hard, or the
     * sample is a draft), the read-only and lens rules, and then every
     * {@see ObjectSaveCheck} (coded values, concept shapes, dependent
     * values). Writes nothing and dispatches no object event. With an id the
     * sample is merged onto that stored object and checked as an update.
     *
     * The service's current register, schema and object are restored after,
     * so a validate call leaves no state behind.
     *
     * @param array                  $object   The sample record.
     * @param Register|string|int    $register The register (id, uuid or slug).
     * @param Schema|string|int      $schema   The schema (id, uuid or slug).
     * @param string|null            $id       The object the sample updates, or null for a create.
     *
     * @return ObjectValidationVerdict The verdict, one error per refused property.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the object to update does not exist.
     *
     * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
     */
    #[\Override]
    public function validateObject(
        array $object,
        Register | string | int $register,
        Schema | string | int $schema,
        ?string $id=null
    ): ObjectValidationVerdict {
        $previous = [$this->currentRegister, $this->currentSchema, $this->currentSchemaRef, $this->currentObject];
        try {
            $this->setRegister(register: $register);
            $this->setSchema(schema: $schema);
            return $this->sampleVerdict(object: $object, existing: $this->sampleTarget(id: $id));
        } finally {
            [$this->currentRegister, $this->currentSchema, $this->currentSchemaRef, $this->currentObject] = $previous;
        }
    }//end validateObject()

    /**
     * The stored object a sample updates, or null for a create.
     *
     * @param string|null $id The object's id, uuid or slug.
     *
     * @return ObjectEntity|null
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When it does not exist.
     */
    private function sampleTarget(?string $id): ?ObjectEntity
    {
        if ($id === null || $id === '') {
            return null;
        }

        return $this->objectMapper->find(
            $id,
            register: $this->currentRegister,
            schema: $this->currentSchema,
            _rbac: false,
            _multitenancy: false
        );
    }//end sampleTarget()

    /**
     * The verdict on a sample against the current register and schema.
     *
     * @param array             $object   The sample.
     * @param ObjectEntity|null $existing The stored object on an update.
     *
     * @return ObjectValidationVerdict
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SampleValidationErrors is a stateless helper over its arguments; there is nothing to inject.
     */
    private function sampleVerdict(array $object, ?ObjectEntity $existing): ObjectValidationVerdict
    {
        $data = $object;
        if ($existing !== null) {
            $data = array_merge($existing->getObject(), $object);
        }

        [$data, $errors] = $this->preparedSample(data: $data, existing: $existing);
        $errors = array_merge($errors, $this->sampleSchemaViolations(data: $data, existing: $existing));

        return new ObjectValidationVerdict(errors: $errors);
    }//end sampleVerdict()

    /**
     * The sample as the save path would prepare it, and the errors that preparation refused with.
     *
     * @param array             $data     The sample merged over the stored object.
     * @param ObjectEntity|null $existing The stored object on an update.
     *
     * @return array{0: array, 1: array} The prepared (or unchanged) data and its errors.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SampleValidationErrors is a stateless helper over its arguments; there is nothing to inject.
     */
    private function preparedSample(array $data, ?ObjectEntity $existing): array
    {
        try {
            $data = $this->prepareObjectForSave(
                object: $data,
                write: ['uuid' => $existing?->getUuid(), 'isCreate' => $existing === null]
            );
        } catch (ValidationException $refused) {
            return [$data, SampleValidationErrors::fromValidation(exception: $refused)];
        } catch (CustomValidationException $refused) {
            return [$data, SampleValidationErrors::fromCustom(exception: $refused)];
        }

        return [$data, []];
    }//end preparedSample()

    /**
     * The save checks' violations of a sample against the current schema; none
     * without a schema.
     *
     * @param array             $data     The prepared sample.
     * @param ObjectEntity|null $existing The stored object, or null for a create.
     *
     * @return array The violations.
     */
    private function sampleSchemaViolations(array $data, ?ObjectEntity $existing): array
    {
        if ($this->currentSchema === null) {
            return [];
        }

        $checks = $this->container->get(ObjectSaveChecks::class);
        return $checks->violations(object: $data, schema: $this->currentSchema, existing: $existing);
    }//end sampleSchemaViolations()

    /**
     * Get the current object context.
     *
     * @return ObjectEntity|null The current object entity or null if not set.
     *
     * @spec exclude Context getter returning the current object field; no business rule.
     */
    #[\Override]
    public function getObject(): ?ObjectEntity
    {
        // Return the current object context.
        return $this->currentObject;
    }//end getObject()

    /**
     * Finds an object by ID or UUID and renders it.
     *
     * @param int|string                      $id            The object ID or UUID.
     * @param PublishedObjectFindOptions|null $options       Register, schema, extend and files, plus `render`
     *                                                       (false when the caller performs its own single render,
     *                                                       e.g. ObjectsController::show(); permission checks and
     *                                                       read logging still run) and `audit` (false for
     *                                                       machine-to-machine reads inside one operation).
     * @param bool                            $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool                            $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return ObjectEntity|null The rendered object (or the raw entity when `render` is false) or null.
     *
     * @throws Exception If the object is not found.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex permission and context handling requires multiple branches
     * @SuppressWarnings(PHPMD.NPathComplexity)       Multiple optional parameters create many execution paths
     *
     * @spec exclude Facade coordinating GetObject + permission check + RenderObject handlers;
     *   read/RBAC/render behavior owned by object-interactions / rbac-scopes / files-render-extension.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) ObjectFindTarget is a stateless helper over its arguments; there is nothing to inject.
     */
    #[\Override]
    public function find(
        int | string $id,
        ?PublishedObjectFindOptions $options=null,
        bool $_rbac=true,
        bool $_multitenancy=true
    ): ?ObjectEntity {
        $options ??= new ObjectFindOptions();
        $request   = $this->findRequest(id: $id, options: $options)->withAccess(rbac: $_rbac, multitenancy: $_multitenancy);
        $target    = ObjectFindTarget::fromFindOptions(options: $options);
        if ($options->render === false) {
            return $this->findUnrendered(request: $request, target: $target);
        }

        return $this->findRendered(request: $request, target: $target);
    }//end find()

    /**
     * Find one object, check the caller may read it, and render it.
     *
     * BUG-OBJ-13 (openregister#1520): a read MUST NOT leave the shared
     * `currentRegister` / `currentSchema` state mutated for the next caller, so
     * any re-anchoring done for this call stays local to it. A caller that omits
     * register/schema gets MagicMapper's cross-table search, never a previous
     * caller's leftover schema.
     *
     * @param ObjectFindRequest $request What to find and how.
     * @param ObjectFindTarget  $target  The register and schema to find it in.
     *
     * @return ObjectEntity|null The rendered object.
     *
     * @spec exclude Private step of find(); read/RBAC/render behavior owned by object-interactions / rbac-scopes.
     */
    private function findRendered(ObjectFindRequest $request, ObjectFindTarget $target): ?ObjectEntity
    {
        return $this->preservingScope(
            operation: function () use ($request, $target): ObjectEntity {
                $object = $this->loadForFind(request: $request, target: $target);
                $this->assertFindAllowed(object: $object, request: $request);

                return $this->renderFoundObject(object: $object, request: $request);
            }
        );
    }//end findRendered()

    /**
     * Find one object and check the caller may read it, leaving the render to the caller.
     *
     * The caller is the render site itself (ObjectsController::show()): the read
     * path still runs, but the expensive render pass runs once, in the caller.
     * Scope is kept local as in findRendered().
     *
     * @param ObjectFindRequest $request What to find and how.
     * @param ObjectFindTarget  $target  The register and schema to find it in.
     *
     * @return ObjectEntity|null The raw entity.
     *
     * @spec exclude Private step of find(); read/RBAC behavior owned by object-interactions / rbac-scopes.
     */
    private function findUnrendered(ObjectFindRequest $request, ObjectFindTarget $target): ?ObjectEntity
    {
        return $this->preservingScope(
            operation: function () use ($request, $target): ObjectEntity {
                $object = $this->loadForFind(request: $request, target: $target);
                $this->assertFindAllowed(object: $object, request: $request);
                // AVG / GDPR per-access read logging still applies to the read.
                $this->logProcessingRead(object: $object);

                return $object;
            }
        );
    }//end findUnrendered()

    /**
     * Loads the object for find() and anchors the context to it.
     *
     * The pending schema ref is the other half of find()'s isolation: setSchema()
     * remembers its raw ref so a later setRegister() can re-resolve it, and the next
     * thing this method does is call setRegister(). A ref left behind by an unrelated
     * earlier caller would be re-resolved inside THIS call's register and fail on a
     * schema this call never mentioned. find() supplies its own scope through its
     * arguments, so it never inherits a pending one.
     *
     * @param ObjectFindRequest $request What the find() call asked for.
     * @param ObjectFindTarget  $target  The register and schema the call names.
     *
     * @return ObjectEntity The object as read.
     *
     * @spec exclude Private step of find(); read behaviour owned by object-interactions.
     */
    private function loadForFind(ObjectFindRequest $request, ObjectFindTarget $target): ObjectEntity
    {
        $this->discardPendingSchemaRef();

        $scope = $this->cachedFindScope(
            id: $request->id,
            scope: $this->callFindScope(target: $target)
        );

        [$object, $scope] = $this->retrieveForFind(request: $request, scope: $scope);

        $this->anchorToFoundObject(object: $object, scope: $scope);
        $this->rememberUuidScope(id: $request->id);

        return $object;
    }//end loadForFind()

    /**
     * Checks that the user may read this specific object (includes the object owner check).
     *
     * Publication visibility is handled by RBAC conditional rules with the $now variable.
     *
     * @param ObjectEntity      $object  The object as read.
     * @param ObjectFindRequest $request What the find() call asked for.
     *
     * @return void
     *
     * @spec exclude Private step of find(); the read rule itself lives in checkPermission().
     */
    private function assertFindAllowed(ObjectEntity $object, ObjectFindRequest $request): void
    {
        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'read',
            options: new PermissionCheckOptions(objectOwner: $object->getOwner(), object: $object),
            _rbac: $request->rbac
        );
    }//end assertFindAllowed()

    /**
     * The register and schema a find() call names, resolved through the setters.
     *
     * @param ObjectFindTarget $target The register and schema the call names.
     *
     * @return ObjectFindScope The call's scope; an omitted argument stays null.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function callFindScope(ObjectFindTarget $target): ObjectFindScope
    {
        $callRegister = null;
        $callSchema   = null;
        if ($target->register !== null) {
            $this->setRegister(register: $target->register);
            $callRegister = $this->currentRegister;
        }

        if ($target->schema !== null) {
            $this->setSchema(schema: $target->schema);
            $callSchema = $this->currentSchema;
        }

        return new ObjectFindScope(register: $callRegister, schema: $callSchema);
    }//end callFindScope()

    /**
     * The scope a uuid already resolved to earlier in this request, or the call's own scope.
     *
     * Targeting the uuid's true context directly avoids re-missing the scoped lookup (and
     * re-running the cross-table fallback) for every repeated relation resolution of the same
     * uuid under a stale URL scope.
     *
     * @param int|string      $id    The object ID or UUID.
     * @param ObjectFindScope $scope The call's own scope.
     *
     * @return ObjectFindScope The scope to retrieve in.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function cachedFindScope(int | string $id, ObjectFindScope $scope): ObjectFindScope
    {
        if (is_string($id) === false || isset($this->uuidScopeCache[$id]) === false) {
            return $scope;
        }

        $cachedScope  = $this->uuidScopeCache[$id];
        $callRegister = $scope->register;
        if ($cachedScope['register'] !== null) {
            $this->setRegister(register: $cachedScope['register']);
            $callRegister = $this->currentRegister;
        }

        $this->setSchema(schema: $cachedScope['schema']);

        return new ObjectFindScope(register: $callRegister, schema: $this->currentSchema);
    }//end cachedFindScope()

    /**
     * Retrieve the object, retrying without the schema when a uuid misses inside a stale or sibling schema.
     *
     * When the retry is taken, the returned scope is empty so the caller re-anchors to the
     * resolved object's own register and schema.
     *
     * @param ObjectFindRequest $request The find() call.
     * @param ObjectFindScope   $scope   The scope to retrieve in.
     *
     * @return array{0: ObjectEntity, 1: ObjectFindScope} The object and the scope it was found in.
     *
     * @throws OcpDoesNotExistException When the object is not found and no retry applies, or the retry misses too.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function retrieveForFind(ObjectFindRequest $request, ObjectFindScope $scope): array
    {
        try {
            return [$this->getForFind(request: $request, scope: $scope), $scope];
        } catch (OcpDoesNotExistException $e) {
            // A cached scope that no longer resolves (object deleted or moved
            // mid-request) must not pin future lookups to it.
            if (is_string($request->id) === true) {
                unset($this->uuidScopeCache[$request->id]);
            }

            if ($this->mayRetryWithoutSchema(request: $request, scope: $scope) === false) {
                throw $e;
            }

            return $this->retryWithoutSchema(request: $request, scope: $scope);
        }//end try
    }//end retrieveForFind()

    /**
     * Repeats the lookup without the schema, keeping the caller's register.
     *
     * Dropping the register too turns every legitimate miss into an instance-wide union
     * across all magic tables (measured 2026-07-29: ~1.9s of a ~3.0s create).
     *
     * @param ObjectFindRequest $request What the find() call asked for.
     * @param ObjectFindScope   $scope   The scope that missed.
     *
     * @return array{0: ObjectEntity, 1: ObjectFindScope} The object and an empty scope to anchor from.
     *
     * @throws OcpDoesNotExistException When the object does not exist in the register either.
     *
     * @spec exclude Private retry step of find(); read behaviour owned by object-interactions.
     */
    private function retryWithoutSchema(ObjectFindRequest $request, ObjectFindScope $scope): array
    {
        $object = $this->getForFind(
            request: $request,
            scope: new ObjectFindScope(register: $scope->register, schema: null)
        );

        return [$object, new ObjectFindScope(register: null, schema: null)];
    }//end retryWithoutSchema()

    /**
     * Whether a scoped miss may be retried without the schema.
     *
     * Relations reference their target by a globally-unique UUID while the URL or context
     * schema can be stale or a sibling, so only a scoped lookup for a UUID (collision-free,
     * unlike a slug or numeric id) is retried.
     *
     * @param ObjectFindRequest $request The find() call.
     * @param ObjectFindScope   $scope   The scope that missed.
     *
     * @return bool True when the retry applies.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function mayRetryWithoutSchema(ObjectFindRequest $request, ObjectFindScope $scope): bool
    {
        return (($scope->schema !== null || $scope->register !== null)
            && is_string($request->id) === true
            && $this->isUuidFormat(value: $request->id) === true);
    }//end mayRetryWithoutSchema()

    /**
     * One get-handler lookup for a find() call; both scope parts null means MagicMapper's cross-table search.
     *
     * @param ObjectFindRequest $request The find() call.
     * @param ObjectFindScope   $scope   The scope to look in.
     *
     * @return ObjectEntity The object.
     *
     * @throws OcpDoesNotExistException When the object is not found in that scope.
     * @throws TypeError                When the id is not a string: the get handler reads by string id only.
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function getForFind(ObjectFindRequest $request, ObjectFindScope $scope): ObjectEntity
    {
        if (is_string($request->id) === false) {
            throw new TypeError('GetObject::find(): Argument #1 ($id) must be of type string, '.get_debug_type($request->id).' given');
        }

        return $this->read->getHandler->find(request: $request, scope: new ReadScope(register: $scope->register, schema: $scope->schema));
    }//end getForFind()

    /**
     * Point the current schema / register at the found object's own context where the scope left it open.
     *
     * The ids come off the OBJECT ROW, which is ground truth: the row physically lives in
     * `oc_openregister_table_<register>_<schema>`. They are therefore NOT re-scoped against
     * `register->getSchemas()` the way a caller-supplied ref is, because a stale linkage list
     * would make an object that demonstrably exists unreadable. Hence the direct assignment
     * instead of setSchema()/setRegister(). find() undoes this in its `finally`.
     *
     * @param ObjectEntity    $object The found object.
     * @param ObjectFindScope $scope  The scope it was found in.
     *
     * @return void
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function anchorToFoundObject(ObjectEntity $object, ObjectFindScope $scope): void
    {
        if ($scope->schema === null) {
            $this->anchorToFoundSchema(object: $object);
        }

        $registerRef = $object->getRegister();
        if ($scope->register === null && $registerRef !== null && $registerRef !== '') {
            $this->currentRegister = $this->registerMapper->find(
                id: $registerRef,
                _rbac: false,
                _multitenancy: false
            );
        }
    }//end anchorToFoundObject()

    /**
     * Make the found object's own schema the current one.
     *
     * @param ObjectEntity $object The found object.
     *
     * @return void
     */
    private function anchorToFoundSchema(ObjectEntity $object): void
    {
        $this->currentSchema    = $this->schemaMapper->find(
            id: $object->getSchema(),
            _rbac: false,
            _multitenancy: false
        );
        $this->currentSchemaRef = null;
    }//end anchorToFoundSchema()

    /**
     * Remember a uuid's resolved register and schema for the rest of the request.
     *
     * Only uuids are cached: they are globally unique, unlike slugs or numeric per-table ids.
     *
     * @param int|string $id The object ID or UUID.
     *
     * @return void
     *
     * @spec exclude Part of the find() facade; read behaviour owned by object-interactions.
     */
    private function rememberUuidScope(int | string $id): void
    {
        if (is_string($id) === true
            && $this->isUuidFormat(value: $id) === true
            && $this->currentSchema !== null
        ) {
            $this->uuidScopeCache[$id] = [
                'register' => $this->currentRegister,
                'schema'   => $this->currentSchema,
            ];
        }
    }//end rememberUuidScope()

    /**
     * Log the processing read and render the found object in its current register and schema.
     *
     * @param ObjectEntity      $object  The found object.
     * @param ObjectFindRequest $request The find() call.
     *
     * @return ObjectEntity The rendered object.
     *
     * @throws RuntimeException When no schema is set.
     *
     * @spec exclude Part of the find() facade; render behaviour owned by files-render-extension.
     */
    private function renderFoundObject(ObjectEntity $object, ObjectFindRequest $request): ObjectEntity
    {
        $renderRequest = $this->foundObjectRenderRequest(request: $request);

        // AVG / GDPR per-access read logging (verwerkingenlogging). Fail-soft and
        // gated on the schema's `x-openregister-processing` opt-in.
        $this->logProcessingRead(object: $object);

        return $this->read->renderHandler->render(
            entity: $object,
            request: $renderRequest,
            _rbac: $request->rbac,
            _multitenancy: $request->multitenancy
        );
    }//end renderFoundObject()

    /**
     * The render request for a found object, preloading the current register and schema.
     *
     * @param ObjectFindRequest $request The find request; its `extend` selects what to render.
     *
     * @return RenderRequest
     *
     * @throws RuntimeException When no schema is current.
     */
    private function foundObjectRenderRequest(ObjectFindRequest $request): RenderRequest
    {
        $registers = null;
        if ($this->currentRegister !== null) {
            $registers = [$this->currentRegister->getId() => $this->currentRegister];
        }

        if ($this->currentSchema === null) {
            throw new RuntimeException('Schema must be set before rendering entity.');
        }

        return new RenderRequest(
            selection: new RenderSelection(extend: $request->extend, filter: [], fields: [], unset: []),
            preloads: new RenderPreloads(registers: $registers, schemas: [$this->currentSchema->getId() => $this->currentSchema], objects: []),
            path: new RenderPath(depth: 0, visitedIds: [])
        );
    }//end foundObjectRenderRequest()

    /**
     * Record an AVG processing-log entry for a single object read.
     *
     * Lazily resolves ProcessingLogService from the container (mirrors
     * the audit-trail attribution resolver) so this stays an additive,
     * fail-soft hook with no new constructor dependency and no circular
     * risk. The service itself gates on the schema opt-in and swallows
     * its own errors; the wrapping try/catch is belt-and-braces so a
     * misconfigured container can never break a read.
     *
     * @param ObjectEntity $object The object that was read.
     *
     * @return void
     *
     * @spec openspec/specs/avg-verwerkingsregister/spec.md
     * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
     */
    private function logProcessingRead(ObjectEntity $object): void
    {
        // Through the one read registration (read-history-on-audit-trail),
        // which delegates to ProcessingLogService unchanged: same opt-in,
        // same storage, same retention, same readers.
        try {
            $this->container->get(ProcessingReadsInterface::class)
                ->registerProcessingRead(object: $object);
        } catch (\Throwable $e) {
            // Fail-soft: read logging never breaks or slows the read path.
            $this->logger->debug(
                message: '[AVG] processing-log read hook skipped',
                context: ['exception' => $e->getMessage()]
            );
        }

    }//end logProcessingRead()

    /**
     * AVG / GDPR read logging for a list or search result.
     *
     * @param mixed                $objects The listed objects; anything but an array is not a list and is skipped.
     * @param array<string, mixed> $query   The query parameters of the list or search.
     *
     * @return void
     *
     * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-reads-of-personal-data-are-registered-through-the-one-read-registration
     */
    private function logProcessingReadList(mixed $objects, array $query): void
    {
        if (is_array($objects) === false) {
            return;
        }

        try {
            $this->container->get(ProcessingReadsInterface::class)
                ->registerQueriedRead(objects: $objects, query: $query);
        } catch (\Throwable $e) {
            // Fail-soft: read logging never breaks the list.
            $this->logger->debug(
                message: '[AVG] processing-log list read hook skipped',
                context: ['exception' => $e->getMessage()]
            );
        }
    }//end logProcessingReadList()

    /**
     * Gets an object by its ID without creating an audit trail.
     *
     * Only for a read the audit trail already covers or that serves no one:
     * a re-read inside a write that is itself audited, a system job, or a
     * lookup that hands nothing on. A read whose object is served to a
     * caller uses find(). Every caller in lib/ is listed, with its reason, in
     * tests/Unit/Architecture/UnauditedReadCallersTest.php, which fails on a
     * new one.
     *
     * @param string                          $id            The ID of the object to get.
     * @param PublishedObjectFindOptions|null $options       Register, schema, extend and files; render and audit are ignored.
     * @param bool                            $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool                            $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return ObjectEntity The retrieved object.
     *
     * @throws Exception If there is an error during retrieval.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @spec exclude Facade variant of find() that skips audit logging; read behavior owned by object-interactions / audit-trail-immutable.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) ObjectFindTarget is a stateless helper over its arguments; there is nothing to inject.
     */
    #[\Override]
    public function findSilent(
        string $id,
        ?PublishedObjectFindOptions $options=null,
        bool $_rbac=true,
        bool $_multitenancy=true
    ): ObjectEntity {
        $options ??= new ObjectFindOptions();
        $request   = $this->findRequest(id: $id, options: $options)->withAccess(rbac: $_rbac, multitenancy: $_multitenancy);

        // The read goes through findWithoutAudit(), so it never writes an audit entry, whatever the options say.
        return $this->findWithoutAudit(request: $request, target: ObjectFindTarget::fromFindOptions(options: $options));
    }//end findSilent()

    /**
     * The find request the options describe, with both access checks on.
     *
     * @param int|string                 $id      The object ID or UUID.
     * @param PublishedObjectFindOptions $options What to retrieve with it.
     *
     * @return ObjectFindRequest
     */
    private function findRequest(int|string $id, PublishedObjectFindOptions $options): ObjectFindRequest
    {
        return new ObjectFindRequest(
            id: $id,
            extend: $options->extend,
            files: $options->files,
            rbac: true,
            multitenancy: true,
            audit: $options->audit
        );
    }//end findRequest()

    /**
     * Find one object without writing an audit row.
     *
     * Same contract as find(), which has restored its context since
     * BUG-OBJ-13. findSilent() differs from find() only in skipping the
     * audit row; there is no reason for it to differ in what it leaves
     * behind. See restoreScopeContext().
     *
     * @param ObjectFindRequest $request What to find and how; its id is a string.
     * @param ObjectFindTarget  $target  The register and schema to find it in.
     *
     * @return ObjectEntity The object.
     *
     * @spec exclude Private step of findSilent(); read behavior owned by the GetObject handler.
     */
    private function findWithoutAudit(ObjectFindRequest $request, ObjectFindTarget $target): ObjectEntity
    {
        return $this->preservingScope(
            operation: function () use ($request, $target): ObjectEntity {
                $this->discardPendingSchemaRef();
                $this->applyScope(register: $target->register, schema: $target->schema);

                return $this->read->getHandler->findSilent(
                    request: $this->unaudited(request: $request),
                    scope: new ReadScope(register: $this->currentRegister, schema: $this->currentSchema)
                );
            }
        );
    }//end findWithoutAudit()

    /**
     * The same find request with a string id and without an audit entry.
     *
     * @param ObjectFindRequest $request The request as the caller made it.
     *
     * @return ObjectFindRequest
     */
    private function unaudited(ObjectFindRequest $request): ObjectFindRequest
    {
        return new ObjectFindRequest(
            id: (string) $request->id,
            extend: $request->extend,
            files: $request->files,
            rbac: $request->rbac,
            multitenancy: $request->multitenancy,
            audit: false
        );
    }//end unaudited()

    /**
     * Find all objects matching the configuration.
     *
     * @param array $config        Configuration array containing:
     *                             - limit: Maximum number of
     *                             objects to return - offset:
     *                             Number of objects to skip -
     *                             filters: Filter criteria -
     *                             sort: Sort criteria - search:
     *                             Search term - extend:
     *                             Properties to extend - files:
     *                             Whether to include file
     *                             information - uses: Filter by
     *                             object usage - register:
     *                             Optional register to filter by
     *                             - schema: Optional schema to
     *                             filter by - unset: Fields to
     *                             unset from results - fields:
     *                             Fields to include in results -
     *                             ids: Array of IDs or UUIDs to
     *                             filter by
     * @param bool  $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool  $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return array Array of objects matching the configuration
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex configuration handling requires multiple branches
     * @SuppressWarnings(PHPMD.NPathComplexity)       Many configuration options create many execution paths
     *
     * @spec exclude Facade preparing config then delegating to the GetObject handler; list/search behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true): array
    {
        return $this->findAllRendered(config: $config, access: new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy));
    }//end findAll()

    /**
     * Load the rows of one findAll() call and render them.
     *
     * @param array       $config The findAll() configuration (filters, limit, offset, extend, ...).
     * @param AccessFlags $access The caller's RBAC and multitenancy flags.
     *
     * @return array The rendered objects.
     *
     * @spec exclude Private step of findAll(); list/render behaviour owned by the render handler.
     */
    private function findAllRendered(array $config, AccessFlags $access): array
    {
        $this->discardPendingSchemaRef();
        // Prepare configuration and set context.
        $config = $this->prepareFindAllConfig(config: $config);

        // Render via renderRows, which batch-preloads ALL related objects in
        // one query before the per-row render (optimize-object-render-hot-path).
        // A previous code path pre-resolved registers/schemas and looped
        // renderEntity() per row, causing an N+1 on any `?_extend=` list.
        // renderRows() performs the identical per-row renderEntity() rendering,
        // only with the relation/file caches pre-warmed, so output is unchanged;
        // registers/schemas were a pre-resolution optimization renderEntity()
        // reproduces internally, not a correctness input.
        // The selection keeps findAll()'s mapping as it was: `unset` reaches the filter slot.
        $selection = RenderSelection::fromQuery(
            query: ['_filter' => ($config['unset'] ?? null), '_fields' => ($config['fields'] ?? null)],
            extend: ($config['extend'] ?? [])
        );
        return $this->read->renderHandler->renderRows(
            entities: $this->loadFindAllRows(config: $config, access: $access),
            selection: $selection,
            _rbac: $access->rbac,
            _multitenancy: $access->multitenancy
        );
    }//end findAllRendered()

    /**
     * Load the rows of a findAll() call through the handler.
     *
     * The resolved register and schema go along so MagicMapper::findAll does not
     * bail out with "called without register/schema context".
     *
     * @param array       $config The prepared findAll() configuration.
     * @param AccessFlags $access Whether RBAC and multitenancy apply.
     *
     * @return array The object entities.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function loadFindAllRows(array $config, AccessFlags $access): array
    {
        return $this->read->getHandler->findAll(
            request: $this->findAllSelection(config: $config),
            _rbac: $access->rbac,
            _multitenancy: $access->multitenancy
        );
    }//end loadFindAllRows()

    /**
     * The listing a findAll() configuration asks for, scoped to the current register and schema.
     *
     * @param array $config The prepared findAll() configuration.
     *
     * @return ObjectListRequest The handler request.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function findAllSelection(array $config): ObjectListRequest
    {
        return new ObjectListRequest(
            query: new ListQuery(
                limit: ($config['limit'] ?? ListQuery::UNBOUNDED),
                offset: ($config['offset'] ?? null),
                filters: ($config['filters'] ?? []),
                sort: ($config['sort'] ?? []),
                search: ($config['search'] ?? null)
            ),
            scope: new ReadScope(register: $this->currentRegister, schema: $this->currentSchema),
            selection: new ObjectSelection(ids: ($config['ids'] ?? null), uses: ($config['uses'] ?? null)),
            files: ($config['files'] ?? false)
        );
    }//end findAllSelection()

    /**
     * Prepare findAll configuration and set context.
     *
     * @param array $config Configuration array
     *
     * @return array Prepared configuration
     */
    private function prepareFindAllConfig(array $config): array
    {
        // Convert extend to an array if it's a string.
        if (($config['extend'] ?? null) !== null && is_string($config['extend']) === true) {
            $config['extend'] = explode(',', $config['extend']);
        }

        $this->applyScope(
            register: $this->scalarFilter(config: $config, key: 'register'),
            schema: $this->scalarFilter(config: $config, key: 'schema')
        );

        return $config;
    }//end prepareFindAllConfig()

    /**
     * Read a filter that names one register or schema, not a list and not empty.
     *
     * @param array  $config The findAll() configuration.
     * @param string $key    The filter name.
     *
     * @return mixed The filter value, or null when it names nothing.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @see  https://github.com/ConductionNL/openregister/issues/2426
     */
    private function scalarFilter(array $config, string $key): mixed
    {
        // Where a caller may name the register or schema, most specific first:
        // `filters`, then `filters.@self` (pipelinq's POS line lookups), then the
        // top-level key findAll()'s docblock documents. Without the last read a
        // documented `findAll(['schema' => 7])` ran unscoped and matched nothing.
        $candidates = [
            ($config['filters'][$key] ?? null),
            ($config['filters']['@self'][$key] ?? null),
            ($config[$key] ?? null),
        ];
        foreach ($candidates as $value) {
            if (is_array($value) === false && empty($value) === false) {
                return $value;
            }
        }

        return null;
    }//end scalarFilter()

    /**
     * Counts the number of objects matching the given criteria.
     *
     * @param array $config Configuration array containing:
     *                      - limit: Maximum number of objects to return
     *                      - offset: Number of objects to skip
     *                      - filters: Filter criteria
     *                      - sort: Sort criteria
     *                      - search: Search term
     *                      - extend: Properties to extend
     *                      - files: Whether to include file information
     *                      - uses: Filter by object usage
     *                      - register: Optional register to filter by
     *                      - schema: Optional schema to filter by
     *                      - unset: Fields to unset from results
     *                      - fields: Fields to include in results
     *                      - ids: Array of IDs or UUIDs to filter by
     *
     * @return int The number of matching objects.
     *
     * @throws \Exception If register or schema is not set
     *
     * @spec exclude Facade injecting register/schema context then delegating to ObjectMapper::countAll(); count behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function count(
        array $config=[]
    ): int {
        $this->discardPendingSchemaRef();
        // Scope the count to the current register/schema context (set via
        // setRegister()/setSchema()) by passing them to the mapper as typed
        // params. Without them MagicMapper::countAll() sums EVERY register/schema
        // table — i.e. the whole instance — so a context-scoped caller would get
        // the global object total instead of its own. Any extra ad-hoc filters
        // travel in $config['filters'] and are applied within the scoped table(s).
        unset($config['limit']);

        $named = $this->countNamedTable(config: $config);
        if ($named !== null) {
            return $named;
        }

        return $this->objectMapper->countAll(
            _filters: $config['filters'] ?? [],
            schema: $this->currentSchema,
            register: $this->currentRegister
        );
    }//end count()

    /**
     * Count the one table a count's filters name, as findAll() reads it.
     *
     * Without it a count whose filters name one register and one schema, but that
     * set no context, probed every magic table (pipelinq's blast list: 0.6 s for 3 rows).
     * The caller's context is put back afterwards.
     *
     * @param array $config The count() configuration.
     *
     * @return int|null The count, or null when the filters do not name one resolvable table.
     *
     * @spec openspec/specs/object-interactions/spec.md
     */
    private function countNamedTable(array $config): ?int
    {
        $register = $this->scalarFilter(config: $config, key: 'register');
        $schema   = $this->scalarFilter(config: $config, key: 'schema');
        if ($register === null || $schema === null) {
            return null;
        }

        try {
            return $this->preservingScope(operation: fn (): int => $this->countInConfigScope(config: $config));
        } catch (OcpDoesNotExistException | SchemaNotInRegisterException $e) {
            return null;
        }
    }//end countNamedTable()

    /**
     * Scope to the config's register and schema, then count the objects that match its filters.
     *
     * The caller has checked that both are named; scalarFilter() reads only the config.
     *
     * @param array $config The count config; its `filters` narrow the count.
     *
     * @return int
     */
    private function countInConfigScope(array $config): int
    {
        $this->applyScope(
            register: $this->scalarFilter(config: $config, key: 'register'),
            schema: $this->scalarFilter(config: $config, key: 'schema')
        );
        return $this->objectMapper->countAll(
            _filters: ($config['filters'] ?? []),
            schema: $this->currentSchema,
            register: $this->currentRegister
        );
    }//end countInConfigScope()

    /**
     * Find objects by their relations.
     *
     * @param string $search       The URI or UUID to search for in relations
     * @param bool   $partialMatch No effect: every lookup matches the UUID anywhere in a row. Kept for callers.
     *
     * @return \OCA\OpenRegister\Db\ObjectEntity[]
     *
     * @psalm-return list<\OCA\OpenRegister\Db\ObjectEntity>
     *
     * @spec exclude One-line delegation to ObjectMapper::findByRelation(); relation lookup owned by nextcloud-entity-relations.
     */
    #[\Override]
    public function findByRelations(string $search, bool $partialMatch=true): array
    {
        // Use the findByRelation method from MagicMapper to find objects by their relations.
        return $this->objectMapper->findByRelation(uuid: $search);
    }//end findByRelations()

    /**
     * Get logs for an object.
     *
     * @param string $uuid          The UUID of the object
     * @param array  $filters       Optional filters to apply
     * @param bool   $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool   $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return \OCA\OpenRegister\Db\AuditTrail[] Array of log entries
     *
     * @psalm-return array<\OCA\OpenRegister\Db\AuditTrail>
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @spec exclude Find-then-delegate to GetObject::findLogs(); audit-log read owned by audit-trail-immutable.
     */
    #[\Override]
    public function getLogs(string $uuid, array $filters=[], bool $_rbac=true, bool $_multitenancy=true): array
    {
        return $this->read->getHandler->findLogs(object: $this->logsSubject(uuid: $uuid, filters: $filters), filters: $filters);
    }//end getLogs()

    /**
     * The object whose trail getLogs() reads.
     *
     * Looked up in one table when the caller names it (the filters' register and
     * schema, else the pair set on this service), instead of across every magic
     * table. A miss there falls back to the scan: a moved object keeps its uuid.
     *
     * @param string $uuid    The object's uuid.
     * @param array  $filters The getLogs() filters.
     *
     * @return ObjectEntity The object.
     *
     * @throws OcpDoesNotExistException When no table holds it.
     */
    private function logsSubject(string $uuid, array $filters): ObjectEntity
    {
        try {
            [$register, $schema] = $this->logsContext(filters: $filters);
            if ($register !== null && $schema !== null) {
                return $this->objectMapper->find(identifier: $uuid, register: $register, schema: $schema);
            }
        } catch (OcpDoesNotExistException) {
            // Not in the named table (or no such table): scan below.
        }

        return $this->objectMapper->find($uuid);
    }//end logsSubject()

    /**
     * The register and schema the logs filters name, both looked up without
     * access checks; the current ones when the filters do not name both.
     *
     * @param array $filters The logs filters.
     *
     * @throws OcpDoesNotExistException When a named register or schema does not exist.
     *
     * @return array{0: Register|null, 1: Schema|null} The register and the schema.
     */
    private function logsContext(array $filters): array
    {
        if (is_scalar($filters['register'] ?? null) === false || is_scalar($filters['schema'] ?? null) === false) {
            return [$this->currentRegister, $this->currentSchema];
        }

        return [
            $this->registerMapper->find(id: (string) $filters['register'], _rbac: false, _multitenancy: false),
            $this->schemaMapper->find(id: (string) $filters['schema'], _rbac: false, _multitenancy: false),
        ];
    }//end logsContext()

    /**
     * Saves an object from an array or ObjectEntity.
     *
     * @param array|ObjectEntity       $object   The object data to save or ObjectEntity instance.
     * @param array|null               $extend   Properties to extend the object with.
     * @param Register|string|int|null $register The register object or its ID/UUID.
     * @param Schema|string|int|null   $schema   The schema object or its ID/UUID.
     * @param string|null              $uuid     The UUID of the object to update (if updating).
     * @param bool                     $_rbac     Whether to apply RBAC checks (default: true).
     * @param bool                     $_multitenancy    Whether to apply multitenancy filtering (default: true).
     *
     * @return ObjectEntity The saved object.
     *
     * @throws Exception If there is an error during save
     * @throws \OCA\OpenRegister\Exception\ObjectExistsException When $failIfExists is true and the identifier is already taken.
     */

    /**
     * Save a single object (HIGH-LEVEL ORCHESTRATION METHOD)
     *
     * ARCHITECTURAL ROLE:
     * This is a high-level orchestration method that handles context management, permission checks,
     * and delegates the actual saving logic to the SaveObject handler. It manages the application
     * state and cross-cutting concerns before and after the save operation.
     *
     * RESPONSIBILITY SEPARATION:
     * - ObjectService.saveObject() = Context setup, RBAC, state management, rendering
     * - SaveObject.saveObject() = Actual saving logic, relations, validation, database operations
     *
     * WORKFLOW:
     * 1. Set register/schema context
     * 2. Handle ObjectEntity input conversion
     * 3. Perform RBAC permission checks
     * 4. Delegate to SaveObject handler for actual saving
     * 5. Render and return the result
     *
     * FOR BULK OPERATIONS: Use saveObjects() method for optimized bulk processing
     *
     * @param array|ObjectEntity         $object        The object data to save or ObjectEntity instance
     * @param PublishedObjectSaveOptions $options       The register and schema (object or ID/UUID), the UUID of the
     *                                                  object to update, the properties to extend the result with,
     *                                                  the files uploaded from multipart/form-data, the save policy
     *                                                  (events and audit, validation, insert-only, duplicate
     *                                                  override) and the actor (explicit acting user, explicit or
     *                                                  SYSTEM owner of a new row). See SavePolicy and SaveActor.
     * @param bool                       $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool                       $_multitenancy Whether to apply multitenancy filtering (default: true)
     * @param ObjectAccess|null          $access        Which access checks apply; when given it is used instead of the two flags
     *
     * @return ObjectEntity The saved and rendered object
     *
     * @throws Exception If there is an error during save
     *
     * @TODO Add property-level RBAC validation here
     * Before saving object data, check if user has permission to create/update specific properties
     * based on property-level authorization arrays in the schema.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    #[\Override]
    public function saveObject(
        array | ObjectEntity $object,
        PublishedObjectSaveOptions $options=new ObjectSaveOptions(),
        bool $_rbac=true,
        bool $_multitenancy=true,
        ?ObjectAccess $access=null
    ): ObjectEntity {
        $access ??= ObjectAccess::fromFlags(rbac: $_rbac, multitenancy: $_multitenancy);
        return $this->saveAtTransitionBoundary(
            object: $object,
            options: $this->saveRunOptions(
                options: $options,
                rbac: $access->checksRbac(),
                multitenancy: $access->scopesTenancy()
            )
        );
    }//end saveObject()

    /**
     * The options array a save run reads, built from the published save options.
     *
     * @param PublishedObjectSaveOptions $options      The published save options.
     * @param bool                       $rbac         Whether RBAC checks apply.
     * @param bool                       $multitenancy Whether multitenancy filtering applies.
     *
     * @return array<string, mixed> The save run's options.
     *
     * @spec exclude Private step of saveObject(); maps the value objects onto the run's option keys.
     */
    private function saveRunOptions(PublishedObjectSaveOptions $options, bool $rbac, bool $multitenancy): array
    {
        return [
            'extend'        => $options->extend,
            'register'      => $options->target->register,
            'schema'        => $options->target->schema,
            'uuid'          => $options->uuid,
            '_rbac'         => $rbac,
            '_multitenancy' => $multitenancy,
            'uploadedFiles' => $options->uploadedFiles,
        ] + self::savePolicyOptions(policy: $options->policy) + self::saveActorOptions(actor: $options->actor);
    }//end saveRunOptions()

    /**
     * The save run's option keys that come from the save policy.
     *
     * @param PublishedSavePolicy $policy The save policy.
     *
     * @return array<string, mixed> The silent, validation, fail-if-exists and dedup-override options.
     *
     * @spec exclude Private step of saveObject(); maps the value object onto option keys.
     */
    private static function savePolicyOptions(PublishedSavePolicy $policy): array
    {
        return [
            'silent'         => $policy->silent,
            '_validation'    => $policy->validation,
            'failIfExists'   => $policy->failIfExists,
            '_dedupOverride' => $policy->dedupOverride,
        ];
    }//end savePolicyOptions()

    /**
     * The save run's option keys that come from the save actor.
     *
     * @param PublishedSaveActor $actor The save actor.
     *
     * @return array<string, mixed> The current user, unowned, owner and organisation options.
     *
     * @spec exclude Private step of saveObject(); maps the value object onto option keys.
     */
    private static function saveActorOptions(PublishedSaveActor $actor): array
    {
        return [
            'currentUser'   => $actor->currentUser,
            '_unowned'      => $actor->unowned,
            '_owner'        => $actor->owner,
            '_organisation' => $actor->organisation,
        ];
    }//end saveActorOptions()

    /**
     * Runs one save inside the automatic-transition boundary, with its scope kept local.
     *
     * A SAVE SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER. See restoreScopeContext()
     * for the contract and for openregister#3408, the defect this leak produced. A caller
     * that anchored the service with setRegister()/setSchema() and then saves WITHOUT
     * naming a scope is unaffected: the snapshot and the restore are the same context.
     *
     * Leaving the OUTERMOST boundary is the first moment at which this write is finished
     * in every sense that matters: the object row, its audit row, and the second update a
     * file-bearing save makes from an in-memory entity. A move applied any earlier is lost
     * to that second write. See AutoTransitionPass.
     *
     * @param array|ObjectEntity $object  The object to save.
     * @param array              $options The arguments of the saveObject() call.
     *
     * @phpstan-param array<array-key, mixed>|ObjectEntity $object
     * @phpstan-param array<string, mixed>                 $options
     * @psalm-param   array<array-key, mixed>|ObjectEntity $object
     * @psalm-param   array<string, mixed>                 $options
     *
     * @return ObjectEntity The rendered object, or the automatic move's result when one applied.
     *
     * @spec exclude Private step of saveObject(); write behaviour owned by the save handler.
     */
    private function saveAtTransitionBoundary(array | ObjectEntity $object, array $options): ObjectEntity
    {
        $this->autoTransitions?->enter();

        try {
            $result = $this->preservingScope(
                operation: fn (): ObjectEntity => $this->saveWithinScope(object: $object, options: $options)
            );
        } finally {
            // Always in a `finally`, never conditionally: an unbalanced enter
            // would leave the pass believing a boundary is still open, and
            // nothing in this request would ever drain again.
            $automatic = ($this->autoTransitions?->leave() ?? []);
        }

        if ($this->autoTransitions === null) {
            return $result;
        }

        return $this->autoTransitions->preferAutomatic(saved: $result, applied: $automatic);
    }//end saveAtTransitionBoundary()

    /**
     * Run one save inside the scope saveObject() opened: check, prepare, persist, invalidate, render.
     *
     * @param array|ObjectEntity $object  The object data or entity to save.
     * @param array              $options The saveObject() arguments other than the object, by name.
     *
     * @return ObjectEntity The saved and rendered object
     *
     * @throws Exception If there is an error during save
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe marks are static timing probes
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function saveWithinScope(array | ObjectEntity $object, array $options): ObjectEntity
    {
        $run = $this->openSaveRun(object: $object, options: $options);
        $this->authoriseSaveTarget(run: $run);
        $this->cascadeAndPrepareSave(run: $run);

        return $this->renderSave(run: $run, saved: $this->persistSave(run: $run));
    }//end saveWithinScope()

    /**
     * Sets the context of one save and reads its identifier.
     *
     * The folder-access revalidation cache is bound to this single save call (not the
     * whole FileService/request lifetime), so a cascade save that moves or trashes a
     * folder mid-request can't be waved through on a stale "accessible" verdict from an
     * earlier write.
     *
     * @param array|ObjectEntity $object  The object to save.
     * @param array              $options The arguments of the saveObject() call.
     *
     * @phpstan-param array<array-key, mixed>|ObjectEntity $object
     * @phpstan-param array<string, mixed>                 $options
     * @psalm-param   array<array-key, mixed>|ObjectEntity $object
     * @psalm-param   array<string, mixed>                 $options
     *
     * @return ObjectSaveRun The save, with its normalised object and identifier.
     *
     * @spec exclude Private step of saveObject(); write behaviour owned by the save handler.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function openSaveRun(array | ObjectEntity $object, array $options): ObjectSaveRun
    {
        $this->discardPendingSchemaRef();
        $this->storage->fileService->resetFolderAccessRevalidationCache();

        (new WritePhaseProbe())->mark('start');

        $this->setContextFromParameters(register: $options['register'], schema: $options['schema']);
        [$object, $uuid] = $this->extractUuidAndNormalizeObject(object: $object, uuid: $options['uuid']);

        (new WritePhaseProbe())->mark('pc:context+uuid');

        return new ObjectSaveRun(object: $object, uuid: $uuid, options: $options);
    }//end openSaveRun()

    /**
     * Checks the caller's rights on the save target and settles what the write may do.
     *
     * The write continues with the row the permission check ran on. The save looks its
     * identifier up again without the caller's scope, where the same identifier can name
     * another row (an id that is another row's uuid, a slug that is another row's id).
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the rules live in checkSavePermissions() and guardWriteTarget().
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function authoriseSaveTarget(ObjectSaveRun $run): void
    {
        $this->bindSaveToCheckedRow(run: $run);

        (new WritePhaseProbe())->mark('pc:permissions.check');

        $run->options['failIfExists'] = $this->guardWriteTarget(
            target: new SaveTarget(uuid: $run->uuid, stored: $run->stored),
            failIfExists: $run->options['failIfExists']
        );

        // A null identifier here is what tells a create from a user-provided UUID.
        $run->isCreate = ($run->uuid === null);

        (new WritePhaseProbe())->mark('pc:permissions');
    }//end authoriseSaveTarget()

    /**
     * Runs the permission check and points the save at the row it ran on.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the rules live in checkSavePermissions().
     */
    private function bindSaveToCheckedRow(ObjectSaveRun $run): void
    {
        $checked = $this->checkSavePermissions(run: $run);
        if ($checked !== null) {
            $run->uuid = $checked;
        } else if ($run->uuid !== null && $run->options['_rbac'] === true && $this->currentSchema !== null) {
            // Nothing the caller may see answers to this identifier: the write may only insert.
            $run->options['failIfExists'] = true;
        }
    }//end bindSaveToCheckedRow()

    /**
     * Runs the cascade, prepares the object and clears what the top-level save must not inherit.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); write behaviour owned by the save handler.
     */
    private function cascadeAndPrepareSave(ObjectSaveRun $run): void
    {
        $this->cascadeSave(run: $run);

        $run->object = $this->prepareObjectForSave(
            object: $run->object,
            write: ['uuid' => $run->uuid, 'isCreate' => $run->isCreate, 'stored' => $run->stored]
        );

        $this->settleSaveFolder(run: $run);
    }//end cascadeAndPrepareSave()

    /**
     * Checks the object's folder and clears what the top-level save must not inherit.
     *
     * Request-scoped caches are cleared before a new top-level save operation, so cascade
     * operations benefit from caching while stale data is avoided.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the folder rule lives in ensureObjectFolder().
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function settleSaveFolder(ObjectSaveRun $run): void
    {
        (new WritePhaseProbe())->mark('folder.readonly');
        $this->ensureObjectFolder(
            uuid: $run->uuid,
            currentUser: $run->options['currentUser'],
            stored: $run->stored
        );
        (new WritePhaseProbe())->mark('folder.ensure');

        $this->saveHandler->clearAllCaches();
        (new WritePhaseProbe())->mark('folder');
    }//end settleSaveFolder()

    /**
     * Saves the nested objects of this save.
     *
     * Nested objects the cascade creates are checked for create rights unless this save
     * runs with RBAC off.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the create rule lives in the save handler.
     */
    private function cascadeSave(ObjectSaveRun $run): void
    {
        $this->saveHandler->enterCascadeScope(_rbac: $run->options['_rbac']);
        try {
            [$run->object, $run->uuid] = $this->handleCascadingWithContextPreservation(
                object: $run->object,
                uuid: $run->uuid
            );
        } finally {
            $this->saveHandler->leaveCascadeScope();
        }
    }//end cascadeSave()

    /**
     * Writes the object and drops the caches it touches.
     *
     * Lazy folder creation: no file-storage folder is created here. The folder is created
     * on demand on the first upload, which keeps empty folders out of the Files tree and
     * system-created objects out of folders a later editor cannot access.
     *
     * @param ObjectSaveRun $run The save.
     *
     * @return ObjectEntity The saved object.
     *
     * @spec exclude Private step of saveObject(); write behaviour owned by the save handler.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function persistSave(ObjectSaveRun $run): ObjectEntity
    {
        $savedObject = $this->persistObject(object: $run->object, options: ['uuid' => $run->uuid, 'stored' => $run->stored] + $run->options);
        $this->cacheInvalidator()->afterSave(
            saved: new SavedObjectScope(
                object: $savedObject,
                registerId: $this->currentRegister?->getId(),
                schemaId: $this->currentSchema?->getId()
            )
        );

        (new WritePhaseProbe())->mark('persist+events');

        return $savedObject;
    }//end persistSave()

    /**
     * Renders the saved object for the caller.
     *
     * @param ObjectSaveRun $run   The save.
     * @param ObjectEntity  $saved The saved object.
     *
     * @return ObjectEntity The rendered object.
     *
     * @spec exclude Private step of saveObject(); render behaviour owned by RenderObject.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function renderSave(ObjectSaveRun $run, ObjectEntity $saved): ObjectEntity
    {
        $renderedObject = $this->read->renderHandler->render(
            entity: $saved,
            request: self::saveRenderRequest(run: $run),
            _rbac: $run->options['_rbac'],
            _multitenancy: $run->options['_multitenancy']
        );
        (new WritePhaseProbe())->mark('render');
        (new WritePhaseProbe())->flush();

        return $renderedObject;
    }//end renderSave()

    /**
     * The render request for a saved object: the run's extend, no filter, from the top.
     *
     * @param ObjectSaveRun $run The save run.
     *
     * @return RenderRequest The render request.
     *
     * @spec exclude Private step of renderSave(); builds the request value object.
     */
    private static function saveRenderRequest(ObjectSaveRun $run): RenderRequest
    {
        return new RenderRequest(
            selection: new RenderSelection(extend: ($run->options['extend'] ?? []), filter: [], fields: [], unset: []),
            preloads: new RenderPreloads(registers: null, schemas: null, objects: []),
            path: new RenderPath(depth: 0, visitedIds: [])
        );
    }//end saveRenderRequest()

    /**
     * Refuse a write the target does not take, and say whether the write must insert only.
     *
     * A type backed by a saved view lists the view's rows and takes no write
     * (405, like append-only). A transferred object (archiefstatus overgebracht)
     * is read-only. On an append-only schema an existing object refuses the
     * update; a uuid that does not exist yet is an insert with a caller-chosen
     * id (xAPI stores a statement under its own id), made insert-only all the
     * way down so a concurrent insert of the same uuid loses at the `_uuid`
     * unique constraint with a 409 instead of being applied as an update.
     *
     * @param SaveTarget $target       The uuid being written (null for a create) and the row the permission check found, if any.
     * @param bool       $failIfExists Whether the caller asked for an insert-only write.
     *
     * @return bool Whether the write must insert only.
     *
     * @throws Exception When the target refuses the write.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function guardWriteTarget(SaveTarget $target, bool $failIfExists): bool
    {
        if ($target->uuid === null) {
            $this->rejectIfViewBacked(operation: 'create');
            return $failIfExists;
        }

        $this->rejectIfViewBacked(operation: 'update');
        $this->rejectIfTransferred(uuid: $target->uuid, access: new AccessFlags(rbac: true, multitenancy: true), stored: $target->stored);
        $appendOnly = $this->appendOnlySchema();
        if ($appendOnly === null) {
            return $failIfExists;
        }

        $this->rejectIfAppendOnlyTargetExists(appendOnly: $appendOnly, target: $target);

        return true;
    }//end guardWriteTarget()

    /**
     * Refuse an update of an object that already exists in an append-only schema.
     *
     * @param Schema     $appendOnly The append-only schema the write targets
     * @param SaveTarget $target     The object being written (its uuid is set) and the already loaded object, when the caller has it
     *
     * @return void
     *
     * @throws AppendOnlyException When the target already exists
     */
    private function rejectIfAppendOnlyTargetExists(Schema $appendOnly, SaveTarget $target): void
    {
        if ($this->appendOnlyTargetExists(uuid: (string) $target->uuid, stored: $target->stored) === true) {
            throw new AppendOnlyException(
                schemaIdentifier: ($appendOnly->getSlug() ?? (string) $appendOnly->getId()),
                operation: 'update'
            );
        }
    }//end rejectIfAppendOnlyTargetExists()

    /**
     * The current schema when it is append-only, else null.
     *
     * @return Schema|null The append-only schema.
     */
    private function appendOnlySchema(): ?Schema
    {
        if ($this->currentSchema === null || $this->currentSchema->isAppendOnly() === false) {
            return null;
        }

        return $this->currentSchema;
    }//end appendOnlySchema()

    /**
     * Apply defaults and run every check that comes before the write.
     *
     * Defaults come before validation, so a computed or derived property can
     * override an invalid incoming value, and a property that is both required
     * and derived can be created. Expression defaults and the lifecycle seed
     * apply on CREATE only. Dates are normalised (a datetime for a date field is
     * cast to the date) so validation passes. An update that sends back the mask
     * of an explicit-reveal value keeps the stored value. The declared bounds
     * hold on every write, before the validator, so the caller reads that
     * sentence rather than a JSON-pointer complaint. After validation, readOnly
     * holds on UPDATE and a lens takes no value on any write.
     *
     * @param array $object The object data.
     * @param array $write  The uuid and whether the write is a create.
     *
     * @return array The object data ready to save.
     *
     * @throws ValidationException When the schema is not resolved or a check fails.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function prepareObjectForSave(array $object, array $write): array
    {
        $this->assertSaveSchemaResolved();
        $this->enforceSystemOwned(object: $object, write: $write);
        $object = $this->applySaveDefaults(object: $object, isCreate: $write['isCreate']);

        (new WritePhaseProbe())->mark('prepare+cascade');
        if ($write['isCreate'] === false) {
            $object = $this->restoreMaskedReveals(object: $object, uuid: $write['uuid'], stored: ($write['stored'] ?? null));
        }

        $this->assertSaveIsValid(object: $object, write: $write);
        return $object;
    }//end prepareObjectForSave()

    /**
     * Refuse a save whose schema could not be resolved from the request.
     *
     * It is a structured 400 here, not a raw TypeError 500 in the steps after it.
     *
     * @return void
     *
     * @throws ValidationException When no schema is set.
     *
     * @spec exclude Private step of prepareObjectForSave(); the guard itself.
     */
    private function assertSaveSchemaResolved(): void
    {
        if ($this->currentSchema === null) {
            throw new ValidationException(
                message: 'Schema could not be resolved for this object; provide a valid register/schema.'
            );
        }
    }//end assertSaveSchemaResolved()

    /**
     * Refuse an API client's write that sets or changes a system-owned property, administrators included.
     *
     * Only the save the object API marked as the client's own is checked, and
     * before defaults are filled, so the payload is what the client sent. A
     * flow, transition, job or cascade writes these properties freely.
     *
     * @param array $object The object data as sent.
     * @param array $write  The `uuid` and `isCreate` of this write.
     *
     * @phpstan-param array<array-key, mixed>              $object
     * @phpstan-param array{uuid: ?string, isCreate: bool} $write
     * @psalm-param   array<array-key, mixed>              $object
     * @psalm-param   array{uuid: ?string, isCreate: bool} $write
     *
     * @return void
     *
     * @throws WriteRuleRefusedException When the client sets or changes a system-owned property.
     *
     * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-owned-property-is-written-only-by-the-backend
     */
    private function enforceSystemOwned(array $object, array $write): void
    {
        if ((new ClientWrite())->claim() === false) {
            return;
        }

        $owned = new SystemOwnedProperties();
        if ($owned->of(schema: $this->currentSchema) === []) {
            return;
        }

        $stored = $this->systemOwnedBaseline(object: $object, write: $write);
        self::refuseSystemOwnedViolations(
            violations: $owned->violations(schema: $this->currentSchema, payload: array_diff_key($object, ['@self' => true]), stored: $stored)
        );
    }//end enforceSystemOwned()

    /**
     * The stored values a system-owned check compares an update against; null for a create.
     *
     * @param array $object The object data as sent.
     * @param array $write  The `uuid`, `isCreate` and optional `stored` row of this write.
     *
     * @return array|null The stored values, an empty array when none were found, or null for a create.
     *
     * @spec exclude Private step of enforceSystemOwned(); reads the baseline.
     */
    private function systemOwnedBaseline(array $object, array $write): ?array
    {
        if ($write['isCreate'] !== false) {
            return null;
        }

        return ($this->writeRuleBaseline(object: $object, uuid: $write['uuid'], stored: ($write['stored'] ?? null)) ?? []);
    }//end systemOwnedBaseline()

    /**
     * Refuse a write with system-owned violations; a write without any passes.
     *
     * @param array $violations The violations, each with a `message`.
     *
     * @return void
     *
     * @throws WriteRuleRefusedException When there is at least one violation.
     *
     * @spec exclude Private step of enforceSystemOwned(); raises the refusal.
     */
    private static function refuseSystemOwnedViolations(array $violations): void
    {
        if ($violations === []) {
            return;
        }

        throw new WriteRuleRefusedException(
            message: implode(' ', array_column($violations, 'message')),
            violations: $violations
        );
    }//end refuseSystemOwnedViolations()

    /**
     * Fills the defaults of the current schema and normalises date values.
     *
     * @param array $object   The object data.
     * @param bool  $isCreate Whether this save creates the object.
     *
     * @phpstan-param array<array-key, mixed> $object
     * @psalm-param   array<array-key, mixed> $object
     *
     * @return array The object data with its defaults.
     *
     * @phpstan-return array<array-key, mixed>
     * @psalm-return   array<array-key, mixed>
     *
     * @spec exclude Private step of saveObject(); defaults owned by the save handler.
     */
    private function applySaveDefaults(array $object, bool $isCreate): array
    {
        $object = $this->saveHandler->applyAlwaysDefaults(schema: $this->currentSchema, data: $object);
        if ($isCreate === true) {
            $object = $this->saveHandler->applyExpressionDefaults(schema: $this->currentSchema, data: $object);
        }

        $object = $this->normalizeDateValues(object: $object);
        if ($isCreate === true) {
            $object = $this->saveHandler->seedLifecycleFieldOnCreate(schema: $this->currentSchema, data: $object);
        }

        return $object;
    }//end applySaveDefaults()

    /**
     * Refuses data the schema does not allow on this write.
     *
     * @param array $object The object data.
     * @param array $write  The `uuid` and `isCreate` of this write.
     *
     * @phpstan-param array<array-key, mixed>                $object
     * @phpstan-param array{uuid: ?string, isCreate: bool}   $write
     * @psalm-param   array<array-key, mixed>                $object
     * @psalm-param   array{uuid: ?string, isCreate: bool}   $write
     *
     * @return void
     *
     * @spec exclude Private step of saveObject(); the rules live in the enforce and validate units it calls.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function assertSaveIsValid(array $object, array $write): void
    {
        $this->enforceDeclaredShapes(object: $object);

        $updateUuid = $write['uuid'];
        if ($write['isCreate'] === true) {
            $updateUuid = null;
        }

        $this->validateObjectIfRequired(object: $object, target: new SaveTarget(uuid: $updateUuid, stored: ($write['stored'] ?? null)));
        (new WritePhaseProbe())->mark('validate');

        $this->enforceReadOnlyOnUpdate(object: $object, uuid: $write['uuid'], stored: ($write['stored'] ?? null));
        $this->enforceLensesAreReadOnly(object: $object);
    }//end assertSaveIsValid()

    /**
     * Hand the prepared object to the SaveObject handler.
     *
     * @param array $object  The prepared object data.
     * @param array $options The save options with the uuid, the folder id and the row the permission check found.
     *
     * @return ObjectEntity The saved object.
     *
     * @throws Exception If the handler cannot save the object.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function persistObject(array $object, array $options): ObjectEntity
    {
        return $this->saveHandler->saveObject(
            data: $object,
            options: $this->persistOptions(options: $options),
            guards: new ObjectSaveGuards(
                rbac: $options['_rbac'],
                multitenancy: $options['_multitenancy'],
                stored: ($options['stored'] ?? null)
            )
        );
    }//end persistObject()

    /**
     * The save options the save handler gets: this service's register and schema and the run's options.
     *
     * @param array $options The save run's options.
     *
     * @return ObjectSaveOptions The save options.
     *
     * @spec exclude Private step of persistObject(); builds the options value object.
     */
    private function persistOptions(array $options): ObjectSaveOptions
    {
        return new ObjectSaveOptions(
            target: new ObjectFindTarget(register: $this->currentRegister, schema: $this->currentSchema),
            uuid: $options['uuid'],
            uploadedFiles: $options['uploadedFiles'],
            policy: self::savePolicyOf(options: $options),
            actor: self::saveActorOf(options: $options)
        );
    }//end persistOptions()

    /**
     * The save policy carried in a resolved save-options array.
     *
     * @param array<string, mixed> $options The resolved save options.
     *
     * @return SavePolicy The policy.
     */
    private static function savePolicyOf(array $options): SavePolicy
    {
        return new SavePolicy(
            silent: $options['silent'],
            validation: $options['_validation'],
            failIfExists: $options['failIfExists'],
            dedupOverride: $options['_dedupOverride']
        );
    }//end savePolicyOf()

    /**
     * The acting user, owner and organisation carried in a resolved save-options array.
     *
     * @param array<string, mixed> $options The resolved save options.
     *
     * @return SaveActor The actor.
     */
    private static function saveActorOf(array $options): SaveActor
    {
        return new SaveActor(
            currentUser: $options['currentUser'],
            owner: $options['_owner'],
            unowned: $options['_unowned'],
            organisation: ($options['_organisation'] ?? null)
        );
    }//end saveActorOf()

    /**
     * The cache invalidator of this service.
     *
     * @return ObjectCacheInvalidator
     */
    private function cacheInvalidator(): ObjectCacheInvalidator
    {
        $this->cacheInvalidator ??= new ObjectCacheInvalidator(
            container: $this->container,
            logger: $this->logger
        );

        return $this->cacheInvalidator;
    }//end cacheInvalidator()

    /**
     * The bulk cache invalidator of this service.
     *
     * @return BulkCacheInvalidator
     */
    private function bulkCacheInvalidator(): BulkCacheInvalidator
    {
        $this->bulkCacheInvalidator ??= new BulkCacheInvalidator(
            cacheHandler: $this->storage->cacheHandler,
            logger: $this->logger,
            facetVersions: $this->facetCacheVersions()
        );

        return $this->bulkCacheInvalidator;
    }//end bulkCacheInvalidator()

    /**
     * The facet freshness counter, or null when the container cannot give one.
     *
     * @return FacetCacheVersionInterface|null
     *
     * @spec openspec/specs/faceting-configuration/spec.md#requirement-an-object-write-must-invalidate-the-facet-response-derived-from-it
     */
    private function facetCacheVersions(): ?FacetCacheVersionInterface
    {
        try {
            return $this->container->get(FacetCacheVersionInterface::class);
        } catch (\Throwable $e) {
            return null;
        }
    }//end facetCacheVersions()

    /**
     * Set register and schema context from parameters.
     *
     * @param Register|string|int|null $register Register parameter
     * @param Schema|string|int|null   $schema   Schema parameter
     *
     * @return void
     */
    private function setContextFromParameters(
        Register | string | int | null $register,
        Schema | string | int | null $schema
    ): void {
        // A CALLER THAT NAMES BOTH CANNOT INHERIT A PENDING REF FROM ANYWHERE.
        //
        // `setRegister()` re-resolves `$currentSchemaRef` so the chain
        // `setSchema($s)->setRegister($r)` still scopes. That ref is instance
        // state, and ObjectService is reused for many operations in one process,
        // so an operation that set a schema and never set a register leaves one
        // behind. The NEXT caller's `setRegister()` then consumes it — and is
        // refused with a slug it never asked for.
        //
        // #2792 made the ref single-use, which stops it being consumed twice. It
        // does not stop it being consumed ONCE by the wrong operation, and that
        // is the failure still live on `development`:
        //
        //   POST /apps/docudesk/api/templates
        //   Failed to create template: Schema slug "application" is not carried
        //   by register "docudesk" (id 19) …
        //
        // Docudesk asked for register 19 / schema 18 (`template`). `application`
        // is openbuild's schema, from an unrelated earlier call on the same
        // instance. Measured on buildiq E2E 2026-08-22 12:26 UTC, which is after
        // #2792 landed at 11:09.
        //
        // When BOTH are supplied there is nothing to inherit: the caller has
        // named the pair outright, so any pending ref is by definition stale.
        // Dropping it here leaves the setSchema()/setRegister() order-independence
        // intact for callers that genuinely use that chain, and keeps the register
        // boundary exactly as strict — the schema below is still resolved inside
        // the register named here.
        if ($register !== null && $schema !== null) {
            $this->clearPendingSchemaRef();
        }

        $this->applyScope(register: $register, schema: $schema);
    }//end setContextFromParameters()

    /**
     * Drop a pending schema ref left behind by an earlier operation.
     *
     * Named rather than inlined so the one place that owns this state is
     * greppable: `$currentSchemaRef` is written by setSchema(), consumed by
     * setRegister(), and discarded here.
     *
     * @return void
     */
    private function clearPendingSchemaRef(): void
    {
        $this->currentSchemaRef = null;

    }//end clearPendingSchemaRef()

    /**
     * Extract UUID and normalize object to array format.
     *
     * @param array|ObjectEntity $object Input object
     * @param string|null        $uuid   Provided UUID
     *
     * @return array{0: array, 1: string|null} [normalized object array, extracted UUID]
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function extractUuidAndNormalizeObject(array | ObjectEntity $object, ?string $uuid): array
    {
        // Handle ObjectEntity input - extract UUID and convert to array.
        if ($object instanceof ObjectEntity === true) {
            // If no UUID was passed, use the UUID from the existing object.
            $uuid ??= $object->getUuid();
            $object = $object->getObject();
        }

        // Else an ID provided in the object data.
        $uuid ??= $this->providedObjectId(object: $object);

        return [$object, $uuid];
    }//end extractUuidAndNormalizeObject()

    /**
     * The id the object data provides (`@self.id`, else `id`), untrimmed; null
     * when it provides none or only whitespace.
     *
     * @param array $object The object data.
     *
     * @return string|null The provided id.
     */
    private function providedObjectId(array $object): string|null
    {
        $providedId = ($object['@self']['id'] ?? OwnIdProperty::identifierCandidate(object: $object, schema: $this->currentSchema));
        // A client can send any JSON type: a number is read as its text, an array or object is no id.
        if (is_int($providedId) === true || is_float($providedId) === true) {
            $providedId = (string) $providedId;
        }

        if (is_string($providedId) === false || empty(trim($providedId)) === true) {
            return null;
        }

        return $providedId;
    }//end providedObjectId()

    /**
     * Check permissions for save operation (CREATE or UPDATE).
     *
     * @param ObjectSaveRun $run The save: its uuid (null for CREATE, set for UPDATE), the incoming
     *                           object data a create rule's match reads, and its `_rbac` and
     *                           `_multitenancy` options.
     *
     * @return string|null The uuid of the stored row the update check ran on, or null for a create
     *                     check or when there is no schema to check against.
     *
     * @throws Exception If permission check fails
     */
    private function checkSavePermissions(ObjectSaveRun $run): ?string
    {
        if ($this->currentSchema === null) {
            return null;
        }

        // A create rule may carry a `match` on the object being created, so the
        // create question is asked about the incoming data (openregister#4094).
        return $this->authoriseSave(
            run: $run,
            request: new SaveAccessRequest(
                uuid: $run->uuid,
                rbac: $run->options['_rbac'],
                incoming: $this->buildIncomingObjectForCreateCheck(object: $run->object),
                multitenancy: $run->options['_multitenancy']
            )
        );
    }//end checkSavePermissions()

    /**
     * Ask the permission a save needs: create without a uuid, otherwise by what the uuid resolves to.
     *
     * @param SaveAccessRequest $request What the save asks for.
     * @param ObjectSaveRun $run The save; keeps the stored row the check judged.
     *
     * @return string|null The uuid of the stored row the write lands on, null for a create.
     *
     * @throws Exception If permission check fails
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function authoriseSave(SaveAccessRequest $request, ObjectSaveRun $run): ?string
    {
        // No UUID provided, this is a CREATE operation.
        if ($request->uuid === null) {
            $this->assertMayCreate(request: $request);
            return null;
        }

        // UUID provided - check if object exists to determine CREATE vs UPDATE.
        //
        // Scope the lookup to the register and schema being written to. Left
        // unscoped, this resolved the UUID by UNION-ing every magic table on the
        // instance. It was also the wrong question: the permission being checked
        // is "may I write THIS object in THIS schema", so an object of the same
        // UUID living in another register/schema must not supply the owner the
        // check is made against. Not finding it here means the same thing it has
        // always meant — treat the write as a create with a caller-chosen UUID.
        try {
            $run->stored = $this->assertMayUpdateStored(request: $request);
            return $run->stored->getUuid();
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            return $this->authoriseUnseenWrite(request: $request);
        }
    }//end authoriseSave()

    /**
     * Authorise a write to a uuid this schema has no visible row for.
     *
     * A row hidden from the caller is refused or returned; a new object's uuid
     * must not be numeric or upper case.
     *
     * @param SaveAccessRequest $request The write being authorised.
     *
     * @return string|null The stored uuid when a hidden row takes the write, else null (a create).
     *
     * @spec exclude Private step of authoriseSave(); the not-found branch.
     */
    private function authoriseUnseenWrite(SaveAccessRequest $request): ?string
    {
        $stored = $this->assertMayWriteUnseen(request: $request);
        if ($stored === null) {
            $this->refuseANumericUuidForANewObject(uuid: $request->uuid, _rbac: $request->rbac);
            $this->refuseAnUpperCaseUuidForANewObject(uuid: $request->uuid, _rbac: $request->rbac);
        }

        return $stored;
    }//end authoriseUnseenWrite()

    /**
     * Refuse a new object whose caller-chosen uuid is only digits.
     *
     * An identifier of digits also names a row by its id, and a uuid wins over
     * an id when an identifier is resolved. A new object stored under such a uuid
     * would later answer for the object that gets that id. Skipped with RBAC off:
     * an administrator, a job or an import is judged by its caller.
     *
     * @param string $uuid  The uuid the save names, which no stored row holds.
     * @param bool   $_rbac Whether the write is judged for the signed-in caller.
     *
     * @return void
     *
     * @throws ValidationException When the uuid is only digits.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function refuseANumericUuidForANewObject(string $uuid, bool $_rbac): void
    {
        if ($_rbac === false || ctype_digit(trim($uuid)) === false) {
            return;
        }

        throw new ValidationException(
            message: 'An identifier of only digits names a stored object by its id and cannot be the uuid of a new object.'
        );
    }//end refuseANumericUuidForANewObject()

    /**
     * Refuse a new object whose caller-chosen uuid is a UUID with upper-case letters.
     *
     * A uuid is matched without regard to case on some databases and with it on
     * others, so two spellings of one UUID could name two rows. New objects take
     * the lower-case form. Skipped with RBAC off, as for the digits-only refusal.
     *
     * @param string $uuid  The uuid the save names, which no stored row holds.
     * @param bool   $_rbac Whether the write is judged for the signed-in caller.
     *
     * @return void
     *
     * @throws ValidationException When the uuid is a UUID that is not lower case.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function refuseAnUpperCaseUuidForANewObject(string $uuid, bool $_rbac): void
    {
        if ($_rbac === false || $uuid === strtolower($uuid)) {
            return;
        }

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) !== 1) {
            return;
        }

        throw new ValidationException(
            message: 'The uuid of a new object is written in lower case: use "'.strtolower($uuid).'".'
        );
    }//end refuseAnUpperCaseUuidForANewObject()

    /**
     * Ask the create permission, about the incoming data.
     *
     * @param SaveAccessRequest $request What the save asks for.
     *
     * @return void
     *
     * @throws Exception If permission check fails
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertMayCreate(SaveAccessRequest $request): void
    {
        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'create',
            options: new PermissionCheckOptions(object: $request->incoming, register: $this->currentRegisterId()),
            _rbac: $request->rbac
        );
    }//end assertMayCreate()

    /**
     * Ask the update permission, about a stored row.
     *
     * @param ObjectEntity $stored The row the write lands on.
     * @param bool         $_rbac  Whether to apply RBAC checks.
     *
     * @return void
     *
     * @throws Exception If permission check fails
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertMayUpdate(ObjectEntity $stored, bool $_rbac): void
    {
        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'update',
            options: new PermissionCheckOptions(objectOwner: $stored->getOwner(), object: $stored),
            _rbac: $_rbac
        );
    }//end assertMayUpdate()

    /**
     * Find the row a uuid names for this caller and ask the update permission on it.
     *
     * @param SaveAccessRequest $request What the save asks for.
     *
     * @return ObjectEntity The stored row the caller may update.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the caller does not see such a row.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertMayUpdateStored(SaveAccessRequest $request): ObjectEntity
    {
        $existingObject = $this->objectMapper->find(
            identifier: $request->uuid,
            register: $this->currentRegister,
            schema: $this->currentSchema
        );

        $this->refuseACrossingUpdate(stored: $existingObject, request: $request);
        $this->assertMayUpdate(stored: $existingObject, _rbac: $request->rbac);

        return $existingObject;
    }//end assertMayUpdateStored()

    /**
     * Refuse an update of a row of another organisation that no marked update rule allows.
     *
     * The caller sees the row, possibly through a read rule that reaches across
     * organisations, and the update rule it is judged by next does not look at
     * organisations. So a row inside the caller's organisations, or with no
     * organisation, is left to the update rule; any other row only to an update
     * rule marked `crossOrganisation: true`. Skipped when the write does not keep
     * to the caller's organisations or RBAC is off (an administrator, a job).
     *
     * @param ObjectEntity      $stored  The stored row the caller sees.
     * @param SaveAccessRequest $request What the save asks for.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When no marked update rule reaches the row.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    private function refuseACrossingUpdate(ObjectEntity $stored, SaveAccessRequest $request): void
    {
        if ($request->rbac === false || $request->multitenancy === false || $this->updateStaysInReach(stored: $stored) === true) {
            return;
        }

        throw new NotAuthorizedException(message: 'You may not change this object.');
    }//end refuseACrossingUpdate()

    /**
     * Whether an update of a stored row stays within the caller's organisations:
     * the row has none, the caller's organisations hold it, or the update
     * crosses none.
     *
     * @param ObjectEntity $stored The stored row.
     *
     * @return bool True when the update may go ahead.
     */
    private function updateStaysInReach(ObjectEntity $stored): bool
    {
        return trim((string) $stored->getOrganisation()) === ''
            || $this->objectMapper->callerOrganisationsHold(row: $stored) === true
            || $this->permissionHandler->updateCrossesOrganisations(schema: $this->currentSchema, row: $stored) === true;
    }//end updateStaysInReach()

    /**
     * Ask the permissions of a write to a uuid the caller does not see: new, or stored and hidden.
     *
     * @param SaveAccessRequest $request What the save asks for.
     *
     * @return string|null The hidden row's uuid, null for a create with a caller-chosen uuid.
     *
     * @throws Exception If permission check fails
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertMayWriteUnseen(SaveAccessRequest $request): ?string
    {
        $hidden = $this->hiddenStoredRow(uuid: $request->uuid, _rbac: $request->rbac);

        $this->assertMayCreate(request: $request);
        if ($hidden === null) {
            return null;
        }

        // Stored but hidden: the write lands on that row, so it must keep to
        // the caller's organisations and pass the update rule against it. The
        // draft refusal comes after the create, append-only and organisation
        // refusals, so its own answer is only given inside the caller's
        // organisations and does not tell which uuids hold a draft elsewhere.
        $this->refuseAWriteOntoAnAppendOnlyRow();
        $this->refuseAnotherOrganisationsRow(hidden: $hidden, _multitenancy: $request->multitenancy);
        $this->refuseSomebodyElsesDraft(stored: $hidden);
        $this->assertMayUpdate(stored: $hidden, _rbac: $request->rbac);

        return $hidden->getUuid();
    }//end assertMayWriteUnseen()

    /**
     * Refuse a write onto a stored row the caller cannot read when the schema is append-only.
     *
     * Every write onto a stored row of an append-only schema gets one answer from
     * guardWriteTarget(), visible or not. Answering a hidden row the same
     * way before the organisation refusal and the update rule are asked keeps
     * them from telling which rows belong to another organisation.
     *
     * @return void
     *
     * @throws AppendOnlyException When the schema is append-only.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function refuseAWriteOntoAnAppendOnlyRow(): void
    {
        if ($this->currentSchema?->isAppendOnly() !== true) {
            return;
        }

        throw new AppendOnlyException(
            schemaIdentifier: ($this->currentSchema->getSlug() ?? (string) $this->currentSchema->getId()),
            operation: 'update'
        );
    }//end refuseAWriteOntoAnAppendOnlyRow()

    /**
     * Refuse a write by uuid onto a stored row outside the caller's organisations.
     *
     * The caller's own lookup did not find the row, and the update rule it is
     * judged by next does not look at organisations. So the row's organisation
     * is compared with the caller's organisation scope directly, without the
     * read rules: a `public` read rule that lifts the organisation filter for
     * reading must not let a write land on another organisation's row. A row
     * the read rules hide inside the caller's organisations is left to the
     * update rule, as before. Skipped when the write does not keep to the
     * caller's organisations (an administrator, a job).
     *
     * @param ObjectEntity $hidden        The stored row the caller cannot read.
     * @param bool         $_multitenancy Whether the write keeps to the caller's organisations.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the row belongs to another organisation.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function refuseAnotherOrganisationsRow(ObjectEntity $hidden, bool $_multitenancy): void
    {
        if ($_multitenancy === false || $this->objectMapper->callerOrganisationsHold(row: $hidden) === true) {
            return;
        }

        throw new NotAuthorizedException(message: 'You may not change this object.');
    }//end refuseAnotherOrganisationsRow()

    /**
     * The stored row a uuid names past the read rule, for a write the caller's own lookup did not find.
     *
     * A draft answers to its owner only (decision 180), and that rule lives in
     * the read query. The caller's lookup therefore does not find somebody
     * else's draft, and the write went on as a create under a chosen uuid,
     * judged by the schema's create rule, and was then stored over the draft.
     * Found on a live instance, 12 October 2026.
     *
     * So the uuid is looked up once more, past the read rule, and only for
     * the refusals of a write onto a hidden row. Skipped with RBAC off: an
     * administrator, a job and a scope-value owner (decision 195) are judged
     * by their caller.
     *
     * @param string $uuid  The uuid the caller's own lookup did not find.
     * @param bool   $_rbac Whether the write is judged for the signed-in caller.
     *
     * @return ObjectEntity|null The stored row the caller cannot read, null when there is none or RBAC is off.
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
     */
    private function hiddenStoredRow(string $uuid, bool $_rbac): ?ObjectEntity
    {
        if ($_rbac === false || $this->currentSchema === null) {
            return null;
        }

        try {
            return $this->findStoredRowUnfiltered(uuid: $uuid);
        } catch (\OCP\AppFramework\Db\DoesNotExistException) {
            return null;
        }
    }//end hiddenStoredRow()

    /**
     * The stored row of a uuid in this register and schema, read without RBAC or multitenancy.
     *
     * A soft-deleted row counts too: the write would land on it.
     *
     * @param string $uuid The uuid.
     *
     * @return ObjectEntity The stored row.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such row.
     *
     * @spec exclude Private step of hiddenStoredRow(); the unfiltered lookup.
     */
    private function findStoredRowUnfiltered(string $uuid): ObjectEntity
    {
        return $this->objectMapper->find(
            identifier: $uuid,
            register: $this->currentRegister,
            schema: $this->currentSchema,
            includeDeleted: true,
            _rbac: false,
            _multitenancy: false
        );
    }//end findStoredRowUnfiltered()

    /**
     * Refuse a write to a stored draft the caller cannot read.
     *
     * @param ObjectEntity $stored The stored row the caller's own lookup did not find.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the row is a draft kept from the caller.
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
     * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
     *
     * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
     */
    private function refuseSomebodyElsesDraft(ObjectEntity $stored): void
    {
        $user = $this->caller->userSession->getUser();
        $kept = (new DraftCallerRule())->keptFromCaller(
            subject: new DraftSubject(object: $stored, schema: $this->currentSchema),
            caller: new DraftCaller(
                userId: $user?->getUID(),
                isAdmin: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $user)
            )
        );
        if ($kept === true) {
            throw new NotAuthorizedException(message: 'Only the person who started this draft can change it.');
        }
    }//end refuseSomebodyElsesDraft()

    /**
     * Build the transient object a create rule's `match` is evaluated against.
     *
     * The data is the incoming request body without its `@self` block, so a
     * caller cannot supply the metadata a match reads. The organisation is the
     * caller's active organisation, which is the one the save assigns. The owner
     * stays empty: the permission handler grants an owner every action, so a
     * caller-chosen owner would bypass the rule.
     *
     * @param array $object The incoming object data.
     *
     * @return ObjectEntity The transient object, never persisted.
     *
     * @spec openspec/specs/rbac-zaaktype/spec.md
     */
    private function buildIncomingObjectForCreateCheck(array $object): ObjectEntity
    {
        unset($object['@self']);
        // Underscore-prefixed keys name metadata, which the system sets: a body
        // key such as `_owner` must not answer a create rule's match.
        $object = array_filter($object, static fn ($key): bool => str_starts_with((string) $key, '_') === false, ARRAY_FILTER_USE_KEY);

        $incoming = new ObjectEntity();
        $incoming->setObject($object);
        $incoming->setOrganisation($this->permissionHandler->getActiveOrganisationForContext());

        return $incoming;
    }//end buildIncomingObjectForCreateCheck()

    /**
     * Handle cascading relations while preserving context.
     *
     * @param array       $object Object data
     * @param string|null $uuid   Object UUID
     *
     * @return ((array|mixed|string)[]|null|string)[] [processed object, updated UUID]
     *
     * @throws ValidationException When the save resolved no schema.
     *
     * @psalm-return list{array<array|mixed|string>, null|string}
     */
    private function handleCascadingWithContextPreservation(array $object, ?string $uuid): array
    {
        // Store the parent object's register and schema context before cascading.
        // This prevents nested object creation from corrupting the main object's context.
        // A save that resolved no schema (a bare uuid whose row is soft-deleted) is
        // refused as a ValidationException here, not as a TypeError in the cascade.
        $parentRegister = $this->currentRegister;
        $parentSchema   = $this->schemaToValidateAgainst();

        // Pre-validation cascading: Handle inversedBy properties BEFORE validation.
        // This creates related objects and replaces them with UUIDs so validation sees UUIDs, not objects.
        // Note: If currentRegister is NULL (e.g., for seedData objects), pass NULL as registerId.
        $cascadeResult = $this->removal->cascadingHandler->handlePreValidationCascading(
            object: $object,
            schema: $parentSchema,
            uuid: $uuid,
            currentRegister: $this->currentRegister?->getId()
        );
        // The handler returns an [array $object, ?string $uuid] tuple; offset 0
        // always exists, offset 1 may be null — keep the current uuid then.
        $object = $cascadeResult[0];
        $uuid   = ($cascadeResult[1] ?? $uuid);

        $this->restoreParentContext(register: $parentRegister, schema: $parentSchema);

        return [$object, $uuid];
    }//end handleCascadingWithContextPreservation()

    /**
     * Restore the parent object's register and schema context after cascading.
     *
     * Entities, already resolved: clear the pending ref for the same reason
     * as the restore in find().
     *
     * @param Register|null $register The parent's register.
     * @param Schema        $schema   The parent's schema.
     *
     * @return void
     *
     * @spec exclude Private step of handleCascadingWithContextPreservation(); the context restore.
     */
    private function restoreParentContext(?Register $register, Schema $schema): void
    {
        $this->currentRegister  = $register;
        $this->currentSchema    = $schema;
        $this->currentSchemaRef = null;
    }//end restoreParentContext()

    /**
     * Validate an object when its schema has hard validation on, or when the write is a draft.
     *
     * A draft (decision 180) is validated whatever the hard-validation flag:
     * it may miss required properties, so `required` is excused, but a wrong
     * type, format or enum value is always refused.
     *
     * @param array      $object Object data to validate
     * @param SaveTarget $target The object's uuid on an update (null on a create) and the row the permission check found, if any.
     *
     * @return void
     *
     * @throws ValidationException If validation fails
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-an-object-must-be-able-to-carry-the-explicit-lifecycle-status-draft
     */
    private function validateObjectIfRequired(array $object, SaveTarget $target): void
    {
        $schema = $this->schemaToValidateAgainst();

        $draftPolicy = new DraftStatusPolicy();
        $existing    = $this->existingForDraftCheck(object: $object, uuid: $target->uuid, stored: $target->stored);
        $isDraft     = $draftPolicy->isDraftWrite(object: $object, existing: $existing);

        if ($schema->getHardValidation() !== true && $isDraft === false) {
            return;
        }

        $notSupplied = $this->excusedFromValidation(object: $object, schema: $schema, draftPolicy: $draftPolicy, isDraft: $isDraft);

        $stripped = $this->notSupplied()->stripForValidation(object: $object);
        $result   = $this->validateHandler->validateObject(object: $stripped, schema: $schema, notSupplied: $notSupplied);

        $this->refuseAnInvalidResult(result: $result);
    }//end validateObjectIfRequired()

    /**
     * The properties the validator excuses from the required rule.
     *
     * A property recorded as not supplied carries no value and is excused from
     * the required rule, so the validator sees neither the record nor the
     * properties it names. The record itself stays on the body that gets
     * stored, which is how it reads back.
     *
     * @param array             $object      The object being written
     * @param Schema            $schema      The schema validated against
     * @param DraftStatusPolicy $draftPolicy The draft policy the write is judged by
     * @param bool              $isDraft     Whether the write is a draft
     *
     * @return array The properties to excuse
     */
    private function excusedFromValidation(array $object, Schema $schema, DraftStatusPolicy $draftPolicy, bool $isDraft): array
    {
        $declared = $this->notSupplied()->declared(object: $object);
        if ($isDraft === false) {
            return $declared;
        }

        return array_merge($draftPolicy->requiredExcusals(schema: $schema), $declared);
    }//end excusedFromValidation()

    /**
     * The current schema, which validation needs.
     *
     * BUG-OBJ-4: guard against a null schema reaching the
     * ->getHardValidation() dereference (raw TypeError 500). Callers
     * should already have thrown the structured ValidationException in
     * saveObject(); this is a belt-and-suspenders 400 for any other path.
     *
     * @throws ValidationException When no schema was resolved.
     *
     * @return Schema The schema.
     */
    private function schemaToValidateAgainst(): Schema
    {
        if ($this->currentSchema === null) {
            throw new ValidationException(
                message: 'Schema could not be resolved for this object; provide a valid register/schema.'
            );
        }

        return $this->currentSchema;
    }//end schemaToValidateAgainst()

    /**
     * Throw the validator's own message and errors when the result is invalid.
     *
     * @param ValidationResult $result The validation result.
     *
     * @throws ValidationException When the result is invalid.
     *
     * @return void
     */
    private function refuseAnInvalidResult(ValidationResult $result): void
    {
        if ($result->isValid() === false) {
            $meaningfulMessage = $this->validateHandler->generateErrorMessage(result: $result);
            throw new ValidationException(message: $meaningfulMessage, errors: $result->error());
        }
    }//end refuseAnInvalidResult()

    /**
     * The stored object, for deciding whether an update keeps a draft; null when the payload says.
     *
     * Only looked up when the payload names no status and the write is an
     * update, so an ordinary create costs nothing.
     *
     * @param array       $object The payload.
     * @param string|null $uuid   The uuid on an update.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return ObjectEntity|null The stored object, or null.
     */
    private function existingForDraftCheck(array $object, ?string $uuid, ?ObjectEntity $stored=null): ObjectEntity|null
    {
        if ($uuid === null || $this->carriesExplicitStatus(object: $object) === true) {
            return null;
        }

        return $this->storedInContextOrNull(uuid: $uuid, stored: $stored);
    }//end existingForDraftCheck()

    /**
     * Whether the payload names its own status, so the stored object need not be read.
     *
     * @param array $object The object being written
     *
     * @return bool True when `@self.status` is a string
     */
    private function carriesExplicitStatus(array $object): bool
    {
        return is_string($object['@self']['status'] ?? null);
    }//end carriesExplicitStatus()

    /**
     * The stored object in the current register and schema, looked up without
     * access checks; null when the lookup fails.
     *
     * @param string $uuid The object's UUID.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return ObjectEntity|null The stored object.
     */
    private function storedInContextOrNull(string $uuid, ?ObjectEntity $stored=null): ?ObjectEntity
    {
        // The row this save's permission check found is the row this identifier
        // names in the same register and schema (openregister#21028).
        $known = $this->storedRowFor(uuid: $uuid, stored: $stored);
        if ($known !== null) {
            return $known;
        }

        return $this->findInCurrentScopeOrNull(uuid: $uuid);
    }//end storedInContextOrNull()

    /**
     * The object with this identifier in the current register and schema, without access checks, or null.
     *
     * @param string $uuid The object identifier.
     *
     * @return ObjectEntity|null
     */
    private function findInCurrentScopeOrNull(string $uuid): ?ObjectEntity
    {
        try {
            return $this->objectMapper->find(
                $uuid,
                register: $this->currentRegister,
                schema: $this->currentSchema,
                _rbac: false,
                _multitenancy: false
            );
        } catch (\Throwable) {
            return null;
        }
    }//end findInCurrentScopeOrNull()

    /**
     * Put stored explicit-reveal values back where an update sends their mask.
     *
     * @param array       $object The update payload.
     * @param string|null $uuid   The object's uuid.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return array The payload.
     *
     * @spec openspec/specs/row-field-level-security/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal is a stateless helper over its arguments; there is nothing to inject.
     */
    private function restoreMaskedReveals(array $object, ?string $uuid, ?ObjectEntity $stored=null): array
    {
        $schema = $this->explicitRevealSchema();
        if ($schema === null) {
            return $object;
        }

        $existing = $this->revealBaseline(uuid: $uuid, stored: $stored);
        if ($existing === null) {
            return $object;
        }

        $write = new MaskedWrite(schema: $schema, incoming: $object, stored: $existing->getObject());

        return ExplicitRevealRules::restoreMasked(write: $write);
    }//end restoreMaskedReveals()

    /**
     * The stored row a masked update is compared with, or null for a create.
     *
     * @param string|null       $uuid   The object's uuid, null on a create.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return ObjectEntity|null The stored row.
     */
    private function revealBaseline(?string $uuid, ?ObjectEntity $stored): ?ObjectEntity
    {
        if ($uuid === null) {
            return null;
        }

        return $this->storedInContextOrNull(uuid: $uuid, stored: $stored);
    }//end revealBaseline()

    /**
     * The current schema when it has explicit-reveal properties, else null.
     *
     * @return Schema|null The schema.
     */
    private function explicitRevealSchema(): ?Schema
    {
        if ($this->currentSchema === null || ExplicitRevealRules::explicitProperties(schema: $this->currentSchema) === []) {
            return null;
        }

        return $this->currentSchema;
    }//end explicitRevealSchema()

    /**
     * The repeating-group validator, constructed on first use.
     *
     * @return RepeatingGroupValidator The validator.
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    private function repeatingGroups(): RepeatingGroupValidator
    {
        if ($this->repeatingGroupValidator === null) {
            $this->repeatingGroupValidator = new RepeatingGroupValidator();
        }

        return $this->repeatingGroupValidator;
    }//end repeatingGroups()

    /**
     * The recorded-incompleteness handler, constructed on first use.
     *
     * @return NotSuppliedHandler The handler.
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    private function notSupplied(): NotSuppliedHandler
    {
        if ($this->notSuppliedHandler === null) {
            $this->notSuppliedHandler = new NotSuppliedHandler();
        }

        return $this->notSuppliedHandler;
    }//end notSupplied()

    /**
     * Enforce the declared repeating groups and the not-supplied record.
     *
     * Runs on CREATE as well as UPDATE, and whether or not the schema has hard
     * validation switched on. Both are declarations about what the register
     * holds rather than opt-in conveniences: a group with a maximum of three
     * that accepts four rows on the schemas whose administrator left hard
     * validation off is a bound that does not bind.
     *
     * The refusal names the row and the member, which is the whole difference
     * between an authorable repeating group and an array (D-2).
     *
     * @param array $object The candidate object body.
     *
     * @return void
     *
     * @throws ValidationException When a group or the not-supplied record is refused.
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    private function enforceDeclaredShapes(array $object): void
    {
        if ($this->currentSchema === null) {
            return;
        }

        $violations = $this->declaredShapeViolations(object: $object);
        $messages   = $this->declaredShapeMessages(violations: $violations);
        if ($messages === []) {
            return;
        }

        $this->refuseDeclaredShapes(messages: $messages, violations: $violations);
    }//end enforceDeclaredShapes()

    /**
     * The object's repeating-group, completeness and geometry violations against the current schema.
     *
     * @param array $object The object data.
     *
     * @return array{groups: array, incompleteness: array, geometries: array}
     */
    private function declaredShapeViolations(array $object): array
    {
        $incompleteness = $this->notSupplied()->validate(object: $object, schema: $this->currentSchema);
        $groups         = $this->repeatingGroups()->validate(object: $object, schema: $this->currentSchema);

        // A geometry is checked on every write, like the bounds above: a
        // polygon that does not close cannot be searched or drawn, and the
        // schema's hard-validation switch was never meant to allow that.
        $geometries = (new GeoJsonGeometryValidator())->validateObject(object: $object, schema: $this->currentSchema);

        return ['groups' => $groups, 'incompleteness' => $incompleteness, 'geometries' => $geometries];
    }//end declaredShapeViolations()

    /**
     * The refusal messages for declared-shape violations: completeness first, then groups, then geometries.
     *
     * @param array{groups: array, incompleteness: array, geometries: array} $violations The violations.
     *
     * @return array
     */
    private function declaredShapeMessages(array $violations): array
    {
        return array_merge(
            $this->violationMessages(violations: $violations['incompleteness']),
            $this->violationMessages(violations: $violations['groups']),
            $this->geometryMessages(geometries: $violations['geometries'])
        );
    }//end declaredShapeMessages()

    /**
     * Log and refuse a write whose repeating groups, not-supplied record or geometries are invalid.
     *
     * @param string[]             $messages   The refusal messages, in order.
     * @param array<string, array> $violations The groups, incompleteness and geometries findings.
     *
     * @return never
     *
     * @throws ValidationException Always.
     */
    private function refuseDeclaredShapes(array $messages, array $violations): never
    {
        $this->logger->info(
            message: '[ObjectService] repeating-group / not-supplied / geometry enforcement rejected the write',
            context: [
                'file'           => __FILE__,
                'line'           => __LINE__,
                'schemaId'       => $this->currentSchema?->getId(),
                'groups'         => $violations['groups'],
                'incompleteness' => $violations['incompleteness'],
                'geometries'     => $violations['geometries'],
            ]
        );

        throw new ValidationException(message: implode(' ', $messages));
    }//end refuseDeclaredShapes()

    /**
     * The messages of a list of shape violations, in order.
     *
     * @param array<int, array{message: string}> $violations The violations.
     *
     * @return string[]
     */
    private function violationMessages(array $violations): array
    {
        $messages = [];
        foreach ($violations as $violation) {
            $messages[] = $violation['message'];
        }

        return $messages;
    }//end violationMessages()

    /**
     * One refusal message per property whose geometry is not valid.
     *
     * @param array<string, string[]> $geometries The geometry errors, per property.
     *
     * @return string[]
     */
    private function geometryMessages(array $geometries): array
    {
        $messages = [];
        foreach ($geometries as $property => $errors) {
            $messages[] = sprintf("Property '%s' is not a valid geometry: %s.", $property, implode('; ', $errors));
        }

        return $messages;
    }//end geometryMessages()

    /**
     * Enforce JSON-Schema `readOnly: true` and `immutable: true` on the
     * UPDATE write path.
     *
     * Both rules need the same previously-stored record, so they share one
     * load here. They are not the same rule: `readOnly` refuses every value
     * that differs from what is stored, `immutable` accepts the first value
     * and refuses every later change.
     *
     * No-op on CREATE (uuid === null). `readOnly` is not enforced inside a
     * SystemOperationContext; `immutable` is. On UPDATE:
     *  1. Strip `@self` from the incoming payload (it is not a user-controllable
     *     business field — readOnly applies to schema properties, not metadata).
     *  2. Load the previously-stored business data via the magic mapper.
     *     `_rbac: false` is intentional here — readOnly enforcement is a
     *     schema-level invariant, not a permission check, and the actual write
     *     downstream still goes through the full RBAC pipeline.
     *  3. Delegate to {@see ValidateObject::validateReadOnlyConstraints()} for
     *     the per-property comparison.
     *  4. Throw a `ValidationException` carrying the violation list when any
     *     readOnly field was mutated.
     *
     * Wave-12 Fix 1. See `/tmp/wave11-or-engine-primitives.md` Section A.
     *
     * @param array       $object Incoming object payload (top-level keys = property names).
     * @param string|null $uuid   Object UUID — null indicates CREATE (no enforcement).
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return void
     *
     * @throws WriteRuleRefusedException When one or more readOnly or immutable properties were changed; it names each property and its rule.
     *
     * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-system-operation-may-stamp-a-readonly-property
     */
    private function enforceReadOnlyOnUpdate(array $object, ?string $uuid, ?ObjectEntity $stored=null): void
    {
        $existingData = $this->writeRuleBaseline(object: $object, uuid: $uuid, stored: $stored);
        if ($existingData === null) {
            return;
        }

        // Strip @self from the incoming payload before comparing — the rules
        // are for business properties only.
        $candidate = array_diff_key($object, ['@self' => true]);

        $readOnly  = $this->readOnlyViolations(check: new WriteConstraintCheck(incoming: $candidate, stored: $existingData), uuid: $uuid);
        $immutable = $this->immutableViolations(candidate: $candidate, existingData: $existingData);
        if (array_merge($readOnly, $immutable) === []) {
            return;
        }

        $this->refuseWriteRuleViolations(uuid: $uuid, readOnly: $readOnly, immutable: $immutable);
    }//end enforceReadOnlyOnUpdate()

    /**
     * Log and refuse a write that breaks a read-only or immutable rule.
     *
     * @param string|null $uuid      The object being written
     * @param array       $readOnly  The read-only violations
     * @param array       $immutable The immutable violations
     *
     * @return void
     *
     * @throws WriteRuleRefusedException Always
     */
    private function refuseWriteRuleViolations(?string $uuid, array $readOnly, array $immutable): void
    {
        $this->logWriteRuleRefusal(uuid: $uuid, violations: array_merge($readOnly, $immutable));

        // ValidationException's `$errors` argument is typed `?ValidationError`
        // (Opis), not an arbitrary array; the violations ride on the subclass,
        // so an app reads which property broke which rule without the text.
        throw new WriteRuleRefusedException(
            message: $this->describeWriteRuleRefusal(readOnly: $readOnly, immutable: $immutable),
            violations: array_merge(
                self::ruleViolations(violations: $readOnly, rule: WriteRuleRefusedException::RULE_READ_ONLY),
                self::ruleViolations(violations: $immutable, rule: WriteRuleRefusedException::RULE_IMMUTABLE)
            )
        );
    }//end refuseWriteRuleViolations()

    /**
     * The stored data an update's write rules compare against, null when no rule applies.
     *
     * @param array       $object The incoming object.
     * @param string|null $uuid   The object uuid, null for a create.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return array|null The stored business properties.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function writeRuleBaseline(array $object, ?string $uuid, ?ObjectEntity $stored=null): array|null
    {
        if ($uuid === null || $this->currentSchema === null) {
            return null;
        }

        return $this->storedDataForWriteRules(object: $object, uuid: $uuid, stored: $stored);
    }//end writeRuleBaseline()

    /**
     * The readOnly properties an update would change.
     *
     * A field an engine stamps on this object inside a {@see ReadOnlyStamp} is
     * not a violation; every other readOnly field still is.
     *
     * @param WriteConstraintCheck $check The incoming and the stored business properties.
     * @param string|null          $uuid  The object being updated.
     *
     * @return array The violations.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
     */
    private function readOnlyViolations(WriteConstraintCheck $check, ?string $uuid=null): array
    {
        // `readOnly` means a client may not write the field; a trusted system
        // operation is what stamps it, so it is not refused there. `immutable`
        // below still holds for everyone.
        if ((new SystemOperationContext())->isActive() === true) {
            return [];
        }

        $violations = $this->validateHandler->validateReadOnlyConstraints(
            check: $check,
            schema: $this->currentSchema
        );

        return $this->withoutStampedFields(violations: $violations, uuid: $uuid);
    }//end readOnlyViolations()

    /**
     * The read-only violations that no read-only stamp permits for this object.
     *
     * @param array       $violations The violations, one row per property.
     * @param string|null $uuid       The object identifier, null on a create.
     *
     * @return array The violations left, reindexed.
     */
    private function withoutStampedFields(array $violations, ?string $uuid): array
    {
        return array_values(
            array_filter(
                $violations,
                static fn (array $row): bool => (new ReadOnlyStamp())->permits(uuid: $uuid, property: (string)($row['property'] ?? '')) === false
            )
        );
    }//end withoutStampedFields()

    /**
     * The immutable properties an update would change.
     *
     * `immutable: true` is checked here rather than in a second private
     * method so it reuses the record this one already loaded. Two methods
     * would mean two `find()` calls on every update, and the second would
     * eventually be the one somebody forgot to call.
     *
     * @param array $candidate    The incoming business properties.
     * @param array $existingData The stored business properties.
     *
     * @return array The violations.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function immutableViolations(array $candidate, array $existingData): array
    {
        return $this->validateHandler->validateImmutableConstraints(
            check: new WriteConstraintCheck(incoming: $candidate, stored: $existingData),
            schema: $this->currentSchema
        );
    }//end immutableViolations()

    /**
     * Log an update refused by readOnly or immutable rules.
     *
     * @param string $uuid       The object uuid.
     * @param array  $violations The readOnly violations, then the immutable ones.
     *
     * @return void
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function logWriteRuleRefusal(string $uuid, array $violations): void
    {
        $this->logger->info(
            message: '[ObjectService] readOnly / immutable enforcement rejected UPDATE',
            context: [
                'file'       => __FILE__,
                'line'       => __LINE__,
                'uuid'       => $uuid,
                'schemaId'   => $this->currentSchema->getId(),
                'violations' => $violations,
            ]
        );
    }//end logWriteRuleRefusal()

    /**
     * The violations of one rule, as WriteRuleRefusedException carries them.
     *
     * @param array<int, array{property: string, message: string}> $violations The violations.
     * @param string                                               $rule       The rule they broke.
     *
     * @return list<array{property: string, rule: string, message: string}>
     *
     * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-refused-write-rule-names-its-property-and-rule
     */
    private static function ruleViolations(array $violations, string $rule): array
    {
        return array_values(
            array_map(
                static fn (array $violation): array => [
                    'property' => (string) $violation['property'],
                    'rule'     => $rule,
                    'message'  => (string) $violation['message'],
                ],
                $violations
            )
        );
    }//end ruleViolations()

    /**
     * The message of an update refused by readOnly or immutable rules.
     *
     * @param array $readOnly  The readOnly violations.
     * @param array $immutable The immutable violations.
     *
     * @return string The message.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function describeWriteRuleRefusal(array $readOnly, array $immutable): string
    {
        $parts = [];
        if ($readOnly !== []) {
            $parts[] = $this->describeViolations(violations: $readOnly, verb: 'modify readOnly');
        }

        if ($immutable !== []) {
            $parts[] = $this->describeViolations(violations: $immutable, verb: 'change immutable');
        }

        return implode('. ', $parts);
    }//end describeWriteRuleRefusal()

    /**
     * Load the stored business data the write rules compare against.
     *
     * Returns null when this is not a true UPDATE. Anything that prevents the
     * load (not found, RBAC reject, multitenancy filter) means the engine's
     * normal CREATE path will run, and neither `readOnly` nor `immutable`
     * applies to a record that does not exist yet.
     *
     * Passes the already-resolved register and schema so `find()` takes the
     * scoped register/schema-table path directly. Omitting them leaves it to
     * rely on the request's URL scope; under a stale scope it falls back to the
     * deliberate cross-table search (openregister#1520). We are on the save
     * path with both resolved, so there is no reason to risk that fallback.
     *
     * @param array       $object The incoming payload, read only for its `id` key.
     * @param string      $uuid   The object being updated.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return array|null The stored business data, or null when this is not an update.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function storedDataForWriteRules(array $object, string $uuid, ?ObjectEntity $stored=null): array|null
    {
        $existing = $this->storedInContextOrNull(uuid: $uuid, stored: $stored);
        if ($existing === null) {
            return null;
        }

        $existingData = $existing->getObject();

        // Drop the synthesised `id` key getObject() prepends — the rules apply
        // to schema properties, not to the engine-stamped identifier.
        if (isset($existingData['id']) === true && isset($object['id']) === false) {
            unset($existingData['id']);
        }

        return $existingData;
    }//end storedDataForWriteRules()

    /**
     * Name the properties a write rule refused, in one sentence.
     *
     * Extracted so `enforceReadOnlyOnUpdate()` reads as two rules and a
     * message rather than two rules and two copies of the same pluralisation.
     * The copies were also what pushed that method's NPath complexity past the
     * threshold when the second rule arrived.
     *
     * @param array $violations The violation rows, each carrying a `property`.
     * @param string $verb What the caller tried to do, for the message.
     *
     * @return string The sentence.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function describeViolations(array $violations, string $verb): string
    {
        $properties = array_map(static fn (array $v): string => $v['property'], $violations);

        return $this->describeRefusedProperties(properties: $properties, verb: $verb);
    }//end describeViolations()

    /**
     * Build "Cannot <verb> property: a" or "Cannot <verb> properties: a, b".
     *
     * @param array<int,string> $properties The property names refused.
     * @param string            $verb       What the caller tried to do, for the message.
     *
     * @return string The sentence.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function describeRefusedProperties(array $properties, string $verb): string
    {
        $suffix = 'ies';
        if (count($properties) === 1) {
            $suffix = 'y';
        }

        return 'Cannot '.$verb.' propert'.$suffix.': '.implode(', ', $properties);
    }//end describeRefusedProperties()

    /**
     * Refuse a write that names a lens property.
     *
     * A lens holds the path, not the value: it is resolved on read against the
     * referenced record and stored nowhere. Accepting a value for one would
     * write a second copy of somebody else's field, which is the disagreement
     * the lens exists to end. The refusal names the property, because a client
     * that sent one cannot otherwise tell which of its fields is a lens.
     *
     * @param array $object Incoming object payload (top-level keys = property names).
     *
     * @return void
     *
     * @throws ValidationException When the payload names one or more lens properties.
     *
     * @spec openspec/specs/linked-entity-types/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) LensResolver is a stateless helper over its arguments; there is nothing to inject.
     */
    private function enforceLensesAreReadOnly(array $object): void
    {
        if ($this->currentSchema === null) {
            return;
        }

        $named = LensResolver::refusedLensWrites(schema: $this->currentSchema, object: $object);
        if ($named === []) {
            return;
        }

        $this->logRefusedLensWrite(named: $named);

        throw new ValidationException(
            message: $this->describeRefusedProperties(properties: $named, verb: 'write lens')
                .'. A lens reads a referenced record and is never stored.'
        );
    }//end enforceLensesAreReadOnly()

    /**
     * Log a refused lens write with the schema and the properties it named.
     *
     * @param array<int,string> $named The lens properties the payload named.
     *
     * @return void
     *
     * @spec openspec/specs/linked-entity-types/spec.md
     */
    private function logRefusedLensWrite(array $named): void
    {
        $this->logger->info(
            message: '[ObjectService] lens write refused',
            context: [
                'file'       => __FILE__,
                'line'       => __LINE__,
                'schemaId'   => $this->currentSchema?->getId(),
                'properties' => $named,
            ]
        );
    }//end logRefusedLensWrite()

    /**
     * Normalize date values in object data before validation.
     *
     * For properties with format "date", this accepts datetime strings
     * (e.g. "2024-01-15T10:30:00+02:00" or "2024-01-15 00:00:00") and
     * casts them to date-only strings (e.g. "2024-01-15").
     *
     * @param array $object The object data to normalize.
     *
     * @return array The normalized object data.
     */
    private function normalizeDateValues(array $object): array
    {
        if ($this->currentSchema === null) {
            return $object;
        }

        return (new ObjectDateValues(dates: $this->dateTimeNormalizer))->normalize(
            object: $object,
            properties: $this->currentSchema->getProperties()
        );
    }//end normalizeDateValues()

    /**
     * Ensure object folder exists, create if needed.
     *
     * @param string|null $uuid        Object UUID
     * @param IUser|null  $currentUser Explicit acting user forwarded to the
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *                                 defense-in-depth re-validation; falls
     *                                 back to `IUserSession::getUser()`.
     *                                 Non-HTTP callers (cron, import
     *                                 pipelines) MUST pass an explicit user.
     *
     * @return void
     */
    private function ensureObjectFolder(?string $uuid, ?IUser $currentUser=null, ?ObjectEntity $stored=null): void
    {
        if ($uuid === null) {
            return;
        }

        $this->revalidateFolderBinding(uuid: $uuid, currentUser: $currentUser, stored: $stored);

        // Lazy folder creation: do NOT create a Files folder for an
        // object that has none. Most objects never get a file attached,
        // so eagerly creating a per-object folder on every save (a)
        // clutters the Files tree with thousands of empty folders and
        // (b) can bind the object to a folder created in a
        // no-session/system context (e.g. config-import seeding) that a
        // later editor cannot access — which then denies the edit with
        // folder_access_denied. The folder is created on demand the
        // first time a file is actually uploaded to the object
        // (CreateFileHandler → getObjectFolder, which creates-if-missing).
    }//end ensureObjectFolder()

    /**
     * Re-validate the folder binding of a stored object for the acting user.
     *
     * @param string     $uuid        The object uuid.
     * @param IUser|null $currentUser The acting user, null to use the session.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\FolderAccessDeniedException When the user cannot access the bound folder, or the check fails.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function revalidateFolderBinding(string $uuid, ?IUser $currentUser, ?ObjectEntity $stored=null): void
    {
        try {
            $this->assertStoredFolderBinding(uuid: $uuid, currentUser: $currentUser, stored: $stored);
        } catch (Exception $e) {
            $this->handleFolderBindingFailure(failure: $e, uuid: $uuid);
        }
    }//end revalidateFolderBinding()

    /**
     * Decide what a failed folder-binding re-check means for the save.
     *
     * @param Exception $failure The exception the re-check raised
     * @param string    $uuid    The object being saved
     *
     * @return void
     *
     * @throws FolderAccessDeniedException When access is denied or the binding could not be checked
     */
    private function handleFolderBindingFailure(Exception $failure, string $uuid): void
    {
        if ($failure instanceof FolderAccessDeniedException) {
            // Propagate folder-access denials up to the controller.
            throw $failure;
        }

        if ($failure instanceof OcpDoesNotExistException) {
            // No stored object yet: let SaveObject handle the creation.
            $this->logFolderBindingSkipped(failure: $failure, uuid: $uuid);
            return;
        }

        // The binding could not be checked, so the save is refused.
        $this->logger->warning(
            message: '[ObjectService] Folder binding re-check failed, save refused',
            context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'exception' => $failure]
        );
        throw new FolderAccessDeniedException(attemptedFolderId: '', previous: $failure);
    }//end handleFolderBindingFailure()

    /**
     * Log that the folder binding was not re-checked because the object cannot be loaded yet.
     *
     * @param OcpDoesNotExistException $failure Why the object could not be loaded.
     * @param string                   $uuid    The object identifier.
     *
     * @return void
     */
    private function logFolderBindingSkipped(OcpDoesNotExistException $failure, string $uuid): void
    {
        $this->logger->debug(
            message: '[ObjectService] Folder binding not re-validated, object not loadable',
            context: [
                'uuid' => $uuid,
                'exception' => $failure->getMessage(),
            ]
        );
    }//end logFolderBindingSkipped()

    /**
     * Look up a stored object and check its folder binding, when it has one.
     *
     * @param string     $uuid        The object uuid.
     * @param IUser|null $currentUser The acting user, null to use the session.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\FolderAccessDeniedException When the user cannot access the bound folder.
     * @throws Exception When the object lookup fails.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertStoredFolderBinding(string $uuid, ?IUser $currentUser, ?ObjectEntity $stored=null): void
    {
        // Scoped for the same reason enforceReadOnlyOnUpdate() above is:
        // we are on the save path with both register and schema already
        // resolved, so there is no reason to fall back to the
        // cross-table search (openregister#1520). Unscoped, this was the
        // third full-instance UUID resolution in a single update.
        // The permission check of this save already found this row with the same
        // scope and filters; reuse it instead of a second lookup (openregister#21028).
        $existingObject = $this->storedRowFor(uuid: $uuid, stored: $stored) ?? $this->objectMapper->find(
            $uuid,
            register: $this->currentRegister,
            schema: $this->currentSchema
        );

        if ($this->hasFolderBinding(folder: $existingObject->getFolder()) === true) {
            // Defense in depth (PR #1431 review concern): the
            // `setSelfMetadata` access check only fires when the
            // write payload includes `@self.folder`. Pre-PR
            // cross-tenant bindings (or any subsequent save that
            // touches other fields) would otherwise pass through
            // unchecked. Re-validate the existing binding on every
            // save so the check applies uniformly. Throws
            // `FolderAccessDeniedException` → HTTP 403 at the
            // controller layer when the acting user cannot access
            // the bound folder. The existing binding is kept, so no
            // folder id is returned (auto-create is not needed).
            $this->storage->fileService->assertObjectFolderAccessible(
                object: $existingObject,
                currentUser: $currentUser
            );
        }
    }//end assertStoredFolderBinding()

    /**
     * Whether an object's folder column holds a binding to a folder id.
     *
     * The `_folder` column is `varchar(255)` — every populated
     * value is a string. The earlier `is_string($folder) === true`
     * clause matched ANY non-empty string and so triggered an
     * auto-create on every update, overwriting valid folder
     * bindings with freshly-generated auto-folders under the
     * register's storage tree. The intent of the string branch
     * was to handle LEGACY non-numeric string paths that
     * pre-date the integer-id storage convention; restrict the
     * check to that case.
     *
     * @param mixed $folder The stored folder value.
     *
     * @return bool True for a numeric folder id.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function hasFolderBinding(mixed $folder): bool
    {
        return $folder !== null && (is_string($folder) === false || is_numeric($folder) === true);
    }//end hasFolderBinding()

    /**
     * Delete an object, optionally scoped to a (register, schema) magic table.
     *
     * When BOTH `$register` and `$schema` are supplied, the deletion is scoped to
     * exactly one magic table (`oc_openregister_table_{registerId}_{schemaId}`):
     * the lookup uses `MagicMapper::find($identifier, $register, $schema, includeDeleted: true)`
     * which targets a single table and throws `DoesNotExistException` if the
     * UUID is not present in that scope. A UUID that lives in a DIFFERENT
     * `(register, schema)` magic table MUST NOT be touched. See #1638.
     *
     * When EITHER `$register` or `$schema` is null, the legacy unscoped
     * cross-table lookup (`findAcross`) is used — preserves backward
     * compatibility for the dozens of callers passing only `$uuid`. The
     * unscoped form is soft-deprecated: prefer the scoped signature for new
     * call sites so the storage layer can refuse cross-scope deletes by
     * construction.
     *
     * @param PublishedObjectDeletion $deletion        The UUID of the object to delete; the optional register and
     *                                                 schema scope (object, ID, UUID, or slug; when both are set
     *                                                 the lookup targets exactly that magic table); the explicit
     *                                                 acting user for the RBAC `delete` check (null resolves the
     *                                                 subject from `IUserSession`, today's behaviour for every
     *                                                 HTTP caller; a sessionless caller such as a flow run, cron
     *                                                 or import pipeline MUST set one, because anonymous is
     *                                                 default-deny); and `permanent`, which destroys the row
     *                                                 rather than tombstoning it. Soft delete stays the default;
     *                                                 reserve `permanent` for rows that are a CLAIM rather than a
     *                                                 record, see `DeleteObject::deleteObject()` and
     *                                                 openregister#2459.
     * @param bool                    $_rbac           Whether to apply RBAC checks (default: true).
     * @param bool                    $_multitenancy   Whether to apply multitenancy filtering (default: true).
     * @param bool                    $_retentionSweep Internal flag set by ArchivalRetentionTask
     *                                                 to bypass the archival-immutability gate.
     *                                                 Reachable only via PHP DI; no HTTP surface
     *                                                 exposes it. Defaults to false.
     *
     * @return bool Whether the deletion was successful
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException If the register and schema are both supplied
     *                                                    and the UUID is not present in that scope (even
     *                                                    if it exists in another magic table).
     * @throws \Exception If user does not have delete permission.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     * @spec openspec/specs/flow-object-write-node/spec.md
     */
    #[\Override]
    public function deleteObject(
        PublishedObjectDeletion $deletion,
        bool $_rbac=true,
        bool $_multitenancy=true,
        bool $_retentionSweep=false
    ): bool {
        $request = new ObjectDeleteRequest(
            deletion: $deletion,
            access: new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy),
            retentionSweep: $_retentionSweep
        );
        return $this->preservingScope(
            operation: fn (): bool => $this->deleteInItsScope(request: $request, deletion: $deletion)
        );
    }//end deleteObject()

    /**
     * Run one requested delete inside the caller's register and schema scope.
     *
     * @param ObjectDeleteRequest     $request  The delete request.
     * @param PublishedObjectDeletion $deletion The deletion it was built from: its target and whether it is permanent.
     *
     * @return bool Whether the deletion was successful.
     */
    private function deleteInItsScope(ObjectDeleteRequest $request, PublishedObjectDeletion $deletion): bool
    {
        $this->enterDeleteScope(register: $deletion->target->register, schema: $deletion->target->schema);
        return $this->deleteRequested(request: $request, permanent: $deletion->permanent);
    }//end deleteInItsScope()

    /**
     * Open the scope of one delete: drop a pending schema reference and apply the caller's register and schema.
     *
     * A DELETE SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER. deleteObject() runs this inside
     * preservingScope(), the same contract as find() and saveObject(); see restoreScopeContext().
     *
     * @param Register|string|int|null $register The register object or its ID/UUID.
     * @param Schema|string|int|null   $schema   The schema object or its ID/UUID.
     *
     * @return void
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function enterDeleteScope(Register | string | int | null $register, Schema | string | int | null $schema): void
    {
        $this->discardPendingSchemaRef();
        $this->applyDeleteScope(register: $register, schema: $schema);
    }//end enterDeleteScope()

    /**
     * Run one delete in the scope deleteObject() opened, under the retention sweep's destruction marker when it calls.
     *
     * @param ObjectDeleteRequest $request   The delete and its policy flags.
     * @param bool                $permanent Whether to remove the row for good.
     *
     * @return bool Whether the deletion was successful.
     *
     * @throws \Exception If the delete is refused or fails.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function deleteRequested(ObjectDeleteRequest $request, bool $permanent): bool
    {
        if ($request->retentionSweep === true) {
            return (new RetentionDestruction())->run(fn (): bool => $this->deleteWithinScope(request: $request, permanent: $permanent));
        }

        return $this->deleteWithinScope(request: $request, permanent: $permanent);
    }//end deleteRequested()

    /**
     * Run one delete inside the scope deleteObject() opened: refuse, dispatch to an object
     * source, or resolve the permitted target and delete it.
     *
     * @param ObjectDeleteRequest $request   The delete and its policy flags.
     * @param bool                $permanent Whether to remove the row for good; a draft always is.
     *
     * @return bool Whether the deletion was successful.
     *
     * @throws \Exception If the delete is refused or fails.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors deleteObject()'s own permanent flag.
     */
    private function deleteWithinScope(ObjectDeleteRequest $request, bool $permanent): bool
    {
        // A schema served by an object source keeps no rows in a magic table,
        // so the MagicMapper lookups below can only miss, and a scoped miss
        // would be rethrown as "not found" before the delete handler's
        // provider dispatch runs.
        $sourcedSchema = $this->sourcedCurrentSchema();

        $this->rejectRefusedDelete(request: $request, sourcedSchema: $sourcedSchema);

        if ($sourcedSchema !== null) {
            return $this->deleteFromObjectSource(schema: $sourcedSchema, request: $request);
        }

        return $this->deleteStoredRow(request: $request, permanent: $permanent);
    }//end deleteWithinScope()

    /**
     * Delete the permitted stored row the request names, for good when it is a draft.
     *
     * @param ObjectDeleteRequest $request   The delete request.
     * @param bool                $permanent Whether the caller asked for a permanent delete.
     *
     * @return bool
     */
    private function deleteStoredRow(ObjectDeleteRequest $request, bool $permanent): bool
    {
        $objectToDelete = $this->resolvePermittedDeleteTarget(request: $request);

        // A draft is removed for good, with its files: a tombstone of
        // unsent input serves nobody, and on an archival schema the
        // purge would refuse it for ever (decisions 180 and 216).
        if ($objectToDelete !== null && $objectToDelete->isDraft() === true) {
            $permanent = true;
        }

        $this->refuseDeletingSomebodyElsesDraft(request: $request, object: $objectToDelete);

        // Only a scoped delete hands its row on: the handler pairs it with the
        // register in context, which an unscoped lookup may not have found it in.
        return $this->removal->deleteHandler->deleteObject(
            request: $this->deletionRequest(request: $request, permanent: $permanent, row: $this->handedRow(request: $request, row: $objectToDelete)),
            _rbac: $request->rbac,
            _multitenancy: $request->multitenancy
        );
    }//end deleteStoredRow()

    /**
     * The row a delete hands on to the handler: only a scoped delete does, because the handler pairs it with
     * the register in context, which an unscoped lookup may not have found it in.
     *
     * @param ObjectDeleteRequest $request The delete request.
     * @param ObjectEntity|null   $row     The resolved row.
     *
     * @return ObjectEntity|null
     */
    private function handedRow(ObjectDeleteRequest $request, ?ObjectEntity $row): ?ObjectEntity
    {
        if ($request->scoped === true) {
            return $row;
        }

        return null;
    }//end handedRow()

    /**
     * The current schema when an object source serves it; null otherwise.
     *
     * @return Schema|null
     */
    private function sourcedCurrentSchema(): ?Schema
    {
        if ($this->currentSchema !== null && $this->currentSchema->getObjectSource() !== null) {
            return $this->currentSchema;
        }

        return null;
    }//end sourcedCurrentSchema()

    /**
     * The delete handler's request for a scoped delete in the current register and schema.
     *
     * @param ObjectDeleteRequest $request   The delete as the caller asked it.
     * @param bool                $permanent Whether the object is removed for good.
     * @param ObjectEntity|null $row The row this delete found, handed to the handler so it does not find it again.
     *
     * @return DeletionRequest
     */
    private function deletionRequest(ObjectDeleteRequest $request, bool $permanent, ?ObjectEntity $row=null): DeletionRequest
    {
        return new DeletionRequest(
            register: $this->currentRegister,
            schema: $this->currentSchema,
            uuid: $request->uuid,
            options: new DeletionOptions(
                lookup: new DeletionLookup(scoped: $request->scoped, preResolved: $row),
                permanent: $permanent,
                caller: new DeletionCaller(actingUserId: $request->actingUserId(), reach: $request->reach)
            )
        );
    }//end deletionRequest()

    /**
     * Resolve a delete call's register and schema onto the current context.
     *
     * Downstream context (permission checks, audit-trail recording) then sees the
     * API-supplied scope, not a stale leftover from a previous call on this service.
     *
     * @param Register|string|int|null $register The register object or its ID/UUID.
     * @param Schema|string|int|null   $schema   The schema object or its ID/UUID.
     *
     * @return void
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function applyDeleteScope(
        Register | string | int | null $register,
        Schema | string | int | null $schema
    ): void {
        if ($register !== null) {
            $this->setRegister(register: $register);
        }

        if ($schema !== null) {
            $this->setSchema(schema: $schema);
        }

        (new WritePhaseProbe())->stamp('del.scope');
    }//end applyDeleteScope()

    /**
     * Refuse a delete the object or its schema does not allow, before anything is looked up for it.
     *
     * In order: a transferred object (looked up with the caller's flags; an external row has
     * no retention block, so a sourced schema skips it), a view-backed type, an append-only
     * schema, and an archival schema unless the retention sweep calls or the object is a
     * stored draft (a draft is not yet a record, decisions 180 and 216).
     *
     * @param ObjectDeleteRequest $request       The delete call.
     * @param Schema|null         $sourcedSchema The current schema when an object source serves it.
     *
     * @return void
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the object is transferred.
     * @throws AppendOnlyException When the schema is append-only.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function rejectRefusedDelete(ObjectDeleteRequest $request, ?Schema $sourcedSchema): void
    {
        $this->rejectDeleteOfLeftObject(request: $request, sourced: $sourcedSchema !== null);

        $this->rejectIfViewBacked(operation: 'delete');

        if ($this->currentSchema !== null) {
            $this->rejectDeleteOnSchema(request: $request, schema: $this->currentSchema);
        }
    }//end rejectRefusedDelete()

    /**
     * Refuse deleting shared master data, and an object that was transferred away.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param bool                $sourced Whether an object source serves the current schema.
     *
     * @return void
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the object is transferred.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag says where the rows live.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function rejectDeleteOfLeftObject(ObjectDeleteRequest $request, bool $sourced): void
    {
        if ($request->scoped === true || $sourced === true) {
            $this->rejectSharedDelete(request: $request);
        }

        if ($sourced === false) {
            $this->rejectTransferredDelete(request: $request);
        }

        (new WritePhaseProbe())->stamp('del.transferred');
    }//end rejectDeleteOfLeftObject()

    /**
     * Refuse deleting shared master data when the delete answers to the caller's organisation.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return void
     */
    private function rejectSharedDelete(ObjectDeleteRequest $request): void
    {
        if ($this->deleteAnswersToOrganisation(rbac: $request->rbac, multitenancy: $request->multitenancy) === true) {
            $this->rejectSharedMasterDataDelete(registerId: $this->currentRegister?->getId(), schemaId: $this->currentSchema?->getId());
        }
    }//end rejectSharedDelete()

    /**
     * Refuse a delete its schema does not allow: append-only, or archival unless the object is a deletable draft.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param Schema              $schema  The current schema.
     *
     * @return void
     *
     * @throws AppendOnlyException When the schema is append-only.
     */
    private function rejectDeleteOnSchema(ObjectDeleteRequest $request, Schema $schema): void
    {
        if ($schema->isAppendOnly() === true) {
            throw $this->appendOnlyDeleteRefusal(schema: $schema);
        }

        $draft = $this->isDeletableDraft(request: $request);
        if ($draft === false) {
            $this->rejectIfArchivalImmutable(schema: $schema, retentionSweep: $request->retentionSweep);
        }
    }//end rejectDeleteOnSchema()

    /**
     * The refusal of a delete on an append-only schema.
     *
     * @param Schema $schema The append-only schema.
     *
     * @return AppendOnlyException
     *
     * @SuppressWarnings(PHPMD.StaticAccess) DeleteRowRules is a stateless helper over its arguments; there is nothing to inject.
     */
    private function appendOnlyDeleteRefusal(Schema $schema): AppendOnlyException
    {
        return DeleteRowRules::appendOnlyRefusal(schema: $schema);
    }//end appendOnlyDeleteRefusal()

    /**
     * Whether a delete with these flags is bound by the caller's organisation.
     *
     * An organisation context binds it whatever the flags say, as for a save.
     *
     * @param bool $rbac         The caller's RBAC flag.
     * @param bool $multitenancy The caller's multitenancy flag.
     *
     * @return bool
     */
    private function deleteAnswersToOrganisation(bool $rbac, bool $multitenancy): bool
    {
        return $rbac === true || (new OrganisationContext())->multitenancy(requested: $multitenancy) === true;
    }//end deleteAnswersToOrganisation()

    /**
     * Refuse a delete or move in a register or schema the caller's organisation only consumes.
     *
     * The organisation boundary answers a read question and lets a consumer of shared
     * master data see the holder's rows. A delete or a move is a write, as for a save.
     *
     * @param int|null $registerId The register deleted from.
     * @param int|null $schemaId   The schema deleted from.
     *
     * @return void
     *
     * @throws SharedMasterDataWriteException When the caller's organisation only consumes either.
     *
     * @spec openspec/specs/saas-multi-tenant/spec.md
     */
    private function rejectSharedMasterDataDelete(?int $registerId, ?int $schemaId): void
    {
        try {
            $shared = $this->container->get(SharedMasterDataService::class);
            $organisations = $this->organisationService->getUserActiveOrganisations();
        } catch (\Throwable $e) {
            // No resolvable organisation means no share can be consumed, as for a save.
            return;
        }

        if ($shared instanceof SharedMasterDataService === false) {
            return;
        }

        $shared->assertWritable(row: new DeclaredRow(table: SharedMasterDataService::REGISTERS, id: $registerId), activeOrgUuids: $organisations);
        $shared->assertWritable(row: new DeclaredRow(table: SharedMasterDataService::SCHEMAS, id: $schemaId), activeOrgUuids: $organisations);
    }//end rejectSharedMasterDataDelete()

    /**
     * Put a delete without a full scope on the row it found, and ask the share question of that row.
     *
     * Such a call looks across every table, so the register and schema on the service may
     * be none, partial or left over from an earlier call: only the row says what is deleted.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param ObjectEntity        $row     The row the lookup found.
     *
     * @return void
     *
     * @throws SharedMasterDataWriteException When the caller's organisation only consumes the row's register or schema.
     * @throws RuntimeException When the row's schema cannot be resolved, so no right can be asked of it.
     *
     * @spec openspec/specs/saas-multi-tenant/spec.md
     */
    private function scopeUnscopedDeleteToRow(ObjectDeleteRequest $request, ObjectEntity $row): void
    {
        $schemaId = $row->getSchema();
        if ($request->scoped === true || is_numeric($schemaId) === false) {
            return;
        }

        $this->switchToRowSchema(schemaId: $schemaId);
        if ($this->deleteAnswersToOrganisation(rbac: $request->rbac, multitenancy: $request->multitenancy) === true) {
            $this->rejectSharedMasterDataDelete(registerId: $this->rowRegisterId(row: $row), schemaId: (int) $schemaId);
        }
    }//end scopeUnscopedDeleteToRow()

    /**
     * Make the row's schema the current one when it is another.
     *
     * @param string|int $schemaId The row's numeric schema id.
     *
     * @throws RuntimeException When the row's schema cannot be resolved.
     *
     * @return void
     */
    private function switchToRowSchema(string|int $schemaId): void
    {
        if ((int) $this->currentSchema->getId() === (int) $schemaId) {
            return;
        }

        $schemaCache = [];
        $this->currentSchema = $this->loadRowSchema(schemaId: $schemaId, schemaCache: $schemaCache);
        if ($this->currentSchema === null) {
            throw new RuntimeException('The schema of the object to delete could not be resolved.');
        }
    }//end switchToRowSchema()

    /**
     * The register a row says it lives in.
     *
     * @param ObjectEntity|null $row The row.
     *
     * @return int|null The register id, or null when the row names none.
     */
    private function rowRegisterId(?ObjectEntity $row): ?int
    {
        $registerId = $row?->getRegister();
        if (is_numeric($registerId) === false) {
            return null;
        }

        return (int) $registerId;
    }//end rowRegisterId()

    /**
     * Find the object to delete (soft-deleted rows included) and check the acting user may delete it.
     *
     * The lookup uses the caller's flags, which the delete handler honours too. When the caller
     * supplied register and schema the lookup is scoped to that one table and a miss is
     * authoritative (#1638). An unscoped miss checks the schema's delete right without an owner
     * and leaves the not-found answer to the delete handler.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return ObjectEntity|null The object, or null after an unscoped miss.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When a scoped lookup misses.
     * @throws \Exception When the acting user may not delete.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function resolvePermittedDeleteTarget(ObjectDeleteRequest $request): ?ObjectEntity
    {
        try {
            $objectToDelete = $this->findDeleteTarget(request: $request);
            $this->assertMayDeleteRow(request: $request, row: $objectToDelete);

            return $objectToDelete;
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            if ($request->scoped === true) {
                throw $e;
            }

            $this->assertMayDeleteFromSchema(request: $request);

            return null;
        }
    }//end resolvePermittedDeleteTarget()

    /**
     * Check the acting user may delete a found row.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param ObjectEntity        $row     The row.
     *
     * @return void
     *
     * @throws \Exception When the acting user may not delete.
     *
     * WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function assertMayDeleteRow(ObjectDeleteRequest $request, ObjectEntity $row): void
    {
        // The read filter admits the Default Organisation's shipped configuration
        // from any organisation; deleting it stays with that organisation.
        if ((new OrganisationContext())->multitenancy(requested: $request->multitenancy) === true
            && $this->objectMapper->readsOnlyAsShippedConfiguration(row: $row) === true
        ) {
            throw new NotAuthorizedException(message: 'You may not delete this object.');
        }

        $this->checkDeletePermission(request: $request, row: $row);

        (new WritePhaseProbe())->stamp('del.permitted');
    }//end assertMayDeleteRow()

    /**
     * Ask the permission handler whether the acting user may delete this row.
     *
     * @param ObjectDeleteRequest $request The delete request; its acting user and RBAC flag apply.
     * @param ObjectEntity        $row     The stored row.
     *
     * @return void
     */
    private function checkDeletePermission(ObjectDeleteRequest $request, ObjectEntity $row): void
    {
        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'delete',
            options: new PermissionCheckOptions(
                userId: $request->actingUserId(),
                objectOwner: $row->getOwner(),
                object: $row
            ),
            _rbac: $request->rbac
        );
    }//end checkDeletePermission()

    /**
     * Find the row to delete and settle the scope from it.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return ObjectEntity The object.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the lookup misses.
     */
    private function findDeleteTarget(ObjectDeleteRequest $request): ObjectEntity
    {
        $objectToDelete = $this->knownDeleteRow(request: $request) ?? $this->objectMapper->find(
            identifier: $request->uuid,
            register: $this->scopedDeleteRegister(request: $request),
            schema: $this->scopedDeleteSchema(request: $request),
            includeDeleted: true,
            _rbac: $request->rbac,
            _multitenancy: $request->multitenancy
        );

        $this->adoptDeleteRowScope(request: $request, row: $objectToDelete);

        return $objectToDelete;
    }//end findDeleteTarget()

    /**
     * The row the transfer and draft checks already found for this delete, when it still applies.
     *
     * A scoped delete looks in the register and schema in context, as the
     * transfer and draft checks did: reuse their row (openregister#21028).
     *
     * @param ObjectDeleteRequest $request The delete request.
     *
     * @return ObjectEntity|null The row, or null when a lookup is needed.
     *
     * @spec exclude Refactoring: split out of findDeleteTarget() for unit size, no behaviour change.
     */
    private function knownDeleteRow(ObjectDeleteRequest $request): ?ObjectEntity
    {
        if ($request->scoped === true && $request->rowScope === $this->deleteRowScope()) {
            return $request->row;
        }

        return null;
    }//end knownDeleteRow()

    /**
     * Settle the scope from the row found: its schema when none was provided, then its register.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param ObjectEntity        $row     The row.
     *
     * @return void
     *
     * @SuppressWarnings(PHPMD.StaticAccess) WritePhaseProbe is a process-wide diagnostics probe, a no-op unless armed.
     */
    private function adoptDeleteRowScope(ObjectDeleteRequest $request, ObjectEntity $row): void
    {
        if ($this->currentSchema === null) {
            $this->setSchema(schema: $row->getSchema());
        }

        $this->scopeUnscopedDeleteToRow(request: $request, row: $row);

        (new WritePhaseProbe())->stamp('del.found');
    }//end adoptDeleteRowScope()

    /**
     * The register a delete lookup is scoped to.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return Register|null The register, null for an unscoped call.
     */
    private function scopedDeleteRegister(ObjectDeleteRequest $request): ?Register
    {
        if ($request->scoped === true) {
            return $this->currentRegister;
        }

        return null;
    }//end scopedDeleteRegister()

    /**
     * The schema a delete lookup is scoped to.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return Schema|null The schema, null for an unscoped call.
     */
    private function scopedDeleteSchema(ObjectDeleteRequest $request): ?Schema
    {
        if ($request->scoped === true) {
            return $this->currentSchema;
        }

        return null;
    }//end scopedDeleteSchema()

    /**
     * Check the schema's delete right, without an owner, after an unscoped lookup missed.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return void
     *
     * @throws \Exception When the acting user may not delete.
     */
    private function assertMayDeleteFromSchema(ObjectDeleteRequest $request): void
    {
        if ($this->currentSchema === null) {
            return;
        }

        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'delete',
            options: new PermissionCheckOptions(userId: $request->actingUserId(), register: $this->currentRegisterId()),
            _rbac: $request->rbac
        );
    }//end assertMayDeleteFromSchema()

    /**
     * Answer "not found" when the object is somebody else's draft, whatever the lookup let through.
     *
     * Like the save path (refuseSomebodyElsesDraft) it is not announced. The deleter is the
     * explicit acting user, or else the session user.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param ObjectEntity|null   $object  The object to delete, or null after an unscoped miss.
     *
     * @return void
     *
     * @throws OcpDoesNotExistException When the draft is kept from the deleter.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function refuseDeletingSomebodyElsesDraft(ObjectDeleteRequest $request, ?ObjectEntity $object): void
    {
        $deleter = ($request->currentUser ?? $this->caller->userSession->getUser());
        if ($request->rbac === true && $object !== null && $this->draftKeptFrom(object: $object, user: $deleter) === true) {
            throw new OcpDoesNotExistException('Object not found');
        }
    }//end refuseDeletingSomebodyElsesDraft()

    /**
     * Whether the draft rule keeps an object of the current schema from a user;
     * never without a schema.
     *
     * @param ObjectEntity $object The object.
     * @param IUser|null   $user   The user, or null for none.
     *
     * @return bool True when the object is kept from the user.
     */
    private function draftKeptFrom(ObjectEntity $object, ?IUser $user): bool
    {
        if ($this->currentSchema === null) {
            return false;
        }

        return (new DraftCallerRule())->keptFromCaller(
            subject: new DraftSubject(object: $object, schema: $this->currentSchema),
            caller: $this->draftCaller(user: $user)
        ) === true;
    }//end draftKeptFrom()

    /**
     * Hand a delete on an object-source schema to the delete handler's provider dispatch.
     *
     * Delete rights on the schema are checked first, so the external source is
     * never consulted for a caller who may not delete (no enumeration oracle).
     * There is no stored owner to check against: the row lives outside
     * OpenRegister. The handler then delegates to the writable provider, or
     * refuses the delete as a read-only projection.
     *
     * @param Schema              $schema  The schema served by the object source.
     * @param ObjectDeleteRequest $request The delete: id, acting user, policy flags and scope.
     *
     * @return bool Whether the deletion was successful.
     *
     * @throws \Exception If the caller may not delete on this schema, or the source refuses.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md
     */
    private function deleteFromObjectSource(Schema $schema, ObjectDeleteRequest $request): bool
    {
        $this->checkSourceDeletePermission(schema: $schema, request: $request);

        return $this->removal->deleteHandler->deleteObject(
            request: new DeletionRequest(
                register: $this->currentRegister,
                schema: $schema,
                uuid: $request->uuid,
                options: new DeletionOptions(lookup: new DeletionLookup(scoped: $request->scoped))
            ),
            _rbac: $request->rbac,
            _multitenancy: $request->multitenancy
        );
    }//end deleteFromObjectSource()

    /**
     * Refuse a delete on an object-source schema the caller may not delete on.
     *
     * @param Schema              $schema  The object-source schema.
     * @param ObjectDeleteRequest $request The delete request.
     *
     * @return void
     *
     * @throws \Exception If the caller may not delete on this schema.
     *
     * @spec exclude Refactoring: split out of deleteFromObjectSource() for unit size, no behaviour change.
     */
    private function checkSourceDeletePermission(Schema $schema, ObjectDeleteRequest $request): void
    {
        $this->permissionHandler->checkPermission(
            schema: $schema,
            action: 'delete',
            options: new PermissionCheckOptions(userId: $request->actingUserId(), register: $this->currentRegisterId()),
            _rbac: $request->rbac
        );
    }//end checkSourceDeletePermission()

    /**
     * Check whether a schema declares an `x-openregister-archival` annotation.
     *
     * Used by the deleteObject() immutability gate to short-circuit
     * user-driven deletes before any DB work. Delegates to
     * {@see Schema::hasArchivalAnnotation()}, which is the single definition of
     * the rule: DeletedController's purge gate asks the same question of the
     * same method, so the two delete routes cannot drift apart.
     *
     * @param Schema $schema Schema to inspect.
     *
     * @return bool True when the schema carries a valid archival annotation.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function schemaHasArchivalAnnotation(Schema $schema): bool
    {
        return $schema->hasArchivalAnnotation();
    }//end schemaHasArchivalAnnotation()

    /**
     * Whether the delete targets a stored draft on a schema whose archival gate would refuse it.
     *
     * Only asked when the gate would otherwise refuse (an archival schema, not
     * the retention sweep), so a delete on any other schema costs no lookup.
     * Looked up with the caller's flags and in the register and schema in
     * context, like the transferred-object guard: an object the caller cannot
     * reach is not their draft, and the gate refuses as before.
     *
     * @param ObjectDeleteRequest $request The delete call: the object, whether it is the archival
     *                                     retention sweep (which the gate lets through anyway), and the
     *                                     RBAC and tenant flags of the lookup.
     *
     * @return bool True when the object is stored in status `draft`.
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-deletable-on-every-schema-and-its-delete-must-be-permanent
     */
    private function isDeletableDraft(ObjectDeleteRequest $request): bool
    {
        if ($request->retentionSweep === true || $this->currentSchema === null
            || $this->schemaHasArchivalAnnotation(schema: $this->currentSchema) === false
        ) {
            return false;
        }

        try {
            return ($this->deleteRowInContext(request: $request)?->isDraft() ?? false);
        } catch (\Throwable) {
            return false;
        }
    }//end isDeletableDraft()

    /**
     * Refuse the delete of an object transferred to the e-Depot.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return void
     *
     * @throws OcpDoesNotExistException When the object was transferred.
     *
     * @spec exclude Performance: the transfer check of a delete reads the row the delete found (openregister#21028), no behaviour change.
     */
    private function rejectTransferredDelete(ObjectDeleteRequest $request): void
    {
        $row = $this->deleteRowInContext(request: $request);
        if ($row !== null && $this->isTransferred(object: $row) === true) {
            throw new OcpDoesNotExistException('OBJECT_TRANSFERRED: '.self::TRANSFERRED_MESSAGE);
        }
    }//end rejectTransferredDelete()

    /**
     * The row a delete names in the register and schema in context, found once per delete.
     *
     * Deleted rows count; the caller's RBAC and multitenancy flags apply. A miss
     * is remembered as null.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return ObjectEntity|null The row, or null when the identifier names none.
     *
     * @spec exclude Performance: one lookup of the deleted object per delete (openregister#21028), no behaviour change.
     */
    private function deleteRowInContext(ObjectDeleteRequest $request): ?ObjectEntity
    {
        $scope = $this->deleteRowScope();
        if ($request->rowScope === $scope) {
            return $request->row;
        }

        $row = $this->findInContext(uuid: $request->uuid, rbac: $request->rbac, multitenancy: $request->multitenancy);

        $request->row      = $row;
        $request->rowScope = $scope;

        return $row;
    }//end deleteRowInContext()

    /**
     * The row an identifier names in the register and schema in context, deleted rows included.
     *
     * @param string $uuid         The object identifier.
     * @param bool   $rbac         Whether RBAC applies to the lookup.
     * @param bool   $multitenancy Whether multitenancy applies to the lookup.
     *
     * @return ObjectEntity|null The row, or null when the identifier names none.
     *
     * @spec exclude Refactoring: shared by deleteRowInContext() and appendOnlyTargetExists() for unit size, no behaviour change.
     */
    private function findInContext(string $uuid, bool $rbac, bool $multitenancy): ?ObjectEntity
    {
        try {
            return $this->objectMapper->find(
                identifier: $uuid,
                register: $this->currentRegister,
                schema: $this->currentSchema,
                includeDeleted: true,
                _rbac: $rbac,
                _multitenancy: $multitenancy
            );
        } catch (OcpDoesNotExistException) {
            return null;
        }
    }//end findInContext()

    /**
     * The register and schema in context, as the key a delete's row was found under.
     *
     * @return string The ids, or `-` for one that is not set.
     *
     * @spec exclude Performance: one lookup of the deleted object per delete (openregister#21028), no behaviour change.
     */
    private function deleteRowScope(): string
    {
        return ($this->currentRegister?->getId() ?? '-').'/'.($this->currentSchema?->getId() ?? '-');
    }//end deleteRowScope()

    /**
     * The caller as the draft rule sees them (DraftCallerRule::keptFromCaller(), the one rule of every draft guard).
     *
     * One answer for the single delete and the bulk delete: another user's
     * draft is not theirs to remove. An administrator reads every draft, so
     * is not kept from one.
     *
     * @param IUser|null $user The caller.
     *
     * @return DraftCaller Their user id, and whether they are an administrator.
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
     * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
     *
     * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
     */
    private function draftCaller(?IUser $user): DraftCaller
    {
        return new DraftCaller(
            userId: $user?->getUID(),
            isAdmin: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $user)
        );
    }//end draftCaller()

    /**
     * Refuse a delete on an archival-annotated schema.
     *
     * THE ONE PLACE THIS SERVICE DECIDES A DELETE IS NOT ALLOWED.
     *
     * `deleteObject()` and `deleteObjects()` destroy rows through different
     * routes — the single-object path resolves its own scope and calls the
     * delete handler once; the bulk loop resolves each row's scope itself and
     * calls the handler per row. Only the first one used to ask this question,
     * so `POST /api/bulk/{register}/{schema}/delete` was a third door onto the
     * destruction that `DELETE /api/objects/...` answers with a 403 and
     * `DELETE /api/deleted/{uuid}` has refused since openregister#3428. Both
     * callers now go through here, so the rule has one definition per door and
     * the doors read the same one.
     *
     * WHAT TO DO ABOUT AN UNRESOLVED SCHEMA IS THE CALLER'S DECISION, and the two
     * callers genuinely differ, so this method takes a resolved Schema and each
     * call site states its own policy. `deleteObject()` keeps skipping the gate
     * when it has no schema in scope — a bare `deleteObject($uuid)` never had
     * one and refusing those now would break every scopeless caller. The bulk
     * loop refuses instead, because it resolves each ROW's own schema: failing
     * to resolve one is not evidence the row is deletable, and falling back to
     * the route's schema would gate a cross-table row on the wrong annotation.
     *
     * @param Schema $schema         Schema the row belongs to.
     * @param bool   $retentionSweep True only for ArchivalRetentionTask, the sanctioned expiry path.
     *
     * @return void
     *
     * @throws ArchivalImmutableException When the delete is not permitted.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors deleteObject()'s $_retentionSweep parameter.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function rejectIfArchivalImmutable(Schema $schema, bool $retentionSweep): void
    {
        if ($retentionSweep === true) {
            return;
        }

        if ($this->schemaHasArchivalAnnotation(schema: $schema) === false) {
            return;
        }

        throw new ArchivalImmutableException(
            schemaIdentifier: ($schema->getSlug() ?? (string) $schema->getId()),
            operation: 'delete'
        );
    }//end rejectIfArchivalImmutable()

    /**
     * Refuse a write to a type whose objects are the rows of a saved view.
     *
     * @param string $operation The refused operation, for the message.
     *
     * @return void
     *
     * @throws ReadOnlyTypeException When the current schema is view-backed.
     *
     * @spec openspec/specs/saved-search-views/spec.md#requirement-req-qtype-001-a-saved-view-can-back-a-read-only-record-type
     */
    private function rejectIfViewBacked(string $operation): void
    {
        if ($this->currentSchema === null || ($this->currentSchema->getObjectSource()['provider'] ?? null) !== 'view') {
            return;
        }

        throw new ReadOnlyTypeException(
            schemaIdentifier: ($this->currentSchema->getSlug() ?? (string) $this->currentSchema->getId()),
            operation: $operation
        );
    }//end rejectIfViewBacked()

    /**
     * Reject an operation if the object has been transferred to e-Depot.
     *
     * Objects with archiefstatus 'overgebracht' are read-only. The authoritative
     * copy resides in the e-Depot and this system copy MUST NOT be modified.
     *
     * @param string      $uuid   The object UUID to check.
     * @param AccessFlags $access Whether RBAC and the tenant scope apply to the lookup.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return void
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException When the object has been
     *         transferred to e-Depot and is therefore read-only.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function rejectIfTransferred(string $uuid, AccessFlags $access, ?ObjectEntity $stored=null): void
    {
        // The row the permission check found is this row: the identifier is unique
        // within the register and schema, deleted or not (openregister#21028).
        $known = ($this->storedRowFor(uuid: $uuid, stored: $stored) ?? $this->transferCandidate(uuid: $uuid, access: $access));
        if ($known !== null && $this->isTransferred(object: $known) === true) {
            throw new OcpDoesNotExistException('OBJECT_TRANSFERRED: '.self::TRANSFERRED_MESSAGE);
        }
    }//end rejectIfTransferred()

    /**
     * The object a transfer check reads when this save found no row of its own.
     *
     * Scoped to the register and schema currently in context: the only object whose
     * transfer status can block this write is the one being written. Unscoped, this
     * UNION-ed every magic table on the instance.
     *
     * @param string      $uuid   The identifier the check is about.
     * @param AccessFlags $access The RBAC and multitenancy switches of the lookup.
     *
     * @return ObjectEntity|null The object, deleted or not, or null for a new object.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function transferCandidate(string $uuid, AccessFlags $access): ?ObjectEntity
    {
        try {
            return $this->objectMapper->find(
                identifier: $uuid,
                register: $this->currentRegister,
                schema: $this->currentSchema,
                includeDeleted: true,
                _rbac: $access->rbac,
                _multitenancy: $access->multitenancy
            );
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            return null;
        }
    }//end transferCandidate()

    /**
     * Whether an object has been transferred to the e-Depot.
     *
     * Both vocabularies count: stored data is not migrated, so an install that
     * transferred a record before GAP A4 holds `overgebracht`.
     *
     * @param ObjectEntity $object The object.
     *
     * @return bool
     *
     * @SuppressWarnings(PHPMD.StaticAccess) DeleteRowRules is a stateless helper over its arguments; there is nothing to inject.
     */
    private function isTransferred(ObjectEntity $object): bool
    {
        return DeleteRowRules::isTransferred(object: $object);
    }//end isTransferred()

    /**
     * Whether a write with this uuid on an append-only schema would touch a stored object.
     *
     * Asked with RBAC and multitenancy OFF and soft-deleted rows included: the
     * save handler resolves the uuid the same unfiltered way, so an object the
     * caller cannot see (another tenant's) would otherwise be the one it
     * updates. The refusal the caller gets is the same whether the stored row
     * is visible to them or not, so it says no more than the `_uuid` unique
     * constraint would. Scoped to the register and schema being written to,
     * like the permission lookup.
     *
     * @param string $uuid The uuid the write carries.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return bool True when an object with this identifier is stored.
     *
     * @spec exclude bug fix: append-only refused every insert carrying a caller-chosen uuid
     */
    private function appendOnlyTargetExists(string $uuid, ?ObjectEntity $stored=null): bool
    {
        if ($this->storedRowFor(uuid: $uuid, stored: $stored) !== null) {
            return true;
        }

        return $this->findInContext(uuid: $uuid, rbac: false, multitenancy: false) !== null;
    }//end appendOnlyTargetExists()

    /**
     * The stored row this save already found, when it is the row the identifier names.
     *
     * @param string            $uuid   The identifier the check is about.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return ObjectEntity|null The row, or null when the check must look the identifier up itself.
     *
     * @spec exclude Performance: one lookup of the written object per save (openregister#21028), no behaviour change.
     */
    private function storedRowFor(string $uuid, ?ObjectEntity $stored): ?ObjectEntity
    {
        if ($stored === null || $this->isReusableRow(uuid: $uuid, stored: $stored) === false) {
            return null;
        }

        return $stored;
    }//end storedRowFor()

    /**
     * Whether a stored row is the one the identifier names, in the register and schema the later
     * lookups of this save scope to.
     *
     * @param string       $uuid   The identifier the check is about.
     * @param ObjectEntity $stored The row the permission check of this save found.
     *
     * @return bool True when the row has that identifier and lies in the register and schema in context.
     *
     * @spec exclude Performance: one lookup of the written object per save (openregister#21028), no behaviour change.
     */
    private function isReusableRow(string $uuid, ObjectEntity $stored): bool
    {
        return $stored->getUuid() === $uuid
            && $this->sameIdAs(current: $this->currentRegister, id: $stored->getRegister()) === true
            && $this->sameIdAs(current: $this->currentSchema, id: $stored->getSchema()) === true;
    }//end isReusableRow()

    /**
     * Whether a stored id is the id of the register or schema in context; no context matches any id.
     *
     * @param Register|Schema|null $current The register or schema the later lookups scope to.
     * @param mixed                $id      The id the stored row carries.
     *
     * @return bool True when there is no context or the ids are the same.
     *
     * @spec exclude Performance: one lookup of the written object per save (openregister#21028), no behaviour change.
     */
    private function sameIdAs(Register|Schema|null $current, mixed $id): bool
    {
        return $current === null || (string) $id === (string) $current->getId();
    }//end sameIdAs()

    /**
     * Build a search query from request parameters for faceting-enabled methods
     *
     * This method builds a query structure compatible with the searchObjectsPaginated method
     * which supports faceting, facetable field discovery, and all other search features.
     *
     * @param array           $requestParams Request parameters from the controller
     * @param int|string|null $register      Optional register identifier (should be resolved numeric ID)
     * @param int|string|null $schema        Optional schema identifier (should be resolved numeric ID)
     * @param array|null      $ids           Optional array of specific IDs to filter
     *
     * @psalm-param   array<string, mixed> $requestParams
     * @phpstan-param array<string, mixed> $requestParams
     *
     * @return array<string, mixed> Query array containing:
     *                               - @self: Metadata filters (register, schema, etc.)
     *                               - Direct keys: Object field filters
     *                               - _limit: Maximum number of items per page
     *                               - _offset: Number of items to skip
     *                               - _page: Current page number
     *                               - _order: Sort parameters
     *                               - _search: Search term
     *                               - _extend: Properties to extend
     *                               - _fields: Fields to include
     *                               - _filter/_unset: Fields to exclude
     *                               - _facets: Facet configuration
     *                               - _facetable: Include facetable field discovery
     *                               - _ids: Specific IDs to filter
     *
     * @psalm-return   array<string, mixed>
     * @phpstan-return array<string, mixed>
     *
     * A reference that names no register or schema is REFUSED here rather than
     * answered with an empty page, which is what the int-cast used to do
     * (openregister#3990). The published contract in lib/Contract/ is mirrored
     * in hydra-gates and is left untouched on purpose: changing it means
     * changing both copies in one change (ADR-084).
     *
     * @throws \OCA\OpenRegister\Exception\RegisterNotFoundException When the register reference names no register.
     * @throws \OCA\OpenRegister\Exception\SchemaNotFoundException When the schema reference names no schema.
     *
     * @spec exclude One-line delegation to SearchQueryHandler::buildSearchQuery(); query-building owned by zoeken-filteren.
     */
    #[\Override]
    public function buildSearchQuery(
        array $requestParams,
        int | string | array | null $register=null,
        int | string | array | null $schema=null,
        ?array $ids=null
    ): array {
        return $this->search->searchQueryHandler->buildSearchQuery(
            requestParams: $requestParams,
            register: $register,
            schema: $schema,
            ids: $ids
        );
    }//end buildSearchQuery()

    /**
     * Search objects using clean query structure
     *
     * This method provides a cleaner search interface that uses the searchObjects
     * method from MagicMapper with proper query structure. It automatically
     * handles metadata filters, object field searches, and search options.
     *
     * **Numeric-ID contract (runtime-schema-api):** `@self.register` and
     * `@self.schema` MUST be numeric IDs (int). Passing a slug string here
     * is the documented foot-gun the OpenBuild smoke test surfaced — it
     * silently returns zero results instead of resolving the slug.
     * Slug-aware callers MUST use {@see self::searchObjectsBySlug()},
     * which resolves the slugs via the mappers and then delegates here on
     * the fast path. Keeping this method strict means the next misuse
     * fails loudly at the call site rather than silently returning empty.
     *
     * @param array       $query         The search query array containing filters and options
     *                                   - @self: Metadata filters (register, schema, uuid,
     *                                   etc.) - Direct keys: Object field filters for JSON
     *                                   data - _limit: Maximum results to return - _offset:
     *                                   Results to skip (pagination) - _order: Sorting
     *                                   criteria - _search: Full-text search term -
     *                                   _includeDeleted: Include soft-deleted objects -
     *                                   _ids: Array of
     *                                   IDs/UUIDs to filter by - _count: Return count instead
     *                                   of objects (boolean)
     * @param bool          $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool          $_multitenancy Whether to apply multitenancy filtering (default: true)
     * @param SearchOptions $options       The id and uses selection, the view ids, and whether the
     *                                     view filter is this caller's ONLY bound. A caller that
     *                                     switches `$_rbac` and `$_multitenancy` off because it
     *                                     carries its own authorization (a published access link
     *                                     naming one view) MUST set `viewScopeRequired`: it makes an
     *                                     unresolvable or non-narrowing view throw instead of
     *                                     silently yielding an unbounded search.
     *
     * @psalm-param array<string, mixed> $query
     *
     * @phpstan-param array<string, mixed> $query
     *
     * @return \OCA\OpenRegister\Db\ObjectEntity[]|int
     *
     * @throws \OCP\DB\Exception If a database error occurs
     * @throws \Exception If `viewScopeRequired` is set and the view cannot be applied
     *
     * @psalm-return int<0, max>|list<\OCA\OpenRegister\Db\ObjectEntity>
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors the `_rbac` / `_multitenancy` convention
     *
     * @spec exclude One-line delegation to QueryHandler::searchObjects(); search behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function searchObjects(
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true,
        SearchOptions $options=new SearchOptions()
    ): array|int {
        // ARCHITECTURAL DELEGATION: Delegate to QueryHandler for all search operations.
        return $this->search->queryHandler->searchObjects(
            query: $query,
            _rbac: $_rbac,
            _multitenancy: $_multitenancy,
            options: $options
        );
    }//end searchObjects()

    /**
     * Search objects by register and schema slugs
     *
     * Slug-aware bridge to {@see self::searchObjects()}. Resolves both slugs
     * to numeric IDs via the mappers (scoped to the active organisation by
     * the mappers' standard multi-tenancy filter) and delegates to the
     * numeric-ID search path.
     *
     * This helper exists to close the OpenBuild smoke-test foot-gun where
     * callers passed slugs in `@self.register` / `@self.schema` and got
     * zero results back. The strict numeric-ID contract on `searchObjects`
     * means any future misuse fails loudly at the call site; slug-aware
     * callers (the controller layer, OpenCatalogi, softwarecatalog) get a
     * one-method-call upgrade path.
     *
     * Multi-tenancy: the objects are scoped by the same `_multitenancy`
     * flag every other lookup uses. The register slug is looked up in the
     * caller's organisation first, and only when that organisation has no
     * register with the slug, across organisations: an app's register is
     * configuration stamped with the organisation that imported it (the
     * Default Organisation on a fresh install), and slugs are unique per
     * organisation, so the caller's own register always wins over an older
     * foreign one with the same slug.
     *
     * @param RegisterSchemaSlugs $target        The register and schema slugs. The schema may also
     *                                           be the numeric id or UUID of a schema the register
     *                                           carries (dossiq#1361).
     * @param array               $filters       Additional filters merged into the @self block.
     *                                           Direct keys like 'status' are merged at the top
     *                                           level.
     * @param bool                $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool                $_multitenancy Whether to apply multi-tenancy filter (default: true).
     *
     * @psalm-param array<string, mixed> $filters
     *
     * @phpstan-param array<string, mixed> $filters
     *
     * @return \OCA\OpenRegister\Db\ObjectEntity[]|int Same shape as searchObjects.
     *
     * @throws OcpDoesNotExistException If either slug fails to resolve. The exception
     *                                  message identifies which slug (register vs
     *                                  schema) failed.
     * @throws \OCP\DB\Exception        If a database error occurs.
     *
     * @psalm-return int<0, max>|list<\OCA\OpenRegister\Db\ObjectEntity>
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags mirror searchObjects() upstream.
     *
     * @spec exclude Slug-resolution bridge delegating to searchObjects(); search behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function searchObjectsBySlug(
        RegisterSchemaSlugs $target,
        array $filters=[],
        bool $_rbac=true,
        bool $_multitenancy=true
    ): array|int {
        $access   = new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy);
        $register = $this->registerForSlugSearch(slug: (string) $target->register, access: $access);
        $schema   = $this->schemaWithinRegister(slug: (string) $target->schema, register: $register);

        // Merge resolved numeric IDs into the @self block of the filters.
        // Direct keys (status, etc.) stay at the top level so they hit the
        // object JSON filter path, not the metadata filter path.
        $resolved         = ['register' => $register->getId(), 'schema' => $schema->getId()];
        $filters['@self'] = array_merge(($filters['@self'] ?? []), $resolved);

        // Delegate to the numeric-ID searchObjects on the documented fast path.
        return $this->searchObjects(query: $filters, _rbac: $_rbac, _multitenancy: $_multitenancy);
    }//end searchObjectsBySlug()

    /**
     * Find the register of a slug search.
     *
     * @param string      $slug   The register slug.
     * @param AccessFlags $access Whether RBAC and multitenancy apply.
     *
     * @return Register The register.
     *
     * @throws OcpDoesNotExistException When the slug is missing.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function registerForSlugSearch(string $slug, AccessFlags $access): Register
    {
        // The caller's own register first: slugs are unique per organisation,
        // and find() takes the oldest row, so an unscoped lookup alone could
        // resolve an older foreign register with the same slug.
        $register = $this->findRegisterBySlug(slug: $slug, access: $access);
        if ($register !== null || $access->multitenancy === false) {
            return $register ?? throw new OcpDoesNotExistException(
                'searchObjectsBySlug: register slug not found: '.$slug
            );
        }

        // Then across organisations. The register is configuration, not
        // tenant data: an app's register is stamped with the organisation
        // that was active when it was imported (the Default Organisation on
        // a fresh install), so a scoped lookup alone refused every slug search
        // by a user of any other organisation, while the same search by
        // numeric ID went through. The objects stay scoped: the caller's
        // multitenancy flag still reaches searchObjects().
        return $this->findRegisterBySlug(
            slug: $slug,
            access: new AccessFlags(rbac: $access->rbac, multitenancy: false)
        ) ?? throw new OcpDoesNotExistException('searchObjectsBySlug: register slug not found: '.$slug);
    }//end registerForSlugSearch()

    /**
     * Find a register by slug under the given access flags, or null.
     *
     * @param string      $slug   The register slug.
     * @param AccessFlags $access Whether RBAC and multitenancy apply.
     *
     * @return Register|null The register, or null when none matches.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function findRegisterBySlug(string $slug, AccessFlags $access): ?Register
    {
        try {
            return $this->registerMapper->find(
                id: $slug,
                _rbac: $access->rbac,
                _multitenancy: $access->multitenancy
            );
        } catch (OcpDoesNotExistException $e) {
            return null;
        }
    }//end findRegisterBySlug()

    /**
     * Find the schema of a slug search inside its register.
     *
     * @param string   $slug     The schema slug, or the numeric id or UUID of a schema the
     *                           register carries.
     * @param Register $register The register that bounds the lookup.
     *
     * @return Schema The schema.
     *
     * @throws SchemaNotInRegisterException When the register does not carry the slug.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function schemaWithinRegister(string $slug, Register $register): Schema
    {
        // Resolve schema slug → numeric ID, REGISTER-SCOPED and nothing else. The
        // caller named a register, so the register is the boundary.
        //
        // This previously fell back to an organisation-scoped global find(). That
        // guard is not sufficient: the nine same-slug `anonymizationLink` schemas
        // measured on 2026-08-16 are owned by the SAME application, so an
        // organisation filter still selects the wrong one. Only the register
        // disambiguates them.
        $schemaIds = $register->getSchemas();
        $schema    = $this->schemaAmongIds(identifier: $slug, schemaIds: $schemaIds);
        if ($schema !== null) {
            return $schema;
        }

        throw new SchemaNotInRegisterException(
            schemaSlug: $slug,
            registerId: $register->getId(),
            registerSlug: $register->getSlug(),
            counts: new SchemaSlugCounts(
                candidatesElsewhere: $this->schemaMapper->countBySlug(slug: $slug),
                registerSchemaCount: count($schemaIds)
            )
        );
    }//end schemaWithinRegister()

    /**
     * The schema a slug, numeric id or UUID names among a register's schemas.
     *
     * A slug is tried first. A numeric id or a UUID of a schema the register carries is just as
     * unambiguous inside the register as a slug. Apps keep schema ids in
     * their config and pass them with a register slug (dossiq#1361); the
     * lookup stays register-scoped, so an id the register does not carry is
     * still refused.
     *
     * @param string            $identifier The schema identifier the caller gave.
     * @param array<int|string> $schemaIds  The ids of the register's schemas.
     *
     * @return Schema|null The schema, or null when the identifier names none of them.
     *
     * @spec exclude Refactoring: split out of schemaWithinRegister() for unit size, no behaviour change.
     */
    private function schemaAmongIds(string $identifier, array $schemaIds): ?Schema
    {
        $schema = $this->schemaMapper->findBySlugInIds(slug: $identifier, schemaIds: $schemaIds);
        if ($schema !== null || $this->isSchemaIdOrUuid(identifier: $identifier) === false) {
            return $schema;
        }

        return $this->schemaMapper->findInIds(id: $identifier, schemaIds: $schemaIds);
    }//end schemaAmongIds()

    /**
     * Whether a schema identifier is a numeric id or a UUID rather than a slug.
     *
     * @param string $identifier The identifier.
     *
     * @return bool
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function isSchemaIdOrUuid(string $identifier): bool
    {
        if (ctype_digit($identifier) === true) {
            return true;
        }

        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $identifier) === 1;
    }//end isSchemaIdOrUuid()

    /**
     * Count objects using clean query structure
     *
     * This method provides an optimized count interface that mirrors the searchObjects
     * functionality but returns only the count of matching objects. It uses the new
     * countSearchObjects method which is optimized for counting operations.
     *
     * @param array<string, mixed> $query         The search query array containing filters and options
     *                                            - @self: Metadata filters (register, schema, uuid,
     *                                            etc.) - Direct keys: Object field filters for JSON
     *                                            data - _includeDeleted: Include soft-deleted objects
     *                                            - _search: Full-text search term
     * @param bool                 $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool                 $_multitenancy Whether to apply multitenancy filtering (default: true)
     * @param ObjectSelection      $selection     The object ids and the uses filter the count is restricted to
     *
     * @psalm-param   array<string, mixed> $query
     * @phpstan-param array<string, mixed> $query
     *
     * @return int The number of objects matching the criteria
     *
     * @psalm-return   int
     * @phpstan-return int
     *
     * @throws \OCP\DB\Exception If a database error occurs
     *
     * @spec exclude Resolves org context then delegates to ObjectMapper::countSearchObjects(); count behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function countSearchObjects(
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true,
        ObjectSelection $selection=new ObjectSelection()
    ): int {
        return $this->search->queryHandler->countSearchObjects(
            query: $query,
            _rbac: $_rbac,
            _multitenancy: $_multitenancy,
            selection: $selection
        );
    }//end countSearchObjects()

    /**
     * Get facets for objects matching the given criteria
     *
     * This method provides comprehensive faceting capabilities for object data,
     * supporting both metadata facets (like register, schema, dates) and object
     * field facets (like status, category, priority). It uses the new facet
     * handlers for optimal performance and consistency.
     *
     * @param array $query The search query array containing filters and options
     *                     - @self: Metadata filters (register, schema, uuid, etc.)
     *                     - Direct keys: Object field filters for JSON data
     *                     - _search: Full-text search term
     *                     - _facets: Facet configuration (required)
     *
     * @psalm-param array<string, mixed> $query
     *
     * @phpstan-param array<string, mixed> $query
     *
     * @return array The facets for objects matching the criteria
     *
     * @throws \OCP\DB\Exception If a database error occurs
     *
     * @psalm-return array<string, mixed>
     *
     * @spec exclude One-line delegation to FacetHandler::getFacetsForObjects(); faceting owned by faceting-configuration.
     */
    #[\Override]
    public function getFacetsForObjects(array $query=[]): array
    {
        // **ARCHITECTURAL IMPROVEMENT**: Delegate to FacetHandler.
        // This provides clean separation of concerns and centralized faceting logic.
        return $this->search->facetHandler->getFacetsForObjects($query);
    }//end getFacetsForObjects()

    /**
     * Get facetable fields for discovery (ULTRA-OPTIMIZED)
     *
     * CRITICAL PERFORMANCE OPTIMIZATION**: This method now uses pre-computed facet
     * configurations stored directly in schema entities instead of runtime analysis.
     * This eliminates the ~15ms overhead for _facetable=true requests.
     *
     * Benefits:
     * - ~15ms eliminated per request (from ~15ms to <1ms)
     * - Consistent facet configurations across requests
     * - No runtime schema analysis overhead
     * - Cached and reusable facet definitions
     *
     * @param array $baseQuery  Base query filters to apply for context
     * @param int   $sampleSize Unused parameter, kept for backward compatibility
     *
     * @psalm-param array<string, mixed> $baseQuery
     * @psalm-param int $sampleSize
     *
     * @phpstan-param array<string, mixed> $baseQuery
     * @phpstan-param int $sampleSize
     *
     * @return array[] Comprehensive facetable field information from schemas
     *
     * @throws \Exception If facetable field discovery fails
     *
     * @psalm-return array{'@self': array, object_fields: array}
     *
     * @spec exclude One-line delegation to FacetHandler::getFacetableFields(); facetable-field discovery owned by faceting-configuration.
     */
    #[\Override]
    public function getFacetableFields(array $baseQuery=[], int $sampleSize=100): array
    {
        // **ARCHITECTURAL IMPROVEMENT**: Delegate to FacetHandler.
        return $this->search->facetHandler->getFacetableFields(baseQuery: $baseQuery, _sampleSize: $sampleSize);
    }//end getFacetableFields()

    /**
     * Search objects with pagination and comprehensive faceting support
     *
     * **SEARCH ENGINE**: This method searches the database (magic tables).
     *
     * **PERFORMANCE OPTIMIZATION**: This method intelligently determines which operations
     * are needed based on the query parameters and only executes the required operations.
     * For simple requests without faceting, it skips facet calculations entirely.
     *
     * This method provides a complete search interface with pagination, faceting,
     * and optional facetable field discovery. It supports all the features of the
     * searchObjects method while adding pagination and URL generation for navigation.
     *
     * **Performance Note**: For requests with facets + facetable discovery,
     * consider using `searchObjectsPaginatedAsync()` which runs operations concurrently.
     * For simple requests, this optimized version provides sub-500ms performance.
     *
     * ### Supported Query Parameters
     *
     * **Pagination:**
     * - `_limit`: Maximum results per page (default: 20)
     * - `_offset`: Number of results to skip
     * - `_page`: Page number (alternative to offset)
     *
     * **Search and Filtering:**
     * - `@self`: Metadata filters (register, schema, uuid, etc.)
     * - Direct keys: Object field filters for JSON data
     * - `_search`: Full-text search term
     * - `_includeDeleted`: Include soft-deleted objects
     * - `_ids`: Array of IDs/UUIDs to filter by
     *
     * **Faceting:**
     * - `_facets`: Facet configuration for aggregations (~10ms performance impact)
     * - `_facetable`: Include facetable field discovery (~15ms performance impact)
     *
     * **Rendering:**
     * - `_extend`: Properties to extend
     * - `_fields`: Fields to include
     * - `_filter/_unset`: Fields to exclude
     *
     * ### Facet Types
     *
     * - **terms**: Categorical data with enumerated values and counts
     * - **date_histogram**: Time-based data with configurable intervals (day, week, month, year)
     * - **range**: Numeric data with custom range buckets
     *
     * ### Disjunctive Faceting
     *
     * Facets use disjunctive logic, meaning each facet shows counts as if its own
     * filter were not applied. This prevents facet options from disappearing when
     * selected, providing a better user experience.
     *
     * ### Performance Impact
     *
     * - Simple queries (no facets): Target <500ms response time
     * - With `_facets`: Adds ~10ms to response time
     * - With `_facetable=true`: Adds ~15ms to response time
     * - Combined: Adds ~25ms total
     *
     * Use faceting and discovery strategically for optimal performance.
     *
     * @param array       $query         The search query array containing filters and options
     *                                   - @self: Metadata filters (register, schema, uuid,
     *                                   etc.) - Direct keys: Object field filters for JSON
     *                                   data - _limit: Maximum results to return - _offset:
     *                                   Results to skip (pagination) - _page: Page number
     *                                   (alternative to offset) - _order: Sorting criteria -
     *                                   _search: Full-text search term - _includeDeleted:
     *                                   Include soft-deleted objects - _ids: Array of IDs/UUIDs to
     *                                   filter by - _facets: Facet configuration for
     *                                   aggregations - _facetable: Include facetable field
     *                                   discovery (true/false) - _extend: Properties to
     *                                   extend - _fields: Fields to include - _filter/_unset:
     *                                   Fields to exclude - _queries: Specific fields for
     *                                   legacy facets - _content_search: opt-in bool
     *                                   (default false) to widen `_search` matches to
     *                                   attached-file/object chunk body text via
     *                                   `ChunkMapper::searchByKeyword()`; absent/false is
     *                                   byte-identical to pre-change behaviour (see
     *                                   openspec/specs/zoeken-filteren/spec.md)
     * @param bool          $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool          $_multitenancy Whether to apply multitenancy filtering (default: true)
     * @param SearchOptions $options       The id and uses selection, the view ids whose filters
     *                                     apply (refused when `viewScopeRequired` is set and no view
     *                                     narrows the query) and the deleted flag echoed as
     *                                     `@self.deleted`
     *
     * @psalm-param   array<string, mixed> $query
     * @phpstan-param array<string, mixed> $query
     *
     * @return array<string, mixed> Array containing:
     *                              - results: Array of rendered ObjectEntity objects
     *                              - total: Total number of matching objects
     *                              - page: Current page number
     *                              - pages: Total number of pages
     *                              - limit: Items per page
     *                              - offset: Current offset
     *                              - facets: Comprehensive facet data with counts and metadata (if _facets provided)
     *                              - facetable: Facetable field discovery (if _facetable=true)
     *                              - next: URL for next page (if available)
     *                              - prev: URL for previous page (if available)
     *
     * @psalm-return   array<string, mixed>
     * @phpstan-return array<string, mixed>
     *
     * @throws \OCP\DB\Exception If a database error occurs
     * @throws \Exception If the search fails and cannot be recovered
     *
     * @spec exclude Facade routing the unified paginated/faceted search to the query + facet handlers;
     *   behavior owned by zoeken-filteren / faceting-configuration.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SearchSnippetAttacher is a stateless helper over its arguments; there is nothing to inject.
     */
    #[\Override]
    public function searchObjectsPaginated(
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true,
        SearchOptions $options=new SearchOptions()
    ): array {
        // Object-source delegation: a schema served from an external source
        // (x-openregister-object-source) lists live from its provider, never the
        // search index or magic table. Returns the standard paginated shape.
        return $this->paginateObjectSource(query: $query, _rbac: $_rbac)
            ?? $this->searchPaginatedScoped(query: $query, rbac: $_rbac, multitenancy: $_multitenancy, options: $options);
    }//end searchObjectsPaginated()

    /**
     * Scope a paginated search, run it on the database and record it in the search trail.
     *
     * @param array<string, mixed> $query        The search query, before scoping.
     * @param bool                 $rbac         Whether RBAC applies.
     * @param bool                 $multitenancy Whether multitenancy applies.
     * @param SearchOptions        $options      The search options.
     *
     * @return array<string, mixed> The paginated result.
     *
     * @throws \OCP\DB\Exception If a database error occurs
     *
     * @spec exclude Refactoring: split out of searchObjectsPaginated() for unit size, no behaviour change.
     */
    private function searchPaginatedScoped(array $query, bool $rbac, bool $multitenancy, SearchOptions $options): array
    {
        // Capture the start time so the search trail can record the real
        // response time regardless of which backend (index/database) runs.
        $searchStartTime = microtime(true);

        $query  = $this->scopeSearchQuery(query: $query, options: $options);
        $result = $this->attachSearchSnippets(
            result: $this->extendSearchResult(
                result: $this->databaseSearchResult(query: $query, rbac: $rbac, multitenancy: $multitenancy, options: $options),
                query: $query
            ),
            query: $query
        );

        $this->recordSearch(search: [$query, $result], startTime: $searchStartTime);

        return $result;
    }//end searchPaginatedScoped()

    /**
     * Run a scoped paginated search on the database and stamp how it ran.
     *
     * @param array<string, mixed> $query        The scoped query.
     * @param bool                 $rbac         Whether RBAC applies.
     * @param bool                 $multitenancy Whether multitenancy applies.
     * @param SearchOptions        $options      The search options.
     *
     * @return array<string, mixed> The backend's result with its `@self` block filled in.
     *
     * @throws \OCP\DB\Exception If a database error occurs
     *
     * @spec exclude Refactoring: split out of searchObjectsPaginated() for unit size, no behaviour change.
     */
    private function databaseSearchResult(array $query, bool $rbac, bool $multitenancy, SearchOptions $options): array
    {
        $result = $this->search->queryHandler->searchObjectsPaginatedDatabase(
            query: $query,
            _rbac: $rbac,
            _multitenancy: $this->searchMultitenancy(multitenancy: $multitenancy),
            selection: $options->selection
        );

        return $this->describeSearchResult(
            result: $result,
            query: $query,
            flags: ['rbac' => $rbac, 'multi' => $multitenancy, 'deleted' => $options->deleted]
        );
    }//end databaseSearchResult()

    /**
     * Stamp a paginated search result's `@self` block with how the search ran.
     *
     * Keeps the source the backend reported (e.g. magic_mapper for a
     * multi-schema search) and defaults it to database only when absent.
     *
     * @param array<string, mixed> $result The backend's paginated result.
     * @param array<string, mixed> $query  The scoped query that ran.
     * @param array{rbac: bool, multi: bool, deleted: bool} $flags The RBAC, multitenancy and deleted switches.
     *
     * @return array<string, mixed> The result with its `@self` block filled in.
     */
    private function describeSearchResult(array $result, array $query, array $flags): array
    {
        $result['@self']['source']  = $result['@self']['source'] ?? 'database';
        $result['@self']['query']   = $query;
        $result['@self']['rbac']    = $flags['rbac'];
        $result['@self']['multi']   = $flags['multi'];
        $result['@self']['deleted'] = $flags['deleted'];

        return $result;
    }//end describeSearchResult()

    /**
     * Add `@self.snippet` to each row when the query asks `_snippet=true`
     * (search-dutch-language-quality REQ-SDL-002); otherwise the result is returned untouched.
     *
     * @param array<string, mixed> $result The paginated search result.
     * @param array<string, mixed> $query  The scoped search query.
     *
     * @return array<string, mixed>
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SearchSnippetAttacher::asked() reads the query only.
     */
    private function attachSearchSnippets(array $result, array $query): array
    {
        if (SearchSnippetAttacher::asked(query: $query) === false) {
            return $result;
        }

        return (new SearchSnippetAttacher(
            schemas: $this->schemaMapper,
            snippets: $this->snippetBuilder(),
            content: $this->contentSnippetFinder()
        ))->attach(result: $result, query: $query);
    }//end attachSearchSnippets()

    /**
     * Record a finished search: its search trail (with the real response time) and the
     * processing log of the objects it read.
     *
     * @param array{0: array<string, mixed>, 1: array<string, mixed>} $search    The scoped search query and the paginated search result.
     * @param float                                                    $startTime When the search started (microtime).
     *
     * @return void
     */
    private function recordSearch(array $search, float $startTime): void
    {
        [$query, $result] = $search;
        (new SearchTrailRecorder(
            searchQueryHandler: $this->search->searchQueryHandler,
            logger: $this->logger
        ))->startedAt(startTime: $startTime)->record(query: $query, result: $result);
        $this->logProcessingReadList(objects: ($result['results'] ?? []), query: $query);
    }//end recordSearch()

    /**
     * The finder that quotes a content hit from a clean, published anonymised copy; null when it cannot be built.
     *
     * Null means content hits get no snippet (fail closed), property hits are unaffected.
     *
     * @return ContentSnippetFinder|null The finder, or null.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
     */
    private function contentSnippetFinder(): ?ContentSnippetFinder
    {
        try {
            $finder = $this->container->get(ContentSnippetFinder::class);
        } catch (\Throwable $e) {
            $this->logSnippetsUnavailable(error: $e);
            return null;
        }

        if ($finder instanceof ContentSnippetFinder) {
            return $finder;
        }

        return null;
    }//end contentSnippetFinder()

    /**
     * Log at debug level that content snippets are off because their finder could not be built.
     *
     * @param \Throwable $error Why the container could not build the finder.
     *
     * @return void
     *
     * @spec exclude Refactoring: split out of contentSnippetFinder() for unit size, no behaviour change.
     */
    private function logSnippetsUnavailable(\Throwable $error): void
    {
        $this->logger->debug(
            message: '[ObjectService] Content snippets unavailable',
            context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
        );
    }//end logSnippetsUnavailable()

    /**
     * The passage builder, with PostgreSQL's stemmed marking when the container provides it.
     *
     * @return SnippetBuilder The builder; a substring-only one when the container has none.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
     */
    private function snippetBuilder(): SnippetBuilder
    {
        try {
            $builder = $this->container->get(SnippetBuilder::class);
        } catch (\Throwable $e) {
            $builder = null;
        }

        if ($builder instanceof SnippetBuilder) {
            return $builder;
        }

        return new SnippetBuilder();
    }//end snippetBuilder()

    /**
     * Scope a paginated search query to the service context, apply views and drop `_source`.
     *
     * @param array<string, mixed> $query   The search query.
     * @param SearchOptions        $options The view ids whose filters apply, and whether they must.
     *
     * @return array<string, mixed> The query the database search runs with.
     *
     * @throws \Exception When `viewScopeRequired` is set and no view can scope the query.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function scopeSearchQuery(array $query, SearchOptions $options): array
    {
        $query = $this->scopeQueryToContext(query: $query);

        if (empty($options->views) === false) {
            $query = $this->search->searchQueryHandler->applyViewsToQuery(
                query: $query,
                viewIds: $options->views,
                _viewScopeRequired: $options->viewScopeRequired
            );
        } else if ($options->viewScopeRequired === true) {
            throw new Exception('Refusing a view-scoped search without a view to scope it by.');
        }

        // Strip deprecated _source parameter (silently ignore for backward compatibility).
        unset($query['_source']);

        return $query;
    }//end scopeSearchQuery()

    /**
     * Add the current register and schema to a query that does not name its own.
     *
     * Array keys are checked with array_key_exists, so an explicit null disables the
     * default. A cross-schema search never gets the current register, because each
     * schema resolves to its own owning register downstream.
     *
     * @param array<string, mixed> $query The search query.
     *
     * @return array<string, mixed> The query with `_register` and `_schema` defaults.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function scopeQueryToContext(array $query): array
    {
        if ($this->mayScopeToRegister(query: $query) === true) {
            $query['_register'] = $this->currentRegister->getId();
        }

        if ($this->mayScopeToSchema(query: $query) === true) {
            $query['_schema'] = $this->currentSchema->getId();
        }

        return $query;
    }//end scopeQueryToContext()

    /**
     * Whether a search takes the context's register: one is set and the query names none.
     *
     * @param array $query The search query.
     *
     * @return bool True when the register applies.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function mayScopeToRegister(array $query): bool
    {
        return $this->currentRegister !== null
            && array_key_exists('_register', $query) === false
            && $this->isMultiSchemaSearch(query: $query) === false;
    }//end mayScopeToRegister()

    /**
     * Whether a search takes the context's schema: one is set and the query names none.
     *
     * @param array $query The search query.
     *
     * @return bool True when the schema applies.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function mayScopeToSchema(array $query): bool
    {
        return $this->currentSchema !== null
            && array_key_exists('_schema', $query) === false
            && array_key_exists('_schemas', $query) === false;
    }//end mayScopeToSchema()

    /**
     * Whether a query searches many schemas: a non-empty `@self.schema` array, `_schemas` or `@self.schemas`.
     *
     * @param array<string, mixed> $query The search query.
     *
     * @return bool True for a cross-schema search.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function isMultiSchemaSearch(array $query): bool
    {
        $selfSchema = ($query['@self']['schema'] ?? null);

        return (is_array($selfSchema) === true && count($selfSchema) > 0)
            || array_key_exists('_schemas', $query) === true
            || (isset($query['@self']['schemas']) === true);
    }//end isMultiSchemaSearch()

    /**
     * The multitenancy flag a paginated search runs with.
     *
     * A current schema whose read rule lists `public` is visible to every
     * organisation for an anonymous caller and an admin, so multitenancy is
     * switched off for them. A signed-in caller keeps it and reads other
     * organisations only through rules marked `crossOrganisation: true`.
     *
     * @param bool $multitenancy The caller's multitenancy flag.
     *
     * @return bool The effective flag.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    private function searchMultitenancy(bool $multitenancy): bool
    {
        if ($multitenancy === false || $this->currentSchema === null) {
            return $multitenancy;
        }

        $schemaAuth = $this->currentSchema->getAuthorization();
        $readGroups = $schemaAuth['read'] ?? [];

        if (in_array('public', $readGroups, true) === false) {
            return true;
        }

        return $this->objectMapper->publicReadLiftsOrganisationFilter(schema: $this->currentSchema) === false;
    }//end searchMultitenancy()

    /**
     * Add the `_extend` objects and the `_names` map to a paginated search result.
     *
     * @param array<string, mixed> $result The search result.
     * @param array<string, mixed> $query  The query the search ran with.
     *
     * @return array<string, mixed> The result with its extensions.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function extendSearchResult(array $result, array $query): array
    {
        // Normalize _extend to array (handles comma-separated string from URL).
        $extend = $query['_extend'] ?? [];
        if (is_string($extend) === true) {
            $extend = array_filter(array_map('trim', explode(',', $extend)));
        }

        if (empty($extend) === false) {
            $result['@self']['objects'] = $this->getExtendedObjects();
        }

        if (is_array($extend) === true && in_array('_names', $extend, true) === true) {
            $result = $this->attachResultNames(result: $result);
        }

        return $result;
    }//end extendSearchResult()

    /**
     * Add the UUID-to-name map of a search result's related objects as `@self.names`.
     *
     * A failed lookup leaves an empty map and records the message in `@self.names_error`.
     *
     * @param array<string, mixed> $result The search result.
     *
     * @return array<string, mixed> The result with `@self.names`.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function attachResultNames(array $result): array
    {
        $resultsToProcess = $result['results'] ?? [];

        $result['@self']['names'] = [];
        if (is_array($resultsToProcess) === false || empty($resultsToProcess) === true) {
            return $result;
        }

        try {
            $collector = new ResultNameCollector(cacheHandler: $this->storage->cacheHandler);
            $result['@self']['names'] = $collector->namesFor(results: $resultsToProcess);
        } catch (\Throwable $e) {
            return $this->withNamesError(result: $result, error: $e);
        }

        return $result;
    }//end attachResultNames()

    /**
     * Log a failed `_names` lookup and record it on the result: an empty map in
     * `@self.names` and the message in `@self.names_error`.
     *
     * @param array<string, mixed> $result The search result.
     * @param \Throwable           $error  The failure.
     *
     * @return array<string, mixed> The result with the empty map and the error.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function withNamesError(array $result, \Throwable $error): array
    {
        $errFile = $error->getFile();
        $errLine = $error->getLine();
        $this->logger->error(
            message: '[ObjectService] _names extension failed: '.$error->getMessage()." at {$errFile}:{$errLine}",
            context: ['file' => __FILE__, 'line' => __LINE__]
        );
        $result['@self']['names']       = [];
        $result['@self']['names_error'] = $error->getMessage();

        return $result;
    }//end withNamesError()

    /**
     * Build a paginated result from the current schema's object-source provider,
     * or null when the current schema is not served from an external source.
     *
     * Mirrors the `{ results, total, '@self' }` shape that the index/database
     * search backends return, so the controller renders virtual objects exactly
     * like native ones. When the schema declares a source whose provider is
     * missing/disabled, returns an empty paginated result (never the DB).
     *
     * @param array $query The search query (filters/limit/offset).
     * @param bool  $_rbac Whether to enforce RBAC checks.
     *
     * @return array|null The paginated result, or null when not source-backed.
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the acting user lacks read access to the schema.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md
     */
    private function paginateObjectSource(array $query, bool $_rbac=true): ?array
    {
        $schema = $this->currentSchema;
        if ($schema === null) {
            return null;
        }

        if ($schema->getObjectSource() === null) {
            return null;
        }

        $page = $this->readPermittedObjectSourcePage(query: $query, _rbac: $_rbac);

        return $page;
    }//end paginateObjectSource()

    /**
     * Read one page of the current source-backed schema through its provider,
     * after the schema-level read authorization check.
     *
     * Read-access parity (no enumeration oracle): the check runs BEFORE the
     * provider, and therefore the external database, is consulted. A denied
     * user receives the same NotAuthorizedException a native schema raises,
     * whether or not any matching external rows exist.
     *
     * @param array $query The search query (filters/limit/offset).
     * @param bool  $_rbac Whether to enforce RBAC checks.
     *
     * @return array The paginated result.
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the acting user lacks read access to the schema.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md
     */
    private function readPermittedObjectSourcePage(array $query, bool $_rbac): array
    {
        $schema = $this->currentSchema;
        $this->permissionHandler->checkPermission(schema: $schema, action: 'read', _rbac: $_rbac);

        $page = $this->readObjectSourcePage(schema: $schema, query: $query);

        // An explicit `_extend` is honoured on a sourced list as on a native one:
        // the rows go through the same render pass, which resolves a `$ref` to
        // another sourced schema through that schema's provider. Without it the
        // list answered the raw keys while a single read answered the objects.
        $extend = ($query['_extend'] ?? []);
        if (empty($extend) === false) {
            $selection       = RenderSelection::fromQuery(query: [], extend: $extend);
            $page['results'] = $this->read->renderHandler->renderRows(entities: $page['results'], selection: $selection, _rbac: $_rbac);
        }

        return $page;
    }//end readPermittedObjectSourcePage()

    /**
     * Read one page of a source-backed schema through its object-source provider.
     *
     * @param Schema $schema The source-backed schema.
     * @param array  $query  The search query (filters/limit/offset).
     *
     * @return array The paginated result.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md
     */
    private function readObjectSourcePage(Schema $schema, array $query): array
    {
        $source = $schema->getObjectSource();
        $read   = new ObjectSourceRead(
            schema: $schema,
            query: (new ObjectSourceQuery())->forProvider(query: $query),
            config: ($source['config'] ?? []),
            provider: $this->storage->objectSourceRegistry->get($source['provider'])
        );

        return (new ObjectSourcePageReader(logger: $this->logger))->read(read: $read, register: $this->currentRegister);
    }//end readObjectSourcePage()

    /**
     * Original database search logic - extracted to avoid code duplication.
     *
     * @param array<string, mixed> $query     The search query array
     * @param bool                 $_rbac      Whether to apply RBAC checks (default: true)
     * @param bool                 $_multitenancy     Whether to apply multitenancy filtering (default: true)
     * @param bool                 $deleted   Whether to include deleted objects (default: false)
     * @param array|null           $ids       Optional array of object IDs to filter by
     * @param string|null          $uses      Optional uses parameter for filtering
     *
     * @return array<string, mixed> Search results with pagination
     */

    // From this point on only deprecated functions for backwards compatibility with OpenConnector.
    // To remove after OpenConnector refactor.

    /**
     * Returns the current schema
     *
     * @deprecated
     *
     * @return int The current schema
     *
     * @spec exclude Deprecated context getter returning the current schema id; no business rule.
     */
    #[\Override]
    public function getSchema(): int
    {
        if ($this->currentSchema === null) {
            throw new RuntimeException('Schema not set in ObjectService.');
        }

        return $this->currentSchema->getId();
    }//end getSchema()

    /**
     * Returns the current register
     *
     * @deprecated
     *
     * @return int
     *
     * @spec exclude Deprecated context getter returning the current register id; no business rule.
     */
    #[\Override]
    public function getRegister(): int
    {
        if ($this->currentRegister === null) {
            throw new RuntimeException('Register not set in ObjectService.');
        }

        return $this->currentRegister->getId();
    }//end getRegister()

    /**
     * Returns all registers with their schemas expanded.
     *
     * @return array List of registers, each with a 'schemas' array of schema objects.
     *
     * @spec exclude Read-only lister returning registers with their schemas inlined; no business rule.
     */
    #[\Override]
    public function getRegisters(): array
    {
        $result = [];

        foreach ($this->registerMapper->findAll(_multitenancy: false) as $register) {
            $registerArr            = $register->jsonSerialize();
            $registerArr['schemas'] = $this->serializedSchemasOf(register: $register);
            $result[] = $registerArr;
        }

        return $result;
    }//end getRegisters()

    /**
     * Serialize the schemas of a register, skipping ids that no longer resolve.
     *
     * @param Register $register The register.
     *
     * @return array<int, array<string, mixed>> The serialized schemas.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function serializedSchemasOf(Register $register): array
    {
        $schemas = [];

        foreach ($register->getSchemas() as $schemaId) {
            $serialized = $this->serializedSchemaOrNull(schemaId: $schemaId);
            if ($serialized !== null) {
                $schemas[] = $serialized;
            }
        }

        return $schemas;
    }//end serializedSchemasOf()

    /**
     * One register schema serialised, or null (logged) when it cannot be loaded.
     *
     * @param int|string $schemaId The schema id the register lists.
     *
     * @return array<string, mixed>|null The serialised schema, or null to skip it.
     *
     * @spec exclude Refactoring: split out of serializedSchemasOf() for unit size, no behaviour change.
     */
    private function serializedSchemaOrNull(int|string $schemaId): ?array
    {
        try {
            return $this->schemaMapper->find(id: (int) $schemaId, _multitenancy: false)->jsonSerialize();
        } catch (\Exception $e) {
            // Skip schemas that cannot be found.
            $this->logger->debug(
                message: '[ObjectService] Skipping a register schema that cannot be loaded',
                context: ['schemaId' => $schemaId, 'exception' => $e->getMessage()]
            );
            return null;
        }
    }//end serializedSchemaOrNull()

    /**
     * Renders the rendered object.
     *
     * A top-level render: depth 0, nothing preloaded.
     *
     * @param ObjectEntity         $entity        The entity to be rendered
     * @param RenderSelection|null $selection     The extend, filter, fields and unset lists; null renders the plain object
     * @param bool                 $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool                 $_multitenancy Whether to apply multitenancy filtering (default: true)
     * @param ObjectAccess|null    $access        Which access checks apply; when given it is used instead of the two flags
     *
     * @return array Rendered entity data
     *
     * @spec exclude Facade delegating object rendering to the render handler;
     *   render contract owned by files-render-extension / schema-driven-read-coercion.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) RenderRequest is a stateless helper over its arguments; there is nothing to inject.
     */
    #[\Override]
    public function renderEntity(
        ObjectEntity $entity,
        ?RenderSelection $selection=null,
        bool $_rbac=true,
        bool $_multitenancy=true,
        ?ObjectAccess $access=null
    ): array {
        $access    ??= ObjectAccess::fromFlags(rbac: $_rbac, multitenancy: $_multitenancy);
        $selection ??= new RenderSelection(extend: [], filter: [], fields: [], unset: []);
        return $this->read->renderHandler->render(
            entity: $entity,
            request: RenderRequest::page(selection: $selection),
            _rbac: $access->checksRbac(),
            _multitenancy: $access->scopesTenancy()
        )->jsonSerialize();
    }//end renderEntity()

    /**
     * Get the objects cache containing all extended/related objects indexed by UUID.
     *
     * This method returns all objects that were loaded during rendering (via _extend).
     * Objects are indexed by their UUID for easy lookup by the frontend.
     * Should be called after renderEntity() to get the extended objects.
     *
     * @return array<string, array> Objects indexed by UUID
     */
    #[\Override]
    public function getExtendedObjects(): array
    {
        return $this->read->renderHandler->getObjectsCache();
    }//end getExtendedObjects()

    /**
     * Get sub-objects created during the last save operation.
     *
     * Returns an array of sub-objects indexed by their UUID, suitable for
     * inclusion in the parent object's @self.objects property.
     *
     * @return array<string, array> Sub-objects indexed by UUID
     */
    public function getCreatedSubObjects(): array
    {
        return $this->saveHandler->getCreatedSubObjects();
    }//end getCreatedSubObjects()

    /**
     * Get the CacheHandler instance for name resolution.
     *
     * Used by controllers to resolve UUID-to-name mappings for _names extension.
     *
     * @return CacheHandlerInterface The cache handler instance.
     */
    #[\Override]
    public function getCacheHandler(): CacheHandlerInterface
    {
        return $this->storage->cacheHandler;
    }//end getCacheHandler()

    /**
     * Get the delete handler.
     *
     * @return DeleteObject The delete handler.
     */
    #[\Override]
    public function getDeleteHandler(): DeleteObject
    {
        return $this->removal->deleteHandler;
    }//end getDeleteHandler()

    /**
     * A deletion analysis without the objects the signed-in caller cannot read.
     *
     * @param DeletionAnalysis $analysis The analysis of the unscoped integrity walk.
     *
     * @return DeletionAnalysis The analysis with unreadable objects counted per schema.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    #[\Override]
    public function readableDeletionAnalysis(DeletionAnalysis $analysis): DeletionAnalysis
    {
        return (new ReadableDeletionAnalysis(mapper: $this->objectMapper))->analysisFor(analysis: $analysis);
    }//end readableDeletionAnalysis()

    /**
     * Get the permission handler.
     *
     * Used by controllers that report on a decision rather than make one: the
     * actions a reader may take on the record they just read, and the rules
     * behind them. The verdict itself stays inside this service.
     *
     * @return PermissionHandlerInterface The permission handler.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function getPermissionHandler(): PermissionHandlerInterface
    {
        return $this->permissionHandler;
    }//end getPermissionHandler()

    /**
     * Check if a string is in UUID format.
     *
     * @param string $value The value to check.
     *
     * @return bool True if the value matches UUID format.
     */
    private function isUuidFormat(string $value): bool
    {
        return UuidFormat::isCanonical(value: $value);
    }//end isUuidFormat()

    /**
     * Clear the created sub-objects cache.
     *
     * Should be called before processing a new parent object.
     *
     * @return void
     *
     * @spec exclude One-line delegation to SaveObject::clearCreatedSubObjects(); cache-reset plumbing.
     */
    #[\Override]
    public function clearCreatedSubObjects(): void
    {
        $this->saveHandler->clearCreatedSubObjects();
    }//end clearCreatedSubObjects()

    /**
     * Handle validation exceptions
     *
     * @param ValidationException|CustomValidationException $exception The exception to handle
     *
     * @return \OCP\AppFramework\Http\JSONResponse JSON error response
     *
     * @deprecated
     *
     * @spec exclude Deprecated one-line delegation to ValidateObject::handleValidationException(); error-shaping plumbing.
     */
    #[\Override]
    public function handleValidationException(
        ValidationException|CustomValidationException $exception
    ): \OCP\AppFramework\Http\JSONResponse {
        return $this->validateHandler->handleValidationException($exception);
    }//end handleValidationException()

    /**
     * Lock an object
     *
     * Locks an object to prevent concurrent modifications.
     *
     * @param PublishedLockRequest $request The object, process, duration, flow run step and advisory flag of
     *                                      the lock. A run-scoped lock refuses every other caller including
     *                                      the run's own runAs user.
     *
     * @return array Lock information
     *
     * @throws \Exception If lock operation fails
     *
     * @spec exclude One-line delegation to lock handler; lock behavior owned by object-lifecycle.
     */
    #[\Override]
    public function lockObject(PublishedLockRequest $request): array
    {
        return $this->lockHandler->lock(request: $request);
    }//end lockObject()

    /**
     * Claim a lock for an explicit owner, atomically, without a session.
     *
     * For background jobs and workers that have no signed-in user. Succeeds
     * when the object is unlocked, its lock expired, or the same owner (and
     * run) already holds it; of two racing claimers only one gets true. No
     * RBAC check runs, as there is no user to check: locks taken for a person
     * keep going through lockObject().
     *
     * @param LockRequest $request The object, process, duration and flow run step of the lock.
     * @param string      $ownerId The owner the lock is taken for.
     *
     * @return bool True when the caller now holds the lock; false when another holder has it.
     *
     * @throws \InvalidArgumentException When the owner id is empty.
     *
     * @spec exclude One-line delegation to lock handler; lock behavior owned by object-lifecycle.
     */
    public function claimObject(LockRequest $request, string $ownerId): bool
    {
        return $this->lockHandler->claim(request: $request, ownerId: $ownerId);
    }//end claimObject()

    /**
     * Unlock an object
     *
     * Removes the lock from an object, allowing other processes to modify it.
     *
     * @param PublishedUnlockRequest $request The object, the advisory flag and the flow run releasing a
     *                                        run-scoped lock. A request with `break` set is refused;
     *                                        breakObjectLock() breaks a lock.
     *
     * @return bool True if unlocked successfully
     *
     * @throws \InvalidArgumentException When the request asks to break the lock
     * @throws \Exception If unlock operation fails
     *
     * @spec exclude One-line delegation to lock handler; unlock behavior owned by object-lifecycle.
     */
    #[\Override]
    public function unlockObject(PublishedUnlockRequest $request): bool
    {
        if ($request->break === true) {
            throw new InvalidArgumentException('unlockObject() does not break locks; use breakObjectLock().');
        }

        return $this->lockHandler->unlock(request: $request);
    }//end unlockObject()

    /**
     * Break a lock as an administrator, recording the displacement.
     *
     * @param string $identifier The object whose lock is to be broken
     *
     * @return bool True when a lock was broken
     *
     * @throws \Exception If the caller is not an administrator
     *
     * @spec exclude One-line delegation to lock handler; break behavior owned by the lock handler.
     */
    #[\Override]
    public function breakObjectLock(string $identifier): bool
    {
        return $this->lockHandler->breakLock(identifier: $identifier);
    }//end breakObjectLock()

    /**
     * Bulk Save Operations Orchestrator (HIGH-PERFORMANCE BULK PROCESSING)
     *
     * ARCHITECTURAL ROLE:
     * This is the primary bulk operations orchestrator that coordinates high-performance bulk saving
     * of multiple objects. It implements advanced performance optimizations including schema analysis
     * caching, memory optimization, single-pass processing, and batch database operations.
     *
     * PERFORMANCE OPTIMIZATIONS IMPLEMENTED:
     * 1. ✅ Eliminate redundant object fetch after save - reconstructed from existing data
     * 2. ✅ Consolidate schema cache - single persistent cache across operations
     * 3. ✅ Batch writeBack operations - bulk UPDATEs instead of individual calls
     * 4. ✅ Single-pass inverse relations - combined scanning and applying
     * 5. ✅ Optimize object transformation - in-place operations, minimal copying
     * 6. ✅ Comprehensive schema analysis - single pass for all requirements
     * 7. ✅ Memory optimization - pass-by-reference, selective updates
     *
     * RESPONSIBILITY SEPARATION:
     * - ObjectService.saveObjects() = Bulk orchestration, performance optimization, chunking
     * - SaveObject methods = Individual object complexities (cascading, writeBack)
     * - MagicMapper.saveObjects() = Actual database bulk operations
     *
     * WORKFLOW:
     * 1. Comprehensive schema analysis and caching
     * 2. Memory-optimized object preparation with relation processing
     * 3. Optional validation with minimal copying
     * 4. In-place format transformation
     * 5. Batch database operations
     * 6. Optimized inverse relation processing
     * 7. Bulk writeBack operations
     *
     * FOR INDIVIDUAL OBJECTS: Use saveObject() method for full feature set
     *
     * PERFORMANCE GAINS:
     * - Database calls: ~60-70% reduction
     * - Memory usage: ~40% reduction
     * - Time complexity: O(N*M*P) → O(N*M)
     * - Processing speed: 2-3x faster for large datasets
     *
     * Update semantics: a row whose uuid names a stored object updates it with
     * the properties the row carries (an explicit null clears one) and keeps
     * every property the row omits, whatever else is in the batch (the result
     * says `updateMode: "merge"`). saveObject() replaces instead and
     * patchObject() merges. Properties the schema does not declare are not
     * stored; the result lists them per uuid under `droppedProperties`.
     *
     * @param array                    $objects       Array of objects in serialized format
     * @param PublishedBulkSaveOptions $options       The register and schema for rows that name none (optional
     *                                                filters for validation), whether to validate objects
     *                                                against schema definitions, whether to dispatch object
     *                                                lifecycle events, and whether to write audit trail rows
     *                                                (bulk mirror of `silent`)
     * @param bool                     $_rbac         Whether to apply RBAC filtering
     * @param bool                     $_multitenancy Whether to apply multi-organization filtering
     *
     * @throws \InvalidArgumentException If required fields are missing from any object
     * @throws \OCP\DB\Exception If a database error occurs during bulk operations
     *
     * @psalm-param   array<int, array<string, mixed>> $objects
     * @phpstan-param array<int, array<string, mixed>> $objects
     *
     * @return array Comprehensive bulk operation results with statistics and categorized objects
     *
     * @phpstan-return array<string, mixed>
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function saveObjects(
        array $objects,
        PublishedBulkSaveOptions $options=new BulkSaveOptions(),
        bool $_rbac=true,
        bool $_multitenancy=true
    ): array {
        // A BULK SAVE SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER.
        // Same contract as saveObject(); see restoreScopeContext().
        $write = fn (BulkSaveOptions $handlerOptions): array => $this->saveObjectsHandler->saveObjects(
            objects: $objects,
            options: $handlerOptions,
            _rbac: $_rbac,
            _multitenancy: $_multitenancy
        );

        return $this->preservingScope(
            operation: fn (): array => $this->saveBulkWithinScope(options: $options, write: $write)
        );
    }//end saveObjects()

    /**
     * Runs one bulk save inside the context saveObjects() keeps.
     *
     * The write is the SaveObjects handler call with the call's objects and access flags
     * bound; it receives the handler options built on the register and schema
     * openBulkSave() set, so the order of scoping, writing and invalidating stays here.
     *
     * @param PublishedBulkSaveOptions $options The register, schema, validation, events and audit choices of the call.
     * @param \Closure                 $write   The handler write, given the handler's options.
     *
     * @phpstan-param \Closure(BulkSaveOptions): array<string, mixed> $write
     * @psalm-param   \Closure(BulkSaveOptions): array<string, mixed> $write
     *
     * @return array The bulk result of the SaveObjects handler.
     *
     * @spec exclude Private step of saveObjects(); write behaviour owned by the SaveObjects handler.
     */
    private function saveBulkWithinScope(PublishedBulkSaveOptions $options, \Closure $write): array
    {
        $this->openBulkSave(register: $options->defaults->register, schema: $options->defaults->schema);

        $bulkResult = $write($this->bulkSaveOptions(options: $options));

        $this->invalidateAfterBulkSave(bulkResult: $bulkResult);
        return $bulkResult;
    }//end saveBulkWithinScope()

    /**
     * The handler's options for one bulk save, on the register and schema openBulkSave() set.
     *
     * @param PublishedBulkSaveOptions $options The register, schema, validation, events and audit choices of the call.
     *
     * @return BulkSaveOptions The options the SaveObjects handler takes.
     *
     * @spec exclude Private step of saveObjects(); write behaviour owned by the SaveObjects handler.
     */
    private function bulkSaveOptions(PublishedBulkSaveOptions $options): BulkSaveOptions
    {
        return new BulkSaveOptions(
            defaults: new BulkBatchDefaults(register: $this->currentRegister, schema: $this->currentSchema),
            validation: $options->validation,
            events: $options->events,
            audit: $options->audit
        );
    }//end bulkSaveOptions()

    /**
     * Sets the context of one bulk save.
     *
     * The folder-access revalidation cache is bound to this bulk-save call (see saveObject)
     * so mid-request folder mutations are re-validated.
     *
     * @param Register|string|int|null $register The register, when the call names one.
     * @param Schema|string|int|null   $schema   The schema, when the call names one.
     *
     * @return void
     *
     * @spec exclude Private step of saveObjects(); write behaviour owned by the SaveObjects handler.
     */
    private function openBulkSave(Register | string | int | null $register, Schema | string | int | null $schema): void
    {
        $this->discardPendingSchemaRef();
        $this->storage->fileService->resetFolderAccessRevalidationCache();
        $this->applyScope(register: $register, schema: $schema);
    }//end openBulkSave()

    /**
     * Drops the caches a bulk save touched.
     *
     * @param array $bulkResult The bulk result of the SaveObjects handler.
     *
     * @phpstan-param array<string, mixed> $bulkResult
     * @psalm-param   array<string, mixed> $bulkResult
     *
     * @return void
     *
     * @spec exclude Private step of saveObjects(); invalidation owned by BulkCacheInvalidator.
     */
    private function invalidateAfterBulkSave(array $bulkResult): void
    {
        $this->bulkCacheInvalidator()->afterBulkSave(
            bulkResult: $bulkResult,
            scope: new SavedScopeIds(
                registerId: $this->currentRegister?->getId(),
                schemaId: $this->currentSchema?->getId()
            )
        );
    }//end invalidateAfterBulkSave()

    /**
     * Save many objects one row at a time, keeping reference checks O(1).
     *
     * The counterpart to {@see saveObjects()}, and the choice between them is a
     * real trade-off rather than a preference:
     *
     *   saveObjects()          — MagicMapper's ultraFastBulkSave. Fastest
     *                            writes, but it never consults the
     *                            reference-validation cache, so a payload whose
     *                            rows reference each other pays N×M database
     *                            round-trips resolving them.
     *   saveObjectsStreaming() — each row goes through the standard saveObject()
     *                            path, which engages the request-scoped
     *                            reference cache. Second and later occurrences
     *                            of any target UUID resolve from memory, and the
     *                            iterable is consumed lazily so the whole
     *                            payload never has to be resident.
     *
     * So streaming wins on heavily cross-referenced or very large imports and
     * loses on flat ones. Neither is universally correct, which is why the
     * caller picks.
     *
     * Failure isolation differs too: a row that throws is recorded on the
     * returned status and the batch continues, rather than failing the call.
     *
     * @param StreamingSave $save The rows, in the shape saveObject() accepts, and the optional
     *                            register and schema context (entity, id, uuid or slug).
     *
     * @return BatchOperationStatus Per-row outcomes plus reference-cache counters.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    #[\Override]
    public function saveObjectsStreaming(StreamingSave $save): BatchOperationStatus
    {
        return $this->preservingScope(
            operation: fn (): BatchOperationStatus => $this->streamIntoTarget(save: $save)
        );
    }//end saveObjectsStreaming()

    /**
     * Apply the streaming save's register and schema, then stream the rows into them.
     *
     * A STREAMING SAVE SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER. saveObjectsStreaming()
     * runs this inside preservingScope(), the same contract as saveObject(); see restoreScopeContext().
     *
     * @param StreamingSave $save The rows to stream, the register and schema the caller named, and
     *                            whether the rows are only checked and classified, not written.
     *
     * @return BatchOperationStatus The status of the streamed batch.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @spec openspec/changes/archive/2026-11-30-widget-record-import/tasks.md
     */
    private function streamIntoTarget(StreamingSave $save): BatchOperationStatus
    {
        $this->applyScope(register: $save->register, schema: $save->schema);
        return $this->streamIntoContext(objects: $save->rows, dryRun: $save->dryRun);
    }//end streamIntoTarget()

    /**
     * Stream rows into the current register and schema.
     *
     * @param iterable $objects The rows to save.
     * @param bool     $dryRun  Whether the rows are only checked and classified, not written.
     *
     * @return BatchOperationStatus The status of the run.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Carries the streaming save's dry-run mode through.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @spec openspec/changes/archive/2026-11-30-widget-record-import/tasks.md
     */
    private function streamIntoContext(iterable $objects, bool $dryRun=false): BatchOperationStatus
    {
        // The reference cache is request-scoped and this call is a logical
        // boundary: verdicts from an earlier batch must not decide this one.
        $this->saveHandler->clearReferenceValidationCache();

        return $this->saveHandler->saveObjectsStreaming(
            save: new StreamingSave(register: $this->currentRegister, schema: $this->currentSchema, rows: $objects, dryRun: $dryRun)
        );
    }//end streamIntoContext()

    /**
     * Append rows to a register+schema table with every safeguard switched OFF.
     *
     * THIS IS THE FAST PATH FOR HIGH-VOLUME, LOW-VALUE WRITERS such as traffic
     * events and telemetry: chunked multi-row INSERT ... ON DUPLICATE KEY UPDATE
     * statements straight into the magic table. It exists because the normal
     * save path costs several queries and side effects PER ROW, and a collector
     * receiving thousands of events a minute can afford neither.
     *
     * WHAT IS SKIPPED, on purpose and without exception:
     *   - RBAC and multitenancy: nobody's permissions are checked. Rows carry
     *     whatever `owner` / `organisation` the caller passes, or NULL, so they
     *     may be invisible to tenant-scoped reads.
     *   - Schema validation: property values are written as given. A value that
     *     does not fit its column fails at the database; a property the table
     *     has no column for is dropped.
     *   - Audit trail: no create/update entry is written, so these rows have no
     *     history, no revert and no hash chain.
     *   - Lifecycle events: no ObjectCreated/ObjectUpdated events, so webhooks,
     *     flows and the search index are not notified.
     *   - Relations, files, computed fields, slugs, cascading and enrichment.
     *
     * THE CALLER TAKES THE AUTHORISATION RESPONSIBILITY. Calling this method is
     * the same declaration as `_rbac: false` on the normal path (ADR-022): the
     * caller has decided who may write here. Use saveObjects() for anything a
     * person will edit, audit or revert.
     *
     * Each `$objects` entry is a plain associative array of property values,
     * plus the optional metadata keys `uuid` (a v4 is generated when absent),
     * `expires` (ISO 8601 string or DateTimeInterface; lands in the indexed
     * `_expires` column that purgeExpiredObjectsRaw() sweeps), `owner` and
     * `organisation`. `_created` and `_updated` are set to now. The service's
     * current register/schema context is left untouched.
     *
     * @param array               $objects  Rows to append, as plain arrays.
     * @param Register|string|int $register The register entity, id, uuid or slug.
     * @param Schema|string|int   $schema   The schema entity, id, uuid or slug, resolved WITHIN the register.
     *
     * @return int The number of rows written.
     *
     * @throws OcpDoesNotExistException     When the register does not exist.
     * @throws SchemaNotInRegisterException When the register does not carry the schema.
     * @throws \OCP\DB\Exception            When the insert fails.
     *
     * @psalm-param   array<int, array<string, mixed>> $objects
     * @phpstan-param array<int, array<string, mixed>> $objects
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    #[\Override]
    public function appendObjectsRaw(array $objects, Register|string|int $register, Schema|string|int $schema): int
    {
        if ($objects === []) {
            return 0;
        }

        [$registerEntity, $schemaEntity] = $this->resolveRawTarget(register: $register, schema: $schema);
        return $this->appendRawRows(table: new RegisterSchema(register: $registerEntity, schema: $schemaEntity), objects: $objects);
    }//end appendObjectsRaw()

    /**
     * Append rows to a resolved table without the per-object save pipeline.
     *
     * @param RegisterSchema $table   The register and schema whose table receives the rows.
     * @param array          $objects The objects, in the shape appendObjectsRaw() takes.
     *
     * @return int The number of rows written.
     *
     * @spec exclude Private step of appendObjectsRaw(); the contract is documented there.
     */
    private function appendRawRows(RegisterSchema $table, array $objects): int
    {
        $rows = array_map(
            fn (array $object): array => $this->prepareRawRow(object: $object),
            array_values($objects)
        );

        // The bulk upsert creates a missing table only after a failed statement;
        // creating it up front keeps the first append on the same path as
        // every later one.
        $this->objectMapper->ensureTableForRegisterSchema(register: $table->register, schema: $table->schema);
        $tableName = $this->objectMapper->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema);

        $written = $this->objectMapper->bulkUpsert(
            command: new BulkUpsertCommand(objects: $rows, table: $table, tableName: $tableName, needsPreUpdateState: false)
        );

        return count($written);
    }//end appendRawRows()

    /**
     * Hard-delete the rows of a register+schema table whose expiry has passed.
     *
     * The sweep for appendObjectsRaw(). Rows with a NULL `_expires` are never
     * touched. This BYPASSES soft-delete and the audit trail on purpose: raw
     * rows never had an audit trail, so there is nothing to tombstone, and
     * keeping expired telemetry as soft-deleted rows would defeat the
     * retention the expiry expresses. Same responsibility model as the append:
     * the caller has decided that this register+schema holds expiring raw rows.
     *
     * @param Register|string|int $register The register entity, id, uuid or slug.
     * @param Schema|string|int   $schema   The schema entity, id, uuid or slug, resolved WITHIN the register.
     *
     * @return int The number of rows removed; 0 when the table does not exist yet.
     *
     * @throws OcpDoesNotExistException     When the register does not exist.
     * @throws SchemaNotInRegisterException When the register does not carry the schema.
     * @throws \OCP\DB\Exception            When the delete fails.
     *
     * @orphaned-write-capability exclude Declared on ObjectServiceInterface, so
     *          its callers are OTHER APPS and no in-repo call site can exist.
     *          gate-57 counts `->purgeExpiredObjectsRaw(` across lib/ only. Do
     *          NOT satisfy it by adding a route: this bypasses soft-delete and
     *          the audit trail by design, and exposing it over HTTP would hand
     *          any caller an unauditable hard delete of a whole register+schema.
     *          The sweep belongs to the app that owns the expiring rows.
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    #[\Override]
    public function purgeExpiredObjectsRaw(Register|string|int $register, Schema|string|int $schema): int
    {
        [$registerEntity, $schemaEntity] = $this->resolveRawTarget(register: $register, schema: $schema);

        return $this->objectMapper->purgeExpired(register: $registerEntity, schema: $schemaEntity);
    }//end purgeExpiredObjectsRaw()

    /**
     * Resolve a register and a schema for a raw operation without touching the service context.
     *
     * The register is the boundary: the schema is resolved among the schemas the
     * register carries, never instance-wide, exactly as setRegister()/setSchema()
     * do. Unlike those setters nothing is stored on `$this`, so a raw write from
     * a background job cannot leak a register or a pending schema ref into the
     * next caller's chain.
     *
     * @param Register|string|int $register The register entity, id, uuid or slug.
     * @param Schema|string|int   $schema   The schema entity, id, uuid or slug.
     *
     * @return array{0: Register, 1: Schema} The resolved pair.
     *
     * @throws OcpDoesNotExistException     When the register does not exist.
     * @throws SchemaNotInRegisterException When the register does not carry the schema.
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    private function resolveRawTarget(Register|string|int $register, Schema|string|int $schema): array
    {
        if (($register instanceof Register) === false) {
            $register = $this->registerMapper->find(id: $register, _rbac: false, _multitenancy: false);
        }

        if (($schema instanceof Schema) === false) {
            $schema = $this->scopedSchemaResolver->resolveSchemaWithin(register: $register, schemaRef: $schema);
        }

        return [$register, $schema];
    }//end resolveRawTarget()

    /**
     * Shape one caller-supplied row for the bulk handler.
     *
     * Metadata moves into `@self`, which is where the handler reads it from;
     * everything else stays a property. Keys the caller did not pass are left
     * to the handler's defaults: NULL owner and organisation, no expiry.
     *
     * @param array<string, mixed> $object A plain row as passed to appendObjectsRaw().
     *
     * @return array<string, mixed> The row in the handler's `@self` + properties shape.
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    private function prepareRawRow(array $object): array
    {
        $self = $this->rawRowMetadata(object: $object);

        unset(
            $object['uuid'],
            $object['expires'],
            $object['owner'],
            $object['organisation'],
            $object['@self'],
            $object['object']
        );

        return ['@self' => $self] + $object;
    }//end prepareRawRow()

    /**
     * The `@self` metadata of one raw row: its uuid (a new one when the row has none)
     * and the expiry, owner and organisation keys the caller passed.
     *
     * @param array<string, mixed> $object A plain row as passed to appendObjectsRaw().
     *
     * @return array<string, mixed> The metadata for the row's `@self`.
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    private function rawRowMetadata(array $object): array
    {
        $self = ['uuid' => (string) ($object['uuid'] ?? Uuid::v4()->toRfc4122())];
        foreach (['expires', 'owner', 'organisation'] as $metadataKey) {
            if (array_key_exists($metadataKey, $object) === true) {
                $self[$metadataKey] = $object[$metadataKey];
            }
        }

        return $self;
    }//end rawRowMetadata()

    /**
     * Transform objects from serialized format to database format
     *
     * Moves everything except '@self' into the 'object' property and moves
     * '@self' contents to the root level.
     *
     * @param array $objects Array of objects in serialized format
     *
     * @psalm-param   array<int, array<string, mixed>> $objects
     * @phpstan-param array<int, array<string, mixed>> $objects
     *
     * @return array Array of transformed objects in database format
     *
     * @psalm-return   array<int, array<string, mixed>>
     * @phpstan-return array<int, array<string, mixed>>
     */

    /**
     * Migrate objects between registers and/or schemas.
     *
     * The caller needs create permission on the target schema. Only the source
     * objects the caller may read (RBAC and multitenancy of the source table) and
     * update are moved; any other requested id is reported as not found.
     *
     * @param ObjectMigration $migration Which objects move, from where to where, and how.
     *
     * @return array Migration report with success status, statistics, details, warnings, and errors.
     *
     * @throws OcpDoesNotExistException If register or schema not found.
     * @throws NotAuthorizedException If the caller may not create objects in the target schema.
     * @throws SharedMasterDataWriteException If the caller's organisation only consumes the source or target.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    #[\Override]
    public function migrate(ObjectMigration $migration): array
    {
        $source    = $this->authoriseMigration(migration: $migration);
        $permitted = $this->migratableObjectIds(table: $source, objectIds: $migration->objectIds);
        $report    = $this->removal->migrationHandler->migrateObjects(
            migration: self::narrowedMigration(migration: $migration, objectIds: $permitted)
        );

        return $this->reportUnmigratedAsNotFound(
            report: $report,
            objectIds: array_values(array_diff(array_map('strval', $migration->objectIds), $permitted))
        );
    }//end migrate()

    /**
     * The same migration, moving only the given objects.
     *
     * @param ObjectMigration   $migration The requested migration.
     * @param array<int,string> $objectIds The objects that may move.
     *
     * @return ObjectMigration The narrowed migration.
     */
    private static function narrowedMigration(ObjectMigration $migration, array $objectIds): ObjectMigration
    {
        return new ObjectMigration(
            source: $migration->source,
            target: $migration->target,
            objectIds: $objectIds,
            mapping: $migration->mapping
        );
    }//end narrowedMigration()

    /**
     * Resolve a migration's source table and refuse it unless the caller may move objects there.
     *
     * The caller needs create permission on the target schema, and neither end may be
     * shared master data the caller's organisation only consumes: a move removes rows
     * from the source and writes rows into the target.
     *
     * @param ObjectMigration $migration The migration.
     *
     * @return RegisterSchema The source register and schema.
     *
     * @throws OcpDoesNotExistException If register or schema not found.
     * @throws NotAuthorizedException If the caller may not create objects in the target schema.
     * @throws SharedMasterDataWriteException If the caller's organisation only consumes the source or target.
     */
    private function authoriseMigration(ObjectMigration $migration): RegisterSchema
    {
        [$source, $targetSchema] = $this->migrationEnds(migration: $migration);

        $this->permissionHandler->checkPermission(schema: $targetSchema, action: 'create');

        $this->rejectSharedMasterDataDelete(registerId: $source->register->getId(), schemaId: $source->schema->getId());
        $this->rejectSharedMasterDataDelete(
            registerId: $this->migrationTargetRegisterId(migration: $migration),
            schemaId: $targetSchema->getId()
        );

        return $source;
    }//end authoriseMigration()

    /**
     * A migration's source table and target schema.
     *
     * @param ObjectMigration $migration The migration.
     *
     * @return array{0: RegisterSchema, 1: Schema} The source and the target schema.
     *
     * @throws OcpDoesNotExistException If either does not resolve.
     */
    private function migrationEnds(ObjectMigration $migration): array
    {
        $source       = $this->migrationSource(ref: $migration->source);
        $targetSchema = $this->utilityHandler->normalizeEntity(
            entity: $migration->target->schema,
            type: 'schema',
            register: $migration->target->register
        );
        if ($source === null || ($targetSchema instanceof Schema) === false) {
            throw new OcpDoesNotExistException('One or more registers/schemas not found');
        }

        return [$source, $targetSchema];
    }//end migrationEnds()

    /**
     * The id of a migration's target register; null when it does not resolve.
     *
     * @param ObjectMigration $migration The migration.
     *
     * @return int|null
     */
    private function migrationTargetRegisterId(ObjectMigration $migration): ?int
    {
        $targetRegister = $this->utilityHandler->normalizeEntity(entity: $migration->target->register, type: 'register');
        if ($targetRegister instanceof Register) {
            return $targetRegister->getId();
        }

        return null;
    }//end migrationTargetRegisterId()

    /**
     * The source table of a migration, or null when its register or schema does not resolve.
     *
     * @param RegisterSchemaRef $ref The source register and schema.
     *
     * @return RegisterSchema|null The resolved table.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function migrationSource(RegisterSchemaRef $ref): ?RegisterSchema
    {
        $register = $this->utilityHandler->normalizeEntity(entity: $ref->register, type: 'register');
        $schema   = $this->utilityHandler->normalizeEntity(entity: $ref->schema, type: 'schema', register: $register);
        if (($register instanceof Register) === false || ($schema instanceof Schema) === false) {
            return null;
        }

        return new RegisterSchema(register: $register, schema: $schema);
    }//end migrationSource()

    /**
     * The requested source objects the caller may read and update.
     *
     * @param RegisterSchema $table     The source register and schema.
     * @param array          $objectIds The requested object uuids.
     *
     * @return array<int, string> The uuids that may be migrated.
     */
    private function migratableObjectIds(RegisterSchema $table, array $objectIds): array
    {
        $permitted = [];
        foreach ($this->objectMapper->findMultiple($this->readableObjectIds(table: $table, objectIds: $objectIds)) as $object) {
            if ($this->mayUpdateObject(schema: $table->schema, object: $object) === true) {
                $permitted[] = (string) $object->getUuid();
            }
        }

        return $permitted;
    }//end migratableObjectIds()

    /**
     * The requested source objects the caller may read.
     *
     * @param RegisterSchema $table     The source register and schema.
     * @param array          $objectIds The requested object uuids.
     *
     * @return array The readable uuids, as the object mapper returns them.
     */
    private function readableObjectIds(RegisterSchema $table, array $objectIds): array
    {
        return $this->objectMapper->filterReadableUuids(
            registerId: (int) $table->register->getId(),
            schemaId: (int) $table->schema->getId(),
            uuids: array_values(array_map('strval', $objectIds))
        );
    }//end readableObjectIds()

    /**
     * Whether the caller may update one source object of a migration.
     *
     * @param Schema       $schema The source schema.
     * @param ObjectEntity $object The source object.
     *
     * @return bool True when the update permission is granted.
     */
    private function mayUpdateObject(Schema $schema, ObjectEntity $object): bool
    {
        return $this->permissionHandler->hasPermission(
            ask: (new PermissionAsk(schema: $schema, action: 'update'))
                ->askedBy(userId: null, objectOwner: $object->getOwner())
                ->about(object: $object, register: null)
        ) === true;
    }//end mayUpdateObject()

    /**
     * Add requested objects that were not migrated to a migration report as not found.
     *
     * @param array              $report    The migration report.
     * @param array<int, string> $objectIds The ids to report.
     *
     * @return array The report.
     */
    private function reportUnmigratedAsNotFound(array $report, array $objectIds): array
    {
        foreach ($objectIds as $objectId) {
            $report = $this->reportObjectNotFound(report: $report, objectId: $objectId);
        }

        $warning = 'Some objects failed to migrate. Check details for specific errors.';
        if ($objectIds !== [] && in_array($warning, ($report['warnings'] ?? []), true) === false) {
            $report['warnings'][] = $warning;
        }

        return $report;
    }//end reportUnmigratedAsNotFound()

    /**
     * Add one requested object that was not migrated to a migration report as not found.
     *
     * @param array  $report   The migration report.
     * @param string $objectId The id to report.
     *
     * @return array The report.
     */
    private function reportObjectNotFound(array $report, string $objectId): array
    {
        $report['details'][] = [
            'objectId'    => $objectId,
            'objectTitle' => null,
            'success'     => false,
            'error'       => "Object with ID {$objectId} not found",
        ];
        $report['statistics']['objectsFailed'] = (($report['statistics']['objectsFailed'] ?? 0) + 1);
        $report['errors'][] = "Failed to migrate object {$objectId}: Object not found";

        return $report;
    }//end reportObjectNotFound()

    /**
     * Perform bulk delete operations on objects by UUID
     *
     * EVERY DELETE HERE IS A SOFT DELETE. This docblock used to claim the loop
     * escalated to a hard delete for a row already carrying a deleted timestamp;
     * it does not, and never did — it calls `DeleteObject::deleteObject()` without
     * `permanent: true`, which is the only thing that destroys a row. The claim
     * was unfalsifiable while the loop ran zero iterations. Deleting a trashed row
     * again re-tombstones it and reports success. Destroying a row for good is
     * `DELETE /api/deleted/{uuid}` or `occ openregister:objects:purge`, both of
     * which refuse an archival record (openregister#3428).
     *
     * EVERY REQUESTED UUID LANDS IN EXACTLY ONE OUTCOME BUCKET: the union of
     * 'deleted_uuids' and 'skipped_uuids' is the submitted set. It used not to be
     * — a UUID the permission filter removed, and a UUID whose handler answered
     * false rather than throwing, left the loop in neither — so a caller could be
     * told `requested 1, deleted 0, skipped 0` about a row that is still there.
     *
     * @param array $uuids         Array of object UUIDs to delete
     * @param bool  $_rbac         Whether to apply RBAC filtering
     * @param bool  $_multitenancy Whether to apply multi-organization filtering
     *
     * @return array Associative array with 'deleted_uuids', 'skipped_uuids',
     *               'skipped_reasons' and 'cascade_count' keys.
     *               'deleted_uuids' contains UUIDs of successfully deleted objects.
     *               'skipped_uuids' contains UUIDs skipped by a gate, a RESTRICT
     *               constraint or an error; it is the complement of 'deleted_uuids'.
     *               'skipped_reasons' maps each skipped UUID to a structured
     *               {error, message} pair, so an archival refusal is legible as
     *               something other than a RESTRICT block.
     *               'cascade_count' contains total count of objects affected by cascade operations.
     *
     * @phpstan-param  array<int, string> $uuids
     * @psalm-param    array<int, string> $uuids
     * @phpstan-return array{
     *     deleted_uuids: array<int, string>,
     *     skipped_uuids: array<int, string>,
     *     skipped_reasons: array<string, array<string, mixed>>,
     *     cascade_count: int
     * }
     * @psalm-return array{
     *     deleted_uuids: array<int, string>,
     *     skipped_uuids: array<int, string>,
     *     skipped_reasons: array<string, array<string, mixed>>,
     *     cascade_count: int
     * }
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    #[\Override]
    public function deleteObjects(array $uuids=[], bool $_rbac=true, bool $_multitenancy=true): array
    {
        return $this->deleteUuids(uuids: $uuids, flags: new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy));
    }//end deleteObjects()

    /**
     * Delete each permitted object of a bulk delete on its own, and report what was deleted and skipped.
     *
     * @param array       $uuids The UUIDs of the objects to delete.
     * @param AccessFlags $flags The caller's RBAC and multitenancy flags.
     *
     * @phpstan-param array<int, string> $uuids
     * @psalm-param   array<int, string> $uuids
     *
     * @return array The bulk delete report (see deleteObjects()).
     *
     * @spec exclude Private step of deleteObjects(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function deleteUuids(array $uuids, AccessFlags $flags): array
    {
        $this->discardPendingSchemaRef();
        if (empty($uuids) === true) {
            return $this->bulkDeleteReport(run: ['deleted' => [], 'skipped' => [], 'skippedReasons' => [], 'cascadeCount' => 0]);
        }

        $filteredUuids = $this->uuidsPermittedForDelete(uuids: $uuids, flags: $flags);
        $run           = $this->openBulkDelete(uuids: $filteredUuids, flags: $flags);
        $this->skipRefusedUuids(refused: array_diff($uuids, $filteredUuids), run: $run);

        // Each object goes through the delete handler on its own, so referential
        // integrity rules (CASCADE, SET_NULL, SET_DEFAULT, RESTRICT) are enforced
        // per object, and a refused object does not abort the rest.
        foreach ($filteredUuids as $uuid) {
            $this->deleteBulkRow(uuid: $uuid, run: $run);
        }

        $this->bulkCacheInvalidator()->afterBulkDelete(run: $run);

        return $this->bulkDeleteReport(run: $run);
    }//end deleteUuids()

    /**
     * Keeps the uuids this caller may delete, when RBAC or multi-organization filtering is on.
     *
     * @param array       $uuids The requested uuids.
     * @param AccessFlags $flags The caller's RBAC and multitenancy switches.
     *
     * @phpstan-param array<int, mixed> $uuids
     * @psalm-param   array<int, mixed> $uuids
     *
     * @return array The uuids that stay in the delete.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function uuidsPermittedForDelete(array $uuids, AccessFlags $flags): array
    {
        if ($flags->rbac === false && (new OrganisationContext())->multitenancy(requested: $flags->multitenancy) === false) {
            return $uuids;
        }

        return $this->permissionHandler->filterUuidsForPermissions(
            uuids: $uuids,
            _rbac: $flags->rbac,
            _multitenancy: $flags->multitenancy
        );
    }//end uuidsPermittedForDelete()

    /**
     * The state of one bulk delete.
     *
     * PERF: the scope AND the entity of every UUID resolve with ONE batched cross-table
     * lookup instead of a full magic-table scan per UUID. The register and schema caches
     * materialise each distinct pair at most once.
     *
     * @param array       $uuids The uuids the filter kept.
     * @param AccessFlags $flags The caller's RBAC and multitenancy switches.
     *
     * @phpstan-param array<int, mixed> $uuids
     * @psalm-param   array<int, mixed> $uuids
     *
     * @return array The run the delete steps share.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function openBulkDelete(array $uuids, AccessFlags $flags): array
    {
        return [
            '_rbac'          => $flags->rbac,
            '_multitenancy'  => $flags->multitenancy,
            'preResolved'    => $this->batchResolveDeleteScopes(uuids: $uuids),
            'registerCache'  => [],
            'schemaCache'    => [],
            'deleted'        => [],
            'skipped'        => [],
            'skippedReasons' => [],
            'cascadeCount'   => 0,
            'pairs'          => [],
        ];
    }//end openBulkDelete()

    /**
     * Reports the uuids the filter removed as skipped.
     *
     * EVERY REQUESTED UUID MUST LAND IN EXACTLY ONE OUTCOME BUCKET. A UUID the filter
     * removes is a row the caller asked to delete and still believes it deleted: it is
     * reported with the reason, so `requested = deleted + skipped` holds.
     *
     * @param array $refused The uuids the filter removed.
     * @param array $run     The run the delete steps share.
     *
     * @phpstan-param array<int, mixed> $refused
     * @psalm-param   array<int, mixed> $refused
     *
     * @return void
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function skipRefusedUuids(array $refused, array &$run): void
    {
        foreach ($refused as $refusedUuid) {
            $run['skippedReasons'][$refusedUuid] = [
                'error'   => 'OBJECT_NOT_PERMITTED',
                'message' => 'Object is not visible to this user, or does not exist.',
            ];
        }

        $run['skipped'] = array_keys($run['skippedReasons']);
    }//end skipRefusedUuids()

    /**
     * The answer of one bulk delete.
     *
     * @param array $run The run the delete steps share.
     *
     * @return array{deleted_uuids: array, skipped_uuids: array, skipped_reasons: array, cascade_count: int}
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function bulkDeleteReport(array $run): array
    {
        return [
            'deleted_uuids'   => $run['deleted'],
            'skipped_uuids'   => $run['skipped'],
            'skipped_reasons' => $run['skippedReasons'],
            'cascade_count'   => $run['cascadeCount'],
        ];
    }//end bulkDeleteReport()

    /**
     * Delete one row of a bulk delete, recording it as deleted or skipped with a reason.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array      $run  The bulk delete run: flags, pre-resolved rows, caches and outcome buckets.
     *
     * @return void
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function deleteBulkRow(mixed $uuid, array &$run): void
    {
        $reason = $this->bulkDeleteOutcome(uuid: $uuid, run: $run);
        if ($reason !== null) {
            $run['skipped'][]             = $uuid;
            $run['skippedReasons'][$uuid] = $reason;
        }
    }//end deleteBulkRow()

    /**
     * Delete one row of a bulk delete and say why it was skipped, if it was.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array      $run  The bulk delete run.
     *
     * @return array|null The skip reason, or null when the row was deleted.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function bulkDeleteOutcome(mixed $uuid, array &$run): ?array
    {
        try {
            return $this->deleteBulkTarget(uuid: $uuid, run: $run);
        } catch (\OCA\OpenRegister\Exception\ReferentialIntegrityException $e) {
            // RESTRICT blocks should not abort the entire bulk operation.
            return $this->restrictedBulkDelete(uuid: $uuid, error: $e);
        } catch (\Exception $e) {
            // Other failures (transaction rollback, etc.) are logged and skipped.
            return $this->failedBulkDelete(uuid: $uuid, error: $e);
        }
    }//end bulkDeleteOutcome()

    /**
     * Logs a bulk-delete row that a RESTRICT constraint blocked and gives its skip reason.
     *
     * @param mixed                                                $uuid  The requested identifier, as the caller passed it.
     * @param \OCA\OpenRegister\Exception\ReferentialIntegrityException $error The RESTRICT refusal.
     *
     * @return array The skip reason.
     *
     * @spec exclude Private step of deleteObjects(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function restrictedBulkDelete(mixed $uuid, \OCA\OpenRegister\Exception\ReferentialIntegrityException $error): array
    {
        $this->logger->info(
            message: '[ObjectService] Bulk delete skipped object due to RESTRICT constraint',
            context: [
                'uuid'     => $uuid,
                'blockers' => count($error->getAnalysis()->blockers),
            ]
        );
        return ['error' => 'REFERENTIAL_INTEGRITY_RESTRICT', 'message' => $error->getMessage()];
    }//end restrictedBulkDelete()

    /**
     * Logs a bulk-delete row whose delete failed and gives its skip reason.
     *
     * @param mixed      $uuid  The requested identifier, as the caller passed it.
     * @param \Exception $error The failure.
     *
     * @return array The skip reason.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function failedBulkDelete(mixed $uuid, \Exception $error): array
    {
        $this->logger->warning(
            message: '[ObjectService] Bulk delete failed for object',
            context: ['uuid' => $uuid, 'error' => $error->getMessage()]
        );
        return ['error' => 'DELETE_FAILED', 'message' => $error->getMessage()];
    }//end failedBulkDelete()

    /**
     * Asks the refusals about one row, then deletes it.
     *
     * The handler reports some refusals by RETURN VALUE rather than by throwing: a
     * read-only object source declines this way, and so does its own catch when the
     * inner delete fails.
     *
     * @param mixed $uuid The uuid to delete.
     * @param array $run  The run the delete steps share.
     *
     * @return array|null The reason this row was skipped, or null when it was deleted.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function deleteBulkTarget(mixed $uuid, array &$run): ?array
    {
        $scope   = $this->resolveBulkDeleteScope(uuid: $uuid, run: $run);
        $refusal = $this->bulkDeleteRefusal(scope: $scope, run: $run);
        if ($refusal !== null) {
            return $refusal;
        }

        if ($this->callDeleteHandler(scope: $scope, run: $run) === true) {
            $this->recordBulkDeleted(scope: $scope, run: $run);
            return null;
        }

        return $this->refusedBulkDelete(uuid: $uuid);
    }//end deleteBulkTarget()

    /**
     * Logs a bulk-delete row the delete handler declined and gives its skip reason.
     *
     * @param mixed $uuid The uuid the handler declined.
     *
     * @return array The skip reason.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function refusedBulkDelete(mixed $uuid): array
    {
        $this->logger->warning(
            message: '[ObjectService] Bulk delete handler refused object',
            context: ['uuid' => $uuid]
        );
        return ['error' => 'DELETE_REFUSED', 'message' => 'The delete handler did not delete this object.'];
    }//end refusedBulkDelete()

    /**
     * Hands one row to the delete handler.
     *
     * @param array $scope The row and its register and schema.
     * @param array $run   The run the delete steps share.
     *
     * @return bool Whether the handler deleted the row.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function callDeleteHandler(array $scope, array $run): bool
    {
        return $this->removal->deleteHandler->deleteObject(
            request: new DeletionRequest(
                register: $scope['register'],
                schema: $scope['schema'],
                uuid: $scope['uuid'],
                options: new DeletionOptions(lookup: new DeletionLookup(preResolved: $scope['preResolved']), permanent: $scope['draft'])
            ),
            _rbac: $run['_rbac'],
            _multitenancy: $run['_multitenancy']
        ) === true;
    }//end callDeleteHandler()

    /**
     * Resolve a bulk-delete row's register, schema and entity before deleting it.
     *
     * The delete handler returns only a bool, so the scope is read first: from
     * the batch resolution, or else from a per-uuid mapper find (no read audit
     * trail) that also matches non-uuid identifier shapes. Both include
     * soft-deleted rows. A batch-resolved row hands its entity and concrete
     * scope to the handler, so it skips its own cross-table re-find; when the
     * scope entities cannot be materialised the current scope is used.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array      $run  The bulk delete run.
     *
     * @return array The scope: uuid, registerId, schemaId, row, the register and schema for the
     *               handler, the pre-resolved entity it may reuse, and whether the row is a draft.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function resolveBulkDeleteScope(mixed $uuid, array &$run): array
    {
        $scope = $this->initialBulkDeleteScope(uuid: $uuid, run: $run);
        if ($scope['row'] === null) {
            $scope = $this->findBulkDeleteRow(scope: $scope, run: $run);
        }

        $scope = self::withRowScopeIds(scope: $scope);
        if (isset($run['preResolved'][$uuid]) === true) {
            $scope = $this->anchorBulkDeleteScope(scope: $scope, run: $run);
        }

        $scope['draft'] = ($scope['row'] !== null && $scope['row']->isDraft() === true);
        return $scope;
    }//end resolveBulkDeleteScope()

    /**
     * The scope of a bulk-delete row before it is resolved: the batch-resolved row, if
     * any, on the current register and schema.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array $run  The bulk delete run.
     *
     * @return array The scope, with no register or schema id yet.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function initialBulkDeleteScope(mixed $uuid, array $run): array
    {
        return [
            'uuid'        => $uuid,
            'registerId'  => null,
            'schemaId'    => null,
            'row'         => ($run['preResolved'][$uuid] ?? null),
            'register'    => $this->currentRegister,
            'schema'      => $this->currentSchema,
            'preResolved' => null,
        ];
    }//end initialBulkDeleteScope()

    /**
     * Copies a found row's register and schema ids into its scope.
     *
     * @param array $scope The row's scope so far.
     *
     * @return array The scope, with the ids when it has a row.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private static function withRowScopeIds(array $scope): array
    {
        if ($scope['row'] !== null) {
            $scope['registerId'] = $scope['row']->getRegister();
            $scope['schemaId']   = $scope['row']->getSchema();
        }

        return $scope;
    }//end withRowScopeIds()

    /**
     * Points a pre-resolved row at its own register and schema, when both load.
     *
     * @param array $scope The row and its register and schema.
     * @param array $run   The run the delete steps share.
     *
     * @return array The scope.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function anchorBulkDeleteScope(array $scope, array &$run): array
    {
        $scopeEntities = $this->loadDeleteScopeEntities(scope: $scope, run: $run);
        if ($scopeEntities !== null) {
            [$scope['register'], $scope['schema']] = $scopeEntities;
            $scope['preResolved'] = $scope['row'];
        }

        return $scope;
    }//end anchorBulkDeleteScope()

    /**
     * Find a bulk-delete row the batch resolution missed, with the caller's flags.
     *
     * A row that cannot be found (already gone or not visible) is logged and
     * keeps no scope.
     *
     * @param array $scope The row's scope so far.
     * @param array $run   The bulk delete run.
     *
     * @return array The scope with the found row, if any.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function findBulkDeleteRow(array $scope, array $run): array
    {
        try {
            $scope['row'] = $this->findBulkDeleteEntity(uuid: $scope['uuid'], run: $run);
        } catch (\Throwable $resolveError) {
            $this->logger->warning(
                message: '[ObjectService] Bulk delete could not resolve register/schema scope for cache invalidation',
                context: [
                    'uuid'  => $scope['uuid'],
                    'error' => $resolveError->getMessage(),
                ]
            );
        }

        return $scope;
    }//end findBulkDeleteRow()

    /**
     * Reads one bulk-delete row on the current register and schema, soft-deleted rows
     * included, with the caller's flags.
     *
     * @param mixed $uuid The requested identifier, as the caller passed it.
     * @param array $run  The bulk delete run.
     *
     * @return ObjectEntity The row.
     *
     * @throws \Throwable When the row cannot be found; findBulkDeleteRow() logs it.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function findBulkDeleteEntity(mixed $uuid, array $run): ObjectEntity
    {
        return $this->objectMapper->find(
            identifier: $uuid,
            register: $this->currentRegister,
            schema: $this->currentSchema,
            includeDeleted: true,
            _rbac: $run['_rbac'],
            _multitenancy: $run['_multitenancy']
        );
    }//end findBulkDeleteEntity()

    /**
     * Why a bulk-delete row may not be deleted, or null when it may.
     *
     * The bulk loop calls the delete handler directly, so it asks deleteObject()'s
     * questions itself, of the ROW's OWN schema (a bulk delete spans magic tables):
     * a row whose schema cannot be resolved is refused, another user's draft is
     * refused (decisions 180 and 216), and a non-draft row on an archival schema
     * is refused. A draft is removed for good and is not an archival record.
     *
     * @param array $scope The row's scope.
     * @param array $run   The bulk delete run.
     *
     * @return array|null The skip reason, or null when the row may be deleted.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function bulkDeleteRefusal(array $scope, array &$run): ?array
    {
        $scope['gateSchema'] = $this->loadRowSchema(schemaId: $scope['schemaId'], schemaCache: $run['schemaCache']);
        if ($scope['gateSchema'] === null) {
            return [
                'error'   => 'SCHEMA_UNRESOLVED',
                'message' => 'The schema of this object could not be resolved, '
                    .'so its archival status could not be established.',
            ];
        }

        return ($this->draftDeleteRefusal(scope: $scope, run: $run)
            ?? $this->sharedDataDeleteRefusal(scope: $scope, run: $run)
            ?? $this->bulkDeleteStateRefusal(row: $scope['row'], schema: $scope['gateSchema'])
            ?? $this->archivalDeleteRefusal(scope: $scope));
    }//end bulkDeleteRefusal()

    /**
     * Refuses a draft the caller may not see.
     *
     * @param array $scope The row, its schema and whether it is a draft.
     * @param array $run   The run the delete steps share.
     *
     * @return array|null The refusal, or null.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function draftDeleteRefusal(array $scope, array $run): ?array
    {
        if ($scope['draft'] === true && $run['_rbac'] === true
            && (new DraftCallerRule())->keptFromCaller(
                subject: new DraftSubject(object: $scope['row'], schema: $scope['gateSchema']),
                caller: $this->draftCaller(user: $this->caller->userSession->getUser())
            ) === true
        ) {
            return [
                'error'   => 'OBJECT_NOT_PERMITTED',
                'message' => 'Object is not visible to this user, or does not exist.',
            ];
        }

        return null;
    }//end draftDeleteRefusal()

    /**
     * Refuses a row of shared master data this caller's organisation does not own.
     *
     * @param array $scope The row, its schema and its register.
     * @param array $run   The run the delete steps share.
     *
     * @return array|null The refusal, or null.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function sharedDataDeleteRefusal(array $scope, array $run): ?array
    {
        if ($this->deleteAnswersToOrganisation(rbac: $run['_rbac'], multitenancy: $run['_multitenancy']) === false) {
            return null;
        }

        try {
            $this->rejectSharedMasterDataDelete(
                registerId: ($this->rowRegisterId(row: $scope['row']) ?? $scope['register']?->getId()),
                schemaId: $scope['gateSchema']->getId()
            );
        } catch (SharedMasterDataWriteException $sharedRefusal) {
            return ['error' => 'OBJECT_NOT_PERMITTED', 'message' => $sharedRefusal->getMessage()];
        }

        return null;
    }//end sharedDataDeleteRefusal()

    /**
     * Refuses a row the archival rules keep, unless it is a draft.
     *
     * @param array $scope The row, its schema and whether it is a draft.
     *
     * @return array|null The refusal, or null.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function archivalDeleteRefusal(array $scope): ?array
    {
        if ($scope['draft'] === true) {
            return null;
        }

        try {
            $this->rejectIfArchivalImmutable(schema: $scope['gateSchema'], retentionSweep: false);
        } catch (ArchivalImmutableException $archivalRefusal) {
            return $archivalRefusal->toResponseBody();
        }

        return null;
    }//end archivalDeleteRefusal()

    /**
     * Why a bulk-delete row may not go whatever its draft status, or null.
     *
     * The same two refusals deleteObject() gives, asked of the row and its own schema.
     *
     * @param ObjectEntity $row    The stored row.
     * @param Schema       $schema The row's schema.
     *
     * @return array|null The skip reason, or null.
     */
    private function bulkDeleteStateRefusal(ObjectEntity $row, Schema $schema): ?array
    {
        if ($this->isTransferred(object: $row) === true) {
            return ['error' => 'OBJECT_TRANSFERRED', 'message' => self::TRANSFERRED_MESSAGE];
        }

        if ($schema->isAppendOnly() === true) {
            return $this->appendOnlyDeleteRefusal(schema: $schema)->toResponseBody();
        }

        return null;
    }//end bulkDeleteStateRefusal()

    /**
     * Record a deleted bulk-delete row, its cascade count and its scope pair for cache invalidation.
     *
     * The handler resets its cascade count at the start of every root delete,
     * so it is read exactly once per successful delete. CacheHandler expects
     * int ids; entity getters return string ids.
     *
     * @param array $scope The deleted row's scope.
     * @param array $run   The bulk delete run.
     *
     * @return void
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private function recordBulkDeleted(array $scope, array &$run): void
    {
        $run['deleted'][]     = $scope['uuid'];
        $run['cascadeCount'] += $this->removal->deleteHandler->getLastCascadeCount();
        self::recordBulkDeletedPair(scope: $scope, run: $run);
    }//end recordBulkDeleted()

    /**
     * Record a deleted row's register and schema pair for cache invalidation, when it has a schema.
     *
     * @param array $scope The deleted row's scope.
     * @param array $run   The bulk delete run.
     *
     * @return void
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private static function recordBulkDeletedPair(array $scope, array &$run): void
    {
        if ($scope['schemaId'] === null || $scope['schemaId'] === '') {
            return;
        }

        $registerIdInt = self::bulkDeletedRegisterId(scope: $scope);
        $schemaIdInt   = (int) $scope['schemaId'];
        $run['pairs'][($registerIdInt ?? 'null').':'.$schemaIdInt] = [
            'registerId' => $registerIdInt,
            'schemaId'   => $schemaIdInt,
        ];
    }//end recordBulkDeletedPair()

    /**
     * A deleted row's register id as an int, or null when the scope has none.
     *
     * @param array $scope The deleted row's scope.
     *
     * @return int|null The register id.
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    private static function bulkDeletedRegisterId(array $scope): ?int
    {
        if ($scope['registerId'] !== null && $scope['registerId'] !== '') {
            return (int) $scope['registerId'];
        }

        return null;
    }//end bulkDeletedRegisterId()

    /**
     * Batch-resolve the entities (and thus register/schema scopes) for a set of UUIDs.
     *
     * One cross-table lookup for the whole set (uuid-column matches only).
     * Includes soft-deleted rows so deleting a trashed object still resolves
     * its scope. A total lookup failure logs and returns an empty map — every
     * uuid then falls back to the legacy per-uuid resolution.
     *
     * @param array $uuids The UUIDs to resolve.
     *
     * @return array<string, \OCA\OpenRegister\Db\ObjectEntity> Resolved entities keyed by uuid.
     *
     * @phpstan-param array<int, string> $uuids
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function batchResolveDeleteScopes(array $uuids): array
    {
        $resolved = [];
        try {
            $resolved = self::entitiesByUuid(
                entities: $this->objectMapper->findStoredAcrossAllMagicTablesIncludingDeleted(uuids: $uuids)
            );
        } catch (\Throwable $batchError) {
            $this->logger->warning(
                message: '[ObjectService] Bulk delete batch scope resolution failed; falling back to per-uuid lookups',
                context: ['error' => $batchError->getMessage()]
            );
        }

        return $resolved;
    }//end batchResolveDeleteScopes()

    /**
     * Key entities by their uuid, leaving out those without one.
     *
     * @param iterable $entities The entities the batch lookup found.
     *
     * @return array<string, \OCA\OpenRegister\Db\ObjectEntity> The entities keyed by uuid.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private static function entitiesByUuid(iterable $entities): array
    {
        $resolved = [];
        foreach ($entities as $entity) {
            $entityUuid = $entity->getUuid();
            if ($entityUuid !== null && $entityUuid !== '') {
                $resolved[$entityUuid] = $entity;
            }
        }

        return $resolved;
    }//end entitiesByUuid()

    /**
     * Materialise the Register + Schema entities for a resolved delete scope.
     *
     * Uses per-bulk-operation caches (passed by reference) so each distinct
     * pair is loaded at most once; RegisterMapper/SchemaMapper add their own
     * request-scoped caching underneath. Returns null when either entity
     * cannot be loaded — the caller then keeps the legacy delete call.
     *
     * @param array $scope The row, with the register and schema ids it names.
     * @param array $run   The run the delete steps share, holding the caches.
     *
     * @return array{0: \OCA\OpenRegister\Db\Register, 1: \OCA\OpenRegister\Db\Schema}|null
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function loadDeleteScopeEntities(array $scope, array &$run): ?array
    {
        if (is_numeric($scope['registerId']) === false || is_numeric($scope['schemaId']) === false) {
            return null;
        }

        $registerKey = (int) $scope['registerId'];
        $schemaKey   = (int) $scope['schemaId'];

        try {
            return $this->cachedDeleteScopeEntities(registerKey: $registerKey, schemaKey: $schemaKey, run: $run);
        } catch (\Throwable $scopeError) {
            $this->logUnloadedDeleteScope(registerKey: $registerKey, schemaKey: $schemaKey, error: $scopeError);
            return null;
        }
    }//end loadDeleteScopeEntities()

    /**
     * The register and schema of a delete scope, from the run's caches or loaded into them.
     *
     * @param int   $registerKey The register id.
     * @param int   $schemaKey   The schema id.
     * @param array $run         The run the delete steps share, holding the caches.
     *
     * @return array{0: \OCA\OpenRegister\Db\Register, 1: \OCA\OpenRegister\Db\Schema} The pair.
     *
     * @throws \Throwable When either cannot be loaded; loadDeleteScopeEntities() logs it.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function cachedDeleteScopeEntities(int $registerKey, int $schemaKey, array &$run): array
    {
        return [
            $this->cachedDeleteRegister(registerKey: $registerKey, registerCache: $run['registerCache']),
            $this->cachedDeleteSchema(schemaKey: $schemaKey, schemaCache: $run['schemaCache']),
        ];
    }//end cachedDeleteScopeEntities()

    /**
     * Log a delete scope whose register or schema could not be loaded.
     *
     * @param int        $registerKey The register id.
     * @param int        $schemaKey   The schema id.
     * @param \Throwable $error       Why the load failed.
     *
     * @return void
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function logUnloadedDeleteScope(int $registerKey, int $schemaKey, \Throwable $error): void
    {
        $this->logger->warning(
            message: '[ObjectService] Bulk delete could not materialise scope entities',
            context: [
                'registerId' => $registerKey,
                'schemaId'   => $schemaKey,
                'error'      => $error->getMessage(),
            ]
        );
    }//end logUnloadedDeleteScope()

    /**
     * The register of a key, read once per bulk delete.
     *
     * @param int   $registerKey   The register id.
     * @param array $registerCache Cache of Register entities keyed by int id.
     *
     * @return Register The register.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function cachedDeleteRegister(int $registerKey, array &$registerCache): Register
    {
        $registerCache[$registerKey] ??= $this->registerMapper->find(
            $registerKey,
            _rbac: false,
            _multitenancy: false
        );

        return $registerCache[$registerKey];
    }//end cachedDeleteRegister()

    /**
     * The schema of a key, read once per bulk delete.
     *
     * @param int   $schemaKey   The schema id.
     * @param array $schemaCache Cache of Schema entities keyed by int id.
     *
     * @return Schema The schema.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function cachedDeleteSchema(int $schemaKey, array &$schemaCache): Schema
    {
        $schemaCache[$schemaKey] ??= $this->schemaMapper->find(
            $schemaKey,
            _rbac: false,
            _multitenancy: false
        );

        return $schemaCache[$schemaKey];
    }//end cachedDeleteSchema()

    /**
     * Materialise the Schema a bulk-delete candidate actually belongs to.
     *
     * Separate from {@see loadDeleteScopeEntities()} because the archival gate
     * needs the row's schema on BOTH delete paths, including the legacy one
     * that hands the handler no pre-resolved entity — there the register may be
     * unknown while the schema is not, and refusing the delete because the
     * register did not materialise would be a refusal for the wrong reason.
     *
     * Shares the caller's per-operation schema cache, so a batch of rows on one
     * schema costs one lookup. Returns null when the id is absent or does not
     * resolve; the caller decides what that means.
     *
     * @param string|int|null $schemaId    The schema id carried by the resolved row.
     * @param array           $schemaCache Cache of Schema entities keyed by int id.
     *
     * @return Schema|null The schema, or null when it cannot be established.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function loadRowSchema(string | int | null $schemaId, array &$schemaCache): ?Schema
    {
        if (is_numeric($schemaId) === false) {
            return null;
        }

        $schemaKey = (int) $schemaId;

        try {
            return $this->cachedDeleteSchema(schemaKey: $schemaKey, schemaCache: $schemaCache);
        } catch (\Throwable $schemaError) {
            $this->logUnresolvedRowSchema(schemaKey: $schemaKey, error: $schemaError);
            return null;
        }
    }//end loadRowSchema()

    /**
     * Log a candidate row whose schema could not be resolved.
     *
     * @param int        $schemaKey The schema id.
     * @param \Throwable $error     Why the lookup failed.
     *
     * @return void
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function logUnresolvedRowSchema(int $schemaKey, \Throwable $error): void
    {
        $this->logger->warning(
            message: '[ObjectService] Bulk delete could not resolve the schema of a candidate row',
            context: [
                'schemaId' => $schemaKey,
                'error'    => $error->getMessage(),
            ]
        );
    }//end logUnresolvedRowSchema()

    /**
     * Soft-delete all objects of one register and schema.
     *
     * @param RegisterSchemaRef $table The register and schema ids whose objects are deleted.
     *
     * @return (int|string[])[]
     *
     * @throws \Exception If the deletion operation fails
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    #[\Override]
    public function deleteObjectsOfTable(RegisterSchemaRef $table): array
    {
        return $this->deleteTableObjects(table: $table, hardDelete: false);
    }//end deleteObjectsOfTable()

    /**
     * Hard-delete (remove) all objects of one register and schema.
     *
     * @param RegisterSchemaRef $table The register and schema ids whose objects are deleted.
     *
     * @return (int|string[])[]
     *
     * @throws \Exception If the deletion operation fails
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    #[\Override]
    public function hardDeleteObjectsOfTable(RegisterSchemaRef $table): array
    {
        return $this->deleteTableObjects(table: $table, hardDelete: true);
    }//end hardDeleteObjectsOfTable()

    /**
     * Delete all objects of one register and schema through the schema teardown.
     *
     * @param RegisterSchemaRef $table      The register and schema ids whose objects are deleted.
     * @param bool              $hardDelete Remove the rows instead of marking them deleted.
     *
     * @return (int|string[])[]
     *
     * @throws \Exception If the deletion operation fails
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, schema_id: int}
     */
    private function deleteTableObjects(RegisterSchemaRef $table, bool $hardDelete): array
    {
        $schemaDeletionService = $this->container->get(SchemaTeardownInterface::class);

        return $schemaDeletionService->deleteObjectsBySchema(
            table: new RegisterSchemaRef(register: (int) $table->register, schema: (int) $table->schema),
            options: new TableDeletionOptions(hardDelete: $hardDelete, triggeredBy: SchemaTeardownInterface::TRIGGER_BULK_DELETE)
        );
    }//end deleteTableObjects()

    /**
     * Delete all objects belonging to a specific register
     *
     * Empties every magic table of every schema the register lists, in one
     * transaction, snapshotting each object to the audit trail first. Refuses the
     * whole request with ArchivalImmutableException, before touching any row, when
     * any of those schemas is archival. The work lives in SchemaDeletionService
     * (Compliance), reached through SchemaTeardownInterface and resolved lazily.
     *
     * @param int  $registerId The ID of the register whose objects should be deleted
     * @param bool $hardDelete Whether to force hard delete (default: false)
     *
     * @return (int|string[])[]
     *
     * @throws \OCA\OpenRegister\Exception\ArchivalImmutableException If any schema of the register is archival
     * @throws \Exception If the deletion operation fails (nothing is deleted)
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, register_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, register_id: int}
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The hard/soft toggle mirrors the mapper primitive it wraps.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-schema-wide-object-deletion-is-refused-on-an-archival-schema
     */
    #[\Override]
    public function deleteObjectsByRegister(int $registerId, bool $hardDelete=false): array
    {
        $register = $this->registerMapper->find(id: $registerId);
        $schemaDeletionService = $this->container->get(SchemaTeardownInterface::class);

        return $schemaDeletionService->deleteObjectsByRegister(
            register: $register,
            options: new TableDeletionOptions(hardDelete: $hardDelete)
        );
    }//end deleteObjectsByRegister()

    // =========================================================================
    // NEW HANDLER DELEGATION METHODS
    // =========================================================================

    /**
     * Get object contracts
     *
     * @param string $objectId Object ID or UUID
     * @param array  $filters  Filters for pagination
     *
     * @return (array|int|mixed)[] Contracts data
     *
     * @psalm-return array{results: array|mixed, total: int<0, max>, limit: 30|mixed, offset: 0|mixed}
     */
    #[\Override]
    public function getObjectContracts(string $objectId, array $filters=[]): array
    {
        return $this->read->relationHandler->getContracts(objectId: $objectId, filters: $filters);
    }//end getObjectContracts()

    /**
     * Get objects that this object uses (outgoing relations)
     *
     * @param string $objectId      Object ID or UUID
     * @param array  $query         Search query parameters
     * @param bool   $_rbac         Apply RBAC filters
     * @param bool   $_multitenancy Apply multitenancy filters
     *
     * @return array Results with object entities and pagination info.
     *
     * @throws \Exception If retrieval fails.
     *
     * @spec exclude One-line delegation to RelationHandler::getUses(); outgoing-relation behavior owned by nextcloud-entity-relations.
     */
    #[\Override]
    public function getObjectUses(
        string $objectId,
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true
    ): array {
        $lookup = (new RelationLookup(objectId: $objectId, query: $query))
            ->filteredBy(rbac: $_rbac, multitenancy: $_multitenancy)
            ->pinnedTo(registerId: $this->currentRegister?->getId(), schemaId: $this->currentSchema?->getId());
        return $this->read->relationHandler->getUses(lookup: $lookup);
    }//end getObjectUses()

    /**
     * Get objects that use this object (incoming relations)
     *
     * @param string $objectId      Object ID or UUID
     * @param array  $query         Search query parameters
     * @param bool   $_rbac         Apply RBAC filters
     * @param bool   $_multitenancy Apply multitenancy filters
     *
     * @return array Paginated results with referencing objects
     *
     * @throws \Exception If retrieval fails
     *
     * @spec exclude One-line delegation to RelationHandler::getUsedBy(); incoming-relation behavior owned by nextcloud-entity-relations.
     */
    #[\Override]
    public function getObjectUsedBy(
        string $objectId,
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true
    ): array {
        $lookup = (new RelationLookup(objectId: $objectId, query: $query))
            ->filteredBy(rbac: $_rbac, multitenancy: $_multitenancy)
            ->pinnedTo(registerId: $this->currentRegister?->getId(), schemaId: $this->currentSchema?->getId());
        return $this->read->relationHandler->getUsedBy(lookup: $lookup);
    }//end getObjectUsedBy()

    // =========================================================================
    // CRUD HANDLER DELEGATION METHODS
    // =========================================================================

    /**
     * List objects with filtering and pagination
     *
     * @param array $query         Search query parameters
     * @param bool  $_rbac         Apply RBAC filters
     * @param bool  $_multitenancy Apply multitenancy filters
     *
     * @return \OCA\OpenRegister\Db\ObjectEntity[]|int
     *
     * @throws \Exception If listing fails
     *
     * @psalm-return int<0, max>|list<\OCA\OpenRegister\Db\ObjectEntity>
     *
     * @spec exclude Facade alias delegating to searchObjects(); listing behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function listObjects(array $query=[], bool $_rbac=true, bool $_multitenancy=true): array|int
    {
        // REFACTORED: Removed CrudHandler (was unimplemented stub causing circular dependency).
        // Use searchObjects() for actual object listing.
        return $this->searchObjects(
            query: $query,
            _rbac: $_rbac,
            _multitenancy: $_multitenancy
        );
    }//end listObjects()

    /**
     * Create new object
     *
     * @param array $data          Object data
     * @param bool  $_rbac         Apply RBAC checks
     * @param bool  $_multitenancy Apply multitenancy filtering
     * @param ObjectAccess|null $access Which access checks apply; when given it is used instead of the two flags
     *
     * @return ObjectEntity Created object entity
     *
     * @throws \Exception If creation fails
     *
     * @spec exclude Facade delegating to saveObject(); create behavior owned by object-interactions / object-lifecycle.
     */
    #[\Override]
    public function createObject(
        array $data,
        bool $_rbac=true,
        bool $_multitenancy=true,
        ?ObjectAccess $access=null
    ): ObjectEntity {
        // REFACTORED: Removed CrudHandler (was unimplemented stub). Use saveObject() instead.
        return $this->saveObject(object: $data, _rbac: $_rbac, _multitenancy: $_multitenancy, access: $access);
    }//end createObject()

    /**
     * REPLACE an existing object's data wholesale. This does NOT merge.
     *
     * PUT semantics, inherited from `saveObject()`: `$data` becomes the object's
     * data in full, so a stored property absent from `$data` is written away
     * rather than left alone. The stored object is read only for where it lives,
     * never merged, so a one-key payload stores a one-key object and reports success.
     *
     * Callers holding a PARTIAL payload want `patchObject()`, which reads,
     * merges and then saves. Both are published on `ObjectServiceInterface`;
     * the contract's docblock for this method used to say "apply a partial
     * update", which is the opposite of the behaviour and is what sent at least
     * one consuming app down the erasing path.
     *
     * Replace semantics are deliberate and must not change: existing callers
     * pass a complete object and rely on an omitted property being cleared.
     *
     * @param string $objectId      Object ID or UUID
     * @param array  $data          The object's COMPLETE new data. Anything omitted is dropped.
     * @param bool   $_rbac         Apply RBAC checks; passed to the save as saveObject() takes it
     * @param bool   $_multitenancy Apply multitenancy filtering; passed to the save as saveObject() takes it
     * @param ObjectAccess|null $access Which access checks apply; when given it is used instead of the two flags
     *
     * @return ObjectEntity Replaced object entity
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException If no object answers to the identifier
     * @throws \Exception If update fails
     *
     * @see self::patchObject() for the merging counterpart.
     *
     * @spec exclude Facade delegating to saveObject() with id; update behavior owned by object-interactions / object-lifecycle.
     */
    #[\Override]
    public function updateObject(
        string $objectId,
        array $data,
        bool $_rbac=true,
        bool $_multitenancy=true,
        ?ObjectAccess $access=null
    ): ObjectEntity {
        $access ??= ObjectAccess::fromFlags(rbac: $_rbac, multitenancy: $_multitenancy);

        // The save is addressed at the stored row's own register and schema, so it
        // neither inherits the service's last context nor turns into a create elsewhere.
        $stored = $this->objectMapper->find(
            identifier: $objectId,
            _rbac: $access->checksRbac(),
            _multitenancy: $access->scopesTenancy()
        );

        $data['id'] = ($stored->getUuid() ?? $objectId);
        return $this->saveObject(
            object: $data,
            options: self::storedRowSaveOptions(stored: $stored),
            _rbac: $access->checksRbac(),
            _multitenancy: $access->scopesTenancy()
        );
    }//end updateObject()

    /**
     * Save options addressed at a stored row's own register and schema.
     *
     * @param ObjectEntity $stored The stored row.
     *
     * @return ObjectSaveOptions The options.
     *
     * @spec exclude Private step of updateObject(); update behavior owned by object-interactions / object-lifecycle.
     */
    private static function storedRowSaveOptions(ObjectEntity $stored): ObjectSaveOptions
    {
        return new ObjectSaveOptions(
            target: new ObjectFindTarget(register: $stored->getRegister(), schema: $stored->getSchema())
        );
    }//end storedRowSaveOptions()

    /**
     * Patch an existing object (PATCH-semantic partial update).
     *
     * This is the fleet's supported PATCH-semantic write path. `saveObject()` is
     * PUT-semantic — a property absent from the payload is written as null — so
     * every partial-write caller either merges first or silently nulls live
     * data. That merge belongs here, once, rather than in each caller.
     *
     * MERGE RULES (RFC 7386 shaped):
     *  - a key present with a non-null value overwrites the stored value;
     *  - a key absent from the payload leaves the stored value untouched;
     *  - a key present with an explicit `null` clears the stored value, so
     *    "unset this" is expressible and distinguishable from "not mentioned";
     *  - two associative arrays merge recursively on the same three rules;
     *  - lists (JSON arrays) are replaced wholesale, never element-merged —
     *    there is no stable identity to merge elements on and a positional
     *    merge corrupts any reordered list.
     *
     * The identifier is NOT cast to int. It is resolved as a uuid, a slug or a
     * numeric id, scoped to exactly one magic table when both the register and
     * the schema of the patch target are supplied (the #1638 defect class).
     *
     * The merged result goes through `saveObject()`, so schema validation, the
     * audit trail and event dispatch all apply — a patch is a save of a
     * different shape, not a privileged shortcut around one.
     *
     * @param PublishedObjectPatch $patch         The object id, uuid or slug, the partial data to merge, the
     *                                            optional register and schema scope, and the explicit acting
     *                                            user forwarded to `saveObject()`. Non-HTTP callers (cron, flow
     *                                            runs, import pipelines) MUST set one to avoid the default-deny
     *                                            fall-through.
     * @param bool                 $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool                 $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return ObjectEntity Patched object entity
     *
     * @throws \Exception If patch fails
     *
     * @spec openspec/specs/flow-object-write-node/spec.md
     */
    #[\Override]
    public function patchObject(PublishedObjectPatch $patch, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity
    {
        $access = new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy);
        return $this->preservingScope(operation: fn (): ObjectEntity => $this->patchWithinScope(patch: $patch, access: $access));
    }//end patchObject()

    /**
     * Apply one patch in the scope patchObject() keeps: resolve the target, merge the change and save it.
     *
     * A PATCH SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER. The saveObject() it delegates
     * to restores too, so without preservingScope() the only context left behind would be the
     * one this patch set itself. See restoreScopeContext().
     *
     * @param PublishedObjectPatch $patch  The object, the change, where to find it and who acts.
     * @param AccessFlags          $access The caller's RBAC and multitenancy flags.
     *
     * @return ObjectEntity The saved object.
     *
     * @throws \Exception If the object is not found or the save fails.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function patchWithinScope(PublishedObjectPatch $patch, AccessFlags $access): ObjectEntity
    {
        // Resolve the caller's scope onto the service context first, so the
        // lookup below and the save that follows both see the same one.
        $this->setContextFromParameters(register: $patch->target->register, schema: $patch->target->schema);

        $existing = $this->findPatchTarget(patch: $patch, access: $access);

        // Address the save at the object we actually resolved, not at whatever
        // form of the identifier the caller happened to hold.
        $merged       = $this->patchedBody(existing: $existing, data: $patch->data);
        $merged['id'] = ($existing->getUuid() ?? $patch->objectId);

        return $this->saveObject(
            object: $merged,
            options: new ObjectSaveOptions(target: $patch->target, actor: new SaveActor(currentUser: $patch->currentUser)),
            _rbac: $access->rbac,
            _multitenancy: $access->multitenancy
        );
    }//end patchWithinScope()

    /**
     * Finds the stored object a patch applies to.
     *
     * A scoped lookup when both halves of the scope are known: that targets exactly one
     * magic table. Otherwise the legacy cross-table resolve, which every existing caller
     * relies on. The identifier is passed through unchanged: casting a uuid to int
     * resolves to an unrelated row.
     *
     * The lookup runs under the caller's own RBAC and multitenancy flags, the same ones
     * the save gets: a system caller (`_rbac: false`) must find a row its acting user
     * may not read, or the patch 404s before the save is ever asked.
     *
     * @param PublishedObjectPatch $patch  The identifier the caller holds and the register and schema the call names.
     * @param AccessFlags          $access The caller's RBAC and multitenancy flags.
     *
     * @return ObjectEntity The stored object.
     *
     * @spec exclude Private step of patchObject(); the rights are checked by the saveObject() it ends in.
     */
    private function findPatchTarget(PublishedObjectPatch $patch, AccessFlags $access): ObjectEntity
    {
        [$scopedRegister, $scopedSchema] = $this->patchLookupScope(patch: $patch);

        return $this->objectMapper->find(
            identifier: $patch->objectId,
            register: $scopedRegister,
            schema: $scopedSchema,
            _rbac: $access->rbac,
            _multitenancy: $access->multitenancy
        );
    }//end findPatchTarget()

    /**
     * The register and schema a patch lookup is scoped to: the current ones when the
     * call names both, else none.
     *
     * @param PublishedObjectPatch $patch The register and schema the call names.
     *
     * @return array{0: mixed, 1: mixed} The register and schema, or two nulls.
     *
     * @spec exclude Private step of patchObject(); the rights are checked by the saveObject() it ends in.
     */
    private function patchLookupScope(PublishedObjectPatch $patch): array
    {
        if ($patch->target->register !== null && $patch->target->schema !== null) {
            return [$this->currentRegister, $this->currentSchema];
        }

        return [null, null];
    }//end patchLookupScope()

    /**
     * Merges a patch over the stored data and re-encodes what the read decoded.
     *
     * A `type: string` property whose stored value looks like JSON comes back from
     * getObject() as an ARRAY (SchemaTypeConverter::convertString), and feeding that array
     * back in makes validation refuse a patch that never mentioned the property. Only keys
     * the caller did NOT supply are restored: a value the caller sent is theirs, and the
     * write has to judge it as sent.
     *
     * @param ObjectEntity $existing The stored object.
     * @param array        $data     The fields the caller supplied.
     *
     * @phpstan-param array<string, mixed> $data
     * @psalm-param   array<string, mixed> $data
     *
     * @return array The body to save.
     *
     * @phpstan-return array<string, mixed>
     * @psalm-return   array<string, mixed>
     *
     * @spec exclude Private step of patchObject(); merge behaviour owned by PatchDataMerge.
     */
    private function patchedBody(ObjectEntity $existing, array $data): array
    {
        $merged = (new PatchDataMerge())->merge(stored: (array) $existing->getObject(), patch: $data);

        $restorer = $this->stringTypeRestorer(existing: $existing);
        if ($restorer === null) {
            return $merged;
        }

        return $restorer['converter']->restoreStringTypedValues(
            data: $merged,
            properties: array_diff_key(($restorer['schema']->getProperties() ?? []), $data)
        );
    }//end patchedBody()

    /**
     * The schema and converter that restore string-typed values, when both can be had.
     *
     * `SchemaTypeConverter::restoreStringTypedValues()` owns the rule. All this does is
     * find the schema whose property declarations say which keys are string-typed.
     *
     * The schema lookup runs with RBAC and multitenancy off: it reads type declarations
     * to persist an object correctly, not data on the caller's behalf, and `saveObject()`
     * still applies every check to the write itself. Leaving them on would make the repair
     * depend on the caller's schema permissions, so the defect would come back for exactly
     * the callers least able to diagnose it.
     *
     * If the schema or the converter cannot be resolved the data stays unchanged, which
     * leaves the pre-existing loud validation refusal in place. That is the intended
     * failure direction: never swallow, never silently rewrite. A container may also answer
     * with something other than a converter, or with nothing at all; calling a method on
     * null would turn a patch into a fatal.
     *
     * @param ObjectEntity $existing The object as it was read.
     *
     * @return array{schema: Schema, converter: SchemaTypeConverter}|null The pair, or null.
     *
     * @spec openspec/specs/schema-driven-read-coercion/spec.md
     */
    private function stringTypeRestorer(ObjectEntity $existing): ?array
    {
        $schemaId = $existing->getSchema();
        if ($schemaId === null) {
            return null;
        }

        $pair = $this->loadStringRestorerPair(schemaId: $schemaId);
        if ($pair === null || ($pair['converter'] instanceof SchemaTypeConverter) === false) {
            return null;
        }

        return $pair;
    }//end stringTypeRestorer()

    /**
     * Load an object's schema and the container's type converter, logging a failure.
     *
     * @param int|string $schemaId The object's schema id.
     *
     * @return array{schema: Schema, converter: mixed}|null The schema and what the container returned, or null.
     *
     * @spec openspec/specs/schema-driven-read-coercion/spec.md
     */
    private function loadStringRestorerPair(int | string $schemaId): ?array
    {
        try {
            return [
                'schema'    => $this->schemaMapper->find($schemaId, _rbac: false, _multitenancy: false),
                'converter' => $this->container->get(SchemaTypeConverter::class),
            ];
        } catch (\Throwable $restoreError) {
            $this->logStringRestoreFailure(schemaId: $schemaId, error: $restoreError);
            return null;
        }
    }//end loadStringRestorerPair()

    /**
     * Records that string-typed values could not be restored before a save.
     *
     * @param int|string $schemaId The schema of the object.
     * @param \Throwable $error    What went wrong.
     *
     * @return void
     *
     * @spec exclude Logging step of patchObject(); no business rule.
     */
    private function logStringRestoreFailure(int | string $schemaId, \Throwable $error): void
    {
        $this->logger->warning(
            message: '[ObjectService] Could not restore string-typed values before the save',
            context: [
                'file' => __FILE__,
                'line' => __LINE__,
                'schema' => $schemaId,
                'exception' => $error->getMessage(),
            ]
        );
    }//end logStringRestoreFailure()

    // =========================================================================
    // MERGE/MIGRATE HANDLER DELEGATION METHODS
    // =========================================================================

    /**
     * Merge objects using MergeHandler.
     *
     * @param string $sourceObjectId Source object ID
     * @param array  $mergeData      Merge data
     *
     * @return array Merge result with details
     *
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex merge logic delegated to handler
     * @SuppressWarnings(PHPMD.NPathComplexity)       Many merge scenarios handled by handler
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Merge operations require comprehensive handling
     *
     * @spec exclude One-line delegation to MergeHandler::mergeObjects(); merge logic owned by the handler.
     */
    #[\Override]
    public function mergeObjects(string $sourceObjectId, array $mergeData): array
    {
        return $this->removal->mergeHandler->mergeObjects(sourceObjectId: $sourceObjectId, mergeData: $mergeData);
    }//end mergeObjects()

    /**
     * Validate objects by schema using ValidationHandler (for testing - does not save).
     *
     * @param int $schemaId Schema ID
     *
     * @return array Validation result with valid and invalid objects
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function validateObjectsBySchema(int $schemaId): array
    {
        return $this->validationHandler->validateObjectsBySchema(schemaId: $schemaId, saveCallback: [$this, 'saveObject']);
    }//end validateObjectsBySchema()

    /**
     * Validate and save one page of a register and schema's objects; an unbounded query processes them all.
     *
     * @param RegisterSchemaRef $table The register and schema ids.
     * @param ListQuery         $query The page: its limit (or unbounded) and offset.
     *
     * @return array{processed: int, updated: int, failed: int, total: int, errors: array} Validation statistics
     *
     * @spec exclude Delegation to ValidationHandler::validateAndSaveObjectsBySchema() with a saveObject callback; handler owns the loop.
     */
    #[\Override]
    public function validateAndSaveTable(RegisterSchemaRef $table, ListQuery $query): array
    {
        return $this->validationHandler->validateAndSaveObjectsBySchema(
            revalidation: new SchemaRevalidation(table: $table, query: $query, saveCallback: [$this, 'saveObject'])
        );
    }//end validateAndSaveTable()

    /**
     * Reset the current register, schema, and object context.
     *
     * Called by external apps (e.g. OpenConnector) before performing a fresh
     * lookup to prevent stale context from a previous request bleeding through.
     *
     * @return void
     *
     * @spec exclude Context-reset setter nulling the current register/schema/object fields; no business rule.
     *
     * @orphaned-write-capability exclude Live, called only from a sibling repo.
     *   openconnector's EndpointService calls it from six sites (lines 1480,
     *   2741, 2750, 3227, 3229 and 3684) before each fresh lookup. CI checks
     *   out this repo alone, so the caller index cannot see them and the method
     *   reads as dead. This is the exact case hydra#106 recorded against this
     *   very method: acting on that verdict would have broken endpoint
     *   rendering.
     */
    #[\Override]
    public function clearCurrents(): void
    {
        $this->currentRegister  = null;
        $this->currentSchema    = null;
        $this->currentSchemaRef = null;
        $this->currentObject    = null;
    }//end clearCurrents()

    /**
     * Return the internal object-validation handler.
     *
     * Exposed so adapters and external services can run validation without
     * depending on ObjectService internals directly.
     *
     * @return ValidateObjectInterface
     */
    #[\Override]
    public function getValidateHandler(): ValidateObjectInterface
    {
        return $this->validateHandler;
    }//end getValidateHandler()

    /**
     * Return a mapper-like adapter scoped to the given register and schema.
     *
     * Allows external apps to interact with OpenRegister objects through a
     * familiar mapper contract without depending on ObjectService internals.
     *
     * A register or schema may be named by id, uuid or slug: a non-numeric
     * string is resolved through its mapper and the adapter is scoped to the
     * id it names. A register string that resolves to nothing (e.g. the type
     * hint 'objectEntity' passed by OpenConnector) still gives the unscoped
     * adapter, so find() searches globally, but it is logged: a mistyped slug
     * no longer widens every later query in silence.
     *
     * @param int|string|null $register Register id, uuid or slug, or a type-hint string.
     * @param int|string|null $schema   Schema id, uuid or slug.
     *
     * @return ObjectServiceMapperAdapter
     *
     * @spec exclude Factory accessor returning a register/schema-scoped mapper adapter for external callers; no business rule.
     * @see  https://github.com/ConductionNL/openregister/issues/2434
     */
    public function getMapper(int|string|null $register=null, int|string|null $schema=null): ObjectServiceMapperAdapter
    {
        $registerId = $this->mapperScopeId(kind: 'register', ref: $register);
        if ($register !== null && $registerId === null) {
            // Not a register this instance knows: a type hint such as 'objectEntity'.
            // Keep today's unconstrained adapter, so find() searches everywhere.
            return new ObjectServiceMapperAdapter(objectService: $this, register: null, schema: null);
        }

        return new ObjectServiceMapperAdapter(
            objectService: $this,
            register: $registerId,
            // An unresolved schema ref stays as given: the read path resolves it
            // again and answers 'not found' instead of widening to the register.
            schema: ($this->mapperScopeId(kind: 'schema', ref: $schema) ?? $schema)
        );
    }//end getMapper()

    /**
     * The id a getMapper() register or schema argument names.
     *
     * Numbers and numeric strings are ids as they are; any other string is
     * resolved as an id, uuid or slug. A string that resolves to nothing is
     * logged and gives null.
     *
     * @param string          $kind 'register' or 'schema'.
     * @param int|string|null $ref  The caller's argument.
     *
     * @return int|string|null The id, or null when the argument names nothing.
     *
     * @spec exclude Private step of getMapper(); see openregister#2434.
     */
    private function mapperScopeId(string $kind, int|string|null $ref): int|string|null
    {
        if ($ref === null || is_int($ref) === true || is_numeric($ref) === true) {
            return $ref;
        }

        return $this->mapperScopeEntityId(kind: $kind, ref: $ref);
    }//end mapperScopeId()

    /**
     * The id of the register or schema a non-numeric reference names; null
     * when it names none or several.
     *
     * @param string $kind 'register' or 'schema'.
     * @param string $ref  The slug or other reference.
     *
     * @return int|null The id, or null.
     */
    private function mapperScopeEntityId(string $kind, string $ref): ?int
    {
        try {
            $entity = match ($kind) {
                'register' => $this->registerMapper->find(id: $ref, _rbac: false, _multitenancy: false),
                default => $this->schemaMapper->find(id: $ref, _rbac: false, _multitenancy: false),
            };
            return $entity->getId();
        } catch (OcpDoesNotExistException | \OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
            $this->logUnscopedMapperRef(kind: $kind, ref: $ref, error: $e);
            return null;
        }
    }//end mapperScopeEntityId()

    /**
     * Log a reference that names no single register or schema.
     *
     * @param string     $kind  'register' or 'schema'.
     * @param string     $ref   The slug or other reference.
     * @param \Exception $error The lookup's refusal.
     *
     * @return void
     *
     * @spec exclude Private step of getMapper(); see openregister#2434.
     */
    private function logUnscopedMapperRef(string $kind, string $ref, \Exception $error): void
    {
        $this->logger->warning(
            message: '[ObjectService] getMapper(): {kind} "{ref}" names no single {kind}; the adapter is not scoped by it',
            context: ['kind' => $kind, 'ref' => $ref, 'reason' => $error->getMessage()]
        );
    }//end logUnscopedMapperRef()
}//end class
