<?php

/**
 * ObjectsController
 *
 * Controller for managing object operations in the OpenRegister app.
 * Provides CRUD functionality for objects within registers and schemas.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\CrossTableTargets;
use OCA\OpenRegister\Controller\Support\MalformedJsonBody;
use OCA\OpenRegister\Controller\Support\RawRequestBody;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\Object\DraftAccess;
use OCA\OpenRegister\Service\Object\ScopedObjectFindOptions;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Controller\Support\DraftVersionRead;
use OCA\OpenRegister\Controller\Support\DraftKeysOnList;
use OCA\OpenRegister\Controller\Support\DraftKeysRequest;
use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\FormerSlugSignal;
use OCA\OpenRegister\Controller\Support\ConflictTrail;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\EmptyValueStripper;
use OCA\OpenRegister\Controller\Support\SyncWatermark;
use OCA\OpenRegister\Controller\Support\JsonLinesScan;
use OCA\OpenRegister\Controller\Support\ListingSyncParams;
use OCA\OpenRegister\Controller\Support\StreamedTextResponse;
use OCA\OpenRegister\Controller\Support\ObjectCountScope;
use OCA\OpenRegister\Controller\Support\ObjectDeleteRoute;
use OCA\OpenRegister\Controller\Support\ObjectGovernanceServices;
use OCA\OpenRegister\Controller\Support\CopyRun;
use OCA\OpenRegister\Controller\Support\ObjectCreate;
use OCA\OpenRegister\Controller\Support\ObjectCreateControls;
use OCA\OpenRegister\Controller\Support\ObjectReadOptions;
use OCA\OpenRegister\Controller\Support\ObjectRequestParams;
use OCA\OpenRegister\Controller\Support\ObjectShow;
use OCA\OpenRegister\Controller\Support\LinkedDataServices;
use OCA\OpenRegister\Controller\Support\RelationUrlStamper;
use OCA\OpenRegister\Controller\Support\GeoListingParams;
use OCA\OpenRegister\Controller\Support\GeoServices;
use OCA\OpenRegister\Controller\Support\ValidationWindow;
use OCA\OpenRegister\Controller\Support\ObjectsControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectReadBatch;
use OCA\OpenRegister\Controller\Support\ObjectReadControllers;
use OCA\OpenRegister\Controller\Support\ObjectReadRateLimit;
use OCA\OpenRegister\Controller\Support\ObjectReadResult;
use OCA\OpenRegister\Controller\Support\MagicMappedTable;
use OCA\OpenRegister\Controller\Support\ObjectsRouteScope;
use OCA\OpenRegister\Controller\Support\ObjectsTableRead;
use OCA\OpenRegister\Controller\Support\ObjectTarget;
use OCA\OpenRegister\Controller\Support\ObjectUpdate;
use OCA\OpenRegister\Controller\Support\ObjectVersionGuard;
use OCA\OpenRegister\Controller\Support\ReferenceOptionsAnswer;
use OCA\OpenRegister\Controller\Support\ReferenceOptionsAsk;
use OCA\OpenRegister\Controller\Support\ResultWindow;
use OCA\OpenRegister\Controller\Support\SentWrite;
use OCA\OpenRegister\Controller\Support\WriteFailureAnswer;
use OCA\OpenRegister\Controller\Support\ShowServices;
use OCA\OpenRegister\Controller\Support\ShownEntity;
use OCA\OpenRegister\Controller\Support\VersionClaim;
use OCA\OpenRegister\Controller\Support\WriteCaller;
use OCA\OpenRegister\Controller\Support\StringTypedPatch;
use OCA\OpenRegister\Controller\Support\RenderedObjectUuids;
use OCA\OpenRegister\Controller\Trait\ResolvesRegisterAndSchemaTrait;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Kernel\Contracts\ObjectVectorizerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectPresenceInterface;
use OCA\OpenRegister\Kernel\Contracts\PortalPropertyScopedControllerInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AppendOnlyException;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\DuplicateBlockedException;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\ActingHumanRefusedException;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ObjectExistsException;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotFoundException;
use OCA\OpenRegister\Exception\SourcedObjectNotFoundException;
use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Exception\TranslationTargetConflictException;
use OCA\OpenRegister\Exception\OrganisationFromPropertyException;
use OCA\OpenRegister\Exception\PropertyWriteNotAuthorizedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Hinge\InheritedGeoCollectorInterface;
use OCA\OpenRegister\Service\Hinge\ReferencedByRequest;
use OCA\OpenRegister\Service\Hinge\ReferencedByServiceInterface;
use OCA\OpenRegister\Service\Object\ListFacetCache;
use OCA\OpenRegister\Service\Object\MoveAddress;
use OCA\OpenRegister\Service\Object\ObjectKeyResolver;
use OCA\OpenRegister\Service\Object\ObjectCopyLinks;
use OCA\OpenRegister\Service\Object\ObjectMove;
use OCA\OpenRegister\Service\Object\QueryHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Kernel\Contracts\ObjectMigration;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use OCA\OpenRegister\Service\Object\UpsertOnKeyException;
use OCA\OpenRegister\Service\Object\UpsertOnKeyRequest;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use OCA\OpenRegister\Service\ObjectSource\DbalWriteException;
use OCA\OpenRegister\Service\ObjectHandlerAccessInterface;
use OCA\OpenRegister\Service\Geo\GeocodeOptions;
use OCA\OpenRegister\Service\Object\PaginationLinks;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectListingInterface;
use OCA\OpenRegister\Kernel\Contracts\ControllerMiddlewareReplayInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadStateServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionDefaultRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldChangeCodes;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangeReportingControllerInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\Search\HistoryPredicateInterface;
use OCA\OpenRegister\Service\Search\SearchGrammar;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Event\ObjectWriteRequestEvent;
use OCA\OpenRegister\Support\FilterParams;
use OCA\OpenRegister\Support\UnknownFilterKeys;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IGroupManager;
use OCP\IRequest;
use OCA\OpenRegister\Service\Resilience\Sheddable;
use OCP\IUserSession;
use OCP\Security\RateLimiting\ILimiter;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\UnlockRequest;
use OCA\OpenRegister\Service\Object\VerbListing;
use OCA\OpenRegister\Service\Object\CopyPayload;
use RuntimeException;

/**
 * Objects controller for OpenRegister
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ElseExpression)           File upload extraction requires conditional branching
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)    Complex file upload handling with multiple formats
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
class ObjectsController extends Controller implements
	SchemaChangeReportingControllerInterface,
	\OCA\OpenRegister\Kernel\Contracts\Core\ShapesGraphAdvertisingControllerInterface,
	PortalPropertyScopedControllerInterface,
	ObjectListingInterface
{
	use \OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
	use ResolvesRegisterAndSchemaTrait;

	/**
	 * The `@`-prefixed body keys a client is allowed to send.
	 *
	 * Everything else starting with `@` is server-managed metadata and is
	 * dropped here. The list exists because dropping is SILENT: a key nobody
	 * allows through is not refused, it simply never reaches the save, and the
	 * caller reads a 200 on a field that was never stored. `@notSupplied` was
	 * exactly that on its first day: the handler enforced it, the validator
	 * excused it, the object stored it, and this filter removed it from every
	 * create, update and patch before any of that ran.
	 *
	 * @var array<int, string>
	 */
	private const SUBMITTABLE_RESERVED_KEYS = ['@self', Schema::NOT_SUPPLIED_KEY];

	/**
	 * The most bytes of a request body read raw for its declared register/schema values.
	 *
	 * @var int
	 */
	private const RAW_BODY_MAX_BYTES = 16777216;

	/**
	 * The `@self` fields clients must never supply: they are set server-side.
	 *
	 * @var list<string>
	 */
	private const SERVER_MANAGED_SELF_KEYS = [
		'owner',
		'organisation',
		'authorization',
		'groups',
		'application',
		'folder',
		'_autoGeneratedUuid',
		\OCA\OpenRegister\Service\WriteCause::CLIENT_ATTEMPT_KEY,
	];

	/**
	 * The `_extend` name that asks a single read for `@self.unreadCounts`, the per-tab badge counts.
	 *
	 * @var string
	 */
	public const UNREAD_COUNTS_EXTEND = '@self.unreadCounts';

	/**
	 * The `_extend` name that asks a single read for `@self.actions`, the actions the caller may take.
	 *
	 * @var string
	 */
	public const ACTIONS_EXTEND = '@self.actions';

	/**
	 * Reads the request body raw; replaced in tests.
	 *
	 * @var RawRequestBody|null
	 */
	private ?RawRequestBody $rawRequestBody = null;

	/**
	 * Request parameters the listing of the current call must not read as filters.
	 *
	 * Set by renderScopedListing() around its listing (a geo-search withholds its body), empty otherwise.
	 *
	 * @var array<int, string>
	 */
	private array $withheldListParams = [];

	/**
	 * Whether show() is already reading an object at the address it moved to.
	 *
	 * @var bool
	 */
	private bool $followingMove = false;

	/**
	 * The container.
	 *
	 * @var ContainerInterface
	 */
	private readonly ContainerInterface $container;

	/**
	 * The object service.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * The user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * The group manager.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * The controller's injected services.
	 *
	 * @var ObjectsControllerServices
	 */
	private readonly ObjectsControllerServices $services;

	/**
	 * The recovery window, uniqueness, purpose and history services.
	 *
	 * @var ObjectGovernanceServices
	 */
	private readonly ObjectGovernanceServices $governance;

	/**
	 * The linked data services.
	 *
	 * @var LinkedDataServices
	 */
	private readonly LinkedDataServices $linkedData;

	/**
	 * The geo services.
	 *
	 * @var GeoServices
	 */
	private readonly GeoServices $geo;

	/**
	 * Constructor for the ObjectsController
	 *
	 * @param string $appName The name of the app
	 * @param IRequest $request The request object
	 * @param ControllerSession $session Session, group manager and logger.
	 * @param ObjectsControllerServices $services The objects controller services.
	 *
	 * @return void
	 */
	public function __construct(string $appName, IRequest $request, ControllerSession $session, ObjectsControllerServices $services) {
		parent::__construct(appName: $appName, request: $request);
		$this->services = $services;
		$this->governance = $services->governance;
		$this->linkedData = $services->extensions->linkedData;
		$this->geo = $services->extensions->geo;
		$this->container = $services->extensions->container;
		$this->objectService = $services->store->objectService;
		$this->userSession = $session->userSession;
		$this->groupManager = $session->groupManager;
		$this->logger = $session->logger;
	}//end __construct()

	/**
	 * The version check every write path asks before it writes.
	 *
	 * @return ObjectVersionGuard The guard for this request.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-every-write-path-asserts-the-expected-version-req-cso-003
	 */
	private function versionGuard(): ObjectVersionGuard {
		return new ObjectVersionGuard(
			claim: new VersionClaim(request: $this->request),
			container: $this->container,
			trail: new ConflictTrail(auditTrail: $this->services->store->auditTrailMapper, logger: $this->logger),
			logger: $this->logger
		);
	}//end versionGuard()

	/**
	 * The refusal body for an object that is in the trash rather than absent.
	 *
	 * Returns null when the identifier resolves to nothing at all, so a
	 * genuine miss keeps the answer it always had. The lookup is deliberately
	 * separate from the read above: the read excludes deleted rows by design,
	 * and widening it would leak soft-deleted content into every list.
	 *
	 * SCOPED EXACTLY AS THE READ IT STANDS IN FOR. This used to look up a bare
	 * uuid with `_rbac: false` and `_multitenancy: false` and no register
	 * constraint at all, which made it strictly more permissive than the read
	 * it is a fallback message for. `show()` reaches it precisely when the
	 * scoped find() answered null - the case show()'s own docblock says must be
	 * a bare 404, "so an unauthorized caller cannot distinguish 'exists but
	 * forbidden' from 'does not exist'". A caller in one organisation could name
	 * any uuid from any other and be told, in a 404-shaped body, that the object
	 * exists, that it is in the trash, and exactly when it stops being
	 * restorable. The register and schema in the URL were not even used to
	 * constrain it, so any uuid from any tenant worked the same way.
	 *
	 * The caller's own flags are passed in rather than assumed, so an admin -
	 * who reads exempt on the primary path - still gets the helpful answer.
	 *
	 * @param ObjectShow           $show    The identifier the caller asked for, and the register named in the
	 *                                      URL (when numeric), so the answer cannot wander.
	 * @param array<string, mixed> $context The lookup of {@see self::trashedContext()}, read once per miss.
	 *
	 * @return array<string, mixed>|null The refusal body, or null when the object does not exist.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function deletedRefusal(ObjectShow $show, array $context): ?array {
		$deleted = $this->trashedInUrlRegister(show: $show, context: $context);
		if ($this->governance->windowService === null || $deleted === null) {
			return null;
		}

		return $this->governance->windowService->refusalBody(
			object: $deleted,
			schema: ($context['schema'] ?? null)
		);
	}//end deletedRefusal()

	/**
	 * The object asked for, looked up across every source with deleted rows
	 * included, under the caller's own posture. One search answers the whole
	 * miss path: it is empty when the object exists nowhere for this caller, so
	 * neither the moved lookup nor the trash refusal needs a search of its own.
	 *
	 * @param ObjectShow        $show The identifier.
	 * @param ObjectReadOptions $read The caller's own RBAC and tenancy posture.
	 *
	 * @return array<string, mixed> The lookup context, or an empty array when it cannot be read.
	 */
	private function trashedContext(ObjectShow $show, ObjectReadOptions $read): array {
		try {
			$magicMapper = $this->container->get(\OCA\OpenRegister\Db\MagicMapperInterface::class);
			return $magicMapper->findAcross(
				find: new MagicIdentifierFind(identifier: $show->id, includeDeleted: true),
				_rbac: $read->scoped,
				_multitenancy: $read->scoped
			);
		} catch (\Throwable $e) {
			return [];
		}
	}//end trashedContext()

	/**
	 * The soft-deleted object of the lookup, when it lives in the register named in the URL.
	 *
	 * A trashed object of another register stays a plain miss: the URL register bounds the answer.
	 *
	 * @param ObjectShow           $show    The identifier and the register named in the URL.
	 * @param array<string, mixed> $context The lookup of {@see self::trashedContext()}.
	 *
	 * @return ObjectEntity|null The trashed object, or null.
	 */
	private function trashedInUrlRegister(ObjectShow $show, array $context): ?ObjectEntity {
		$deleted = ($context['object'] ?? null);
		if (($deleted instanceof ObjectEntity) === false || $deleted->isSoftDeleted() === false) {
			return null;
		}

		if (self::outsideUrlRegister(show: $show, object: $deleted) === true) {
			return null;
		}

		return $deleted;
	}//end trashedInUrlRegister()

	/**
	 * Whether the object lives in another register than the numeric one named in the URL.
	 *
	 * @param ObjectShow   $show   The identifier and the register named in the URL.
	 * @param ObjectEntity $object The object found.
	 *
	 * @return bool True when the URL names a register the object is not in.
	 */
	private static function outsideUrlRegister(ObjectShow $show, ObjectEntity $object): bool {
		$scope = self::numericRegisterScope(show: $show);

		return $scope !== null && (int)$object->getRegister() !== $scope;
	}//end outsideUrlRegister()

	/**
	 * The register named in the URL as an id scope, or null when it is not numeric.
	 *
	 * @param ObjectShow $show The identifier and the register named in the URL.
	 *
	 * @return int|null The register id.
	 */
	private static function numericRegisterScope(ObjectShow $show): ?int {
		if (is_numeric($show->resolved['register']) === true) {
			return (int)$show->resolved['register'];
		}

		return null;
	}//end numericRegisterScope()

	/**
	 * Check if the current user is in the admin group.
	 *
	 * This helper method determines if the current logged-in user belongs to the 'admin' group,
	 * which allows bypassing RBAC and multitenancy restrictions.
	 *
	 * The bypass is deliberate instance-administrator behaviour: on this controller's object
	 * routes (listing, cross-table search, read, write) a Nextcloud administrator sees and edits
	 * the objects of every organisation. The `multitenancy.saasMode` and
	 * `multitenancy.adminOverride` settings do not narrow it; they govern the organisation
	 * filter of callers that reach the mapper with multitenancy on. A request made with a
	 * scoped token is never treated as an administrator.
	 *
	 * @return bool True if user is admin, false otherwise
	 *
	 * @psalm-return   bool
	 * @phpstan-return bool
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function isCurrentUserAdmin(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		// A request made with a scoped token is a scoped caller, its administrator included:
		// skipping the rules would also skip the token's ceiling.
		if ($this->tokenGrantBound() === true) {
			return false;
		}

		return AdministratorCheck::isAdministrator(groupManager: $this->groupManager, user: $user);
	}//end isCurrentUserAdmin()

	/**
	 * Whether the request carries a token grant.
	 *
	 * @return bool True when a scoped token or Consumer grant is bound to this request.
	 *
	 * @spec openspec/changes/archive/2026-12-05-scoped-api-tokens/tasks.md#2-1b
	 */
	private function tokenGrantBound(): bool {
		try {
			$source = $this->container->get(TokenGrantSource::class);
		} catch (\Throwable) {
			return false;
		}

		return $source instanceof TokenGrantSource && $source->current() !== null;
	}//end tokenGrantBound()

	/**
	 * Whether the current request asks for JSON-LD output via content negotiation.
	 *
	 * Null-safe: when the JSON-LD services are not wired (e.g. minimal DI in a
	 * test harness) this always returns false and the default JSON path is kept.
	 *
	 * @return bool True when JSON-LD output is requested and available.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	private function wantsJsonLd(): bool {
		if ($this->linkedData->jsonLdSerializer === null) {
			return false;
		}

		return $this->linkedData->jsonLdSerializer->wantsJsonLd(request: $this->request);
	}//end wantsJsonLd()

	/**
	 * Decorate an already-rendered single-object array as a JSON-LD JSONResponse.
	 *
	 * The serializer wraps the rendered array only — it introduces no second
	 * data path, so RBAC / multitenancy / field-level security / the published
	 * predicate all remain applied exactly as for the plain-JSON response.
	 *
	 * @param array $renderedObject The rendered object array.
	 * @param array $resolved The resolved register and schema entities.
	 *
	 * @return JSONResponse The JSON-LD response (Content-Type/Vary set).
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	private function jsonLdObjectResponse(array $renderedObject, array $resolved): JSONResponse {
		$document = $this->linkedData->jsonLdSerializer->serializeIn(
			renderedObject: $renderedObject,
			table: new RegisterSchema(register: $resolved['registerEntity'], schema: $resolved['schemaEntity'])
		);

		return $this->withJsonLdHeaders(response: new JSONResponse(data: $document));
	}//end jsonLdObjectResponse()

	/**
	 * Decorate a paginated collection result as a JSON-LD `@graph` JSONResponse.
	 *
	 * @param array $result The paginated result array.
	 * @param array $resolved The resolved register and schema entities.
	 *
	 * @return JSONResponse The JSON-LD response (Content-Type/Vary set).
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	private function jsonLdCollectionResponse(array $result, array $resolved): JSONResponse {
		$document = $this->linkedData->jsonLdSerializer->serializeCollectionIn(
			paginatedResult: $result,
			table: new RegisterSchema(register: $resolved['registerEntity'], schema: $resolved['schemaEntity'])
		);

		return $this->withJsonLdHeaders(response: new JSONResponse(data: $document));
	}//end jsonLdCollectionResponse()

	/**
	 * Add the JSON-LD content negotiation headers to a response.
	 *
	 * @param JSONResponse $response The response to decorate.
	 *
	 * @return JSONResponse The decorated response.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	private function withJsonLdHeaders(JSONResponse $response): JSONResponse {
		$response->addHeader('Content-Type', 'application/ld+json');
		$response->addHeader('Vary', 'Accept');
		return $response;
	}//end withJsonLdHeaders()

	/**
	 * Normalize form data values by decoding JSON strings.
	 *
	 * When a request is sent as multipart/form-data, nested objects and arrays
	 * arrive as JSON-encoded strings (e.g. contactpersonen = '[{"voornaam":"John"}]').
	 * This method detects such strings and decodes them back into PHP arrays/objects
	 * so the rest of the pipeline can process them uniformly.
	 *
	 * Only runs when the request content type is multipart/form-data.
	 *
	 * @param array $data The request parameters to normalize.
	 *
	 * @return array The normalized data with JSON strings decoded.
	 */
	private function normalizeFormDataValues(array $data): array {
		$contentType = $this->request->getHeader('Content-Type');

		// Only normalize for multipart/form-data requests.
		if (stripos($contentType, 'multipart/form-data') === false) {
			return $data;
		}

		return (new ObjectRequestParams())->decodedFormValues(data: $data);
	}//end normalizeFormDataValues()

	/**
	 * Strip server-managed @self fields from client-supplied object data.
	 *
	 * The top-level filter in create/update/patch/postPatch already passes `@self`
	 * through unchanged because certain integrations legitimately set `@self.slug`
	 * or `@self.relations`. However, several `@self` sub-fields MUST NOT be accepted
	 * from client input because they are either server-authoritative (owner, organisation)
	 * or carry security-sensitive semantics (authorization, groups).
	 *
	 * The service layer (SaveObject::setSelfMetadata + applyOwnerAttribution) enforces
	 * the same rules; this controller-level strip is an additional defense-in-depth
	 * boundary that catches injections before they even reach the service (wave-11 WF2).
	 *
	 * Allowed @self keys for client input (non-exhaustive; extend as features are added):
	 *   slug, name, description, summary, image, relations, tmlo (update path only)
	 *
	 * Rejected at this layer (server-managed or security-sensitive):
	 *   owner, organisation, authorization, groups, application, folder, _autoGeneratedUuid
	 *
	 * @param array $data The raw request data (may contain a '@self' key)
	 *
	 * @return array The data with dangerous @self sub-keys stripped
	 */
	private function sanitiseSelfMetadata(array $data): array {
		if (isset($data['@self']) === false || is_array($data['@self']) === false) {
			return $data;
		}

		foreach (self::SERVER_MANAGED_SELF_KEYS as $key) {
			unset($data['@self'][$key]);
		}

		return $data;
	}//end sanitiseSelfMetadata()

	/**
	 * Extract all uploaded files from the current request.
	 *
	 * Uses IRequest::getUploadedFile() to retrieve files by known field names.
	 * This method checks for common file field names used in the application.
	 *
	 * @return array<string, array{name: string, type: string, tmp_name: string, error: int, size: int}>
	 *                                                                                                   Array of uploaded files keyed by field name
	 *
	 * @SuppressWarnings(PHPMD.Superglobals)         $_FILES access necessary — IRequest does not expose all file keys
	 */
	private function extractAllUploadedFiles(): array {
		$uploadedFiles = [];

		// $_FILES names every uploaded field; IRequest does not expose all file keys.
		// phpcs:ignore -- $_FILES access is necessary as IRequest doesn't expose all file keys.
		foreach (array_keys($_FILES) as $fieldName) {
			$this->collectUpload(uploadedFiles: $uploadedFiles, fieldName: (string)$fieldName);
		}

		// Some frameworks also name file fields among the request parameters.
		foreach (array_keys($this->request->getParams()) as $fieldName) {
			$this->collectUpload(uploadedFiles: $uploadedFiles, fieldName: (string)$fieldName);
		}

		return $uploadedFiles;
	}//end extractAllUploadedFiles()

	/**
	 * Add the upload of one field to the collected files, once; system fields (`_`) are skipped.
	 *
	 * @param array<string, array> $uploadedFiles The files collected so far.
	 * @param string               $fieldName     The field.
	 *
	 * @return void
	 */
	private function collectUpload(array &$uploadedFiles, string $fieldName): void {
		$uploadedFile = $this->fieldUpload(uploadedFiles: $uploadedFiles, fieldName: $fieldName);
		if ($uploadedFile === null) {
			return;
		}

		if (is_array($uploadedFile['name'] ?? null) === true) {
			$files = $this->multipleFiles(fieldName: $fieldName, uploadedFile: $uploadedFile);
			$uploadedFiles = array_replace($uploadedFiles, $files);
			return;
		}

		if (empty($uploadedFile['tmp_name']) === false) {
			$uploadedFiles[$fieldName] = $uploadedFile;
		}
	}//end collectUpload()

	/**
	 * The upload of a field not collected yet, when it is not a system field (`_`) and carries a tmp_name.
	 *
	 * @param array<string, array> $uploadedFiles The files collected so far.
	 * @param string               $fieldName     The field.
	 *
	 * @return array|null The upload, or null.
	 */
	private function fieldUpload(array $uploadedFiles, string $fieldName): ?array {
		if (isset($uploadedFiles[$fieldName]) === true || str_starts_with($fieldName, '_') === true) {
			return null;
		}

		$uploadedFile = $this->request->getUploadedFile($fieldName);
		if (isset($uploadedFile['tmp_name']) === false) {
			return null;
		}

		return $uploadedFile;
	}//end fieldUpload()

	/**
	 * The files of a multiple-file field, keyed `field[i]`; entries without a temporary file are left out.
	 *
	 * @param string $fieldName    The field.
	 * @param array  $uploadedFile The upload, whose name, type, tmp_name, error and size are lists.
	 *
	 * @return array<string, array{name: string, type: string, tmp_name: string, error: int, size: int}> The files.
	 */
	private function multipleFiles(string $fieldName, array $uploadedFile): array {
		$parts = $this->uploadParts(uploadedFile: $uploadedFile);
		$files = [];
		$count = count($parts['name']);
		for ($i = 0; $i < $count; $i++) {
			if (empty($parts['tmp_name'][$i]) === false) {
				$files[$fieldName . '[' . $i . ']'] = $this->multipleFileAt(parts: $parts, index: $i);
			}
		}

		return $files;
	}//end multipleFiles()

	/**
	 * The name, type, tmp_name, error and size lists of a multiple-file upload; a part that is not a list is empty.
	 *
	 * @param array $uploadedFile The upload.
	 *
	 * @return array<string, array> The lists.
	 */
	private function uploadParts(array $uploadedFile): array {
		$parts = ['name' => $uploadedFile['name']];
		foreach (['type', 'tmp_name', 'error', 'size'] as $key) {
			$parts[$key] = [];
			if (is_array($uploadedFile[$key] ?? null) === true) {
				$parts[$key] = $uploadedFile[$key];
			}
		}

		return $parts;
	}//end uploadParts()

	/**
	 * One file of a multiple-file upload.
	 *
	 * @param array<string, array> $parts The upload's name, type, tmp_name, error and size lists.
	 * @param int                  $index The position of the file.
	 *
	 * @return array{name: string, type: string, tmp_name: string, error: int, size: int} The file.
	 */
	private function multipleFileAt(array $parts, int $index): array {
		return [
			'name' => $parts['name'][$index] ?? '',
			'type' => $parts['type'][$index] ?? '',
			'tmp_name' => $parts['tmp_name'][$index],
			'error' => $parts['error'][$index] ?? UPLOAD_ERR_NO_FILE,
			'size' => $parts['size'][$index] ?? 0,
		];
	}//end multipleFileAt()

	/**
	 * The results in their paging envelope, with next and previous page links.
	 *
	 * @param array $results The array of objects to paginate.
	 * @param ResultWindow $window The total and the position asked for.
	 *
	 * @return (array|float|int|string)[]
	 *
	 * @phpstan-param array<int, mixed> $results
	 *
	 * @phpstan-return array<string, mixed>
	 *
	 * @psalm-param array<int, mixed> $results
	 *
	 * @psalm-return array<string, mixed>
	 */
	private function paginate(array $results, ResultWindow $window): array {
		$paginated = $window->over(results: $results);
		$links = new PaginationLinks(uri: $this->request->getRequestUri());

		return array_merge($paginated, $links->around(page: (int)$paginated['page'], pages: (int)$paginated['pages']));
	}//end paginate()

	/**
	 * Perform cross-table search across multiple register+schema combinations.
	 *
	 * @param CrossTableTargets         $targets       The register and schema ids/slugs searched.
	 * @param ObjectOperationsInterface $objectService Object service for resolution.
	 *
	 * @return JSONResponse Search results from multiple tables.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 */
	private function crossTableSearch(CrossTableTargets $targets, ObjectOperationsInterface $objectService): JSONResponse {
		$magicMapper = $this->container->get(\OCA\OpenRegister\Db\MagicMapperInterface::class);
		$pairs       = $this->crossTablePairs(targets: $targets, magicMapper: $magicMapper);
		if (empty($pairs) === true) {
			return $this->noCrossTablePairsResponse();
		}

		// DOELBINDING, BEFORE ANY ROW IS FETCHED.
		//
		// index() reaches this method by returning early, BEFORE its own purpose
		// check, whenever the request names more than one schema or register. So
		// `?schemas={bound},anythingElse` would return in full the rows that
		// `GET /objects/{register}/{bound}` refuses with 403.
		//
		// The guard belongs here rather than at a call site: this method IS the
		// fan-out, and objects() is a second caller.
		//
		// Refused when ANY pair is refused. A purpose-bound schema must not be
		// launderable by listing it alongside one that is not.
		$refusal = $this->crossTablePurposeRefusal(pairs: $pairs);
		if ($refusal !== null) {
			return $refusal;
		}

		$found = $this->crossTableFound(pairs: $pairs, objectService: $objectService);

		return new JSONResponse(data: $this->crossTableResponseData(found: $found, targets: $targets));
	}//end crossTableSearch()

	/**
	 * The 404 for a cross-table search none of whose register+schema pairs is magic-mapped.
	 *
	 * @return JSONResponse The empty result with its message.
	 */
	private function noCrossTablePairsResponse(): JSONResponse {
		return new JSONResponse(
			data: ['message' => 'No valid magic-mapped register+schema combinations found', 'results' => [], 'total' => 0],
			statusCode: 404
		);
	}//end noCrossTablePairsResponse()

	/**
	 * Run the cross-table search over the pairs and read its page and total.
	 *
	 * @param array<int, array{register: mixed, schema: mixed}> $pairs         The admitted register+schema pairs.
	 * @param ObjectOperationsInterface                          $objectService Object service for resolution.
	 *
	 * @return array{query: array<string, mixed>, rows: array<int, mixed>, total: int|null, tableCount: int} What was found.
	 */
	private function crossTableFound(array $pairs, ObjectOperationsInterface $objectService): array {
		$magicMapper = $this->container->get(MagicMapperInterface::class);
		$query       = $this->crossTableQuery(objectService: $objectService);
		$results     = $magicMapper->searchAcrossMultipleTables(query: $query, registerSchemaPairs: $pairs);

		// PERF-10: allow callers to skip the total when not needed. The total is
		// every match across the tables, counted by the mapper on the search's
		// own path, never the size of this page (a pager would show one page).
		return [
			'query'      => $query,
			'rows'       => $this->crossTableRows(results: $results, query: $query),
			'total'      => $this->crossTableTotal(
				count: fn () => $magicMapper->countAcrossMultipleTables(query: $query, registerSchemaPairs: $pairs)
			),
			'tableCount' => count($pairs),
		];
	}//end crossTableFound()

	/**
	 * The cross-table response body: the rows, the pager and the source report.
	 *
	 * @param array{query: array<string, mixed>, rows: array<int, mixed>, total: int|null, tableCount: int} $found What the search found.
	 * @param CrossTableTargets $targets The register and schema ids/slugs searched.
	 *
	 * @return array<string, mixed> The response data.
	 */
	private function crossTableResponseData(array $found, CrossTableTargets $targets): array {
		$responseData = ['results' => $found['rows']] + $this->crossTablePagination(query: $found['query'], total: $found['total']) + [
			'@self' => [
				'source'         => 'cross_table_magic_mapper',
				'table_count'    => $found['tableCount'],
				'register_count' => count($targets->registers),
				'schema_count'   => count($targets->schemas),
			],
		];

		// The `_recent` lens report, as on the single-schema list
		// (`recently-opened-means-opened`). Present only when asked.
		if (is_array($found['query']['_recentLens'] ?? null) === true) {
			$responseData['@self']['lenses']['recent'] = $found['query']['_recentLens'];
		}

		return $responseData;
	}//end crossTableResponseData()

	/**
	 * The first purpose refusal among the cross-table pairs, if any.
	 *
	 * @param array<int, array<string, mixed>> $pairs The register+schema pairs.
	 *
	 * @return JSONResponse|null The refusal, or null when every pair may be read.
	 */
	private function crossTablePurposeRefusal(array $pairs): ?JSONResponse {
		foreach ($pairs as $pair) {
			$refusal = $this->refuseUnboundPurpose(
				resolved: ['registerEntity' => $pair['register'], 'schemaEntity' => $pair['schema']]
			);
			if ($refusal !== null) {
				return $refusal;
			}
		}

		return null;
	}//end crossTablePurposeRefusal()

	/**
	 * The total across the tables, or null when the caller passed `_count=false` (PERF-10).
	 *
	 * @param callable(): ?int $count Counts every match of the search across its tables.
	 *
	 * @return int|null
	 */
	private function crossTableTotal(callable $count): ?int {
		if (filter_var($this->request->getParams()['_count'] ?? true, FILTER_VALIDATE_BOOLEAN) === false) {
			return null;
		}

		return $count();
	}//end crossTableTotal()

	/**
	 * The magic-mapped register+schema pairs of a cross-table search.
	 *
	 * PERF-14: each register and schema is resolved once up front, not per combination.
	 * Register::isMagicMappingEnabledForSchema() reads both the new and the legacy
	 * magic-mapping configuration.
	 *
	 * A pair counts when magic mapping is enabled for it, or when its table
	 * already exists: objects are stored in a register+schema table whether or
	 * not the register's configuration lists the schema, and the mapper reads an
	 * existing table the same way. Requiring the configuration refused every
	 * cross-table search over a register created through the API with a 404.
	 *
	 * @param CrossTableTargets         $targets     The register and schema ids/slugs searched.
	 * @param MagicMapperInterface|null $magicMapper The mapper, asked whether a pair's table exists.
	 *
	 * @return array<int, array{register: Register, schema: Schema}> The pairs.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function crossTablePairs(CrossTableTargets $targets, ?MagicMapperInterface $magicMapper=null): array {
		$registerEntities = $this->crossTableEntities(ids: $targets->registers, kind: 'register');
		$schemaEntities   = $this->crossTableEntities(ids: $targets->schemas, kind: 'schema');
		$pairs            = [];
		foreach ($registerEntities as $registerEntity) {
			foreach ($this->crossTableSchemasOf(register: $registerEntity, schemaEntities: $schemaEntities) as $schemaEntity) {
				$pair = ['register' => $registerEntity, 'schema' => $schemaEntity];
				if ($this->isCrossTablePair(pair: $pair, magicMapper: $magicMapper) === true) {
					$pairs[] = $pair;
				}
			}
		}

		return $pairs;
	}//end crossTablePairs()

	/**
	 * Whether one register+schema pair is searchable across tables: mapped, or its table exists.
	 *
	 * @param array{register: Register, schema: Schema} $pair        The register and the schema.
	 * @param MagicMapperInterface|null                 $magicMapper The mapper, asked whether the table exists.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function isCrossTablePair(array $pair, ?MagicMapperInterface $magicMapper): bool {
		['register' => $register, 'schema' => $schema] = $pair;
		if ($register->isMagicMappingEnabledForSchema(schemaId: $schema->getId(), schemaSlug: $schema->getSlug()) === true) {
			return true;
		}

		if ($magicMapper === null) {
			return false;
		}

		try {
			return $magicMapper->existsTableForRegisterSchema(register: $register, schema: $schema);
		} catch (\Throwable $e) {
			return false;
		}
	}//end isCrossTablePair()

	/**
	 * The schemas a cross-table search names, as seen from one register.
	 *
	 * A slug two registers share resolved globally to one of them; inside this
	 * register it names this register's own schema, read once per register
	 * and only for slugs. Ids, uuids and slugs the register does not carry
	 * keep the schema resolved up front.
	 *
	 * @param Register              $register       The register.
	 * @param array<string, Schema> $schemaEntities The schemas resolved up front, by the reference the search used.
	 *
	 * @return array<string, Schema> The schemas, by reference.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function crossTableSchemasOf(Register $register, array $schemaEntities): array {
		$scoped = [];
		foreach ($schemaEntities as $ref => $schemaEntity) {
			$ref = (string)$ref;
			$own = null;
			if (is_numeric($ref) === false && $register->getSchemas() !== []) {
				$own = $this->services->store->schemaMapper->findBySlugInIds(slug: $ref, schemaIds: $register->getSchemas());
			}

			$scoped[$ref] = ($own ?? $schemaEntity);
		}

		return $scoped;
	}//end crossTableSchemasOf()

	/**
	 * Resolve the registers or schemas of a cross-table search, skipping (and logging) invalid ones.
	 *
	 * @param array  $ids  Register or schema IDs/slugs.
	 * @param string $kind 'register' or 'schema'.
	 *
	 * @return array<string, Register|Schema> The entities by id.
	 */
	private function crossTableEntities(array $ids, string $kind): array {
		$entities = [];
		foreach (array_unique($ids) as $entityId) {
			try {
				$entities[(string)$entityId] = $this->crossTableEntity(kind: $kind, entityId: $entityId);
			} catch (\Exception $e) {
				$this->logger->warning(
					message: '[ObjectsController] Invalid ' . $kind . ' in cross-table search',
					context: ['file' => __FILE__, 'line' => __LINE__, $kind => $entityId, 'error' => $e->getMessage()]
				);
			}
		}

		return $entities;
	}//end crossTableEntities()

	/**
	 * One register or schema of a cross-table search, read without RBAC or multitenancy.
	 *
	 * @param string $kind     `register`, or anything else for a schema.
	 * @param mixed  $entityId The id to read.
	 *
	 * @return mixed The register or schema entity.
	 */
	private function crossTableEntity(string $kind, mixed $entityId): mixed {
		return match ($kind) {
			'register' => $this->services->store->registerMapper->find(id: $entityId, _multitenancy: false, _rbac: false),
			default => $this->services->store->schemaMapper->find(id: $entityId, _multitenancy: false, _rbac: false),
		};
	}//end crossTableEntity()

	/**
	 * The search query of a cross-table search, without register or schema context.
	 *
	 * SEC-CTRL-1: this path does not read rbac/multi from the request, so the
	 * request-controlled bypass does not apply; the posture follows admin status.
	 * Both cross-table builders honour these flags (MagicSearchHandler::buildWhereConditionsSql()
	 * renders the multitenancy decision for the UNION arms).
	 *
	 * @param ObjectOperationsInterface $objectService Object service that builds the query.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function crossTableQuery(ObjectOperationsInterface $objectService): array {
		$query   = $this->crossTablePaged(query: $objectService->buildSearchQuery(requestParams: $this->request->getParams()));
		$isAdmin = $this->isCurrentUserAdmin();
		$query['_rbac']         = ($isAdmin === false);
		$query['_multitenancy'] = ($isAdmin === false);

		unset($query['_register'], $query['_schema'], $query['register'], $query['schema'], $query['schemas'], $query['registers'], $query['@self']);

		return $query;
	}//end crossTableQuery()

	/**
	 * The query with `_page` turned into the `_offset` the mapper pages on.
	 *
	 * An explicit `_offset` wins, as on the single-schema list. The page counts
	 * in the page size the search can return.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return array<string, mixed> The query.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-list-page-size-is-bounded-by-a-hard-maximum
	 */
	private function crossTablePaged(array $query): array {
		$limit = min((int)($query['_limit'] ?? 20), QueryHandlerInterface::MAX_PAGE_SIZE);
		if (($query['_page'] ?? null) !== null && ($query['_offset'] ?? null) === null && $limit > 0) {
			$query['_offset'] = ((max(1, (int)$query['_page']) - 1) * $limit);
		}

		return $query;
	}//end crossTablePaged()

	/**
	 * The rendered, serialised page of cross-table search results.
	 *
	 * This direct magic-mapper path bypasses renderEntity, so the write-only redaction
	 * (openregister#380, ocon#147), lenses, translations and lightweight files are applied
	 * here per row. `_rbac` gates only the `authorization.read` strip, never the writeOnly
	 * strip (#460, #389); it is always set by crossTableQuery(). Empty values are stripped
	 * unless _empty=true. PERF-6: the sequential per-table merge can return up to
	 * limit x tableCount rows, so the page is capped at _limit; the mapper already applied _offset.
	 *
	 * @param array $results The entities found.
	 * @param array $query   The search query.
	 *
	 * @return array<int, array> The rows.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	private function crossTableRows(array $results, array $query): array {
		$renderHandler = $this->container->get(\OCA\OpenRegister\Service\Object\RenderObjectInterface::class);
		$renderHandler->redactWriteOnlyFromRows(rows: $results, _rbac: $query['_rbac']);
		$renderHandler->applyLensesToRows(rows: $results, _rbac: $query['_rbac']);
		$renderHandler->resolveTranslationsForRows(rows: $results);
		$renderHandler->applyTemporalValuesToRows(rows: $results);
		$renderHandler->attachLightweightFilesToRows(rows: $results);

		$serializedResults = $this->serializedRows(results: $results);

		$limit = (int)($query['_limit'] ?? 20);
		if ($limit > 0) {
			$serializedResults = array_slice($serializedResults, 0, $limit);
		}

		return $serializedResults;
	}//end crossTableRows()

	/**
	 * The rows serialised, with empty values stripped unless the request asks for `_empty`.
	 *
	 * @param array $results The rendered rows.
	 *
	 * @return list<array> The serialised rows, in their order.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function serializedRows(array $results): array {
		$serialized   = array_values(array_map(static fn ($entity): array => $entity->jsonSerialize(), $results));
		$includeEmpty = filter_var(
			value: $this->request->getParams()['_empty'] ?? false,
			filter: FILTER_VALIDATE_BOOLEAN
		);
		if ($includeEmpty === true) {
			return $serialized;
		}

		return array_map(callback: [new EmptyValueStripper(), 'stripped'], array: $serialized);
	}//end serializedRows()

	/**
	 * The pagination fields of a cross-table search response.
	 *
	 * @param array    $query The search query.
	 * @param int|null $total Every match across the tables, null when not counted.
	 *
	 * @return array{total: int|null, pages: int, page: int, limit: int} The fields.
	 */
	private function crossTablePagination(array $query, ?int $total): array {
		$limit  = min((int)($query['_limit'] ?? 20), QueryHandlerInterface::MAX_PAGE_SIZE);
		$offset = (int)($query['_offset'] ?? 0);
		$pages  = 1;
		$page   = 1;
		if ($limit > 0) {
			if ($total !== null) {
				$pages = (int)ceil($total / $limit);
			}

			$page = (int)floor($offset / $limit) + 1;
		}

		return ['total' => $total, 'pages' => $pages, 'page' => $page, 'limit' => $limit];
	}//end crossTablePagination()

	/**
	 * Refuse a read that has to name a purpose and does not.
	 *
	 * Returns null in the two cases that must stay exactly as they were: no
	 * guard wired (an older container), and a schema that does not ask for
	 * doelbinding. That null is the backwards-compatibility promise, and an
	 * instance that administers no purposes reads precisely as it did before.
	 *
	 * 403, not 404. The RBAC denials above return 404 so a caller cannot learn
	 * that an object exists; this refusal leaks nothing, because the caller
	 * already knows the schema and is being told to name a grondslag. Hiding it
	 * as a 404 would send an integrator hunting for a missing record instead of
	 * setting one header.
	 *
	 * @param array $resolved The resolved register and schema entities.
	 *
	 * @return JSONResponse|null The refusal, or null when the read may proceed.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function refuseUnboundPurpose(array $resolved): ?JSONResponse {
		if ($this->governance->purposeGuard === null) {
			return null;
		}

		try {
			$this->governance->purposeGuard->enforce(
				register: ($resolved['registerEntity'] ?? null),
				schema: ($resolved['schemaEntity'] ?? null)
			);
		} catch (ReadPurposeRefusalInterface $refusal) {
			return self::purposeRefusal(refusal: $refusal);
		}

		return null;
	}//end refuseUnboundPurpose()

	/**
	 * Refuse a single-table read named by its route when its schema asks for a purpose and none is usable.
	 *
	 * The object-level read routes (relations, contracts, geo) answer object
	 * data as show() does, so they carry the same doelbinding check (#3976).
	 * A register or schema that does not resolve is left to the route, which
	 * answers it as it did before.
	 *
	 * @param RegisterSchemaRef         $table         The route's register and schema.
	 * @param ObjectOperationsInterface $objectService The request's object service.
	 *
	 * @return JSONResponse|null The refusal, or null when the read may proceed.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function purposeRefusalForRoute(RegisterSchemaRef $table, ObjectOperationsInterface $objectService): ?JSONResponse {
		if ($this->governance->purposeGuard === null) {
			return null;
		}

		try {
			$resolved = $this->resolveRegisterSchemaRef(ref: $table, objectService: $objectService);
		} catch (RegisterNotFoundException|SchemaNotFoundException) {
			return null;
		}

		return $this->refuseUnboundPurpose(resolved: $resolved);
	}//end purposeRefusalForRoute()

	/**
	 * The answer to a read refused for want of a purpose.
	 *
	 * @param ReadPurposeRefusalInterface $refusal The refusal.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private static function purposeRefusal(ReadPurposeRefusalInterface $refusal): JSONResponse {
		return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
	}//end purposeRefusal()

	/**
	 * Log one warning for the filter keys that name no property of the schema.
	 *
	 * Such a filter answers `1 = 0`, so the caller gets an empty list that is
	 * indistinguishable from a schema with no matching rows. That silence is
	 * what made openregister#3611 invisible for as long as it was: humaniq's
	 * hours widget summed the empty set and would have rendered `0` hours on
	 * every object. The warning names the keys, the endpoint and the schema so
	 * the mistake is visible in the log without refusing the request.
	 *
	 * @param array<string, mixed> $query The query from `buildSearchQuery()`.
	 * @param array<string, mixed> $listing The listing: the URL references and the resolved schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-both-filter-spellings-mean-the-same-filter-on-object-search-and-the-aggregations
	 */
	private function warnUnknownFilterKeys(array $query, array $listing): void {
		$schemaEntity = ($listing['resolved']['schemaEntity'] ?? null);
		if ($schemaEntity === null) {
			return;
		}

		FilterParams::warnUnknownKeys(
			logger: $this->logger,
			unknown: new UnknownFilterKeys(
				keys: FilterParams::unknownObjectFilterKeys(query: $query, properties: $schemaEntity->getProperties()),
				endpoint: 'objects#index',
				table: new RegisterSchemaRef(register: $listing['register'], schema: $listing['schema'])
			)
		);
	}//end warnUnknownFilterKeys()

	/**
	 * Refuse a `_search` term the boolean parser cannot read.
	 *
	 * A term with an unbalanced bracket, a dangling operator or an unterminated
	 * quote has one correct answer, and it is not "no results". Evaluating it as
	 * a literal string returns zero rows, which on screen is indistinguishable
	 * from a search that legitimately found nothing.
	 *
	 * @param array $params The raw request parameters.
	 *
	 * @phpstan-param array<string, mixed> $params
	 *
	 * @psalm-param array<string, mixed> $params
	 *
	 * @return JSONResponse|null A 400 naming the fault, or null when the term reads.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function refuseMalformedSearchTerm(array $params): ?JSONResponse {
		$term = $this->parsedSearchTerm(params: $params);
		if ($term === null) {
			return null;
		}

		try {
			SearchGrammar::termParser()->parse(term: $term);
		} catch (SearchTermSyntaxException $exception) {
			return $this->searchSyntaxRefusal(exception: $exception);
		}

		return null;
	}//end refuseMalformedSearchTerm()

	/**
	 * The `_search` term, trimmed, when the boolean parser has to read it.
	 *
	 * @param array $params The request params.
	 *
	 * @return string|null The term, or null when there is nothing to parse.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function parsedSearchTerm(array $params): ?string {
		$search = ($params['_search'] ?? null);
		if (is_string($search) === false || trim($search) === '') {
			return null;
		}

		$term = trim($search);
		if (SearchGrammar::termParser()->needsParsing(term: $term) === true) {
			return $term;
		}

		return null;
	}//end parsedSearchTerm()

	/**
	 * The 400 for a search term the parser cannot read.
	 *
	 * @param SearchTermSyntaxException $exception The parser's refusal.
	 *
	 * @return JSONResponse The refusal, naming the position and the term.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function searchSyntaxRefusal(SearchTermSyntaxException $exception): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => $exception->getMessage(),
				'position' => $exception->getPosition(),
				'term' => $exception->getTerm(),
			],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end searchSyntaxRefusal()

	/**
	 * Refuse a history filter over a property that has no history.
	 *
	 * The answerable properties are the ones SCHEMAS DECLARE as their lifecycle
	 * field, never the property names that happen to sit in the projection: a
	 * row written by mistake must not make a property filterable, and an empty
	 * projection must still know that `status` is a property with history.
	 *
	 * @param array $params The raw request parameters.
	 *
	 * @phpstan-param array<string, mixed> $params
	 *
	 * @psalm-param array<string, mixed> $params
	 *
	 * @return JSONResponse|null A 400 naming the property, or null.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchGrammar is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function refuseUnprojectedHistoryPredicate(array $params): ?JSONResponse {
		if ($this->governance->stateHistory === null) {
			return null;
		}

		$predicate = SearchGrammar::historyPredicate(query: $params);
		if ($predicate->narrows() === false) {
			return null;
		}

		return $this->historyRefusal(predicate: $predicate);
	}//end refuseUnprojectedHistoryPredicate()

	/**
	 * The 400 for a history predicate over a property with no recorded history.
	 *
	 * @param HistoryPredicateInterface $predicate The parsed predicate.
	 *
	 * @return JSONResponse|null A 400 naming the property, or null.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function historyRefusal(HistoryPredicateInterface $predicate): ?JSONResponse {
		$refusal = $predicate->refusalFor(projectedProperties: $this->governance->stateHistory->projectedProperties());
		if ($refusal === null) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => $refusal, 'properties' => $predicate->properties()],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end historyRefusal()

	/**
	 * Retrieves a list of all objects for a specific register and schema
	 *
	 * This method returns a paginated list of objects that match the specified register and schema.
	 * It supports filtering, sorting, pagination, faceting, and facetable field discovery through query parameters.
	 *
	 * Supported parameters:
	 * - Standard filters: Any object field (e.g., name, status, etc.)
	 * - Metadata filters: register, schema, uuid, created, updated, etc.
	 * - Pagination: _limit, _offset, _page
	 * - Search: _search
	 * - Rendering: _extend, _fields, _filter/_unset
	 * - Faceting: _facets (facet configuration), _facetable (facetable field discovery)
	 * - Aggregations: _aggregations (enable aggregations in response)
	 * - Debug: _debug (enable debug information in response)
	 * - Source: _source (ignored; the database is the only search source)
	 * - Sorting: _order
	 * - Empty values: _empty (boolean, default: false). When false (default), null, empty string,
	 *   and empty array values are stripped from the response to reduce payload size.
	 *   Set _empty=true to include all properties including empty values.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @return JSONResponse A JSON response containing the list of objects with optional facets and facetable fields
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @psalm-return JSONResponse<200|400|404, array<string, mixed>, array{}>|StreamedTextResponse
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity)       Complex request parameter handling for flexible API
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Existing suppression, kept.
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Multi-schema search + pagination + filtering requires branching
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/objects-crud/spec.md#REQ-RAT-001
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-list-responses-carry-a-server-side-sync-watermark-req-sync-004
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FormerSlugSignal is a stateless helper over its arguments; there is nothing to inject.
	 * ListingSyncParams is a stateless helper over its arguments; there is nothing to inject. WritePhase is a stateless helper over its
	 * arguments; there is nothing to inject.
	 */
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function index(string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse|StreamedTextResponse {
		// Read paths were unmeasured: WritePhaseProbe::flush() is only reached
		// from the write path, so search and single-read reported no
		// per-request counts at all. Stamp + flush here so the same in-PHP
		// counters that made the write numbers trustworthy cover reads too.
		\OCA\OpenRegister\Service\WritePhase::stamp('ctrl.index.in');

		// REQ-SYNC-004: taken before the query, so a write during the read is in the next run.
		$watermark = new SyncWatermark();

		$params = $this->request->getParams();

		$refusal = $this->refuseUnanswerableSearch(params: $params);
		if ($refusal !== null) {
			return $refusal;
		}

		$urlPath = ['register' => $register, 'schema' => $schema];
		$targets = $this->crossTableTargets(params: $params, urlPath: $urlPath);
		if ($targets !== null) {
			return $watermark->stamp(response: $this->crossTableIndex(targets: $targets, objectService: $objectService));
		}

		return $this->schemaIndex(urlPath: $urlPath, watermark: $watermark, objectService: $objectService);
	}//end index()

	/**
	 * Search the registers and schemas a cross-table request names.
	 *
	 * @param array{registers: array, schemas: array} $targets       The registers and schemas to search.
	 * @param ObjectOperationsInterface               $objectService The object service.
	 *
	 * @return JSONResponse The cross-table result.
	 */
	private function crossTableIndex(array $targets, ObjectOperationsInterface $objectService): JSONResponse {
		$tables = new CrossTableTargets(registers: $targets['registers'], schemas: $targets['schemas']);
		return $this->crossTableSearch(targets: $tables, objectService: $objectService);
	}//end crossTableIndex()

	/**
	 * The listing of one register and schema: resolved, purpose-checked and scoped.
	 *
	 * @param array<string, string>     $urlPath       The register and schema of the route.
	 * @param SyncWatermark             $watermark     Taken before the query (REQ-SYNC-004).
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse|StreamedTextResponse The listing, or a 400/403/404 refusal.
	 */
	private function schemaIndex(
		array $urlPath,
		SyncWatermark $watermark,
		ObjectOperationsInterface $objectService
	): JSONResponse|StreamedTextResponse {
		$resolved = $this->resolvedListingTable(urlPath: $urlPath, objectService: $objectService);
		if ($resolved instanceof JSONResponse) {
			return $resolved;
		}

		$listing = $this->schemaListingScope(urlPath: $urlPath, resolved: $resolved);
		if ($listing instanceof JSONResponse) {
			return $listing;
		}

		return $this->listingResponse(listing: $listing, watermark: $watermark, objectService: $objectService);
	}//end schemaIndex()

	/**
	 * The register and schema the URL names, resolved, or 404 when either does not exist.
	 *
	 * @param array<string, mixed>      $urlPath       The register and schema from the URL.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return array<string, mixed>|JSONResponse The resolved register and schema, or the 404.
	 */
	private function resolvedListingTable(array $urlPath, ObjectOperationsInterface $objectService): array|JSONResponse {
		try {
			$ref = new RegisterSchemaRef(register: $urlPath['register'], schema: $urlPath['schema']);
			return $this->resolveRegisterSchemaRef(ref: $ref, objectService: $objectService);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: 404);
		}
	}//end resolvedListingTable()

	/**
	 * The listing scope of a schema list, or the refusal when the request may not list it.
	 *
	 * @param array<string, mixed> $urlPath  The register and schema from the URL.
	 * @param array<string, mixed> $resolved The resolved register and schema.
	 *
	 * @return array<string, mixed>|JSONResponse The scope, or 400 for bad sync options and the purpose refusal.
	 */
	private function schemaListingScope(array $urlPath, array $resolved): array|JSONResponse {
		// Doelbinding. A list over a schema that asks for a declared purpose is
		// a registry query like any other: the person search the requirement was
		// written for IS a list, so guarding only the single read would leave
		// the case it exists for open.
		$refusal = $this->refuseUnboundPurpose(resolved: $resolved);
		if ($refusal !== null) {
			return $refusal;
		}

		// Sync and BI options (rapportage-bi-export): _cursor, If-Modified-Since, _format=jsonl.
		try {
			return $this->buildListingScope(urlPath: $urlPath, resolved: $resolved);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		}
	}//end schemaListingScope()

	/**
	 * The answer to a scoped listing: JSON lines or a page, stamped, with its cursor and former-slug headers.
	 *
	 * @param array<string, mixed>      $listing       The listing scope from buildListingScope().
	 * @param SyncWatermark             $watermark     Taken before the query (REQ-SYNC-004).
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse|StreamedTextResponse
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FormerSlugSignal and ListingSyncParams are stateless helpers over their arguments.
	 */
	private function listingResponse(
		array $listing,
		SyncWatermark $watermark,
		ObjectOperationsInterface $objectService
	): JSONResponse|StreamedTextResponse {
		// A field term (`behandelaar:me`) is resolved against this schema's
		// property names while the query is built; an ambiguous or misplaced
		// one is refused the way a malformed term is.
		try {
			if (ListingSyncParams::wantsJsonLines(params: $this->request->getParams()) === true) {
				return $this->jsonLinesListing(listing: $listing, objectService: $objectService);
			}

			$page = $this->listingPage(listing: $listing, objectService: $objectService);
		} catch (SearchTermSyntaxException $exception) {
			return $this->searchSyntaxRefusal(exception: $exception);
		}

		return $this->stampedListingPage(page: $page, watermark: $watermark);
	}//end listingResponse()

	/**
	 * The listing page with its sync watermark, its next cursor when it pages by cursor, and the former-slug signal.
	 *
	 * @param JSONResponse  $page      The listing page.
	 * @param SyncWatermark $watermark Taken before the query ran.
	 *
	 * @return JSONResponse
	 */
	private function stampedListingPage(JSONResponse $page, SyncWatermark $watermark): JSONResponse {
		$response = $watermark->stamp(response: $page);
		if (ListingSyncParams::pagesByCursor(params: $this->request->getParams()) === true) {
			$response = $this->withNextCursor(response: $response);
		}

		// A schema named by a slug it has since given up still answers, and says where to go.
		return FormerSlugSignal::apply(response: $response, headers: $this->formerSlugHeaders);
	}//end stampedListingPage()

	/**
	 * Refuse a search the index cannot answer truthfully.
	 *
	 * A malformed boolean term is refused before any source is chosen: deeper
	 * down the facet builders catch \Exception broadly, so a refusal raised in
	 * the mapper could be swallowed into an empty facet list. A history filter
	 * over a property nothing records is refused by name: answered instead, it
	 * would be an empty page that looks identical to a true "found nothing".
	 *
	 * @param array $params The request parameters.
	 *
	 * @psalm-param array<string, mixed> $params
	 *
	 * @return JSONResponse|null A 400 response, or null when the search may run.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function refuseUnanswerableSearch(array $params): ?JSONResponse {
		$refusal = $this->refuseMalformedSearchTerm(params: $params);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->refuseUnprojectedHistoryPredicate(params: $params);
	}//end refuseUnanswerableSearch()

	/**
	 * The registers and schemas of a cross-table search, or null for a single-table listing.
	 *
	 * Both `schemas[]=1&schemas[]=2` and `schemas=1,2` are accepted, and the same
	 * for `registers`. Only an explicit list of more than one value makes the
	 * listing cross-table; the URL path fills in the side that was not listed.
	 *
	 * @param array $params The request parameters.
	 * @param array $urlPath The register and schema from the URL path.
	 *
	 * @psalm-param array<string, mixed> $params
	 * @psalm-param array{register: string, schema: string} $urlPath
	 *
	 * @return array{registers: array, schemas: array}|null
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function crossTableTargets(array $params, array $urlPath): ?array {
		$schemasList   = $this->listedTargets(listed: ($params['schemas'] ?? null), default: $urlPath['schema']);
		$registersList = $this->listedTargets(listed: ($params['registers'] ?? null), default: $urlPath['register']);
		if (count($schemasList) <= 1 && count($registersList) <= 1) {
			return null;
		}

		return [
			'registers' => $this->orPathTarget(list: $registersList, pathTarget: $urlPath['register']),
			'schemas'   => $this->orPathTarget(list: $schemasList, pathTarget: $urlPath['schema']),
		];
	}//end crossTableTargets()

	/**
	 * The targets a request lists under one parameter (`schemas` or `registers`); empty when it lists none.
	 *
	 * @param mixed  $listed  The parameter's value, null when absent.
	 * @param string $default The URL path's target, the multi-value default.
	 *
	 * @return array The listed targets.
	 */
	private function listedTargets(mixed $listed, string $default): array {
		if ($listed === null) {
			return [];
		}

		return (new ObjectRequestParams())->multiValue(param: $listed, defaultValue: $default);
	}//end listedTargets()

	/**
	 * A listed side of a cross-table query, or the URL path's target when nothing was listed.
	 *
	 * @param array  $list       The listed targets.
	 * @param string $pathTarget The URL path's target.
	 *
	 * @return array The targets.
	 */
	private function orPathTarget(array $list, string $pathTarget): array {
		if (empty($list) === true) {
			return [$pathTarget];
		}

		return $list;
	}//end orPathTarget()

	/**
	 * One page of a single-schema listing, from the magic table or the object service.
	 *
	 * @param array                     $listing       The listing scope.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	private function listingPage(array $listing, ObjectOperationsInterface $objectService): JSONResponse {
		// A malformed geo filter is the caller's error: 422, not an empty 200, and nothing is read.
		$refusal = $this->geoFilterRefusal(params: $listing['params']);
		if ($refusal !== null) {
			return $refusal;
		}

		if ($this->isServedFromMagicTable(resolved: $listing['resolved']) === true) {
			return $this->indexFromMagicTable(listing: $listing, objectService: $objectService);
		}

		return $this->indexFromObjectService(listing: $listing, objectService: $objectService);
	}//end listingPage()

	/**
	 * Add `_nextCursor` to a cursor-paged listing: the last row's UUID when the page is full, else null.
	 *
	 * @param JSONResponse $response The listing.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ListingSyncParams is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function withNextCursor(JSONResponse $response): JSONResponse {
		$data = $response->getData();
		if (is_array($data) === false || is_array(($data['results'] ?? null)) === false) {
			return $response;
		}

		$limit = (int)($data['limit'] ?? ($this->request->getParam('_limit') ?? 20));
		$data['_nextCursor'] = ListingSyncParams::nextCursor(results: $data['results'], limit: $limit);
		$response->setData($data);

		return $response;
	}//end withNextCursor()

	/**
	 * The listing as JSON Lines, read and written one cursor page at a time.
	 *
	 * `_limit` caps the number of lines (no cap without it); each page reads
	 * at most 500 rows, so the whole set is never held in memory. A page that
	 * does not answer 200 ends the stream with one `{"error": ...}` line.
	 *
	 * @param array                     $listing       The listing scope.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return StreamedTextResponse
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ListingSyncParams is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function jsonLinesListing(array $listing, ObjectOperationsInterface $objectService): StreamedTextResponse {
		$scan = JsonLinesScan::of(
			listing: $listing,
			start: (string)($this->request->getParam(ListingSyncParams::CURSOR) ?? '')
		);

		return new StreamedTextResponse(
			chunks: $this->jsonLines(scan: $scan, objectService: $objectService),
			headers: ['Content-Type' => ListingSyncParams::JSONL_MEDIA_TYPE]
		);
	}//end jsonLinesListing()

	/**
	 * The lines of a JSON Lines listing, read one cursor page at a time.
	 *
	 * A page that does not answer 200 ends the stream with one `{"error": ...}` line.
	 *
	 * @param JsonLinesScan             $scan          The pages to read.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return \Generator<int, string> One line per object, newline-terminated
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ListingSyncParams is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function jsonLines(JsonLinesScan $scan, ObjectOperationsInterface $objectService): \Generator {
		$written = 0;
		$cursor = $scan->start;
		do {
			$size = $scan->pageSize(written: $written);
			$response = $this->listingPage(listing: $scan->page(cursor: $cursor, size: $size), objectService: $objectService);
			$results = yield from self::pageLines(response: $response);
			if ($results === null) {
				return;
			}

			$written += count($results);
			$cursor = (string)ListingSyncParams::nextCursor(results: $results, limit: $size);
		} while ($scan->continues(cursor: $cursor, written: $written) === true);
	}//end jsonLines()

	/**
	 * The lines of one listing page: one per object, or one `{"error": ...}` line when the page did not answer 200.
	 *
	 * @param JSONResponse $response The listing page.
	 *
	 * @return \Generator<int, string, mixed, array|null> The page's results, or null after an error line
	 */
	private static function pageLines(JSONResponse $response): \Generator {
		$data = $response->getData();
		if ($response->getStatus() !== 200 || is_array(($data['results'] ?? null)) === false) {
			yield json_encode(['error' => ($data['error'] ?? $data['message'] ?? 'listing failed')])."\n";
			return null;
		}

		foreach ($data['results'] as $row) {
			yield json_encode($row, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))."\n";
		}

		return $data['results'];
	}//end pageLines()

	/**
	 * Collect what both listing paths need to know about the request.
	 *
	 * SEC-CTRL-1: RBAC and multitenancy posture MUST be derived from the
	 * caller's admin status, never from request parameters. This endpoint is
	 * reachable anonymously (@PublicPage); honouring ?rbac=false&_multi=false
	 * would let any caller list every object across all organisations/ACLs.
	 *
	 * @param array $urlPath The register and schema from the URL path.
	 * @param array $resolved The resolved register and schema.
	 *
	 * @psalm-param array{register: string, schema: string} $urlPath
	 * @psalm-param array<string, mixed> $resolved
	 *
	 * @return array<string, mixed> The listing scope.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function buildListingScope(array $urlPath, array $resolved): array {
		$params  = $this->listingParams();
		$isAdmin = $this->isCurrentUserAdmin();

		return [
			'register' => $urlPath['register'],
			'schema' => $urlPath['schema'],
			'resolved' => $resolved,
			'params' => $params,
			'rbac' => ($isAdmin === false),
			'multi' => ($isAdmin === false),
			'deleted' => filter_var($params['deleted'] ?? false, FILTER_VALIDATE_BOOLEAN),
		];
	}//end buildListingScope()

	/**
	 * The request's listing parameters, with an If-Modified-Since header read as a sync filter.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ListingSyncParams is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function listingParams(): array {
		return ListingSyncParams::rewrite(
			params: $this->request->getParams(),
			ifModifiedSince: $this->request->getHeader('If-Modified-Since')
		);
	}//end listingParams()

	/**
	 * Whether the listing reads the schema's magic table.
	 *
	 * A schema served from an external object-source (x-openregister-object-source)
	 * must never read the magic table: it goes through searchObjectsPaginated,
	 * which delegates to the registered provider (object-source-providers).
	 *
	 * @param array $resolved The resolved register and schema.
	 *
	 * @psalm-param array<string, mixed> $resolved
	 *
	 * @return bool
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function isServedFromMagicTable(array $resolved): bool {
		$registerEntity = $resolved['registerEntity'] ?? null;
		$schemaEntity = $resolved['schemaEntity'] ?? null;
		if ($registerEntity === null || $schemaEntity === null) {
			return false;
		}

		// Supports both {"schemas": {"module": {"magicMapping": true}}} and the
		// legacy {"enableMagicMapping": true, "magicMappingSchemas": [...]}.
		$isMagicMapped = $registerEntity->isMagicMappingEnabledForSchema(
			schemaId: $schemaEntity->getId(),
			schemaSlug: $schemaEntity->getSlug()
		);

		return $isMagicMapped === true && $schemaEntity->getObjectSource() === null;
	}//end isServedFromMagicTable()

	/**
	 * List the objects of a magic-mapped schema straight from its table.
	 *
	 * @param array $listing The listing scope.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function indexFromMagicTable(array $listing, ObjectOperationsInterface $objectService): JSONResponse {
		$magicMapper = $this->container->get(\OCA\OpenRegister\Db\MagicMapperInterface::class);
		$listing['query'] = $this->magicListingQuery(listing: $listing, objectService: $objectService);
		$listing['magicMapper'] = $magicMapper;

		$table = new RegisterSchema(register: $listing['resolved']['registerEntity'], schema: $listing['resolved']['schemaEntity']);
		$results = $magicMapper->searchObjectsInRegisterSchemaTable(table: $table, query: $listing['query']);
		$page    = $this->magicResultsPage(results: $results, listing: $listing);

		$responseData = $this->decoratedMagicPage(page: $page, listing: $listing);
		$responseData = self::withDraftKeys(
			result: $responseData,
			annotation: $this->draftKeysAnnotation(listing: $listing, objectService: $objectService)
		);

		return $this->magicListingResponse(responseData: $responseData, listing: $listing);
	}//end indexFromMagicTable()

	/**
	 * One page of a magic-table listing: its rows serialised, then its pagination counted.
	 *
	 * @param array<int, ObjectEntity> $results The rows the table search found.
	 * @param array                    $listing The listing scope.
	 *
	 * @return array The pagination fields with the serialised rows under 'results'.
	 */
	private function magicResultsPage(array $results, array $listing): array {
		$serializedResults = $this->serializeMagicResults(results: $results, listing: $listing);
		$page = $this->paginateMagicResults(listing: $listing, rowsOnPage: count($results));
		$page['results'] = $serializedResults;

		return $page;
	}//end magicResultsPage()

	/**
	 * The search query of a magic-table listing, with the scope flags the caller cannot set.
	 *
	 * @param array<string, mixed>      $listing       The listing scope.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function magicListingQuery(array $listing, ObjectOperationsInterface $objectService): array {
		$query = $this->buildListingQuery(listing: $listing, objectService: $objectService);
		$query['_rbac'] = $listing['rbac'];
		$query['_multitenancy'] = $listing['multi'];
		// Never request-controlled; read by the public schema bypass logic.
		$query['_multitenancy_explicit'] = false;

		return $query;
	}//end magicListingQuery()

	/**
	 * The magic-table page as response data, with the ignored-filter hint and the facets.
	 *
	 * @param array<string, mixed> $page    The paginated page with its serialized results.
	 * @param array<string, mixed> $listing The listing scope, carrying the magic mapper.
	 *
	 * @return array<string, mixed> The response data.
	 */
	private function decoratedMagicPage(array $page, array $listing): array {
		$responseData = $this->buildMagicResponse(page: $page, listing: $listing);
		$responseData = $this->addIgnoredFilterHint(responseData: $responseData, ignoredFilters: $listing['magicMapper']->getIgnoredFilters());

		return $this->addMagicFacets(responseData: $responseData, listing: $listing);
	}//end decoratedMagicPage()

	/**
	 * Strip empty values, apply the spatial post-filter and negotiate the format of a magic-table listing.
	 *
	 * @param array $responseData The response body.
	 * @param array $listing The listing scope, with its search query.
	 *
	 * @psalm-param array<string, mixed> $responseData
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function magicListingResponse(array $responseData, array $listing): JSONResponse {
		$includeEmpty = filter_var(
			value: $listing['query']['_empty'] ?? $listing['params']['_empty'] ?? false,
			filter: FILTER_VALIDATE_BOOLEAN
		);
		if ($includeEmpty === false) {
			$responseData['results'] = $this->stripEmptyFromResults(results: $responseData['results'], schemaEntity: $listing['resolved']['schemaEntity']);
		}

		// Spatial post-filter, as on the non-magic-mapped path.
		$responseData = $this->applyGeoQueryFilters(params: $listing['params'], result: $responseData);

		// Content negotiation: JSON-LD @graph for magic-mapped results (json-ld-output).
		if ($this->wantsJsonLd() === true) {
			return $this->jsonLdCollectionResponse(result: $responseData, resolved: $listing['resolved']);
		}

		// Response compression is negotiated at the webserver level; the
		// controller never sets encoding headers.
		return new JSONResponse(data: $responseData);
	}//end magicListingResponse()

	/**
	 * Build the search query of a listing and warn about filter keys the schema does not know.
	 *
	 * Parameters withheld for this call (a geo-search body's own keys) are not filters, and
	 * neither is a spatial filter this listing applies to its rows afterwards.
	 *
	 * @param array $listing The listing scope.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return array<string, mixed> The search query.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
	 */
	private function buildListingQuery(array $listing, ObjectOperationsInterface $objectService): array {
		$params = array_diff_key(($listing['params'] ?? $this->request->getParams()), array_flip($this->withheldListParams));
		$withoutGeo = (new GeoListingParams())->withoutFilter(params: $params);
		if ($withoutGeo !== $params && $this->asksForGeoFilter(flatParams: $this->flattenGeoParams(params: $params)) === true) {
			$params = $withoutGeo;
		}

		$query = $objectService->buildSearchQuery(
			requestParams: $params,
			register: $listing['resolved']['register'],
			schema: $listing['resolved']['schema']
		);

		$this->warnUnknownFilterKeys(query: $query, listing: $listing);

		return $query;
	}//end buildListingQuery()

	/**
	 * The `_extend` entries of a query, without the schema and register extensions.
	 *
	 * Schema and register are provided at response level, so they are never
	 * extended per row.
	 *
	 * @param array $query The search query.
	 *
	 * @psalm-param array<string, mixed> $query
	 *
	 * @return array The extensions to render.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function rowExtensions(array $query): array {
		$extend = $query['_extend'] ?? [];
		if (is_string($extend) === true) {
			$extend = array_filter(array_map('trim', explode(',', $extend)));
		}

		return array_filter(
			$extend,
			function (string $item): bool {
				return !in_array($item, ['@self.schema', '@self.register', '_schema', '_register'], true);
			}
		);
	}//end rowExtensions()

	/**
	 * Render or serialize the rows a magic-table search returned.
	 *
	 * @param array $results The ObjectEntity rows.
	 * @param array $listing The listing scope, with its search query.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return array The rendered rows.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function serializeMagicResults(array $results, array $listing): array {
		$extend = $this->rowExtensions(query: $listing['query']);
		if ($this->needsFullRender(query: $listing['query'], extend: $extend) === true && empty($results) === false) {
			return $this->fullyRenderedRows(results: $results, listing: $listing + ['extend' => $extend]);
		}

		return $this->renderedMagicRows(results: $results, rbac: $listing['rbac']);
	}//end serializeMagicResults()

	/**
	 * Rows through the full render, for a listing that asks for more than plain rows.
	 *
	 * @param array<int, ObjectEntity> $results The rows.
	 * @param array<string, mixed> $listing The listing scope, with its `extend`.
	 *
	 * @return array<int, array<string, mixed>> The rendered rows.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function fullyRenderedRows(array $results, array $listing): array {
		$query = $listing['query'];

		return $this->container->get(\OCA\OpenRegister\Service\Object\RenderObjectInterface::class)->renderRows(
			entities: $results,
			selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: $query, extend: $listing['extend']),
			_rbac: $listing['rbac'],
			_multitenancy: $listing['multi']
		);
	}//end fullyRenderedRows()

	/**
	 * Whether a listing asks for more than the plain rows.
	 *
	 * @param array<string, mixed> $query The search query.
	 * @param array<int, mixed> $extend The row extensions.
	 *
	 * @return bool True when extensions or a field filter apply.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function needsFullRender(array $query, array $extend): bool {
		return empty($extend) === false
			|| empty($query['_fields'] ?? null) === false
			|| empty($query['_filter'] ?? null) === false
			|| empty($query['_unset'] ?? null) === false;
	}//end needsFullRender()

	/**
	 * Work out limit, page, page count and total of a magic-table listing.
	 *
	 * PERF-10: `_count=false` or `_noTotal=true` skips the extra COUNT(*)
	 * query and reports total null, for callers that do not need the grand
	 * total (e.g. infinite scroll).
	 *
	 * A page with fewer rows than its limit is the last page, so its total is
	 * its offset plus its rows and the COUNT(*) query is not run. An empty page
	 * past the first proves nothing (the offset may lie beyond the end), so
	 * that one is still counted.
	 *
	 * @param array $listing    The listing scope, with its search query and magic mapper.
	 * @param int   $rowsOnPage The number of rows the page query returned.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return array{total: int|null, pages: int, page: int, limit: int}
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function paginateMagicResults(array $listing, int $rowsOnPage): array {
		$query = $listing['query'];
		$limit = (int)($query['_limit'] ?? 20);
		$total = $this->totalFromShortPage(query: $query, rowsOnPage: $rowsOnPage);
		if ($total === null || $this->wantsListingTotal(params: $listing['params']) === false) {
			$total = $this->countMagicTotal(listing: $listing);
		}
		if ($limit <= 0) {
			return ['total' => $total, 'pages' => 1, 'page' => 1, 'limit' => $limit];
		}

		$pages = self::pageCount(total: $total, limit: $limit);
		return ['total' => $total, 'pages' => $pages, 'page' => $this->magicPage(query: $query, limit: $limit), 'limit' => $limit];
	}//end paginateMagicResults()

	/**
	 * The number of pages of a listing: 1 when its total is unknown.
	 *
	 * @param int|null $total The total, null when it was not counted.
	 * @param int      $limit The page size, above 0.
	 *
	 * @return int
	 */
	private static function pageCount(?int $total, int $limit): int {
		if ($total === null) {
			return 1;
		}

		return (int)ceil($total / $limit);
	}//end pageCount()

	/**
	 * The total a short page proves: its offset plus its rows, or null when the page proves nothing.
	 *
	 * A full page may have more rows behind it, and an empty page past the
	 * first may lie beyond the end, so both are counted by the caller.
	 *
	 * @param array $query      The search query; its `_limit` is the page size (20 when absent).
	 * @param int   $rowsOnPage The number of rows the page query returned.
	 *
	 * @psalm-param array<string, mixed> $query
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	private function totalFromShortPage(array $query, int $rowsOnPage): ?int {
		$limit = (int)($query['_limit'] ?? 20);
		if ($this->isShortPage(limit: $limit, rowsOnPage: $rowsOnPage) === false) {
			return null;
		}

		$offset = $this->offsetOfQuery(query: $query, limit: $limit);
		if ($rowsOnPage === 0 && $offset > 0) {
			return null;
		}

		return $offset + $rowsOnPage;
	}//end totalFromShortPage()

	/**
	 * Whether a paged query returned fewer rows than its page size (so it was the last page).
	 *
	 * @param int $limit      The page size.
	 * @param int $rowsOnPage The number of rows the page query returned.
	 *
	 * @return bool True for a short page of a positive page size.
	 */
	private function isShortPage(int $limit, int $rowsOnPage): bool {
		return $limit > 0 && $rowsOnPage < $limit;
	}//end isShortPage()

	/**
	 * The row offset a query starts at: its `_offset`, else the first row of its `_page`.
	 *
	 * @param array $query The search query.
	 * @param int   $limit The page size.
	 *
	 * @psalm-param array<string, mixed> $query
	 *
	 * @return int The offset.
	 */
	private function offsetOfQuery(array $query, int $limit): int {
		if (($query['_page'] ?? null) !== null && ($query['_offset'] ?? null) === null) {
			return (max(1, (int)$query['_page']) - 1) * $limit;
		}

		return (int)($query['_offset'] ?? 0);
	}//end offsetOfQuery()

	/**
	 * The page of a magic-table query: the one asked for, or the one its offset falls on.
	 *
	 * @param array $query The search query.
	 * @param int   $limit The page size, above zero.
	 *
	 * @return int The page.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function magicPage(array $query, int $limit): int {
		if (($query['_page'] ?? null) !== null) {
			return (int)$query['_page'];
		}

		return ((int)floor((int)($query['_offset'] ?? 0) / $limit) + 1);
	}//end magicPage()

	/**
	 * The grand total of a magic-table listing, or null when the caller does not want it.
	 *
	 * The count query is the search query without its pagination keys.
	 *
	 * @param array $listing The listing scope, with its search query and magic mapper.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return int|null
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function countMagicTotal(array $listing): ?int {
		if ($this->wantsListingTotal(params: $listing['params']) === false) {
			return null;
		}

		$countQuery = $listing['query'];
		unset($countQuery['_limit'], $countQuery['_offset'], $countQuery['_page']);

		return $listing['magicMapper']->countObjectsInRegisterSchemaTable(
			query: $countQuery,
			register: $listing['resolved']['registerEntity'],
			schema: $listing['resolved']['schemaEntity']
		);
	}//end countMagicTotal()

	/**
	 * Whether the caller wants the grand total counted.
	 *
	 * @param array $params The request parameters.
	 *
	 * @psalm-param array<string, mixed> $params
	 *
	 * @return bool
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function wantsListingTotal(array $params): bool {
		$countDefault = (filter_var($params['_noTotal'] ?? false, FILTER_VALIDATE_BOOLEAN) === false);

		return filter_var($params['_count'] ?? $countDefault, FILTER_VALIDATE_BOOLEAN);
	}//end wantsListingTotal()

	/**
	 * The response body of a magic-table listing, before hints, facets and post-filters.
	 *
	 * @param array $page The rendered rows and the pagination figures.
	 * @param array $listing The listing scope, with its search query.
	 *
	 * @psalm-param array<string, mixed> $page
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function buildMagicResponse(array $page, array $listing): array {
		$responseData = [
			'results' => $page['results'],
			'total' => $page['total'],
			'pages' => $page['pages'],
			'page' => $page['page'],
			'limit' => $page['limit'],
			'@self' => $this->magicSelfBlock(listing: $listing),
		];

		// The `_recent` lens report: whether it could answer, and why not
		// (`read-history-on-audit-trail`). Present only when asked.
		if (is_array($listing['query']['_recentLens'] ?? null) === true) {
			$responseData['@self']['lenses']['recent'] = $listing['query']['_recentLens'];
		}

		return $responseData;
	}//end buildMagicResponse()

	/**
	 * The `@self` block of a magic-table listing.
	 *
	 * @param array $listing The listing scope, with its search query.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return array The block.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function magicSelfBlock(array $listing): array {
		return [
			'source' => 'magic_mapper',
			'register' => $listing['register'],
			'schema' => $listing['schema'],
			'query' => $listing['query'],
			'rbac' => $listing['rbac'],
			'multi' => $listing['multi'],
			'deleted' => $listing['deleted'],
			'activeOrganisation' => $this->activeOrganisationUuid(),
		];
	}//end magicSelfBlock()

	/**
	 * The active organisation's UUID for the debugging metadata, or null when unavailable.
	 *
	 * @return string|null
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function activeOrganisationUuid(): ?string {
		try {
			$organisationService = $this->container->get(\OCA\OpenRegister\Service\OrganisationServiceInterface::class);
			$activeOrg = $organisationService?->getActiveOrganisation();
			return $activeOrg?->getUuid();
		} catch (\Throwable $e) {
			// Silently ignore if organisation service is not available.
			return null;
		}
	}//end activeOrganisationUuid()

	/**
	 * Report ignored filters, with a hint when a control parameter lost its underscore.
	 *
	 * `filter` is deliberately NOT a control parameter here: `filter[x]` is the
	 * bracket filter spelling, while `_filter` is the response field-exclusion
	 * parameter, so "did you mean _filter?" would turn a scoped query into an
	 * unscoped one.
	 *
	 * @param array $responseData The response body.
	 * @param array $ignoredFilters The filter keys the mapper ignored.
	 *
	 * @psalm-param array<string, mixed> $responseData
	 *
	 * @return array<string, mixed> The response body.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function addIgnoredFilterHint(array $responseData, array $ignoredFilters): array {
		if (empty($ignoredFilters) === true) {
			return $responseData;
		}

		$responseData['@self']['ignoredFilters'] = $ignoredFilters;

		$controlParams = ['limit', 'offset', 'page', 'order', 'sort', 'search', 'extend', 'fields', 'unset'];
		$mistakenParams = array_intersect($ignoredFilters, $controlParams);
		if (empty($mistakenParams) === false) {
			$responseData['@self']['hint'] = $this->controlParamHint(mistakenParams: $mistakenParams);
		}

		return $responseData;
	}//end addIgnoredFilterHint()

	/**
	 * The hint for control parameters sent without their underscore.
	 *
	 * @param array $mistakenParams The parameters.
	 *
	 * @return string The hint.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function controlParamHint(array $mistakenParams): string {
		$suggestions = array_map(fn ($param) => "_{$param}", $mistakenParams);
		$hint = 'Query returned 0 results because ';
		$hint .= implode(', ', $mistakenParams);
		$hint .= ' was treated as an object property filter.';
		$hint .= ' Did you mean ';
		$hint .= implode(', ', $suggestions);
		$hint .= '? Control parameters require an';
		$hint .= ' underscore prefix (e.g. _limit, _offset, _page).';

		return $hint;
	}//end controlParamHint()

	/**
	 * Add the magic table's facets when `_facets` asks for them.
	 *
	 * @param array $responseData The response body.
	 * @param array $listing The listing scope, with its search query and magic mapper.
	 *
	 * @psalm-param array<string, mixed> $responseData
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return array<string, mixed> The response body.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function addMagicFacets(array $responseData, array $listing): array {
		if (empty($listing['query']['_facets']) === true) {
			return $responseData;
		}

		return $this->withMagicFacets(responseData: $responseData, listing: $listing);
	}//end addMagicFacets()

	/**
	 * The response body with the magic table's facets, or with a fixed facet error when they could not be computed.
	 *
	 * @param array $responseData The response body.
	 * @param array $listing      The listing scope, with its search query and magic mapper.
	 *
	 * @psalm-param array<string, mixed> $responseData
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return array<string, mixed> The response body.
	 */
	private function withMagicFacets(array $responseData, array $listing): array {
		try {
			$facets = $this->magicFacets(listing: $listing);
			if (empty($facets) === false) {
				$responseData['facets'] = $facets;
			}
		} catch (\Exception $e) {
			// The driver text can carry SQL and table names: log it, answer a fixed code.
			$this->logger->warning(message: '[ObjectsController] Facets could not be computed', context: ['exception' => $e]);
			$responseData['@self']['facet_error'] = 'facets-unavailable';
		}

		return $responseData;
	}//end withMagicFacets()

	/**
	 * The facets of a magic-table listing.
	 *
	 * Served from the facet response cache when the same caller asked the same
	 * question since the last write to the scope (ListFacetCache): computing
	 * them is one GROUP BY per facetable property.
	 *
	 * @param array $listing The listing scope, with its search query and mapper.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return array The facets.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-multi-layered-facet-caching
	 */
	private function magicFacets(array $listing): array {
		$compute = static fn (): array => $listing['magicMapper']->getSimpleFacetsFromRegisterSchemaTable(
			table: new RegisterSchema(register: $listing['resolved']['registerEntity'], schema: $listing['resolved']['schemaEntity']),
			query: $listing['query']
		);

		$cache = $this->listFacetCache();
		if ($cache === null) {
			return $compute();
		}

		return $cache->facets(
			question: ['query' => $listing['query'], 'organisation' => $this->activeOrganisationUuid()],
			compute: $compute
		);
	}//end magicFacets()

	/**
	 * The list facet cache, or null when the container cannot give one (the facets are then computed).
	 *
	 * @return ListFacetCache|null The cache.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-multi-layered-facet-caching
	 */
	private function listFacetCache(): ?ListFacetCache {
		try {
			$cache = $this->container->get(ListFacetCache::class);
		} catch (\Throwable $e) {
			return null;
		}

		if (($cache instanceof ListFacetCache) === false) {
			return null;
		}

		return $cache;
	}//end listFacetCache()

	/**
	 * Strip empty values from every row, serializing ObjectEntity rows first.
	 *
	 * An empty array of a property the schema declares as an array stays (#17740).
	 *
	 * @param array      $results      The rows.
	 * @param mixed|null $schemaEntity The schema the rows belong to, or null when unknown.
	 *
	 * @return array The rows without null, empty-string and empty-array values.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function stripEmptyFromResults(array $results, mixed $schemaEntity=null): array {
		return $this->emptyValueStripper(schemaEntity: $schemaEntity)->strippedRows(results: $results);
	}//end stripEmptyFromResults()

	/**
	 * The stripper for a schema's objects: it keeps an empty array of every property the schema declares as an
	 * array, so a read-then-save of the object does not lose a required array (#17740).
	 *
	 * @param mixed|null $schemaEntity The schema, or null when unknown.
	 *
	 * @return EmptyValueStripper
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function emptyValueStripper(mixed $schemaEntity): EmptyValueStripper {
		if (is_object($schemaEntity) === false || method_exists($schemaEntity, 'getProperties') === false) {
			return new EmptyValueStripper();
		}

		return (new EmptyValueStripper())->keepingArraysOf(properties: (array) ($schemaEntity->getProperties() ?? []));
	}//end emptyValueStripper()

	/**
	 * List the objects through ObjectService, which picks the source.
	 *
	 * @param array $listing The listing scope.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function indexFromObjectService(array $listing, ObjectOperationsInterface $objectService): JSONResponse {
		$result = $this->searchListing(listing: $listing, objectService: $objectService);
		if ($result === null) {
			// RBAC denied the schema-level list read. Mirror show(): 404, not
			// 403/500, so denial reveals nothing about the schema's contents.
			return new JSONResponse(data: ['error' => 'Not Found'], statusCode: 404);
		}

		$result = $this->withEmptyStrippedUnlessAsked(result: $result, listing: $listing);

		// Spatial post-filter for ?geo.bbox= / ?geo.near=&geo.radius= / ?geo.property=.
		$result = $this->applyGeoQueryFilters(params: $listing['params'], result: $result);
		$result = $this->withGeoPage(params: $listing['params'], result: $result);
		$result = self::withDraftKeys(
			result: $result,
			annotation: $this->draftKeysAnnotation(listing: $listing, objectService: $objectService)
		);

		return $this->renderedListing(result: $result, listing: $listing);
	}//end indexFromObjectService()

	/**
	 * Run the paginated search for a listing, or null when RBAC denies the list read.
	 *
	 * @param array<string, mixed>      $listing       The listing scope.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return array<string, mixed>|null The paginated result.
	 */
	private function searchListing(array $listing, ObjectOperationsInterface $objectService): ?array {
		$query = $this->unpagedForGeo(listing: $listing, query: $this->buildListingQuery(listing: $listing, objectService: $objectService));

		try {
			return $objectService->searchObjectsPaginated(
				query: $query,
				_rbac: $listing['rbac'],
				_multitenancy: $listing['multi'],
				options: new SearchOptions(deleted: $listing['deleted'])
			);
		} catch (NotAuthorizedException $exception) {
			return null;
		}
	}//end searchListing()

	/**
	 * The listing as JSON, or as a JSON-LD `@graph` when the caller asks for it.
	 *
	 * The graph is built over the already-rendered, RBAC-filtered result (json-ld-output).
	 *
	 * @param array<string, mixed> $result  The post-processed paginated result.
	 * @param array<string, mixed> $listing The listing scope.
	 *
	 * @return JSONResponse
	 */
	private function renderedListing(array $result, array $listing): JSONResponse {
		$registerEntity = $listing['resolved']['registerEntity'] ?? null;
		$schemaEntity = $listing['resolved']['schemaEntity'] ?? null;
		if ($this->wantsJsonLd() === true && $registerEntity !== null && $schemaEntity !== null) {
			return $this->jsonLdCollectionResponse(
				result: $result,
				resolved: ['registerEntity' => $registerEntity, 'schemaEntity' => $schemaEntity]
			);
		}

		return new JSONResponse(data: $result);
	}//end renderedListing()

	/**
	 * Strip empty values from the results unless the caller asked for them with `_empty`.
	 *
	 * @param array<string, mixed> $result  The paginated result.
	 * @param array<string, mixed> $listing The listing: its parameters, and the resolved schema whose empty arrays stay.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function withEmptyStrippedUnlessAsked(array $result, array $listing): array {
		$includeEmpty = filter_var(
			value: $listing['params']['_empty'] ?? false,
			filter: FILTER_VALIDATE_BOOLEAN
		);
		if ($includeEmpty === false && isset($result['results']) === true && is_array($result['results']) === true) {
			$result['results'] = $this->stripEmptyFromResults(results: $result['results'], schemaEntity: ($listing['resolved']['schemaEntity'] ?? null));
		}

		return $result;
	}//end withEmptyStrippedUnlessAsked()

	/**
	 * With `_drafts=true`, the keys of the drafts the caller may see on each row, in `@self.drafts`.
	 *
	 * The rows themselves are not changed, added or removed: drafts live in
	 * their own table and never come back as objects.
	 *
	 * @param array                $result     The listing body.
	 * @param DraftKeysOnList|null $annotation The listing's draft-key annotation (draftKeysAnnotation()),
	 *                                         null when the caller did not ask for it or the schema is unknown.
	 *
	 * @psalm-param array<string, mixed> $result
	 *
	 * @return array<string, mixed> The listing body.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-never-appear-as-objects-in-lists-or-search
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DraftKeysOnList is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function withDraftKeys(array $result, ?DraftKeysOnList $annotation): array {
		if ($annotation === null || is_array($result['results'] ?? null) === false) {
			return $result;
		}

		$result['results'] = $annotation->annotate(results: $result['results']);

		return $result;
	}//end withDraftKeys()

	/**
	 * The draft-key annotation of a listing, or null when the caller did not ask for it or the schema is unknown.
	 *
	 * @param array                     $listing       The listing scope.
	 * @param ObjectOperationsInterface $objectService The object service, which loads each object.
	 *
	 * @return DraftKeysOnList|null The annotation.
	 */
	private function draftKeysAnnotation(array $listing, ObjectOperationsInterface $objectService): ?DraftKeysOnList {
		$schemaEntity = ($listing['resolved']['schemaEntity'] ?? null);
		if (DraftKeysRequest::asked(params: $listing['params']) === false || ($schemaEntity instanceof Schema) === false) {
			return null;
		}

		return new DraftKeysOnList(
			drafts: $this->container->get(DraftService::class),
			schema: $schemaEntity,
			caller: $this->userSession->getUser()?->getUID(),
			load: self::lookupLoader(objectService: $objectService, options: self::lookupOptions(listing: $listing, schema: $schemaEntity))
		);
	}//end draftKeysAnnotation()

	/**
	 * The find options for a draft-key lookup in a listing. Each find is a lookup that writes no
	 * audit row and renders nothing, not a person opening the object.
	 *
	 * @param array  $listing The listing scope.
	 * @param Schema $schema  The listing's schema.
	 *
	 * @return ObjectFindOptions The options.
	 */
	private static function lookupOptions(array $listing, Schema $schema): ObjectFindOptions {
		return new ObjectFindOptions(
			register: ($listing['resolved']['registerEntity'] ?? null),
			schema: $schema,
			render: false,
			audit: false
		);
	}//end lookupOptions()

	/**
	 * A loader that finds one object of the listing by uuid, unrendered and without an audit row.
	 *
	 * @param ObjectOperationsInterface $objectService The object service.
	 * @param ObjectFindOptions         $options       The listing's register and schema, unrendered and without an audit row.
	 *
	 * @return \Closure(string): mixed The loader.
	 */
	private static function lookupLoader(ObjectOperationsInterface $objectService, ObjectFindOptions $options): \Closure {
		return fn (string $uuid): mixed => (new WriteCause())->asLookup(fn () => $objectService->find(id: $uuid, options: $options));
	}//end lookupLoader()

	/**
	 * Several object list reads in one request: `POST /api/objects/reads`.
	 *
	 * Body `{reads: [{register, schema, query}]}`, where `query` is the query
	 * string the read's GET (`GET /api/objects/{register}/{schema}?{query}`)
	 * would send. Each read is answered by index() as the same caller, with
	 * its exceptions shaped by OpenRegister's middlewares and counted against
	 * index()'s own rate limit when it declares one; the reply is `{results: [{status, data,
	 * headers}]}` in the order asked. A read carrying a parameter the request
	 * is read for below the controller comes back as a 422 marked
	 * `batchable: false`, for the client to send as its GET.
	 *
	 * Not a public page: a caller without a session or app password sends its
	 * reads one by one. A POST, so it keeps Nextcloud's request-token check.
	 *
	 * @return JSONResponse The results, or a 400 for a malformed batch.
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-return JSONResponse<200|400, array<string, mixed>, array{}>
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 *
	 * @no-admin-idor-exempt Guarded per read: ObjectReadBatch answers every read through index() as the same caller, so each one carries
	 *   index()'s RBAC + multitenancy scoping, its middlewares and its rate limit; the batch adds no object access of its own.
	 */
	#[Sheddable]
	public function reads(): JSONResponse {
		$batch = new ObjectReadBatch(
			request: $this->request,
			controllers: new ObjectReadControllers(container: $this->container),
			rateLimit: new ObjectReadRateLimit(limiter: $this->container->get(ILimiter::class), user: $this->userSession->getUser()),
			replay: $this->container->get(ControllerMiddlewareReplayInterface::class),
			results: new ObjectReadResult(logger: $this->logger)
		);

		return $batch->respond(reads: $this->request->getParam('reads'));
	}//end reads()

	/**
	 * Batched object-count endpoint — POST /api/objects/counts.
	 *
	 * Accepts a JSON body of the shape
	 * `{ "counts": [ { "register": <id|slug>, "schema": <id|slug>, "filter": <object|null> } ] }`
	 * and returns `{ "results": [ { "register": ..., "schema": ..., "count": <int|null> } ] }`
	 * with exactly one result per input entry, in the same order as the
	 * request array. Identical `(register, schema, filter)` triples are
	 * deduped server-side so the aggregate runs once per distinct triple;
	 * every input entry still receives a result (duplicates share the count).
	 * An empty or missing `counts` array returns `{ results: [] }`.
	 *
	 * SECURITY — authorization parity with collection reads: each count is
	 * produced through the SAME RBAC + multitenancy scoping the collection
	 * list read (`index()` / `GET /api/objects/{register}/{schema}?_limit=1`)
	 * applies. The RBAC/multitenancy posture is derived from the caller's
	 * admin status (mirrors `index()` lines 1160-1162), never from request
	 * parameters, and threaded into the identical count paths `index()` uses
	 * (see `countPairScoped()`). A caller therefore cannot obtain a count for
	 * objects they are not permitted to list. A pair that cannot be resolved
	 * (unknown or withheld) yields `count: null` without disclosing whether it
	 * does not exist or is access-restricted.
	 *
	 * The route carries `@NoAdminRequired` and is deliberately NOT a public
	 * page: any authenticated user may call it; an unauthenticated request is
	 * rejected by the security middleware exactly like a non-public read.
	 *
	 * @param ObjectOperationsInterface $objectService The object service (DI).
	 *
	 * @return JSONResponse `{ results: [ { register, schema, count } ] }`
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-return JSONResponse<200|400, array<string, mixed>, array{}>
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	public function counts(ObjectOperationsInterface $objectService): JSONResponse {
		$params = $this->request->getParams();
		$entries = ($params['counts'] ?? null);

		// Missing counts key or empty array → empty success (spec: empty or missing → { results: [] }).
		if ($entries === null || $entries === []) {
			return new JSONResponse(data: ['results' => []]);
		}

		// Validate every entry up-front so a malformed batch is rejected
		// wholesale rather than silently skipping entries.
		$refusal = self::malformedCountsResponse(entries: $entries);
		if ($refusal !== null) {
			return $refusal;
		}

		// Derive the RBAC + multitenancy posture from the caller's admin
		// status — identical to the collection read (index() lines 1160-1162).
		// Never honour request-supplied rbac/multi flags on a data endpoint.
		$scoped = ($this->isCurrentUserAdmin() === false);
		$scope = new ObjectCountScope(rbac: $scoped, multi: $scoped, objectService: $objectService);

		return new JSONResponse(data: ['results' => $this->countResults(entries: $entries, scope: $scope)]);
	}//end counts()

	/**
	 * The 400 answer for a counts value that is not an array or holds a malformed entry, or null when it is well formed.
	 *
	 * @param mixed $entries The request's counts value.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function malformedCountsResponse(mixed $entries): ?JSONResponse {
		// A present-but-non-array counts value is a malformed request.
		if (is_array($entries) === false) {
			return new JSONResponse(data: ['error' => 'counts must be an array of { register, schema, filter? } entries'], statusCode: 400);
		}

		$malformed = self::malformedCountEntry(entries: $entries);
		if ($malformed === null) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'Malformed counts entry at index ' . $malformed . ': register and schema are required scalars and filter must be an object'],
			statusCode: 400
		);
	}//end malformedCountsResponse()

	/**
	 * The index of the first malformed counts entry.
	 *
	 * @param array $entries The counts entries.
	 *
	 * @return int|string|null The index, or null when every entry is well formed.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function malformedCountEntry(array $entries): int|string|null {
		foreach ($entries as $index => $entry) {
			if (self::isCountEntry(entry: $entry) === false) {
				return $index;
			}
		}

		return null;
	}//end malformedCountEntry()

	/**
	 * Whether a counts entry names a scalar register and schema, and an object as its filter.
	 *
	 * @param mixed $entry The counts entry.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function isCountEntry(mixed $entry): bool {
		return is_array($entry) === true
			&& is_scalar($entry['register'] ?? null) === true
			&& is_scalar($entry['schema'] ?? null) === true
			&& is_array($entry['filter'] ?? []) === true;
	}//end isCountEntry()

	/**
	 * The count of every entry in request order.
	 *
	 * Runs one aggregate per distinct (register, schema, filter) triple;
	 * duplicates share the deduped count.
	 *
	 * @param array            $entries The counts entries.
	 * @param ObjectCountScope $scope   The scoping of the counts.
	 *
	 * @return array The results.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function countResults(array $entries, ObjectCountScope $scope): array {
		$cache = [];
		$results = [];
		foreach ($entries as $entry) {
			$cacheKey = $entry['register'] . '|' . $entry['schema'] . '|' . json_encode($entry['filter'] ?? []);
			if (array_key_exists($cacheKey, $cache) === false) {
				$cache[$cacheKey] = $this->countPairScoped(entry: $entry, scope: $scope);
			}

			$results[] = ['register' => $entry['register'], 'schema' => $entry['schema'], 'count' => $cache[$cacheKey]];
		}

		return $results;
	}//end countResults()

	/**
	 * Produce a single (register, schema, filter) object count with the exact
	 * RBAC + multitenancy scoping the collection read applies.
	 *
	 * This mirrors `index()`'s count logic so a batched count can never leak a
	 * total the equivalent list read would not surface. It resolves the pair,
	 * then routes through the same two count paths `index()` uses:
	 * - magic-mapped schema → `MagicMapper::countObjectsInRegisterSchemaTable()`
	 *   with `_rbac` / `_multitenancy` threaded into the query
	 *   (mirrors index() lines 1194-1198 + 1279-1283);
	 * - database-backed schema → `ObjectService::searchObjectsPaginated()`
	 *   total, produced by the same RBAC/multitenancy-scoped query
	 *   (mirrors index() lines 1443-1448), read at `?_limit=1` like the
	 *   reference collection read.
	 *
	 * Returns null when the pair cannot be resolved, so a restricted or
	 * unknown pair is withheld without disclosing which.
	 *
	 * @param array            $entry The counts entry: register, schema and filter.
	 * @param ObjectCountScope $scope The scoping of the count.
	 *
	 * @return int|null The scoped count, or null when the pair is withheld.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function countPairScoped(array $entry, ObjectCountScope $scope): ?int {
		$resolved = $this->countPairResolved(entry: $entry, scope: $scope);
		if ($resolved === null) {
			// Withhold: never disclose whether the pair is missing or restricted.
			return null;
		}

		// Build the search query from the per-entry filter using the same
		// builder index() uses, scoped to the resolved numeric ids.
		$query = $scope->objectService->buildSearchQuery(
			requestParams: ($entry['filter'] ?? []),
			register: $resolved['register'],
			schema: $resolved['schema']
		);

		if ($this->countsInMagicTable(resolved: $resolved) === true) {
			return $this->magicTableCount(query: self::scopedCountQuery(query: $query, scope: $scope), resolved: $resolved);
		}

		return self::paginatedCount(query: $query, scope: $scope);
	}//end countPairScoped()

	/**
	 * The register and schema of a count entry, resolved to numeric ids and entities (as in index()).
	 *
	 * @param array            $entry The count entry, with its register and schema.
	 * @param ObjectCountScope $scope The count scope, carrying the object service.
	 *
	 * @return array|null The resolved pair, or null when either does not exist.
	 */
	private function countPairResolved(array $entry, ObjectCountScope $scope): ?array {
		try {
			$ref = new RegisterSchemaRef(register: (string)$entry['register'], schema: (string)$entry['schema']);
			return $this->resolveRegisterSchemaRef(ref: $ref, objectService: $scope->objectService);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return null;
		}
	}//end countPairResolved()

	/**
	 * Whether a resolved pair is counted through its magic table.
	 *
	 * @param array $resolved The resolved register and schema.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function countsInMagicTable(array $resolved): bool {
		$register = ($resolved['registerEntity'] ?? null);
		$schema = ($resolved['schemaEntity'] ?? null);
		if ($register === null || $schema === null) {
			return false;
		}

		return $register->isMagicMappingEnabledForSchema(schemaId: $schema->getId(), schemaSlug: $schema->getSlug()) === true
			&& $schema->getObjectSource() === null;
	}//end countsInMagicTable()

	/**
	 * A count query with RBAC and multitenancy threaded in, without paging (index() lines 1194-1198, 1279-1283).
	 *
	 * @param array            $query The search query.
	 * @param ObjectCountScope $scope The scoping of the count.
	 *
	 * @return array The count query.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function scopedCountQuery(array $query, ObjectCountScope $scope): array {
		unset($query['_limit'], $query['_offset'], $query['_page']);
		$query['_rbac'] = $scope->rbac;
		$query['_multitenancy'] = $scope->multi;
		$query['_multitenancy_explicit'] = false;

		return $query;
	}//end scopedCountQuery()

	/**
	 * Count a pair through its magic table.
	 *
	 * @param array $query    The scoped count query.
	 * @param array $resolved The resolved register and schema.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function magicTableCount(array $query, array $resolved): int {
		$magicMapper = $this->container->get(\OCA\OpenRegister\Db\MagicMapperInterface::class);

		return (int)$magicMapper->countObjectsInRegisterSchemaTable(
			query: $query,
			register: $resolved['registerEntity'],
			schema: $resolved['schemaEntity']
		);
	}//end magicTableCount()

	/**
	 * The paginated total at _limit=1, produced by the same scoped query the collection read runs.
	 *
	 * @param array            $query The search query.
	 * @param ObjectCountScope $scope The scoping of the count.
	 *
	 * @return int|null The total, or null when it is withheld.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function paginatedCount(array $query, ObjectCountScope $scope): ?int {
		$query['_limit'] = 1;
		unset($query['_offset'], $query['_page']);

		try {
			$result = $scope->objectService->searchObjectsPaginated(query: $query, _rbac: $scope->rbac, _multitenancy: $scope->multi);
		} catch (NotAuthorizedException $exception) {
			// Schema-level read denied (object-source parity check):
			// the count is simply unavailable to this caller.
			return null;
		}

		if (($result['total'] ?? null) === null) {
			return null;
		}

		return (int)$result['total'];
	}//end paginatedCount()

	/**
	 * The listing of a register and schema, with the named request parameters not read as filters.
	 *
	 * The geo endpoints (Search GeoController) build their answers from these rows, so
	 * they read exactly what the listing lets the caller read. The withheld parameters
	 * apply to this call only.
	 *
	 * Not an endpoint: public only because it implements ObjectListingInterface, and
	 * named render* so route-reachability (hydra gate-14) reads it as a helper.
	 *
	 * @param string                    $register       Register slug or id.
	 * @param string                    $schema         Schema slug or id.
	 * @param ObjectOperationsInterface $objectService  The object service of the request.
	 * @param list<string>              $withheldParams Request parameters that say where to search, not what to list.
	 *
	 * @return Response The listing, as index() answers it.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
	 */
	#[\Override]
	public function renderScopedListing(
		string $register,
		string $schema,
		ObjectOperationsInterface $objectService,
		array $withheldParams=[]
	): Response {
		$this->withheldListParams = $withheldParams;
		try {
			return $this->index(register: $register, schema: $schema, objectService: $objectService);
		} finally {
			$this->withheldListParams = [];
		}
	}//end renderScopedListing()

	/**
	 * Forward / reverse geocoding via PDOK Locatieserver (REQ-GEO-005).
	 *
	 * `?q=<address>` performs forward geocoding; `?lon=&lat=` performs
	 * reverse geocoding. Degrades gracefully: when OpenConnector / PDOK
	 * is unavailable an empty suggestion list is returned with a flag,
	 * never an error (geocoding is non-blocking, REQ-GEO-005).
	 *
	 * @return JSONResponse Geocoding suggestions and availability flag.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Stateless PDOK address-lookup proxy: accesses no
	 *   OpenRegister object and takes no object id, so there is no IDOR
	 *   surface. Authenticated-user access is enforced by NoAdminRequired.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-005
	 */
	public function geocode(): JSONResponse {
		if ($this->geo->pdokGeocoder === null) {
			return new JSONResponse(data: ['available' => false, 'suggestions' => []]);
		}

		$params = $this->request->getParams();
		$available = $this->geo->pdokGeocoder->isAvailable();

		$query = ($params['q'] ?? null);
		if ($query !== null && trim((string)$query) !== '') {
			$bagOnly = filter_var(($params['bagOnly'] ?? false), FILTER_VALIDATE_BOOLEAN);
			$suggestions = $this->geo->pdokGeocoder->geocodeFree(query: (string)$query, options: new GeocodeOptions(maxItems: 5, bagOnly: $bagOnly));
			return new JSONResponse(data: ['available' => $available, 'suggestions' => $suggestions]);
		}

		return $this->reverseGeocodeResponse(params: $params, available: $available);
	}//end geocode()

	/**
	 * The address at the `lon` and `lat` of a geocode request.
	 *
	 * @param array $params    The request params.
	 * @param bool  $available Whether the geocoder is available.
	 *
	 * @return JSONResponse The address, or a 422 without coordinates.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	private function reverseGeocodeResponse(array $params, bool $available): JSONResponse {
		$lon = ($params['lon'] ?? null);
		$lat = ($params['lat'] ?? null);
		if (is_numeric($lon) === false || is_numeric($lat) === false) {
			return new JSONResponse(data: ['error' => 'geocode requires either ?q=<address> or ?lon=&lat='], statusCode: 422);
		}

		$address = $this->geo->pdokGeocoder->reverseGeocode(longitude: (float)$lon, latitude: (float)$lat);
		return new JSONResponse(data: ['available' => $available, 'address' => $address]);
	}//end reverseGeocodeResponse()

	/**
	 * A result with its rows run through geo filters, its total following when it has one; unchanged without filters or rows.
	 *
	 * @param array $result  The result, with an array of rows.
	 * @param array $filters The parsed filters.
	 *
	 * @return array The result.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	private function withGeoFilteredRows(array $result, array $filters): array {
		if ($filters === [] || is_array($result['results'] ?? null) === false) {
			return $result;
		}

		$result['results'] = $this->geo->spatialFilter->applyAll(rows: $result['results'], filters: $filters);
		if (isset($result['total']) === true) {
			$result['total'] = count($result['results']);
		}

		return $result;
	}//end withGeoFilteredRows()

	/**
	 * The 422 answer for a geo filter the parser refuses; null when the request names none or it parses.
	 *
	 * A malformed `geo.bbox` (not four numbers, or west east of east) or a
	 * `geo.near` without a usable radius is a client error. Answering it with
	 * an empty 200 listing made it look like an area with no records.
	 *
	 * @param array $params The HTTP query params from the request.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-req-geo-004-filter-objects-within-a-bounding-box
	 */
	private function geoFilterRefusal(array $params): ?JSONResponse {
		$flatParams = $this->flattenGeoParams(params: $params);
		if ($this->asksForGeoFilter(flatParams: $flatParams) === false) {
			return null;
		}

		try {
			$this->geo->spatialFilter->fromQueryParams(params: $flatParams);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => 'geo filter parse error: ' . $e->getMessage()], statusCode: 422);
		}

		return null;
	}//end geoFilterRefusal()

	/**
	 * Apply geo query-param filters to a listing result.
	 *
	 * Reads `geo.bbox` / `geo.near` / `geo.radius` / `geo.property` from
	 * the query params via the spatial filter port and post-filters
	 * `$result['results']` under AND-composition.
	 *
	 * Null-safe: when the geo deps aren't wired (older fixtures),
	 * returns the result unchanged. Parser failures (malformed bbox,
	 * missing radius) return a 422-like error envelope replacing the
	 * results.
	 *
	 * @param array $params The HTTP query params from the request.
	 * @param array $result The listing-result envelope from objectService.
	 *
	 * @return array The result, possibly with `results` filtered down.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function applyGeoQueryFilters(array $params, array $result): array {
		// NC's IRequest parses `geo.bbox` etc. as a nested array
		// (`geo: {bbox: ...}`). Re-flatten back to the dotted form the
		// parser expects, so callers using either notation work.
		$flatParams = $this->flattenGeoParams(params: $params);
		if ($this->asksForGeoFilter(flatParams: $flatParams) === false) {
			return $result;
		}

		try {
			$filters = $this->geo->spatialFilter->fromQueryParams(params: $flatParams);
		} catch (\InvalidArgumentException $e) {
			// Malformed input: surface a 422-shape envelope inside the
			// existing result body so consumers see the validation error
			// without crashing the whole listing path.
			return ['error' => 'geo filter parse error: ' . $e->getMessage(), 'results' => [], 'total' => 0];
		}

		$result = $this->withGeoFilteredRows(result: $result, filters: $filters);
		return $this->withNearestFirst(result: $result, filters: self::distanceOrderFilters(params: $params, filters: $filters));
	}//end applyGeoQueryFilters()

	/**
	 * The search query, asking for every row when the request names a spatial filter.
	 *
	 * The filter narrows the rows after the search, so the page is cut after it (`withGeoPage()`).
	 *
	 * @param array $listing The listing scope.
	 * @param array $query   The search query.
	 *
	 * @return array The query, unpaged for a spatial listing.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
	 */
	private function unpagedForGeo(array $listing, array $query): array {
		if ($this->asksForGeoFilter(flatParams: $this->flattenGeoParams(params: $listing['params'])) === false) {
			return $query;
		}

		return (new GeoListingParams())->unpaged(query: $query);
	}//end unpagedForGeo()

	/**
	 * Cut the page out of a listing the spatial filter narrowed, and set its total and window.
	 *
	 * Only a listing searched without paging (see `searchListing()`) is cut here.
	 *
	 * @param array $params The HTTP query params from the request.
	 * @param array $result The listing envelope, narrowed by the spatial filter.
	 *
	 * @return array The result with one page of `results`.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
	 */
	private function withGeoPage(array $params, array $result): array {
		if ($this->asksForGeoFilter(flatParams: $this->flattenGeoParams(params: $params)) === false || is_array($result['results'] ?? null) === false) {
			return $result;
		}

		$geoParams = new GeoListingParams();

		return $geoParams->pageOf(result: $result, window: $geoParams->windowOf(params: $params));
	}//end withGeoPage()

	/**
	 * The filters to order the rows by distance: the parsed ones, or none when the request names its own `_order`.
	 *
	 * @param array $params  The request's query params.
	 * @param array $filters The parsed filters.
	 *
	 * @return array The filters.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-req-geo-004-filter-objects-within-radius-of-a-point
	 */
	private static function distanceOrderFilters(array $params, array $filters): array {
		if (empty($params['_order']) === false) {
			return [];
		}

		return $filters;
	}//end distanceOrderFilters()

	/**
	 * A result whose rows carry `_geo_distance` and come nearest first under a near filter.
	 *
	 * @param array $result  The result, with an array of rows.
	 * @param array $filters The filters to order by; without a near filter the rows keep their order.
	 *
	 * @return array The result.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-req-geo-004-filter-objects-within-radius-of-a-point
	 */
	private function withNearestFirst(array $result, array $filters): array {
		if ($filters === [] || is_array($result['results'] ?? null) === false) {
			return $result;
		}

		$result['results'] = $this->geo->spatialFilter->nearestFirst(rows: $result['results'], filters: $filters);
		return $result;
	}//end withNearestFirst()

	/**
	 * Whether geo filtering is configured and the request names a geo param.
	 *
	 * @param array $flatParams The params, `geo.*` keys flattened.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	private function asksForGeoFilter(array $flatParams): bool {
		if ($this->geo->spatialFilter === null) {
			return false;
		}

		$named = array_filter(['geo.bbox', 'geo.near', 'geo.radius', 'geo.property'], fn (string $key): bool => isset($flatParams[$key]));
		return $named !== [];
	}//end asksForGeoFilter()

	/**
	 * Hoist the spatial filter's keys into the dotted `geo.bbox: ...` form it expects.
	 *
	 * Accepts already-dotted keys, a nested `geo` array and PHP's underscored
	 * `geo_bbox`; the dotted form takes priority when several are present.
	 *
	 * @param array $params The raw query params from IRequest::getParams.
	 *
	 * @return array The same params with `geo.*` keys hoisted from `geo`.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function flattenGeoParams(array $params): array {
		return (new GeoListingParams())->withDottedKeys(params: $params);
	}//end flattenGeoParams()

	/**
	 * Retrieves a list of all objects across all registers and schemas
	 *
	 * This method returns a paginated list of objects that the current user has access to,
	 * regardless of register or schema boundaries. It supports filtering, sorting, pagination,
	 * faceting, and facetable field discovery through query parameters.
	 *
	 * This endpoint respects both RBAC (Role-Based Access Control) and multitenancy settings:
	 * - Regular users see only objects they have read permission for in their organization
	 * - Admin users can see all objects system-wide (overrides RBAC and multitenancy)
	 *
	 * Supported parameters:
	 * - Standard filters: Any object field (e.g., name, status, etc.)
	 * - Metadata filters: register, schema, uuid, created, updated, etc.
	 * - Pagination: _limit, _offset, _page
	 * - Search: _search
	 * - Rendering: _extend, _fields, _filter/_unset
	 * - Faceting: _facets (facet configuration), _facetable (facetable field discovery)
	 * - Aggregations: _aggregations (enable aggregations in response)
	 * - Debug: _debug (enable debug information in response)
	 * - Source: _source (ignored; the database is the only search source)
	 * - Sorting: _order
	 * - Empty values: _empty (boolean, default: false). When false (default), null, empty string,
	 *   and empty array values are stripped from the response to reduce payload size.
	 *   Set _empty=true to include all properties including empty values.
	 *
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @return JSONResponse A JSON response containing the list of objects with optional facets and facetable fields
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @psalm-return JSONResponse<200|404, array<string, mixed>, array{}>
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Existing suppression, kept.
	 * @SuppressWarnings(PHPMD.NPathComplexity) Existing suppression, kept.
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Cross-table search + multi-schema routing requires branching
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function objects(ObjectOperationsInterface $objectService): JSONResponse {
		$scope = new ObjectsRouteScope(params: $this->request->getParams());
		if ($scope->spansTables() === true) {
			$tables = new CrossTableTargets(registers: $scope->registers, schemas: $scope->schemas);
			return $this->crossTableSearch(targets: $tables, objectService: $objectService);
		}

		$answer = ['register' => null, 'schema' => null];
		if ($scope->namesOneTable() === true) {
			$answer = $this->oneTableListing(scope: $scope, objectService: $objectService);
		}

		if ($answer instanceof JSONResponse) {
			return $answer;
		}

		return $this->searchedListing(resolved: $answer, objectService: $objectService);
	}//end objects()

	/**
	 * The answer for one named table, or its resolved ids when the search should answer.
	 *
	 * The purpose guard sits on the resolution rather than per branch: this
	 * endpoint is a public page, and both branches below descend from here.
	 *
	 * @param ObjectsRouteScope $scope The register and schema the request named.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return array<string, mixed>|JSONResponse The resolved ids, or the response.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function oneTableListing(ObjectsRouteScope $scope, ObjectOperationsInterface $objectService): array|JSONResponse {
		try {
			$resolved = $this->resolveRegisterSchemaRef(
				ref: new RegisterSchemaRef(register: $scope->register, schema: $scope->schema),
				objectService: $objectService
			);

			$answer = $this->refuseUnboundPurpose(resolved: $resolved);
			if ($answer === null && (new MagicMappedTable(resolved: $resolved))->isMapped() === true) {
				$answer = $this->magicTableListing(table: new ObjectsTableRead(scope: $scope, resolved: $resolved), objectService: $objectService);
			}
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: 404);
		}

		return ($answer ?? $resolved);
	}//end oneTableListing()

	/**
	 * The rows of a magic-mapped table, straight from its mapper.
	 *
	 * @param ObjectsTableRead $table The scope and its resolved ids and entities.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The rows and their paging, marked with their source.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function magicTableListing(ObjectsTableRead $table, ObjectOperationsInterface $objectService): JSONResponse {
		$magicMapper = $this->container->get(\OCA\OpenRegister\Db\MagicMapperInterface::class);
		$query = $objectService->buildSearchQuery(
			requestParams: $this->request->getParams(),
			register: $table->resolved['register'],
			schema: $table->resolved['schema']
		);
		// Never request-controlled: the same posture the searched branch of objects() reads with.
		$query['_rbac'] = true;
		$query['_multitenancy'] = true;
		$query['_multitenancy_explicit'] = false;
		$magicTable = new RegisterSchema(register: $table->resolved['registerEntity'], schema: $table->resolved['schemaEntity']);
		$results = $magicMapper->searchObjectsInRegisterSchemaTable(table: $magicTable, query: $query);
		$rows = $this->renderedMagicRows(results: $results, rbac: $query['_rbac']);

		return new JSONResponse(data: $this->magicTablePage(rows: $rows, table: $table->withQuery(query: $query)));
	}//end magicTableListing()

	/**
	 * Rows from a mapper as a reader may see them.
	 *
	 * The direct mapper path bypasses renderEntity, which is where write-only
	 * secrets are redacted, lenses resolved, translations projected and files
	 * listed, so each of those is asked for here. `_rbac` (false for an admin)
	 * gates only the `authorization.read` strip; writeOnly strips unconditionally.
	 *
	 * @param array<int, ObjectEntity> $results The rows.
	 * @param bool $rbac Whether the reader is held to `authorization.read`.
	 *
	 * @return array<int, array<string, mixed>> The serialised rows.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	private function renderedMagicRows(array $results, bool $rbac): array {
		$renderHandler = $this->container->get(\OCA\OpenRegister\Service\Object\RenderObjectInterface::class);
		$renderHandler->redactWriteOnlyFromRows(rows: $results, _rbac: $rbac);
		$renderHandler->applyLensesToRows(rows: $results, _rbac: $rbac);
		$renderHandler->resolveTranslationsForRows(rows: $results);
		$renderHandler->applyTemporalValuesToRows(rows: $results);
		$renderHandler->attachLightweightFilesToRows(rows: $results);

		return array_values(array_map(static fn ($entity) => $entity->jsonSerialize(), $results));
	}//end renderedMagicRows()

	/**
	 * The envelope of a magic-mapped listing.
	 *
	 * @param array<int, array<string, mixed>> $rows The serialised rows.
	 * @param ObjectsTableRead $table The scope and the search query.
	 *
	 * @return array<string, mixed> The envelope, with `@self.source` naming the mapper.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function magicTablePage(array $rows, ObjectsTableRead $table): array {
		if ($this->wantsEmptyValues() === false) {
			$stripped = array_map(callback: [new EmptyValueStripper(), 'stripped'], array: $rows);
		}

		return array_merge(
			['results' => ($stripped ?? $rows)],
			$table->paging(total: count($rows)),
			['@self' => ['source' => 'magic_mapper', 'register' => $table->scope->register, 'schema' => $table->scope->schema]]
		);
	}//end magicTablePage()

	/**
	 * Whether the caller asked to keep null, empty string and empty array values.
	 *
	 * @return bool True for a truthy `_empty`.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function wantsEmptyValues(): bool {
		$params = $this->request->getParams();

		return filter_var(value: ($params['_empty'] ?? false), filter: FILTER_VALIDATE_BOOLEAN);
	}//end wantsEmptyValues()

	/**
	 * The listing through the object search.
	 *
	 * The resolved numeric ids go into the query, so it filters on
	 * `@self.register` and `@self.schema` the way the path-style index() does;
	 * a raw slug never matches those columns.
	 *
	 * @param array<string, mixed> $resolved The resolved ids, null when none were named.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The search result; a 404 when a schema-level read is denied, as in show().
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function searchedListing(array $resolved, ObjectOperationsInterface $objectService): JSONResponse {
		$query = $objectService->buildSearchQuery(requestParams: $this->request->getParams(), register: $resolved['register'], schema: $resolved['schema']);

		try {
			$result = $objectService->searchObjectsPaginated($query);
		} catch (NotAuthorizedException $exception) {
			return new JSONResponse(data: ['error' => 'Not Found'], statusCode: 404);
		} catch (ReadPurposeRefusalInterface $refusal) {
			return self::purposeRefusal(refusal: $refusal);
		}

		if ($this->wantsEmptyValues() === false && is_array(($result['results'] ?? null)) === true) {
			$result['results'] = $this->stripEmptyFromResults(results: $result['results'], schemaEntity: ($resolved['schemaEntity'] ?? null));
		}

		return new JSONResponse(data: $result);
	}//end searchedListing()

	/**
	 * The options a filtered reference property may offer for this record.
	 *
	 * 🔑 IT CALLS THE SAME RESOLVER THE SAVE PATH CALLS. A picker that offers
	 * one set while the save path accepts another is two evaluators of one rule:
	 * the user picks what the form offered and the server refuses it, or the
	 * form offers something the server then accepts and should not have.
	 *
	 * 🔴 NO OPTIONS IS NOT EVERY OPTION. When an operand the filter depends on
	 * has no value yet, this answers an EMPTY list and names the property it is
	 * waiting for, with HTTP 200. Returning the unfiltered set would show every
	 * contact in the register to somebody who had not yet chosen an
	 * organisation, and each of those is a value they were never meant to
	 * browse. A 200 with `needs` is the honest shape: the request was fine, the
	 * answer is "not yet, choose that first".
	 *
	 * The record's values come from the stored object, with `_draft` merged over
	 * them, because the case a picker exists for is a form being filled in and
	 * those values are not saved yet.
	 *
	 * @param string $id The record being edited.
	 * @param string $register The register.
	 * @param string $schema The schema.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The options, or what is still needed.
	 *
	 * @NoAdminRequired
	 *
	 * @contract tests/e2e/ci/reference-options.spec.ts
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @no-admin-idor-exempt Guarded downstream: the stored record is read with ObjectService::find (read RBAC + multitenancy, as a lookup)
	 *   and the options come from ObjectService searches in the caller's scope, so the picker lists only what the caller may read.
	 */
	#[NoAdminRequired]
	public function referenceOptions(string $id, string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		$property = (string)($this->request->getParam('property') ?? '');
		if (trim($property) === '') {
			return new JSONResponse(data: ['message' => 'Name the property whose options you want, with ?property=<name>.'], statusCode: 400);
		}

		return $this->optionsFor(
			ask: new ReferenceOptionsAsk(id: $id, register: $register, schema: $schema, property: $property),
			objectService: $objectService
		);
	}//end referenceOptions()

	/**
	 * The options once the property is known.
	 *
	 * @param ReferenceOptionsAsk $ask The record and property.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The options, or why there are none.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function optionsFor(ReferenceOptionsAsk $ask, ObjectOperationsInterface $objectService): JSONResponse {
		$schemaEntity = $this->optionsSchema(ask: $ask, objectService: $objectService);
		if ($schemaEntity instanceof JSONResponse) {
			return $schemaEntity;
		}

		$answer = new ReferenceOptionsAnswer(request: $this->request, logger: $this->logger, lookup: $this->storedForOptions(...), search: $objectService);

		try {
			return $answer->answer(ask: $ask, schema: $schemaEntity);
		} catch (MultipleObjectsReturnedException $e) {
			return $this->ambiguousIdentifierResponse(id: $ask->id);
		}
	}//end optionsFor()

	/**
	 * The record as it stands, read as a lookup in the caller's scope.
	 *
	 * @param ReferenceOptionsAsk $ask The record.
	 *
	 * @return ObjectEntity|null The stored record.
	 *
	 * @throws \Exception When the lookup fails; ReferenceOptionsSources catches it, an ambiguous id reaches optionsFor().
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause is a request-wide frame stack every writer shares by design; an injected instance
	 * would split it.
	 */
	private function storedForOptions(ReferenceOptionsAsk $ask): ?ObjectEntity {
		return (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $ask->id,
			options: new ObjectFindOptions(register: $ask->register, schema: $ask->schema, render: false)
		));
	}//end storedForOptions()

	/**
	 * The schema of the record a reference-options read is about.
	 *
	 * @param ReferenceOptionsAsk $ask The register and schema in the URL.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return Schema|JSONResponse The schema, or a 404.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function optionsSchema(ReferenceOptionsAsk $ask, ObjectOperationsInterface $objectService): Schema|JSONResponse {
		try {
			$resolved = $this->resolveRegisterSchemaRef(
				ref: new RegisterSchemaRef(register: $ask->register, schema: $ask->schema),
				objectService: $objectService
			);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: 404);
		}

		$schemaEntity = ($resolved['schemaEntity'] ?? null);
		if (($schemaEntity instanceof Schema) === false) {
			return new JSONResponse(data: ['message' => 'Schema not found.'], statusCode: 404);
		}

		return $schemaEntity;
	}//end optionsSchema()

	/**
	 * Shows a specific object from a register and schema
	 *
	 * Retrieves and returns a single object from the specified register and schema,
	 * with support for field filtering and related object extension.
	 *
	 * @param string $id The object ID
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param ObjectHandlerAccessInterface $objectService The object service
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @return JSONResponse JSON response with the object or error
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity) Existing suppression, kept.
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Object retrieval with slug resolution + access checks requires branching
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 * @spec openspec/specs/objects-crud/spec.md#REQ-RAT-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FormerSlugSignal is a stateless helper over its arguments; there is nothing to inject.
	 * WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function show(string $id, string $register, string $schema, ObjectHandlerAccessInterface $objectService): JSONResponse {
		\OCA\OpenRegister\Service\WritePhase::stamp('ctrl.show.in');

		try {
			$resolved = $this->resolveRegisterSchemaRef(ref: new RegisterSchemaRef(register: $register, schema: $schema), objectService: $objectService);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: 404);
		}

		// Doelbinding, before the object is fetched. A refused read must not
		// have happened at all, so the guard runs ahead of the read rather than
		// filtering what came back.
		$refusal = $this->refuseUnboundPurpose(resolved: $resolved);
		if ($refusal !== null) {
			return $refusal;
		}

		$show = new ObjectShow(id: $id, path: [$register, $schema], resolved: $resolved, services: $this->showServices(objectService: $objectService));

		return FormerSlugSignal::apply(response: $this->shownObject(show: $show), headers: $this->formerSlugHeaders);
	}//end show()

	/**
	 * Show the object a schema's identity points at: `GET .../by-key?<property>=<value>&...`.
	 *
	 * Resolves the identity values to one uuid and hands it to show(), so RBAC,
	 * multitenancy, read logging and rendering stay in the one path they live in.
	 *
	 * @param string                       $register      The register slug or identifier.
	 * @param string                       $schema        The schema slug or identifier.
	 * @param ObjectHandlerAccessInterface $objectService The object service.
	 * @param ObjectKeyResolver            $keys          Resolves the identity values.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @return JSONResponse The object, or 400, 404 or 409.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function showByKey(string $register, string $schema, ObjectHandlerAccessInterface $objectService, ObjectKeyResolver $keys): JSONResponse {
		$id = $this->idByKey(target: $this->keyTarget(path: [$register, $schema], objectService: $objectService), keys: $keys);
		if ($id instanceof JSONResponse) {
			return $id;
		}

		return $this->show(id: $id, register: $register, schema: $schema, objectService: $objectService);
	}//end showByKey()

	/**
	 * Replace the object a schema's identity points at: `PUT .../by-key?...`.
	 *
	 * @param string                    $register      The register slug or identifier.
	 * @param string                    $schema        The schema slug or identifier.
	 * @param ObjectOperationsInterface $objectService The object service.
	 * @param ObjectKeyResolver         $keys          Resolves the identity values.
	 *
	 * @NoAdminRequired
	 *
	 * @PublicPage
	 *
	 * @return JSONResponse The updated object, or 400, 404 or 409.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	#[UserRateLimit(limit: 300, period: 60)]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function updateByKey(string $register, string $schema, ObjectOperationsInterface $objectService, ObjectKeyResolver $keys): JSONResponse {
		$id = $this->idByKey(target: $this->keyTarget(path: [$register, $schema], objectService: $objectService), keys: $keys);
		if ($id instanceof JSONResponse) {
			return $id;
		}

		return $this->update(register: $register, schema: $schema, id: $id, objectService: $objectService);
	}//end updateByKey()

	/**
	 * Patch the object a schema's identity points at: `PATCH .../by-key?...`.
	 *
	 * @param string                    $register      The register slug or identifier.
	 * @param string                    $schema        The schema slug or identifier.
	 * @param ObjectOperationsInterface $objectService The object service.
	 * @param ObjectKeyResolver         $keys          Resolves the identity values.
	 *
	 * @NoAdminRequired
	 *
	 * @PublicPage
	 *
	 * @return JSONResponse The patched object, or 400, 404 or 409.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	#[UserRateLimit(limit: 300, period: 60)]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function patchByKey(string $register, string $schema, ObjectOperationsInterface $objectService, ObjectKeyResolver $keys): JSONResponse {
		$id = $this->idByKey(target: $this->keyTarget(path: [$register, $schema], objectService: $objectService), keys: $keys);
		if ($id instanceof JSONResponse) {
			return $id;
		}

		return $this->patch(register: $register, schema: $schema, id: $id, objectService: $objectService);
	}//end patchByKey()

	/**
	 * Delete the object a schema's identity points at: `DELETE .../by-key?...`.
	 *
	 * @param string                       $register      The register slug or identifier.
	 * @param string                       $schema        The schema slug or identifier.
	 * @param ObjectHandlerAccessInterface $objectService The object service.
	 * @param ObjectKeyResolver            $keys          Resolves the identity values.
	 *
	 * @NoAdminRequired
	 *
	 * @PublicPage
	 *
	 * @return JSONResponse The deletion's answer, or 400, 404 or 409.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	#[UserRateLimit(limit: 300, period: 60)]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function destroyByKey(string $register, string $schema, ObjectHandlerAccessInterface $objectService, ObjectKeyResolver $keys): JSONResponse {
		$id = $this->idByKey(target: $this->keyTarget(path: [$register, $schema], objectService: $objectService), keys: $keys);
		if ($id instanceof JSONResponse) {
			return $id;
		}

		return $this->destroy(id: $id, register: $register, schema: $schema, objectService: $objectService);
	}//end destroyByKey()

	/**
	 * The uuid the request's identity values point at, or the answer that says why there is none.
	 *
	 * The values are read from the query string only, so a PUT or PATCH body
	 * cannot steer which object it writes to. A schema without an identity and
	 * a key no readable object carries are both 404; a missing value is 400;
	 * two matches (data from before the identity) are 409 with both uuids.
	 *
	 * @param array|JSONResponse $target The resolved register and schema (see keyTarget()), or the 404 that resolving gave.
	 * @param ObjectKeyResolver  $keys   Resolves the identity values.
	 *
	 * @return string|JSONResponse The uuid, or the refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function idByKey(array|JSONResponse $target, ObjectKeyResolver $keys): string|JSONResponse {
		if ($target instanceof JSONResponse) {
			return $target;
		}

		$target['identity'] = $keys->identityOf(schema: $target['schemaEntity']);
		if ($target['identity'] === null) {
			return new JSONResponse(data: ['message' => 'This schema declares no identity, so its objects have no key.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return $this->idForIdentity(target: $target, keys: $keys);
	}//end idByKey()

	/**
	 * The register and schema a by-key request names, or 404 when either is unknown.
	 *
	 * @param array{0:string,1:string}  $path          The register and schema from the path.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return array|JSONResponse The resolved register and schema, or the 404.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function keyTarget(array $path, ObjectOperationsInterface $objectService): array|JSONResponse {
		try {
			return $this->resolveRegisterSchemaRef(ref: new RegisterSchemaRef(register: $path[0], schema: $path[1]), objectService: $objectService);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: Http::STATUS_NOT_FOUND);
		}
	}//end keyTarget()

	/**
	 * The uuid the query string's identity values point at in a resolved register and schema.
	 *
	 * @param array{registerEntity: mixed, schemaEntity: mixed, identity: mixed} $target The resolved register, schema and identity.
	 * @param ObjectKeyResolver                                                   $keys   Resolves the identity values.
	 *
	 * @return string|JSONResponse The uuid, or the refusal (400 missing value, 404 no match, 409 several).
	 */
	private function idForIdentity(array $target, ObjectKeyResolver $keys): string|JSONResponse {
		$values  = $this->keyQuery();
		$missing = $keys->missing(identity: $target['identity'], values: $values);
		if ($missing !== []) {
			return new JSONResponse(
				data: ['message' => 'The key needs a value for: ' . implode(', ', $missing) . '.', 'missing' => $missing],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $this->keyMatchAnswer(
			uuids: $keys->resolve(register: $target['registerEntity'], schema: $target['schemaEntity'], values: $values)
		);
	}//end idForIdentity()

	/**
	 * The answer for the uuids a key matched: the one uuid, or 404 for none and 409 for several.
	 *
	 * @param array<int, string> $uuids The matching uuids.
	 *
	 * @return string|JSONResponse The uuid, or the refusal.
	 */
	private function keyMatchAnswer(array $uuids): string|JSONResponse {
		return match (count($uuids)) {
			0 => new JSONResponse(data: ['message' => 'No object has this key.'], statusCode: Http::STATUS_NOT_FOUND),
			1 => $uuids[0],
			default => new JSONResponse(
				data: ['message' => 'More than one object has this key.', 'objects' => $uuids],
				statusCode: Http::STATUS_CONFLICT
			),
		};
	}//end keyMatchAnswer()

	/**
	 * The request's query-string parameters.
	 *
	 * @return array<string,mixed> The parameters.
	 */
	private function keyQuery(): array {
		$query = [];
		parse_str((string)parse_url($this->request->getRequestUri(), PHP_URL_QUERY), $query);

		return $query;
	}//end keyQuery()

	/**
	 * What show() asks of the request's object service.
	 *
	 * @param ObjectHandlerAccessInterface $objectService The object service.
	 *
	 * @return ShowServices The services.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function showServices(ObjectHandlerAccessInterface $objectService): ShowServices {
		return new ShowServices(
			objects: $objectService,
			permissions: $objectService->getPermissionHandler(),
			names: $objectService->getCacheHandler()
		);
	}//end showServices()

	/**
	 * Read one object for show().
	 *
	 * A denied read answers 404, not 403, so an unauthorized caller cannot tell
	 * "exists but forbidden" from "does not exist".
	 *
	 * @param ObjectShow $show The object asked for and its resolved scope.
	 *
	 * @return JSONResponse The object, or the refusal.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function shownObject(ObjectShow $show): JSONResponse {
		$read = new ObjectReadOptions(params: $this->request->getParams(), admin: $this->isCurrentUserAdmin());

		try {
			return $this->shownOrAbsent(show: $show, read: $read);
		} catch (DoesNotExistException $exception) {
			// A soft-deleted object surfaces here too: the refusal names the trash
			// and its window rather than a bare "Not Found".
			return $this->missedShow(show: $show, read: $read);
		} catch (NotAuthorizedException $exception) {
			return new JSONResponse(data: ['error' => 'Not Found'], statusCode: 404);
		} catch (MultipleObjectsReturnedException $exception) {
			return $this->ambiguousIdentifierResponse(id: $show->id);
		}
	}//end shownObject()

	/**
	 * The object for show(), or the refusal for an object that is absent or moved.
	 *
	 * @param ObjectShow        $show The object asked for and its resolved scope.
	 * @param ObjectReadOptions $read The caller's render options and scope.
	 *
	 * @return JSONResponse The object, or the refusal.
	 *
	 * @throws DoesNotExistException          When the read throws a miss.
	 * @throws NotAuthorizedException         When the caller may not read the object.
	 * @throws MultipleObjectsReturnedException When the identifier is ambiguous.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function shownOrAbsent(ObjectShow $show, ObjectReadOptions $read): JSONResponse {
		$objectEntity = $this->foundForShow(show: $show, read: $read);
		if ($objectEntity === null) {
			return $this->missedShow(show: $show, read: $read);
		}

		return $this->shownFound(shown: new ShownEntity(show: $show, entity: $objectEntity, extend: $read->extend), read: $read);
	}//end shownOrAbsent()

	/**
	 * The response for an object show() found: moved, outside this path, a draft, or the rendered object.
	 *
	 * @param ShownEntity       $shown The object asked for and the object as found.
	 * @param ObjectReadOptions $read  The caller's render options and scope.
	 *
	 * @return JSONResponse The object, or the refusal.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DraftVersionRead is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function shownFound(ShownEntity $shown, ObjectReadOptions $read): JSONResponse {
		$show  = $shown->show;
		$moved = $this->movedShowOfFound(shown: $shown, read: $read);
		if ($moved !== null) {
			return $moved;
		}

		if ($this->livesElsewhere(show: $show, entity: $shown->entity) === true) {
			return new JSONResponse(data: ['error' => 'Not Found'], statusCode: 404);
		}

		if (DraftVersionRead::namesADraft(version: $this->draftVersion()) === true) {
			return $this->draftShow(shown: $shown, read: $read);
		}

		return $this->renderedShow(shown: $shown, read: $read);
	}//end shownFound()

	/**
	 * The object at a draft version: the draft's delta merged onto the live data, rendered the same way.
	 *
	 * A draft that does not exist, or that the caller may not see, answers 404
	 * like a missing object, so the answer does not tell which drafts exist.
	 *
	 * @param ShownEntity       $shown The request and the live object, already read under the caller's access.
	 * @param ObjectReadOptions $read  The read options.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions/design.md
	 */
	private function draftShow(ShownEntity $shown, ObjectReadOptions $read): JSONResponse {
		$draft = $this->draftOf(live: $shown, version: $this->draftVersion());
		if ($draft === null) {
			return new JSONResponse(data: ['error' => 'Not Found'], statusCode: 404);
		}

		$drafted = new ShownEntity(show: $shown->show, entity: $draft->entity, extend: $read->extend);
		return self::stampedDraft(response: $this->renderedShow(shown: $drafted, read: $read), draft: $draft);
	}//end draftShow()

	/**
	 * The draft key the request asks for in `version`, trimmed; '' when it names none.
	 *
	 * @return string The draft key.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions/design.md
	 */
	private function draftVersion(): string {
		return trim((string)$this->request->getParam('version', ''));
	}//end draftVersion()

	/**
	 * The draft at a version key, read as the current user, or null when the schema did not resolve
	 * or the draft does not exist or is hidden.
	 *
	 * @param ShownEntity $live    The live object and the show request whose schema it has.
	 * @param string      $version The draft key.
	 *
	 * @return DraftVersionRead|null The draft read.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DraftVersionRead is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function draftOf(ShownEntity $live, string $version): ?DraftVersionRead {
		$schema = ($live->show->resolved['schemaEntity'] ?? null);
		if ($schema instanceof Schema === false) {
			return null;
		}

		return DraftVersionRead::of(
			drafts: $this->container->get(DraftService::class),
			access: new DraftAccess(object: $live->entity, schema: $schema, caller: $this->userSession->getUser()?->getUID()),
			key: $version
		);
	}//end draftOf()

	/**
	 * A rendered show with the draft's version stamped on its body, when the body is an array.
	 *
	 * @param JSONResponse     $response The rendered show of the draft.
	 * @param DraftVersionRead $draft    The draft that was rendered.
	 *
	 * @return JSONResponse The same response.
	 */
	private static function stampedDraft(JSONResponse $response, DraftVersionRead $draft): JSONResponse {
		$data = $response->getData();
		if (is_array($data) === true) {
			$response->setData($draft->stamped(rendered: $data));
		}

		return $response;
	}//end stampedDraft()

	/**
	 * Find the object without rendering it.
	 *
	 * Rendering waits for the single renderEntity() call; permission checks and
	 * read logging inside find() still run.
	 *
	 * @param ObjectShow $show The object asked for.
	 * @param ObjectReadOptions $read The caller's render options and scope.
	 *
	 * @return ObjectEntity|null The object, or null when it is absent.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function foundForShow(ObjectShow $show, ObjectReadOptions $read): ?ObjectEntity {
		try {
			// The miss path, missedShow(), finds a moved object with one cross-table search, so the
			// register-wide retry in find() would only search for a miss twice.
			$found = $this->objectService->find(
				id: $show->id,
				options: new ScopedObjectFindOptions(register: $show->path[0], schema: $show->path[1], extend: $read->extend, render: false),
				_rbac: $read->scoped,
				_multitenancy: $read->scoped
			);
		} catch (DoesNotExistException $e) {
			// A miss stays the miss it was: thrown when the read threw, null when it answered null.
			return $this->scopedGrantFor(show: $show, read: $read) ?? throw $e;
		}

		return $found ?? $this->scopedGrantFor(show: $show, read: $read);
	}//end foundForShow()


	/**
	 * The record a scoped read did not find but the caller holds a grant on, or null.
	 *
	 * Unscoped reads already saw every record, so only a scoped read looks further.
	 *
	 * @param ObjectShow        $show The object asked for.
	 * @param ObjectReadOptions $read The caller's render options and scope.
	 *
	 * @return ObjectEntity|null The granted record, or null.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function scopedGrantFor(ObjectShow $show, ObjectReadOptions $read): ?ObjectEntity {
		if ($read->scoped !== true) {
			return null;
		}

		return $this->grantedOnThisRecord(show: $show, read: $read);
	}//end scopedGrantFor()

	/**
	 * The object, when a grant that holds for this one record lets the caller read it.
	 *
	 * The list filter (SQL) knows the schema's rules but not the grants that hold
	 * for one record and live in the permission handler only: emergency access
	 * taken with a reason, and a current party relationship. So when the schema
	 * declares break glass, or some relationship schema declares relationship
	 * grants, a scoped read that found nothing reads the row again inside the
	 * caller's organisations, without the rules, and returns it only when the
	 * handler grants `read`. The handler asks the ordinary rules first, so this
	 * never widens what they decide; it adds only what a holding take or a
	 * current relationship adds. Without either declaration there is no second query.
	 *
	 * @param ObjectShow        $show The object asked for.
	 * @param ObjectReadOptions $read The caller's render options.
	 *
	 * @return ObjectEntity|null The object, or null when no grant lets the caller read it.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BreakGlassDeclaration is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function grantedOnThisRecord(ObjectShow $show, ObjectReadOptions $read): ?ObjectEntity {
		$schema = $this->recordGrantSchema(show: $show, read: $read);
		if ($schema === null) {
			return null;
		}

		$row = $this->rowWithoutRules(show: $show, read: $read);
		if ($row !== null && $this->mayReadRow(schema: $schema, row: $row) === true) {
			return $row;
		}

		return null;
	}//end grantedOnThisRecord()

	/**
	 * Whether the signed-in user may read the row under the schema's rules, as its owner sees it.
	 *
	 * @param Schema       $schema The schema whose rules apply.
	 * @param ObjectEntity $row    The row read without rules.
	 *
	 * @return bool True when the permission handler allows the read.
	 */
	private function mayReadRow(Schema $schema, ObjectEntity $row): bool {
		$ask = (new PermissionAsk(schema: $schema, action: 'read'))
			->askedBy(userId: null, objectOwner: $row->getOwner())
			->about(object: $row, register: null);
		$permissions = $this->container->get(\OCA\OpenRegister\Service\Object\PermissionHandlerInterface::class);

		return $permissions->hasPermission(ask: $ask);
	}//end mayReadRow()

	/**
	 * The schema of a scoped show when it declares record-level grants, or null.
	 *
	 * @param ObjectShow        $show The show being answered.
	 * @param ObjectReadOptions $read The read options: an unscoped read has no grants to consult.
	 *
	 * @return Schema|null The schema.
	 */
	private function recordGrantSchema(ObjectShow $show, ObjectReadOptions $read): ?Schema {
		if ($read->scoped === false) {
			return null;
		}

		$schema = ($show->resolved['schemaEntity'] ?? null);
		if (($schema instanceof Schema) === false || $this->recordGrantsDeclared(schema: $schema) === false) {
			return null;
		}

		return $schema;
	}//end recordGrantSchema()

	/**
	 * Whether a grant on the record itself can apply: the schema declares
	 * break glass, or some relationship schema declares relationship grants.
	 * Without either there is no second query.
	 *
	 * @param Schema $schema The schema of the object asked for.
	 *
	 * @return bool True when a record grant is declared.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BreakGlassDeclaration is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function recordGrantsDeclared(Schema $schema): bool {
		return \OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::fromSchema(schema: $schema) !== null
			|| $this->relationshipGrantsDeclared() === true;
	}//end recordGrantsDeclared()

	/**
	 * The object read again inside the caller's organisations, without the rules.
	 *
	 * @param ObjectShow        $show The object asked for.
	 * @param ObjectReadOptions $read The caller's render options.
	 *
	 * @return ObjectEntity|null The row, or null when it does not exist.
	 */
	private function rowWithoutRules(ObjectShow $show, ObjectReadOptions $read): ?ObjectEntity {
		try {
			return $this->objectService->find(
				id: $show->id,
				options: new ObjectFindOptions(register: $show->path[0], schema: $show->path[1], extend: $read->extend, render: false),
				_rbac: false,
				_multitenancy: true
			);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end rowWithoutRules()

	/**
	 * Whether some schema declares relationship grants; false when the resolver is unavailable.
	 *
	 * @return bool True when a relationship can grant a read at all.
	 */
	private function relationshipGrantsDeclared(): bool {
		try {
			$resolver = $this->container->get(\OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver::class);
		} catch (\Throwable $e) {
			return false;
		}

		return ($resolver instanceof \OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver) === true
			&& $resolver->declaresAny() === true;
	}//end relationshipGrantsDeclared()

	/**
	 * The object at its new address, when the address asked for is one it moved away from.
	 *
	 * Only on a miss, so the read path of every object stays as it was. The
	 * object is read again THROUGH show() at its new address, so the purpose
	 * binding, RBAC, redaction and rendering of that address apply, not those
	 * of the address it left. One hop only: an address that resolves to
	 * another moved address is not followed further.
	 *
	 * @param ObjectShow        $show The object asked for and its resolved scope.
	 * @param ObjectReadOptions $read The caller's scope.
	 *
	 * @return JSONResponse|null The object with `@self.movedTo`, a refusal at the new address, or null when it did not move from here.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	private function movedShow(ObjectShow $show, ObjectReadOptions $read): ?JSONResponse {
		if ($this->followingMove === true) {
			return null;
		}

		$moved = $this->movedDestination(show: $show, read: $read);
		if ($moved === null) {
			return null;
		}

		$refusal = $this->refuseUnboundPurpose(resolved: $moved['resolved']);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->withMovedTo(response: $this->followMove(show: $show, moved: $moved), movedTo: $moved['to']);
	}//end movedShow()

	/**
	 * Read the object at the address it moved to, without following a second move.
	 *
	 * @param ObjectShow $show  The original read.
	 * @param array      $moved Where it moved to (`to`) and that address resolved (`resolved`).
	 *
	 * @return JSONResponse The object at its new address.
	 */
	private function followMove(ObjectShow $show, array $moved): JSONResponse {
		$to = $moved['to'];
		$this->followingMove = true;
		try {
			return $this->shownObject(
				show: new ObjectShow(id: $to['uuid'], path: [$to['register'], $to['schema']], resolved: $moved['resolved'], services: $show->services)
			);
		} finally {
			$this->followingMove = false;
		}
	}//end followMove()

	/**
	 * Where an object that missed here moved to, with that address resolved.
	 *
	 * @param ObjectShow        $show The object asked for and its resolved scope.
	 * @param ObjectReadOptions $read The caller's scope.
	 *
	 * @return array{to: array<string, mixed>, resolved: array<string, mixed>}|null Null when it did not move from here
	 *     or the new address does not resolve.
	 */
	private function movedDestination(ObjectShow $show, ObjectReadOptions $read): ?array {
		try {
			$to = $this->movedRecord(show: $show, read: $read);
			if ($to === null) {
				return null;
			}

			$ref = new RegisterSchemaRef(register: $to['register'], schema: $to['schema']);
			$resolved = $this->resolveRegisterSchemaRef(ref: $ref, objectService: $show->services->objects);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return null;
		}

		return ['to' => $to, 'resolved' => $resolved];
	}//end movedDestination()

	/**
	 * The address an object moved to, or null when it did not move or moves are not tracked.
	 *
	 * @param ObjectShow        $show The read whose identifier may have moved.
	 * @param ObjectReadOptions $read Whether the lookup is scoped to the caller.
	 *
	 * @return array<string, mixed>|null The move record's destination.
	 */
	private function movedRecord(ObjectShow $show, ObjectReadOptions $read): ?array {
		$lookup = $this->movedObjectLookup();
		if ($lookup === null) {
			return null;
		}

		return $lookup->movedFrom(
			identifier: $show->id,
			register: (string)$show->resolved['register'],
			schema: (string)$show->resolved['schema'],
			scoped: $read->scoped
		);
	}//end movedRecord()

	/**
	 * The moved-object lookup, or null when none is available.
	 *
	 * @return \OCA\OpenRegister\Service\Object\MovedObjectLookupInterface|null
	 */
	private function movedObjectLookup(): ?\OCA\OpenRegister\Service\Object\MovedObjectLookupInterface {
		try {
			$lookup = $this->container->get(\OCA\OpenRegister\Service\Object\MovedObjectLookupInterface::class);
		} catch (\Throwable $e) {
			// No lookup is no answer: the miss stays the miss it was.
			return null;
		}

		if (($lookup instanceof \OCA\OpenRegister\Service\Object\MovedObjectLookupInterface) === false) {
			return null;
		}

		return $lookup;
	}//end movedObjectLookup()

	/**
	 * The object at its new address, when find() answered the old one with an object that lives elsewhere.
	 *
	 * The object find() answers resolves a uuid across every table, so the old address of a moved
	 * object is not a miss: it comes back with the object from its new table.
	 * Rendering that as if it lived here would answer the bookmark without
	 * saying where the object went, and under the old address's scope. So an
	 * object whose own register or schema is not the one asked for is checked
	 * against the move record and, when it moved from here, read again through
	 * show() at its new address, exactly as a miss would be. An object that
	 * lives where it was asked for never reaches the lookup, so the read path
	 * of every other object stays as it was.
	 *
	 * @param ShownEntity       $shown The object asked for with its resolved scope, and the object find() answered.
	 * @param ObjectReadOptions $read  The caller's scope.
	 *
	 * @return JSONResponse|null The object with `@self.movedTo`, or null when it lives here or did not move from here.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	private function movedShowOfFound(ShownEntity $shown, ObjectReadOptions $read): ?JSONResponse {
		if ($this->followingMove === true) {
			return null;
		}

		$show   = $shown->show;
		$entity = $shown->entity;

		$livesHere = (string)$entity->getRegister() === (string)($show->resolved['register'] ?? '')
			&& (string)$entity->getSchema() === (string)($show->resolved['schema'] ?? '');
		if ($livesHere === true) {
			return null;
		}

		return $this->movedShow(show: $show, read: $read);
	}//end movedShowOfFound()

	/**
	 * Whether the object find() answered lives in another register or schema than the one asked for.
	 *
	 * The finder resolves a uuid across every table. An object that lives elsewhere and
	 * did not move from here is not at this address, so show() answers it as a miss
	 * instead of rendering it under a schema it does not belong to. An object or a
	 * path without a recorded register or schema has nothing to compare and is kept.
	 *
	 * @param ObjectShow   $show   The object asked for and its resolved scope.
	 * @param ObjectEntity $entity The object find() answered.
	 *
	 * @return bool True when both sides name a register and schema and they differ.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function livesElsewhere(ObjectShow $show, ObjectEntity $entity): bool {
		$asked = [(string)($show->resolved['register'] ?? ''), (string)($show->resolved['schema'] ?? '')];
		$owns  = [(string)$entity->getRegister(), (string)$entity->getSchema()];
		if (in_array('', $asked, true) === true || in_array('', $owns, true) === true) {
			return false;
		}

		return $asked !== $owns;
	}//end livesElsewhere()

	/**
	 * Name the new address on a found object, so the caller can update what it holds.
	 *
	 * @param JSONResponse                                                       $response The answer at the new address.
	 * @param array{register: string, schema: string, uuid: string, movedAt: string} $movedTo  The new address.
	 *
	 * @return JSONResponse The answer, with `@self.movedTo` when it carries the object.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	private function withMovedTo(JSONResponse $response, array $movedTo): JSONResponse {
		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false || is_array($data['@self'] ?? null) === false) {
			return $response;
		}

		$data['@self']['movedTo'] = [
			'register' => $movedTo['register'],
			'schema'   => $movedTo['schema'],
			'id'       => $movedTo['uuid'],
			'movedAt'  => $movedTo['movedAt'],
		];
		$response->setData($data);

		return $response;
	}//end withMovedTo()

	/**
	 * The answer for an object find() did not return: moved, in the trash, or absent.
	 *
	 * One cross-table search (deleted rows included) decides. An object that exists
	 * nowhere for this caller answers the plain 404 at once, so a miss costs no
	 * more searches than the one that proved it (a miss used to run three).
	 *
	 * @param ObjectShow        $show The object asked for and its resolved scope.
	 * @param ObjectReadOptions $read The caller's scope.
	 *
	 * @return JSONResponse The moved object, or the 404.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	private function missedShow(ObjectShow $show, ObjectReadOptions $read): JSONResponse {
		$context = $this->trashedContext(show: $show, read: $read);
		if ((($context['object'] ?? null) instanceof ObjectEntity) === false) {
			return $this->absentObject(show: $show, context: []);
		}

		return ($this->movedShow(show: $show, read: $read) ?? $this->absentObject(show: $show, context: $context));
	}//end missedShow()

	/**
	 * The 404 for an object find() did not return.
	 *
	 * The refusal says where the object went: a flat "not found" on a
	 * soft-deleted object makes a caseworker think their work is gone, when it
	 * is in the trash with a stated window still open.
	 *
	 * @param ObjectShow           $show    The object asked for and its resolved scope.
	 * @param array<string, mixed> $context The one lookup of the miss, see trashedContext().
	 *
	 * @return JSONResponse The 404.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function absentObject(ObjectShow $show, array $context): JSONResponse {
		$deleted = $this->deletedRefusal(show: $show, context: $context);
		if ($deleted !== null) {
			return new JSONResponse(data: $deleted, statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: ['error' => "Object with id {$show->id} not found"], statusCode: Http::STATUS_NOT_FOUND);
	}//end absentObject()

	/**
	 * Render a found object for its reader.
	 *
	 * This is the ONLY render on the show() path: writeOnly redaction and
	 * read-authorization stripping happen here, exactly once, inside
	 * renderEntity(). The JSON-LD serializer wraps the rendered array, so all
	 * of that stays applied to it. The permitted actions come AFTER the empty
	 * strip: an empty list of actions is an answer, not an empty value.
	 *
	 * @param ShownEntity $shown The found object and its resolved scope.
	 * @param ObjectReadOptions $read The caller's render options and scope.
	 *
	 * @return JSONResponse The object.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function renderedShow(ShownEntity $shown, ObjectReadOptions $read): JSONResponse {
		$this->grantExplicitReveal(object: $shown->entity);
		$rendered = $this->withSelfExtras(rendered: $this->renderedEntity(entity: $shown->entity, read: $read), shown: $shown);
		if ($this->wantsEmptyValues() === false) {
			$rendered = $this->emptyValueStripper(schemaEntity: ($shown->show->resolved['schemaEntity'] ?? null))->stripped(data: $rendered);
		}

		$rendered = $this->withPermittedActions(renderedData: $rendered, shown: $shown);
		if ($this->wantsJsonLd() === true && $shown->show->hasEntities() === true) {
			return $this->jsonLdObjectResponse(renderedObject: $rendered, resolved: $shown->show->resolved);
		}

		return new JSONResponse(data: $rendered);
	}//end renderedShow()

	/**
	 * Honour `_reveal` for the object found, by its uuid.
	 *
	 * Only on this single-object read: an extended or listed object stays masked,
	 * whatever id or slug it shares with the route (property-explicit-reveal).
	 *
	 * @param ObjectEntity $object The object found.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function grantExplicitReveal(ObjectEntity $object): void {
		$explicitReveal = $this->container->get(\OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface::class);
		if ($explicitReveal instanceof \OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface) {
			$params = $this->request->getParams();
			$explicitReveal->grantFor(objectId: (string)$object->getUuid(), reveal: (string)($params['_reveal'] ?? ''));
		}
	}//end grantExplicitReveal()

	/**
	 * The render of one object.
	 *
	 * @param ObjectEntity $entity The object.
	 * @param ObjectReadOptions $read The caller's render options and scope.
	 *
	 * @return array<string, mixed> The rendered object.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function renderedEntity(ObjectEntity $entity, ObjectReadOptions $read): array {
		// The reader's own follow state rides every single-object read
		// (`merge-follow-and-favourites`: reads carry `@self.watching` and its
		// deprecated alias `@self.favourite`). Lists ask for it with `_extend`,
		// because there it costs a lookup per row; here it is one.
		$extend = array_values(array_unique(array_merge(($read->extend ?? []), ['@self.watching'])));

		return $this->objectService->renderEntity(
			entity: $entity,
			selection: new RenderSelection(extend: $extend, filter: $read->filter, fields: $read->fields, unset: $read->unset),
			_rbac: $read->scoped,
			_multitenancy: $read->scoped
		);
	}//end renderedEntity()

	/**
	 * Add what `_extend` asked for to `@self`, with the tab badges.
	 *
	 * The badges are attached here and nowhere else: this is the only read path
	 * that knows it renders exactly one object.
	 *
	 * @param array<string, mixed> $rendered The rendered object.
	 * @param ShownEntity $shown The found object and the extensions asked for.
	 *
	 * @return array<string, mixed> The object with its extras.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private function withSelfExtras(array $rendered, ShownEntity $shown): array {
		if (isset($rendered['@self']) === false) {
			return $rendered;
		}

		$self = $rendered['@self'];
		if (in_array(self::UNREAD_COUNTS_EXTEND, $shown->extend, true) === true) {
			$self = $this->withUnreadCounts(self: $self, object: $shown->entity);
		}

		$rendered['@self'] = array_merge($self, $shown->resolvedExtras());
		if (in_array('_names', $shown->extend, true) === true) {
			$rendered['@self']['names'] = $this->collectNamesForResponse(renderedData: $rendered, cacheHandler: $shown->show->services->names);
		}

		return $rendered;
	}//end withSelfExtras()

	/**
	 * The 409 answer for an identifier that matches more than one object (#4037).
	 *
	 * Existing duplicates are kept on purpose (BC2), so this is a state the
	 * caller can act on, by asking with the uuid, and not a server fault: 409,
	 * as HandlesExceptionsTrait maps the same exception. The mapper logged the
	 * uuids; the response names none of them. Every route that resolves an
	 * identifier through `ObjectService::find()` or `findSilent()` answers through here:
	 * show, update, patch, postPatch, destroy, canDelete, contracts, uses, used, logs
	 * (administrators), lock, unlock, move, presenceBeat and presenceList, downloadFiles,
	 * referencedBy, geoFeatures and referenceOptions; presenceDepart stays 200, its departure is already done. The cross-table lookup behind
	 * `merge` takes the first hit and raises nothing, and the history a non-administrator
	 * reads is resolved by `ObjectReadAccess`, which answers 404 for any failure.
	 *
	 * @param string $id The identifier as the caller sent it.
	 *
	 * @return JSONResponse The 409 response.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private function ambiguousIdentifierResponse(string $id): JSONResponse {
		return new JSONResponse(
			data: [
				'message' => sprintf('Identifier "%s" matches more than one object in this register and schema', $id),
				'error' => 'ambiguous-identifier',
			],
			statusCode: Http::STATUS_CONFLICT
		);
	}//end ambiguousIdentifierResponse()

	/**
	 * The object a PATCH merges into, read in the caller's own scope.
	 *
	 * Read as PUT reads it, with RBAC and multitenancy for a non-admin, so an
	 * object the caller may not read is a 404 before the lock, the version
	 * check or the merge can say anything about it. A slug is decided on the
	 * caller's own filtered set: one readable object is the target, more than
	 * one is a 409, none is a 404. So a slug the caller can see only once
	 * never reveals a second holder it cannot see.
	 *
	 * @param ObjectUpdate $patch The target and the caller's scope.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the 409/404 response.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private function findReadableForPatch(ObjectUpdate $patch): ObjectEntity|JSONResponse {
		try {
			return $this->silentPatchRead(patch: $patch);
		} catch (MultipleObjectsReturnedException $e) {
			return $this->ambiguousIdentifierResponse(id: $patch->target->id);
		} catch (\Exception $e) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}
	}//end findReadableForPatch()

	/**
	 * Read the object a patch merges into, without an audit entry.
	 *
	 * @param ObjectUpdate $patch The target and the caller's scope.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private function silentPatchRead(ObjectUpdate $patch): ObjectEntity {
		return $this->objectService->findSilent(
			id: $patch->target->id,
			options: new ObjectFindOptions(register: $patch->target->resolved['registerEntity'], schema: $patch->target->resolved['schemaEntity']),
			_rbac: $patch->caller->scoped,
			_multitenancy: $patch->caller->scoped
		);
	}//end silentPatchRead()

	/**
	 * Add the actions this caller may take on the record being returned.
	 *
	 * Written into `@self.actions`, beside the rest of the record's own
	 * metadata, so no data property can collide with it and no existing caller
	 * has to change to keep working.
	 *
	 * BEST EFFORT, ON PURPOSE. A resolution that fails leaves the record
	 * untouched rather than failing the read: the actions are a convenience for
	 * the client, and the verdicts that matter were already made — this row was
	 * returned because the read was allowed, and every write is resolved again
	 * on its own request. A reporting field must never be able to refuse a read.
	 *
	 * @param array<string, mixed> $renderedData The rendered object.
	 * @param ShownEntity $shown The found object and its resolved scope.
	 *
	 * @return array The record, with its actions when they could be resolved.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function withPermittedActions(array $renderedData, ShownEntity $shown): array {
		$schema = $shown->show->resolved['schemaEntity'];
		if ($schema === null || isset($renderedData['@self']) === false
			|| in_array(self::ACTIONS_EXTEND, $shown->extend, true) === false
		) {
			return $renderedData;
		}

		return $this->withResolvedActions(renderedData: $renderedData, shown: $shown);
	}//end withPermittedActions()

	/**
	 * The record with the actions the caller may take on it, or unchanged when they cannot be resolved.
	 *
	 * Best effort, as withPermittedActions explains: a failure is logged and the record goes out without them.
	 *
	 * @param array<string, mixed> $renderedData The rendered object, with its @self block.
	 * @param ShownEntity          $shown        The found object, its schema resolved.
	 *
	 * @return array The record.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function withResolvedActions(array $renderedData, ShownEntity $shown): array {
		$schema = $shown->show->resolved['schemaEntity'];
		try {
			$listing = new VerbListing(schema: $schema, object: $shown->entity);
			$renderedData['@self']['actions'] = $shown->show->services->permissions->permittedActionsFor(listing: $listing);
		} catch (\Throwable $e) {
			$context = ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schema->getId(), 'error' => $e->getMessage()];
			$this->logger->warning(message: '[ObjectsController] Could not resolve the actions for a record; returning it without them', context: $context);
		}

		return $renderedData;
	}//end withResolvedActions()

	/**
	 * Creates a new object in the specified register and schema
	 *
	 * Takes the request data, validates it against the schema, and creates a new object
	 * in the database. Handles validation errors appropriately.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @return JSONResponse JSON response with created object
	 *
	 * @NoAdminRequired
	 *
	 * @PublicPage
	 *
	 * @psalm-return JSONResponse
	 *
	 * @psalm-suppress TypeDoesNotContainType
	 * @psalm-suppress NoValue
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity) Object creation requires many validation and processing steps
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 *
	 * BUG-RATE-1: this endpoint is `@PublicPage` so anonymous callers (e.g.
	 * public form submissions via CaseToken/FormLink) need throttling —
	 * that is what #[AnonRateLimit] is for (added for the public-create
	 * path, see commit 044faee7d). But Nextcloud's RateLimitingMiddleware
	 * applies an Anon-only limit to EVERY caller, authenticated or not,
	 * when no #[UserRateLimit] is present ("If only an AnonRateThrottle is
	 * specified that one will also be applied to logged-in users" —
	 * lib/private/AppFramework/Middleware/Security/RateLimitingMiddleware.php).
	 * Without this explicit, more generous authenticated-user limit, every
	 * logged-in API caller — including bulk imports/integrations and this
	 * app's own CI test suite — was capped at the same 30 requests/minute
	 * meant only for anonymous abuse prevention.
	 * @spec openspec/specs/objects-crud/spec.md#REQ-RAT-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[UserRateLimit(limit: 300, period: 60)]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function create(string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		\OCA\OpenRegister\Service\WritePhase::stamp('ctrl.create.in');
		$register = $this->routeParameter(name: 'register', given: $register);
		$schema   = $this->routeParameter(name: 'schema', given: $schema);
		try {
			$resolved = $this->resolveRegisterSchemaRef(ref: new RegisterSchemaRef(register: $register, schema: $schema), objectService: $objectService);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: 404);
		}

		$object = $this->submittableBody(object: $this->interceptedBody(register: $register, schema: $schema), schema: $resolved['schemaEntity'] ?? null);
		$controls = new ObjectCreateControls(request: $this->request, caller: $this->writeCaller());
		$create = new ObjectCreate(object: $object, resolved: $resolved, objectService: $objectService, controls: $controls);

		return ($this->malformedBodyRefusal() ?? $this->upsertRefusal(create: $create) ?? $this->createdResponse(create: $create));
	}//end create()

	/**
	 * Whether a sample record would be accepted by this schema, without saving it.
	 *
	 * The body is the sample. With an `id` query parameter the sample is checked
	 * as an update of that object, which needs `update` on it; without, as a
	 * create, which needs `create` on the schema. The rights are asked because
	 * a verdict can reveal whether a unique value exists. Answers 200 with
	 * `{valid, errors: [{property, message, rule}]}` for a well-formed request,
	 * and never writes.
	 *
	 * @param string                    $register      The register slug or identifier.
	 * @param string                    $schema        The schema slug or identifier.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The verdict, or 403/404 when it may not be asked.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 300, period: 60)]
	public function validateSample(string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		$register = $this->routeParameter(name: 'register', given: $register);
		$schema   = $this->routeParameter(name: 'schema', given: $schema);
		try {
			$resolved = $this->resolveRegisterSchemaRef(ref: new RegisterSchemaRef(register: $register, schema: $schema), objectService: $objectService);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: 404);
		}

		$id = $this->sampleIdParam();

		$ref = new ObjectRef(register: $register, schema: $schema, id: (string)$id);
		$refusal = $this->sampleRefusal(ref: $ref, schemaEntity: $resolved['schemaEntity']);

		return $refusal ?? $this->sampleVerdict(resolved: $resolved, objectService: $objectService);
	}//end validateSample()

	/**
	 * Validate the request body against the resolved schema, without saving it.
	 *
	 * The sample updates the object named by the `id` parameter, or is a new object without one.
	 *
	 * @param array                     $resolved      The resolved register and schema.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The verdict, or 500 when validation is not available.
	 */
	private function sampleVerdict(array $resolved, ObjectOperationsInterface $objectService): JSONResponse {
		$id = $this->sampleIdParam();
		$sample = $this->submittableBody(object: $this->request->getParams(), schema: $resolved['schemaEntity'] ?? null);
		unset($sample['id']);
		if ($objectService instanceof ObjectServiceInterface === false) {
			return new JSONResponse(data: ['message' => 'Validation is not available.'], statusCode: 500);
		}

		$verdict = $objectService->validateObject(object: $sample, register: $resolved['register'], schema: $resolved['schema'], id: $id);
		return new JSONResponse(data: $verdict->jsonSerialize());
	}//end sampleVerdict()

	/**
	 * The `id` request parameter of a sample validation, or null when it is absent or blank.
	 *
	 * @return string|null The id of the object the sample would update.
	 */
	private function sampleIdParam(): ?string {
		$id = $this->request->getParam('id');
		if (is_string($id) === false || $id === '') {
			return null;
		}

		return $id;
	}//end sampleIdParam()

	/**
	 * Why the caller may not ask for a verdict on this sample, or null when they may.
	 *
	 * The sample updates an object when the reference names one (its id is not empty).
	 *
	 * @param ObjectRef $ref          The register, schema and, on an update, the object.
	 * @param mixed     $schemaEntity The resolved schema.
	 *
	 * @return JSONResponse|null 404 for an object the caller cannot read, 403 without the right, or null.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	private function sampleRefusal(ObjectRef $ref, mixed $schemaEntity): ?JSONResponse {
		if ($ref->id === '') {
			$permissions = $this->container->get(\OCA\OpenRegister\Service\Object\PermissionHandlerInterface::class);
			return self::sampleCreateRefusal(permissions: $permissions, schemaEntity: $schemaEntity);
		}

		return $this->sampleUpdateRefusal(ref: $ref, schemaEntity: $schemaEntity);
	}//end sampleRefusal()

	/**
	 * The refusal of a sample that would update an object, or null when the caller may update it.
	 *
	 * @param ObjectRef $ref          The register, schema and the object the sample updates.
	 * @param mixed     $schemaEntity The resolved schema.
	 *
	 * @return JSONResponse|null 404 when the object cannot be read, 403 when it may not be updated.
	 */
	private function sampleUpdateRefusal(ObjectRef $ref, mixed $schemaEntity): ?JSONResponse {
		$permissions = $this->container->get(\OCA\OpenRegister\Service\Object\PermissionHandlerInterface::class);
		$object = $this->presenceObjectOrRefusal(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		if ($permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schemaEntity, action: 'update'))
				->askedBy(userId: null, objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		) === true) {
			return null;
		}

		return new JSONResponse(data: ['message' => 'You may not update this object.'], statusCode: 403);
	}//end sampleUpdateRefusal()

	/**
	 * Why a sample for a new object may not be validated, or null when the caller may create one.
	 *
	 * @param PermissionHandlerInterface $permissions  The permission handler.
	 * @param mixed                      $schemaEntity The schema the sample is for.
	 *
	 * @return JSONResponse|null The 403, or null.
	 */
	private static function sampleCreateRefusal(PermissionHandlerInterface $permissions, mixed $schemaEntity): ?JSONResponse {
		if ($permissions->hasPermission(ask: new PermissionAsk(schema: $schemaEntity, action: 'create')) === true) {
			return null;
		}

		return new JSONResponse(data: ['message' => 'You may not create objects in this schema.'], statusCode: 403);
	}//end sampleCreateRefusal()

	/**
	 * The request body, after the listeners of the write-request event (the interception webhooks) answered.
	 *
	 * @param string $register The register in the URL, for the log.
	 * @param string $schema The schema in the URL, for the log.
	 *
	 * @return array<string, mixed> The body.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function interceptedBody(string $register, string $schema): array {
		$object = $this->request->getParams();
		if ($this->services->transfer->get()->eventDispatcher === null) {
			return $object;
		}

		try {
			$event = new ObjectWriteRequestEvent(request: $this->request, eventType: 'object.creating');
			$this->services->transfer->get()->eventDispatcher->dispatchTyped($event);
			return $event->getBody();
		} catch (\Throwable $e) {
			// A listener failure must not break the API: log it and keep the original request.
			$context = ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage(), 'register' => $register, 'schema' => $schema];
			$this->logger->error(message: '[ObjectsController] Webhook interception failed', context: $context);
			return $object;
		}
	}//end interceptedBody()

	/**
	 * The body without control parameters and server-managed fields.
	 *
	 * `register` and `schema` are routing words and are dropped, unless the
	 * schema declares them as properties of its own: then the value the body
	 * itself carried is kept as data (a form definition names the register and
	 * schema it targets).
	 *
	 * @param array<string, mixed> $object The body.
	 * @param mixed                $schema The schema written to, when known.
	 *
	 * @return array<string, mixed> What may be saved.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function submittableBody(array $object, mixed $schema = null): array {
		// Filter out special parameters and reserved fields.
		// @todo shouldn't this be part of the object service?
		// Allow @self metadata to pass through for organization activation.
		$object = array_filter(
			$object,
			fn ($key) => str_starts_with($key, '_') === false
				&& (str_starts_with($key, '@') === false || in_array($key, self::SUBMITTABLE_RESERVED_KEYS, true) === true)
				&& in_array($key, ['uuid', 'register', 'schema']) === false,
			ARRAY_FILTER_USE_KEY
		);

		// Normalize multipart/form-data: decode JSON-encoded strings back into arrays/objects.
		$object = $this->normalizeFormDataValues(data: $object);

		// Defense-in-depth (wave-11 WF2): strip server-managed @self fields so they
		// cannot be injected via the single-object create path.
		$object = $this->sanitiseSelfMetadata(data: $object);

		return array_merge($object, $this->declaredRoutingWords(schema: $schema));
	}//end submittableBody()

	/**
	 * The `register` and `schema` values the request body itself carried, for
	 * the ones the schema declares as properties.
	 *
	 * Nextcloud merges a JSON body over the route's parameters, so the merged
	 * parameters cannot tell a body's `register` from the route's; the raw
	 * body can.
	 *
	 * @param mixed $schema The schema written to, when known.
	 *
	 * @return array<string, mixed> The declared routing words and their body values.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function declaredRoutingWords(mixed $schema): array {
		if ($schema instanceof Schema === false) {
			return [];
		}

		$declared = array_intersect(['register', 'schema'], array_keys($schema->getProperties()));
		if ($declared === []) {
			return [];
		}

		return $this->rawBodyValues(keys: $declared);
	}//end declaredRoutingWords()

	/**
	 * The values the raw request body gives for these keys, in the keys' order; absent keys are left out.
	 *
	 * @param array<string> $keys The keys to read.
	 *
	 * @return array<string, mixed> The values found.
	 */
	private function rawBodyValues(array $keys): array {
		$raw = $this->rawBody();
		$kept = [];
		foreach ($keys as $key) {
			if (array_key_exists($key, $raw) === true) {
				$kept[$key] = $raw[$key];
			}
		}

		return $kept;
	}//end rawBodyValues()

	/**
	 * The 400 for a write whose JSON body does not decode, or null.
	 *
	 * @return JSONResponse|null The refusal, or null when the body may go on.
	 *
	 * @spec openspec/changes/malformed-json-body-refused/specs/objects-crud/spec.md#requirement-a-request-body-that-is-not-valid-json-is-refused
	 */
	private function malformedBodyRefusal(): ?JSONResponse {
		$this->rawRequestBody ??= new RawRequestBody();

		return (new MalformedJsonBody(request: $this->request, raw: $this->rawRequestBody, maxBytes: self::RAW_BODY_MAX_BYTES))->refusal();
	}//end malformedBodyRefusal()

	/**
	 * The decoded request body alone, without the route's or the query's parameters.
	 *
	 * @return array<string, mixed> The body, or [] when there is none or it cannot be read.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function rawBody(): array {
		$method = strtolower((string)$this->request->getMethod());
		if (in_array($method, ['post', 'put', 'patch'], true) === false) {
			return [];
		}

		// Only a JSON body can carry a typed register or schema value. The request's
		// own post/put/patch accessors answer the MERGED parameters, in which the
		// route's register and schema win, so the body is decoded from the raw bytes.
		if (preg_match('/^application\/(?:[\w.+-]+\+)?json\b/i', (string)$this->request->getHeader('Content-Type')) !== 1) {
			return [];
		}

		$this->rawRequestBody ??= new RawRequestBody();
		$body = json_decode($this->rawRequestBody->read(max: self::RAW_BODY_MAX_BYTES), true);
		if (is_array($body) === false) {
			return [];
		}

		return $body;
	}//end rawBody()

	/**
	 * A route parameter as the URL gave it.
	 *
	 * Nextcloud hands a controller argument the merged request parameter, and a
	 * JSON body merges over the route's: a body field `register` or `schema`
	 * would otherwise move the write into the register and schema it names.
	 *
	 * @param string $name  The route parameter.
	 * @param string $given The value the controller was handed.
	 *
	 * @return string The URL's value, or the given one when the request has no route parameters.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function routeParameter(string $name, string $given): string {
		// The concrete request carries the route's parameters in urlParams.
		$routed = $this->request->urlParams ?? null;
		if (is_array($routed) === true && is_string($routed[$name] ?? null) === true && $routed[$name] !== '') {
			return $routed[$name];
		}

		return $given;
	}//end routeParameter()

	/**
	 * The register and schema of a write route, each as the URL gave it.
	 *
	 * @param string $register The register the controller was handed.
	 * @param string $schema   The schema the controller was handed.
	 *
	 * @return RegisterSchemaRef
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function routeRef(string $register, string $schema): RegisterSchemaRef {
		return new RegisterSchemaRef(
			register: $this->routeParameter(name: 'register', given: $register),
			schema: $this->routeParameter(name: 'schema', given: $schema)
		);
	}//end routeRef()

	/**
	 * The resolved register and schema of a route, or the message naming the one that is missing.
	 *
	 * Each route words its own 404 around the message: update under `message`, patch under `error`.
	 *
	 * @param RegisterSchemaRef         $ref           The register and schema asked for.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return array<string, mixed>|string The resolved route, or the not-found message.
	 */
	private function resolvedOrMissing(RegisterSchemaRef $ref, ObjectOperationsInterface $objectService): array|string {
		try {
			return $this->resolveRegisterSchemaRef(ref: $ref, objectService: $objectService);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return $e->getMessage();
		}
	}//end resolvedOrMissing()

	/**
	 * The refusal of an upsert that cannot run, or null.
	 *
	 * @param ObjectCreate $create The create asked for.
	 *
	 * @return JSONResponse|null The refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function upsertRefusal(ObjectCreate $create): ?JSONResponse {
		if ($create->controls->upsertOn === '') {
			return null;
		}

		return $this->upsertPreconditionRefusal(failIfExists: $create->controls->failIfExists, resolved: $create->resolved);
	}//end upsertRefusal()

	/**
	 * Save the object and answer with it.
	 *
	 * Sub-objects are only returned when _extend is explicitly requested on GET.
	 * An upsert that found its record updated it: 200, not 201.
	 *
	 * @param ObjectCreate $create The create asked for.
	 *
	 * @return JSONResponse The object, or the refusal.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function createdResponse(ObjectCreate $create): JSONResponse {
		try {
			$saved = $this->savedObject(create: $create);
		} catch (\Exception $exception) {
			return $this->createRefusal(exception: $exception, objectService: $create->objectService);
		}

		$status = 201;
		if ($saved['created'] === false) {
			$status = 200;
		}

		return new JSONResponse(data: $this->withUniqueHintWarnings(body: $saved['object']->jsonSerialize()), statusCode: $status);
	}//end createdResponse()

	/**
	 * Save through the upsert when a key was named, directly otherwise.
	 *
	 * @param ObjectCreate $create The create asked for.
	 *
	 * @return array{object: ObjectEntity, created: bool} The saved object.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function savedObject(ObjectCreate $create): array {
		$create->objectService->clearCreatedSubObjects();
		$save = $create->saver(body: $this->withClientCauseAttempt(object: $create->object));

		$upsert = $this->services->transfer->get()->upsertOnKeyHandler;
		if ($create->controls->upsertOn === '' || $upsert === null) {
			return ['object' => $save(null), 'created' => true];
		}

		$keyed = new UpsertOnKeyRequest(
			constraintName: $create->controls->upsertOn,
			object: $create->object,
			register: $create->resolved['registerEntity'],
			schema: $create->resolved['schemaEntity']
		);
		return $upsert->upsert(request: $keyed, save: $save);
	}//end savedObject()

	/**
	 * The answer to a failed create.
	 *
	 * Anything no write route recognises is a 403, including RBAC refusals.
	 * Each refusal below is its own answer because a 403 would send the caller
	 * looking for a permissions problem it does not have.
	 *
	 * @param \Exception $exception The failure.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function createRefusal(\Exception $exception, ObjectOperationsInterface $objectService): JSONResponse {
		$e = $exception;

		return ($this->writeRefusal(exception: $e, objectService: $objectService) ?? match (true) {
			$e instanceof UpsertOnKeyException => new JSONResponse(data: $e->getBody(), statusCode: $e->getStatusCode(), headers: $e->getHeaders()),
			$e instanceof ExpressionDefaultRefusalInterface => new JSONResponse(
				data: ['error' => $e->getMessage(), 'errors' => [$e->toArray()]],
				statusCode: 422
			),
			$e instanceof ObjectExistsException => new JSONResponse(data: ['error' => $e->getMessage(), 'uuid' => $e->getUuid()], statusCode: 409),
			$e instanceof DuplicateBlockedException => new JSONResponse(data: ['error' => $e->getMessage(), 'matches' => $e->getMatches()], statusCode: 409),
			$e instanceof DbalWriteException => new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $e->getStatusCode()),
			default => (new WriteFailureAnswer(logger: $this->logger))->respond(exception: $e),
		});
	}//end createRefusal()

	/**
	 * The refusal every write route gives the same answer, or null.
	 *
	 * A language-keyed body that collides with X-Translation-Target-Language keeps
	 * its structured 400, so it is asked before the validation handler. Validation
	 * refuses in the per-property shape a form can mark up.
	 *
	 * @param \Exception $exception The failure.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse|null The refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function writeRefusal(\Exception $exception, ObjectOperationsInterface $objectService): ?JSONResponse {
		$e = $exception;

		return match (true) {
			$e instanceof AppendOnlyException => new JSONResponse(data: $e->toResponseBody(), statusCode: Http::STATUS_METHOD_NOT_ALLOWED),
			$e instanceof ActingHumanRefusedException => new JSONResponse(data: $e->toResponseBody(), statusCode: Http::STATUS_FORBIDDEN),
			$e instanceof TranslationTargetConflictException => new JSONResponse(data: $e->toErrorBody(), statusCode: 400),
			$e instanceof ValidationException, $e instanceof CustomValidationException => $objectService->handleValidationException(exception: $e),
			$e instanceof PropertyWriteNotAuthorizedException => new JSONResponse(
				data: ['error' => $e->getMessage(), 'properties' => $e->getProperties()],
				statusCode: PropertyWriteNotAuthorizedException::HTTP_STATUS
			),
			default => $this->stoppedWriteRefusal(exception: $e),
		};
	}//end writeRefusal()

	/**
	 * The write refusals that come after the body checks: a stopping hook, an
	 * organisation property, a lock, a folder or a sourced object that is gone; or null.
	 *
	 * @param \Exception $exception The failure.
	 *
	 * @return JSONResponse|null The refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function stoppedWriteRefusal(\Exception $exception): ?JSONResponse {
		$e = $exception;

		return match (true) {
			$e instanceof HookStoppedException && self::heldChangeAnswer(exception: $e) !== null => self::heldChangeAnswer(exception: $e),
			$e instanceof HookStoppedException => self::hookWriteRefusal(exception: $e),
			$e instanceof OrganisationFromPropertyException => new JSONResponse(data: $e->getBody(), statusCode: $e->getStatusCode()),
			$e instanceof LockedException => $this->lockedResponse(exception: $e),
			$e instanceof FolderAccessDeniedException => $this->folderAccessDeniedResponse(exception: $e),
			$e instanceof SourcedObjectNotFoundException => new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_NOT_FOUND),
			default => null,
		};
	}//end stoppedWriteRefusal()

	/**
	 * The answer to a create or update a hook stopped: 422, or the client-error status the hook names.
	 *
	 * A guard may say why a write is refused with `errors.status`, as it can on
	 * a delete ({@see self::hookDeleteRefusal()}): an identifier another object
	 * already holds is a conflict (409), not a malformed body, and 422 would
	 * tell the caller to fix a payload that has nothing wrong with it. Only a
	 * whole number from 400 to 499 is taken, so a hook can never turn a refusal
	 * into a success or a server error; anything else keeps the 422.
	 *
	 * @param HookStoppedException $exception The refusal.
	 *
	 * @return JSONResponse The refusal with its message and errors.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-write-a-hook-stops-answers-the-client-error-status-the-hook-names
	 */
	private static function hookWriteRefusal(HookStoppedException $exception): JSONResponse {
		$errors = $exception->getErrors();
		$status = ($errors['status'] ?? null);
		$statusCode = 422;
		if (is_int($status) === true && $status >= 400 && $status <= 499) {
			$statusCode = $status;
		}

		return new JSONResponse(data: ['error' => $exception->getMessage(), 'errors' => $errors], statusCode: $statusCode);
	}//end hookWriteRefusal()

	/**
	 * The answer to a write a change gate held: 202 with the pending change's
	 * key, or 409 while a pending change of the same gate is still open. Any
	 * other hook refusal is not a held change and answers as before.
	 *
	 * @param HookStoppedException $exception The refusal.
	 *
	 * @return JSONResponse|null The answer, or null when the refusal is not a held change.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	private static function heldChangeAnswer(HookStoppedException $exception): ?JSONResponse {
		$errors = $exception->getErrors();
		$code   = ($errors['code'] ?? null);
		if ($code === HeldChangeCodes::PENDING) {
			return self::pendingChangeAnswer(exception: $exception, errors: $errors);
		}

		if ($code === HeldChangeCodes::PENDING_OPEN) {
			return new JSONResponse(data: ['error' => $exception->getMessage(), 'errors' => $errors], statusCode: Http::STATUS_CONFLICT);
		}

		return null;
	}//end heldChangeAnswer()

	/**
	 * The 202 for a change held for approval: it names the pending change, the object and the chain.
	 *
	 * @param HookStoppedException $exception The stop that held the change.
	 * @param array                $errors    The stop's errors.
	 *
	 * @return JSONResponse
	 */
	private static function pendingChangeAnswer(HookStoppedException $exception, array $errors): JSONResponse {
		return new JSONResponse(
			data: [
				'message' => $exception->getMessage(),
				'pendingChange' => (string)($errors['pendingChange'] ?? ''),
				'object' => (string)($errors['object'] ?? ''),
				'chain' => (string)($errors['chain'] ?? ''),
			],
			statusCode: Http::STATUS_ACCEPTED
		);
	}//end pendingChangeAnswer()

	/**
	 * Why an `_upsertOn` request cannot proceed, or null when it can.
	 *
	 * Anonymous callers are refused: create() is a public page for form
	 * submissions, and overwriting a record by guessing its key is not what
	 * those forms are for. `_failIfExists` asks the opposite of an upsert.
	 *
	 * @param bool $failIfExists Whether the call also asked for insert-only.
	 * @param array<string, mixed> $resolved The resolved register and schema.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function upsertPreconditionRefusal(bool $failIfExists, array $resolved): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'An upsert needs a signed-in caller.'], statusCode: 401);
		}

		if ($failIfExists === true) {
			return new JSONResponse(
				data: ['error' => '_upsertOn and _failIfExists ask opposite things; send one of them.'],
				statusCode: 400
			);
		}

		if ($this->upsertOnKeyAvailable(resolved: $resolved) === false) {
			return new JSONResponse(data: ['error' => 'Upsert on a key is not available here.'], statusCode: 501);
		}

		return null;
	}//end upsertPreconditionRefusal()

	/**
	 * Whether an upsert on a key can run: the handler is wired and register and schema resolved.
	 *
	 * @param array<string, mixed> $resolved The resolved register and schema.
	 *
	 * @return bool True when the upsert can run.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function upsertOnKeyAvailable(array $resolved): bool {
		return $this->services->transfer->get()->upsertOnKeyHandler !== null
			&& ($resolved['registerEntity'] instanceof Register) === true
			&& ($resolved['schemaEntity'] instanceof Schema) === true;
	}//end upsertOnKeyAvailable()

	/**
	 * Release the lock this writer holds, after their own write has landed.
	 *
	 * A save is a check-in: the writer hands their lock back, so the next
	 * editor is not kept out by a lock nobody is using any more. Only the
	 * writer's OWN lock goes. A run-held lock must survive somebody else's
	 * write: without that test an administrator's write would silently strip
	 * a run's lock as a side effect of a guard it had just passed.
	 *
	 * NO `runUuid` IS ASKED FOR HERE, DELIBERATELY, and it is the one guard in
	 * this file that omits it. This decides a RELEASE, not a refusal: asking
	 * it as the run would make a run's own write drop the run's own lock the
	 * moment it saved, and the lock is meant to outlive every write the run
	 * makes. Asked as a person, a run-held lock reads as somebody else's and
	 * is left alone, which is what this test is for.
	 *
	 * 🔴 THE ENTITY WE ARE ABOUT TO SERIALISE IS CLEARED WHEN THE RELEASE
	 * HAPPENS, AND THAT IS THE POINT OF THIS METHOD RATHER THAN A DETAIL OF
	 * IT. `unlockObject()` re-reads the row, releases it there and hands back
	 * a boolean; the entity in this request keeps the lock payload it was
	 * loaded with. So the response to a successful write reported a lock that
	 * the very same request had just released, and a client that trusts the
	 * body it was handed, such as `@conduction/nextcloud-vue`'s
	 * `useObjectLock`, goes on believing it holds a lock until its release
	 * answers 404. Nothing persists this clear: the row is already unlocked
	 * and the entity is discarded after it is serialised.
	 *
	 * The re-read is why the cheap `isLocked()` test comes first at all:
	 * `unlock()` resolves the identifier back to its register and schema, and
	 * unscoped that is a scan across every magic table on the instance. It
	 * then returns immediately when the object holds no lock (the
	 * openregister#195 idempotence branch), which is the normal case for this
	 * defensive post-save release. We already hold the saved entity, so the
	 * question is free here and the scan is pure waste, measured at about
	 * 780 ms of a 1.3 s update.
	 *
	 * @param ObjectEntity $objectEntity The entity the write just saved, and
	 *                                   the one whose serialisation answers
	 *                                   the caller.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-a-lock-refuses-a-write-and-names-its-holder
	 */
	private function releaseOwnLockAfterWrite(ObjectEntity $objectEntity): void {
		if ($objectEntity->isLocked() === false) {
			return;
		}

		if ($objectEntity->isLockedBySomeoneElse(userId: $this->writerId()) === true) {
			return;
		}

		if ($this->releaseLockQuietly(objectEntity: $objectEntity) === false) {
			return;
		}

		$objectEntity->setLocked(null);
	}//end releaseOwnLockAfterWrite()

	/**
	 * Release the lock the entity holds, answering false when the release failed.
	 *
	 * @param ObjectEntity $objectEntity The entity the write just saved.
	 *
	 * @return bool True when the lock was released.
	 */
	private function releaseLockQuietly(ObjectEntity $objectEntity): bool {
		try {
			$this->objectService->unlockObject(request: new UnlockRequest(identifier: $objectEntity->getUuid()));
		} catch (\Exception $e) {
			// The write succeeded, so a failed release is not the caller's
			// problem and must not turn a 200 into an error. The entity keeps
			// its lock payload, which is then the truth: the lock is still on
			// the row.
			//
			// NOTE: must be the global \Exception. The unqualified `Exception`
			// resolves to OCP\DB\Exception here (see the `use` block) and
			// would NOT catch the \Exception thrown by LockHandler::unlock(),
			// which then surfaced as a spurious 403. See openregister#195.
			$this->logger->debug(
				message: '[ObjectsController] Failed to release the writer own lock after a write',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $objectEntity->getUuid(), 'exception' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end releaseLockQuietly()

	/**
	 * Who is writing, for the release decision.
	 *
	 * The container's `userId` is the canonical answer and is what every
	 * other guard in this file asks. It is read through a fallback because
	 * this decision had never actually run: every lock taken without a
	 * duration expired at the instant it was written, so `isLocked()` above
	 * was always false and nothing below it was ever reached. A resolution
	 * that quietly answers null here would not refuse anybody, it would
	 * silently stop releasing locks, which is the failure this whole path
	 * exists to prevent.
	 *
	 * @return string|null The writer's user id, or null when there is no user.
	 */
	private function writerId(): ?string {
		try {
			$fromContainer = $this->container->get('userId');
			if (is_string($fromContainer) === true && $fromContainer !== '') {
				return $fromContainer;
			}
		} catch (\Throwable $e) {
			// Not registered in this context; the session below is the answer.
			$this->logger->debug(
				message: '[ObjectsController] userId not registered in the container, using the session',
				context: ['exception' => $e->getMessage()]
			);
		}

		return $this->userSession->getUser()?->getUID();
	}//end writerId()

	/**
	 * Updates an existing object
	 *
	 * Takes the request data, persist: validates it against the schema, silent: and updates an existing object
	 * in the database. Handles validation errors appropriately.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The object ID or UUID
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @return JSONResponse A JSON response containing the updated object
	 *
	 * @NoAdminRequired
	 *
	 * @PublicPage
	 *
	 * @psalm-suppress TypeDoesNotContainType
	 * @psalm-suppress NoValue
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity)       Object update requires many validation and processing steps
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Existing suppression, kept.
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Object update requires many validation and processing steps
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/objects-crud/spec.md#REQ-RAT-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[UserRateLimit(limit: 300, period: 60)]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function update(string $register, string $schema, string $id, ObjectOperationsInterface $objectService): JSONResponse {
		\OCA\OpenRegister\Service\WritePhase::stamp('ctrl.update.in');
		$ref      = $this->routeRef(register: $register, schema: $schema);
		$resolved = $this->resolvedOrMissing(ref: $ref, objectService: $objectService);
		if (is_string($resolved) === true) {
			return new JSONResponse(data: ['message' => $resolved], statusCode: 404);
		}

		$update = $this->updateOf(target: new ObjectTarget(id: $id, resolved: $resolved, objectService: $objectService));
		$existing = $this->writableObject(update: $update);
		if ($existing instanceof JSONResponse) {
			return $existing;
		}

		return ($this->malformedBodyRefusal() ?? $this->updatedResponse(update: $update, existing: $existing));
	}//end update()

	/**
	 * The update this request asks for.
	 *
	 * @param ObjectTarget $target The object aimed at.
	 *
	 * @return ObjectUpdate The update.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function updateOf(ObjectTarget $target): ObjectUpdate {
		return new ObjectUpdate(
			target: $target,
			object: $this->submittableBody(object: $this->request->getParams(), schema: $target->resolved['schemaEntity'] ?? null),
			caller: $this->writeCaller()
		);
	}//end updateOf()

	/**
	 * The caller's part of a write.
	 *
	 * @return WriteCaller The uploads and the scope.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function writeCaller(): WriteCaller {
		return new WriteCaller(uploaded: $this->extractAllUploadedFiles(), scoped: ($this->isCurrentUserAdmin() === false));
	}//end writeCaller()

	/**
	 * The caller of a write that takes no uploads.
	 *
	 * @return WriteCaller The scope.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function caller(): WriteCaller {
		return new WriteCaller(uploaded: [], scoped: ($this->isCurrentUserAdmin() === false));
	}//end caller()

	/**
	 * The stored object a PUT replaces, or the refusal.
	 *
	 * @param ObjectUpdate $update The update asked for.
	 *
	 * @return ObjectEntity|JSONResponse The object.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function writableObject(ObjectUpdate $update): ObjectEntity|JSONResponse {
		try {
			$existing = $this->silentlyRead(update: $update);

			return ($this->preWriteRefusal(update: $update, existing: $existing) ?? $existing);
		} catch (\Exception $exception) {
			return $this->readBeforeWriteRefusal(exception: $exception, id: $update->target->id);
		}
	}//end writableObject()

	/**
	 * Read the object without an audit entry, scoped to the register and schema in the URL.
	 *
	 * An unscoped lookup resolves a uuid by UNION-ing every magic table on the
	 * instance. A uuid from another scope raises DoesNotExistException here.
	 *
	 * @param ObjectUpdate $update The update asked for.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function silentlyRead(ObjectUpdate $update): ObjectEntity {
		return $this->objectService->findSilent(
			id: $update->target->id,
			options: new ObjectFindOptions(register: $update->target->resolved['register'], schema: $update->target->resolved['schema']),
			_rbac: $update->caller->scoped,
			_multitenancy: $update->caller->scoped
		);
	}//end silentlyRead()

	/**
	 * Why this object may not be replaced: another scope, a lock or a stale version.
	 *
	 * A full replace asserts the expected version exactly as a partial update does.
	 *
	 * @param ObjectUpdate $update The update asked for.
	 * @param ObjectEntity $existing The stored object.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-every-write-path-asserts-the-expected-version-req-cso-003
	 */
	private function preWriteRefusal(ObjectUpdate $update, ObjectEntity $existing): ?JSONResponse {
		if ($update->target->holds(object: $existing) === false) {
			return new JSONResponse(data: ['error' => 'Object not found in specified register/schema'], statusCode: 404);
		}

		$lockRefusal = $this->lockRefusalResponse(existingObject: $existing);
		if ($lockRefusal !== null) {
			return $lockRefusal;
		}

		$this->noteClientSuppliedCause(object: $existing);

		return $this->versionGuard()->refusal(
			stored: $existing,
			write: new SentWrite(data: $update->object, schema: $update->target->resolved['schemaEntity'])
		);
	}//end preWriteRefusal()

	/**
	 * The answer to a read that failed before a write.
	 *
	 * @param \Exception $exception The failure.
	 * @param string $id The identifier in the URL.
	 *
	 * @return JSONResponse The refusal. An unexpected failure answers without its detail.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function readBeforeWriteRefusal(\Exception $exception, string $id): JSONResponse {
		$e = $exception;
		if ($e instanceof DoesNotExistException || $e instanceof NotAuthorizedException || $e instanceof MultipleObjectsReturnedException) {
			return match (true) {
				$e instanceof DoesNotExistException => new JSONResponse(data: ['error' => 'Not Found'], statusCode: 404),
				$e instanceof NotAuthorizedException => new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 403),
				default => $this->ambiguousIdentifierResponse(id: $id),
			};
		}

		$context = ['file' => __FILE__, 'line' => __LINE__, 'exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()];
		$this->logger->error(message: '[ObjectsController] Unexpected exception in update findSilent', context: $context);

		return $this->errorResponse(e: $e);
	}//end readBeforeWriteRefusal()

	/**
	 * Save the replacement and answer with it.
	 *
	 * The write targets the object the caller's own read resolved, by its uuid:
	 * the save looks the identifier up again without the caller's scope, and the
	 * URL id alone can name another row there. A save is a check-in, so the
	 * writer's own lock goes back.
	 *
	 * @param ObjectUpdate $update The update asked for.
	 * @param ObjectEntity $existing The stored object.
	 *
	 * @return JSONResponse The object, or the refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function updatedResponse(ObjectUpdate $update, ObjectEntity $existing): JSONResponse {
		try {
			$objectEntity = $update->saved(uuid: ($existing->getUuid() ?? $update->target->id), existing: $existing);
			$this->releaseOwnLockAfterWrite(objectEntity: $objectEntity);
			\OCA\OpenRegister\Service\WritePhase::stamp('ctrl.update.unlocked');
			$body = $objectEntity->jsonSerialize();
			\OCA\OpenRegister\Service\WritePhase::stamp('ctrl.update.out');

			return new JSONResponse(data: $body);
		} catch (\Exception $exception) {
			return $this->updateRefusal(exception: $exception, objectService: $update->target->objectService);
		}
	}//end updatedResponse()

	/**
	 * The answer to a failed PUT.
	 *
	 * An archived or frozen object refuses with 409 and the reason. Anything no
	 * write route recognises is a 403, including RBAC refusals.
	 *
	 * @param \Exception $exception The failure.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function updateRefusal(\Exception $exception, ObjectOperationsInterface $objectService): JSONResponse {
		$e = $exception;

		return ($this->writeRefusal(exception: $e, objectService: $objectService) ?? match (true) {
			$e instanceof ObjectStateWriteException => $this->stateRefusal(exception: $e),
			$e instanceof DbalWriteException => new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $e->getStatusCode()),
			default => (new WriteFailureAnswer(logger: $this->logger))->respond(exception: $e),
		});
	}//end updateRefusal()

	/**
	 * The 409 of an archived or frozen object, with the reason.
	 *
	 * @param ObjectStateWriteException $exception The refusal.
	 *
	 * @return JSONResponse The 409.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function stateRefusal(ObjectStateWriteException $exception): JSONResponse {
		return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: ObjectStateWriteException::HTTP_STATUS);
	}//end stateRefusal()

	/**
	 * Patches (partially updates) an existing object
	 *
	 * Takes the request data, _multitenancy: merges it with the existing object data, persist: validates it against
	 * the schema, and updates the object in the database. Only the provided fields are updated,
	 * while other fields remain unchanged. Handles validation errors appropriately.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The object ID or UUID
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @return JSONResponse A JSON response containing the updated object
	 *
	 * @NoAdminRequired
	 *
	 * @PublicPage
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Existing suppression, kept.
	 * @SuppressWarnings(PHPMD.NPathComplexity) Existing suppression, kept.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/objects-crud/spec.md#REQ-RAT-001
	 */
	#[UserRateLimit(limit: 300, period: 60)]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function patch(string $register, string $schema, string $id, ObjectOperationsInterface $objectService): JSONResponse {
		$resolved = $this->resolvedOrMissing(ref: $this->routeRef(register: $register, schema: $schema), objectService: $objectService);
		if (is_string($resolved) === true) {
			return new JSONResponse(data: ['error' => $resolved], statusCode: 404);
		}

		$target = new ObjectTarget(id: $id, resolved: $resolved, objectService: $objectService);
		$body  = $this->submittableBody(object: $this->request->getParams(), schema: $resolved['schemaEntity'] ?? null);
		$patch = new ObjectUpdate(target: $target, object: $body, caller: $this->caller());
		$this->logPatchScope(patch: $patch);

		try {
			return ($this->malformedBodyRefusal() ?? $this->patchedResponse(patch: $patch));
		} catch (\Exception $exception) {
			return ($this->knownPatchRefusal(exception: $exception, objectService: $objectService) ?? $this->unexpectedPatchFailure(exception: $exception));
		}
	}//end patch()

	/**
	 * Log the scope a PATCH runs in.
	 *
	 * @param ObjectUpdate $patch The patch asked for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function logPatchScope(ObjectUpdate $patch): void {
		$scoped = $patch->caller->scoped;
		$context = ['file' => __FILE__, 'line' => __LINE__, 'id' => $patch->target->id];
		$context += ['isAdmin' => ($scoped === false), 'rbac' => $scoped, 'multi' => $scoped];
		$this->logger->debug(message: '[ObjectsController] PATCH: RBAC/Multitenancy settings', context: $context);
	}//end logPatchScope()

	/**
	 * Merge, save and answer a PATCH.
	 *
	 * @param ObjectUpdate $patch The patch asked for.
	 *
	 * @return JSONResponse The object, or the refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-every-write-path-asserts-the-expected-version-req-cso-003
	 */
	private function patchedResponse(ObjectUpdate $patch): JSONResponse {
		$existing = $this->findReadableForPatch(patch: $patch);
		if ($existing instanceof JSONResponse) {
			return $existing;
		}

		$refusal = ($this->lockRefusalResponse(existingObject: $existing) ?? $this->versionRefusal(patch: $patch, existing: $existing));
		if ($refusal !== null) {
			return $refusal;
		}

		$objectEntity = $this->mergedPatch(patch: $patch, existing: $existing)->saved(uuid: ($existing->getUuid() ?? $patch->target->id));
		$this->logPatchSaved(object: $objectEntity);
		$this->releaseOwnLockAfterWrite(objectEntity: $objectEntity);
		$this->logger->debug(message: '[ObjectsController] PATCH: Starting to prepare response', context: ['file' => __FILE__, 'line' => __LINE__]);

		return new JSONResponse(data: $this->withUniqueHintWarnings(body: $objectEntity->jsonSerialize()));
	}//end patchedResponse()

	/**
	 * Log a saved PATCH.
	 *
	 * @param ObjectEntity $object The saved object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function logPatchSaved(ObjectEntity $object): void {
		$context = ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $object->getUuid(), 'status' => ($object->getObject()['status'] ?? 'unknown')];
		$this->logger->debug(message: '[ObjectsController] PATCH: saveObject succeeded', context: $context);
	}//end logPatchSaved()

	/**
	 * The 409 for a PATCH made from a stale read, or null.
	 *
	 * @param ObjectUpdate $patch The patch asked for.
	 * @param ObjectEntity $existing The stored object.
	 *
	 * @return JSONResponse|null The refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-every-write-path-asserts-the-expected-version-req-cso-003
	 */
	private function versionRefusal(ObjectUpdate $patch, ObjectEntity $existing): ?JSONResponse {
		$this->noteClientSuppliedCause(object: $existing);

		return $this->versionGuard()->refusal(
			stored: $existing,
			write: new SentWrite(data: $patch->object, schema: $patch->target->resolved['schemaEntity'])
		);
	}//end versionRefusal()

	/**
	 * The patch with the stored data under it.
	 *
	 * The read decoded, so the write re-encodes: only keys the caller did NOT send
	 * are restored.
	 *
	 * @param ObjectUpdate $patch The patch asked for.
	 * @param ObjectEntity $existing The stored object.
	 *
	 * @return ObjectUpdate The write that replaces the object.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	private function mergedPatch(ObjectUpdate $patch, ObjectEntity $existing): ObjectUpdate {
		$merged = $this->restoreStringTypedValues(
			mergedData: array_merge($existing->getObject(), $patch->object),
			patch: new StringTypedPatch(schema: $patch->target->resolved['schemaEntity'], suppliedKeys: array_keys($patch->object))
		);

		return new ObjectUpdate(target: $patch->target, object: $merged, caller: $patch->caller);
	}//end mergedPatch()

	/**
	 * The refusal both patch routes answer the same way, or null.
	 *
	 * An archived or frozen object refuses with 409 and the reason; a refusal by
	 * the rules answers 403 with that reason.
	 *
	 * @param \Exception $exception The failure.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse|null The refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function knownPatchRefusal(\Exception $exception, ObjectOperationsInterface $objectService): ?JSONResponse {
		$e = $exception;

		return ($this->writeRefusal(exception: $e, objectService: $objectService) ?? match (true) {
			$e instanceof ObjectStateWriteException => $this->stateRefusal(exception: $e),
			$e instanceof NotAuthorizedException => new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_FORBIDDEN),
			default => null,
		});
	}//end knownPatchRefusal()

	/**
	 * Log a failed PATCH and answer without its detail.
	 *
	 * @param \Exception $exception The failure.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function unexpectedPatchFailure(\Exception $exception): JSONResponse {
		$context = ['file' => __FILE__, 'line' => __LINE__, 'exception' => $exception->getMessage(), 'trace' => $exception->getTraceAsString()];
		$this->logger->error(message: '[ObjectsController] Unexpected exception in patch', context: $context);

		return $this->errorResponse(e: $exception);
	}//end unexpectedPatchFailure()

	/**
	 * Partially updates an existing object via POST with multipart file upload support.
	 *
	 * PHP only populates $_FILES for POST requests, so PUT/PATCH cannot handle
	 * multipart/form-data file uploads. This endpoint allows clients to POST to
	 * an existing object to update it (PATCH semantics) while supporting file uploads.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The object ID or UUID
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @return JSONResponse A JSON response containing the updated object
	 *
	 * @NoAdminRequired
	 *
	 * @PublicPage
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	#[UserRateLimit(limit: 300, period: 60)]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function postPatch(string $register, string $schema, string $id, ObjectOperationsInterface $objectService): JSONResponse {
		$resolved = $this->resolvedOrMissing(ref: $this->routeRef(register: $register, schema: $schema), objectService: $objectService);
		if (is_string($resolved) === true) {
			return new JSONResponse(data: ['error' => $resolved], statusCode: 404);
		}

		$target = new ObjectTarget(id: $id, resolved: $resolved, objectService: $objectService);
		$body = array_diff_key($this->submittableBody(object: $this->request->getParams(), schema: $resolved['schemaEntity'] ?? null), ['id' => true]);
		$patch = new ObjectUpdate(target: $target, object: $body, caller: $this->writeCaller());

		try {
			return $this->postPatchedResponse(patch: $patch);
		} catch (\Exception $exception) {
			return ($this->knownPatchRefusal(exception: $exception, objectService: $objectService) ?? $this->errorResponse(e: $exception));
		}
	}//end postPatch()

	/**
	 * Merge, save and answer a POST patch, which also takes file uploads.
	 *
	 * @param ObjectUpdate $patch The patch asked for.
	 *
	 * @return JSONResponse The object, or the refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function postPatchedResponse(ObjectUpdate $patch): JSONResponse {
		$existing = $this->findReadableForPatch(patch: $patch);
		if ($existing instanceof JSONResponse) {
			return $existing;
		}

		$refusal = ($this->lockRefusalResponse(existingObject: $existing) ?? $this->versionRefusal(patch: $patch, existing: $existing));
		if ($refusal !== null) {
			return $refusal;
		}

		$merged = $this->mergedPatch(patch: $patch, existing: $existing);
		$patch->target->objectService->clearCreatedSubObjects();
		$objectEntity = $merged->saved(uuid: ($existing->getUuid() ?? $patch->target->id));
		$this->releaseOwnLockAfterWrite(objectEntity: $objectEntity);

		return new JSONResponse(data: $this->withUniqueHintWarnings(body: $objectEntity->jsonSerialize()));
	}//end postPatchedResponse()

	/**
	 * Deletes an object
	 *
	 * This method deletes an object based on its ID.
	 *
	 * @param string $id The ID/UUID of the object to delete
	 * @param string $register The register ID
	 * @param string $schema The schema ID
	 * @param ObjectHandlerAccessInterface $objectService The object service
	 *
	 * @return JSONResponse JSON response with success or error.
	 *
	 * @throws \Exception
	 *
	 * @NoAdminRequired
	 * @PublicPage
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/objects-crud/spec.md#REQ-RAT-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[UserRateLimit(limit: 300, period: 60)]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function destroy(string $id, string $register, string $schema, ObjectHandlerAccessInterface $objectService): JSONResponse {
		\OCA\OpenRegister\Service\WritePhase::stamp('ctrl.destroy.in');

		$route = new ObjectDeleteRoute(id: $id, register: $register, schema: $schema, objectService: $objectService);
		try {
			// Set the register and schema context for ObjectService.
			$objectService->setRegister(register: $register);
			$objectService->setSchema(schema: $schema);

			return $this->deleteInScope(route: $route);
		} catch (\Throwable $failure) {
			return $this->deleteFailureResponse(failure: $failure, route: $route);
		}
	}//end destroy()

	/**
	 * Delete the object on a route, in the scope the caller's admin status gives.
	 *
	 * @param ObjectDeleteRoute $route The delete route.
	 *
	 * @return JSONResponse 204, or 500 when the delete did not happen.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function deleteInScope(ObjectDeleteRoute $route): JSONResponse {
		// Determine RBAC and multitenancy settings based on admin status.
		$scoped = ($this->isCurrentUserAdmin() === false);
		// Use ObjectService to delete the object (includes RBAC permission checks,
		// persist: audit trail, silent: and soft delete).
		//
		// Pass the scope EXPLICITLY. deleteObject() decides whether to scope
		// its lookup from its own arguments ($hasScope), not from the
		// register/schema set on the service above — so omitting them here
		// resolved the UUID by UNION-ing every magic table on the instance.
		// It also meant the URL's scope was never enforced: an object could
		// be deleted through a register/schema it does not belong to.
		$deleteResult = $route->objectService->deleteObject(
			deletion: new ObjectDeletion(
				uuid: $route->id,
				target: new ObjectFindTarget(register: $route->register, schema: $route->schema)
			),
			_rbac: $scoped,
			_multitenancy: $scoped
		);

		if ($deleteResult === false) {
			// If delete operation failed, return error.
			return new JSONResponse(data: ['error' => 'Failed to delete object'], statusCode: 500);
		}

		// Return 204 No Content for successful delete (REST convention).
		return new JSONResponse(data: null, statusCode: 204);
	}//end deleteInScope()

	/**
	 * The answer to a delete that threw; the order keeps the most specific refusal first.
	 *
	 * @param \Throwable        $failure The failure.
	 * @param ObjectDeleteRoute $route   The delete route.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function deleteFailureResponse(\Throwable $failure, ObjectDeleteRoute $route): JSONResponse {
		return match (true) {
			$failure instanceof ArchivalImmutableException => self::archivalDeleteRefusal(exception: $failure),
			$failure instanceof ActingHumanRefusedException => new JSONResponse(data: $failure->toResponseBody(), statusCode: Http::STATUS_FORBIDDEN),
			// Reject delete on append-only schema with HTTP 405.
			$failure instanceof AppendOnlyException => new JSONResponse(data: $failure->toResponseBody(), statusCode: Http::STATUS_METHOD_NOT_ALLOWED),
			$failure instanceof ReferentialIntegrityException => $this->integrityDeleteRefusal(exception: $failure, objectService: $route->objectService),
			$failure instanceof HookStoppedException => self::hookDeleteRefusal(exception: $failure),
			// Absent objects (native or external) are a uniform 404.
			$failure instanceof DoesNotExistException => new JSONResponse(data: ['error' => 'Not Found'], statusCode: 404),
			$failure instanceof MultipleObjectsReturnedException => $this->ambiguousIdentifierResponse(id: $route->id),
			$failure instanceof \Exception => self::deleteErrorResponse(exception: $failure),
			default => $this->unexpectedDeleteResponse(failure: $failure, route: $route),
		};
	}//end deleteFailureResponse()

	/**
	 * The answer to a delete an archival schema refuses.
	 *
	 * @param ArchivalImmutableException $exception The refusal.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function archivalDeleteRefusal(ArchivalImmutableException $exception): JSONResponse {
		// 🔴 THE REFUSAL HAS A WIRE CONTRACT AND THIS ENDPOINT WAS NOT
		// HONOURING IT. `ArchivalImmutableException::toResponseBody()`
		// exists and DeletedController and BulkController both use it, but
		// this catch was missing here, so a refusal on the endpoint clients
		// actually call fell through to the generic handler and answered
		// `{"error": "SCHEMA_ARCHIVAL_IMMUTABLE: Schema ... declares ..."}`
		// as one flattened string. A client following the spec and testing
		// `body.error === 'SCHEMA_ARCHIVAL_IMMUTABLE'` matched nothing, and
		// `schema`, `operation` and `hint` were not there to read at all.
		//
		// 403, not the trait's 405: the spec says 403 and the route already
		// answered 403 through the generic path, so the status stays put
		// and only the body becomes what was promised.
		return new JSONResponse(data: $exception->toResponseBody(), statusCode: Http::STATUS_FORBIDDEN);
	}//end archivalDeleteRefusal()

	/**
	 * The answer to a delete referential integrity refuses; a non-admin hears only what they may read.
	 *
	 * @param ReferentialIntegrityException $exception     The refusal.
	 * @param ObjectHandlerAccessInterface  $objectService The object service.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function integrityDeleteRefusal(ReferentialIntegrityException $exception, ObjectHandlerAccessInterface $objectService): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			$readable = $objectService->readableDeletionAnalysis(analysis: $exception->getAnalysis());
			$exception = new ReferentialIntegrityException(analysis: $readable);
		}

		return new JSONResponse(
			data: $exception->toResponseBody(),
			statusCode: 409
		);
	}//end integrityDeleteRefusal()

	/**
	 * The answer to a delete a hook stopped.
	 *
	 * @param HookStoppedException $exception The refusal.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function hookDeleteRefusal(HookStoppedException $exception): JSONResponse {
		// A guard on the deleting event may name its own status. A refusal
		// because another row still references this one is a conflict, not
		// a malformed body, and 422 would tell the caller to fix a payload
		// that has nothing wrong with it. Only a hook that says so gets a
		// different status; everything else keeps the 422 it had.
		$errors = $exception->getErrors();
		$statusCode = 422;
		if (isset($errors['status']) === true && is_int($errors['status']) === true) {
			$statusCode = $errors['status'];
		}

		return new JSONResponse(
			data: ['error' => $exception->getMessage(), 'errors' => $errors],
			statusCode: $statusCode
		);
	}//end hookDeleteRefusal()

	/**
	 * The answer to any other delete exception.
	 *
	 * @param \Exception $exception The exception.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function deleteErrorResponse(\Exception $exception): JSONResponse {
		// Handle all exceptions (including RBAC permission errors and object not found).
		// Sanitized external-write failures carry their own 4xx status
		// (dbal-virtual-registers-crud) — never flatten them to 403.
		if ($exception instanceof \OCA\OpenRegister\Service\ObjectSource\DbalWriteException === true) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: $exception->getStatusCode());
		}

		return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 403);
	}//end deleteErrorResponse()

	/**
	 * The answer to a fatal error during a delete.
	 *
	 * @param \Throwable        $failure The failure.
	 * @param ObjectDeleteRoute $route   The delete route.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function unexpectedDeleteResponse(\Throwable $failure, ObjectDeleteRoute $route): JSONResponse {
		// Safety net for fatal errors (\Error/\TypeError) that do NOT extend
		// \Exception and would otherwise escape as an HTML 500 fatal-error page
		// to API clients. Log the full trace and return a clean JSON 500 so the
		// contract is always machine-readable. \Throwable MUST be caught last so
		// the specific catches above keep their dedicated status codes.
		$this->logger->error(
			message: '[ObjectsController] Unexpected fatal error while deleting object',
			context: self::deleteFailureContext(failure: $failure, route: $route)
		);
		return new JSONResponse(
			data: ['error' => 'An unexpected error occurred while deleting the object'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end unexpectedDeleteResponse()

	/**
	 * The log context of a delete that failed unexpectedly: the route and the full trace.
	 *
	 * @param \Throwable        $failure The failure.
	 * @param ObjectDeleteRoute $route   The delete route.
	 *
	 * @return array<string, mixed>
	 */
	private static function deleteFailureContext(\Throwable $failure, ObjectDeleteRoute $route): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'register' => $route->register,
			'schema' => $route->schema,
			'id' => $route->id,
			'exception' => $failure->getMessage(),
			'trace' => $failure->getTraceAsString(),
		];
	}//end deleteFailureContext()

	/**
	 * Check if an object can be deleted (pre-flight referential integrity analysis).
	 *
	 * Returns the full deletion analysis without performing any mutations.
	 *
	 * @param string $id The ID/UUID of the object to check
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param ObjectHandlerAccessInterface $objectService The object service
	 *
	 * @return JSONResponse JSON response with DeletionAnalysis
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function canDelete(string $id, string $register, string $schema, ObjectHandlerAccessInterface $objectService): JSONResponse {
		try {
			$objectService->setRegister(register: $register);
			$objectService->setSchema(schema: $schema);

			$route = new ObjectDeleteRoute(id: $id, register: $register, schema: $schema, objectService: $objectService);
			return $this->deletionAnalysisResponse(route: $route);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $exception) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		} catch (MultipleObjectsReturnedException $exception) {
			return $this->ambiguousIdentifierResponse(id: $id);
		} catch (\Exception $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 403);
		}//end try
	}//end canDelete()

	/**
	 * What a delete of the object on a route would do, as far as the caller may read.
	 *
	 * @param ObjectDeleteRoute $route The delete route.
	 *
	 * @return JSONResponse The analysis, or 404.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause is a request-wide frame stack every writer shares by design; an injected instance
	 * would split it.
	 */
	private function deletionAnalysisResponse(ObjectDeleteRoute $route): JSONResponse {
		$objectService = $route->objectService;

		// Read in the caller's own scope, as the delete itself reads it: an
		// object the caller may not read is a 404, not an analysis of what
		// refers to it.
		$scoped = ($this->isCurrentUserAdmin() === false);
		$objectEntity = self::analysedObject(route: $route, scoped: $scoped);
		if ($objectEntity === null) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		$analysis = $objectService->getDeleteHandler()->canDelete($objectEntity);
		if ($scoped === true) {
			$analysis = $objectService->readableDeletionAnalysis(analysis: $analysis);
		}

		return new JSONResponse(data: $analysis->toArray(), statusCode: 200);
	}//end deletionAnalysisResponse()

	/**
	 * The object a deletion analysis is about, read in the given scope, or null when it cannot be read.
	 *
	 * @param ObjectDeleteRoute $route  The delete route.
	 * @param bool              $scoped Whether the read applies the caller's RBAC and tenancy.
	 *
	 * @return ObjectEntity|null
	 */
	private static function analysedObject(ObjectDeleteRoute $route, bool $scoped): ?ObjectEntity {
		$objectService = $route->objectService;

		return (new WriteCause())->asLookup(fn () => $objectService->find(
			id: $route->id,
			options: new ObjectFindOptions(register: $route->register, schema: $route->schema),
			_rbac: $scoped,
			_multitenancy: $scoped
		));
	}//end analysedObject()

	/**
	 * Retrieves call logs for a object
	 *
	 * This method returns all the call logs associated with a object based on its ID.
	 *
	 * @param string $id The ID/UUID of the object to retrieve logs for
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @return JSONResponse JSON response with object contracts
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @todo Implement contract functionality to handle object contracts and their relationships
	 *
	 * @psalm-return JSONResponse<200,
	 *     array{results: array<int, mixed>, total: int<0, max>,
	 *     page: float|int<1, max>, pages: 1|float, limit: int<1, max>,
	 *     offset: int<0, max>, next?: string, prev?: string},
	 *     array{}>
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function contracts(string $id, string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		$purposeRefusal = $this->purposeRefusalForRoute(table: new RegisterSchemaRef(register: $register, schema: $schema), objectService: $objectService);
		if ($purposeRefusal !== null) {
			return $purposeRefusal;
		}

		// REGISTER FIRST. `setSchema()` scopes its slug lookup to whatever
		// register is currently set, and ObjectService is reused across many
		// operations in one process, so naming the schema first resolves it
		// against a register an unrelated call left behind.
		$objectService->setRegister(register: $register);
		$objectService->setSchema(schema: $schema);

		$filters = self::contractsFilters(params: $this->request->getParams());

		// Use ObjectService delegation to handler.
		try {
			$result = $objectService->getObjectContracts(objectId: $id, filters: $filters);
		} catch (MultipleObjectsReturnedException $e) {
			return $this->ambiguousIdentifierResponse(id: $id);
		}

		// Stamp resourceUrls (deep-links) before paginating.
		return $this->contractsPage(result: $this->stampObjectUrls(result: $result), filters: $filters);
	}//end contracts()

	/**
	 * The paging filters of a contracts request; a plain name wins over its `_` form.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return array{limit: int, offset: int|null, page: int|null} The filters.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function contractsFilters(array $params): array {
		return [
			'limit' => (self::pagingParam(params: $params, name: 'limit') ?? 20),
			'offset' => self::pagingParam(params: $params, name: 'offset'),
			'page' => self::pagingParam(params: $params, name: 'page'),
		];
	}//end contractsFilters()

	/**
	 * A paging parameter as an integer, by its plain name or its `_` form.
	 *
	 * @param array  $params The request parameters.
	 * @param string $name   The plain name.
	 *
	 * @return int|null The value, or null when neither form is set.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function pagingParam(array $params, string $name): int|null {
		$value = ($params[$name] ?? $params['_' . $name] ?? null);
		if ($value === null) {
			return null;
		}

		return (int)$value;
	}//end pagingParam()

	/**
	 * One page of an object's contracts.
	 *
	 * @param array $result  The stamped contracts.
	 * @param array $filters The paging filters.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function contractsPage(array $result, array $filters): JSONResponse {
		return new JSONResponse(
			data: $this->paginate(
				results: ($result['results'] ?? []),
				window: new ResultWindow(
					total: ($result['total'] ?? 0),
					limit: $filters['limit'],
					offset: $filters['offset'],
					page: $filters['page']
				)
			)
		);
	}//end contractsPage()

	/**
	 * Stamp a canonical `url` (resourceUrl) onto each related-object record.
	 *
	 * This reuses the SAME resolver the unified-search provider uses
	 * ({@see \OCA\OpenRegister\Service\DeepLinkRegistryService::resolveUrl()}),
	 * so there is a single source of truth for "how is an object opened in the
	 * UI". Consuming apps register per-(register, schema) URL templates via the
	 * DeepLinkRegistrationEvent; when no registration exists we fall back to
	 * OpenRegister's own object route (mirroring `lib/Search/ObjectsProvider.php`).
	 *
	 * Resolution is defensive: a failure (or missing dependency) omits the `url`
	 * for that record without altering or dropping the record itself.
	 *
	 * @param array $result The relation envelope ({results, total, ...}).
	 *
	 * @return array The same envelope with `url` stamped on each resolvable record.
	 */
	private function stampObjectUrls(array $result): array {
		return (new RelationUrlStamper(linkedData: $this->linkedData, logger: $this->logger))->stamped(result: $result);
	}//end stampObjectUrls()

	/**
	 * Retrieves all objects that this object references
	 *
	 * This method returns all objects that this object uses/references.
	 * A -> B means that A (This object) references B (Another object).
	 *
	 * @param string $id The ID of the object to retrieve relations for
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with related objects
	 *
	 * @psalm-return JSONResponse<200,
	 *     array{results: list<array<string, mixed>>, total: int<0, max>,
	 *     limit: 30|mixed, offset: 0|mixed},
	 *     array{}>
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function uses(string $id, string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		$purposeRefusal = $this->purposeRefusalForRoute(table: new RegisterSchemaRef(register: $register, schema: $schema), objectService: $objectService);
		if ($purposeRefusal !== null) {
			return $purposeRefusal;
		}

		// Set the register and schema context first.
		$objectService->setRegister(register: $register);
		$objectService->setSchema(schema: $schema);

		try {
			$result = $objectService->getObjectUses(objectId: $id, query: $this->relationQuery());
		} catch (MultipleObjectsReturnedException $e) {
			return $this->ambiguousIdentifierResponse(id: $id);
		}

		// Stamp resourceUrls (deep-links) and return the result from ObjectService.
		return new JSONResponse(data: $this->stampObjectUrls(result: $result));
	}//end uses()

	/**
	 * Retrieves all objects that use a object
	 *
	 * This method returns all objects that reference (use) this object.
	 * B -> A means that B (Another object) references A (This object).
	 *
	 * @param string $id The ID of the object to retrieve uses for
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with objects that use this object
	 *
	 * @psalm-return JSONResponse<200,
	 *     array{results: list<array<string, mixed>>, total: int<0, max>,
	 *     limit: 30|mixed, offset: 0|mixed, message?: string},
	 *     array{}>
	 *
	 * The old annotation said `results: array<never, never>, total: 0` — read
	 * off the stub this method used to be. Each row now carries a `relation`
	 * block naming the referencing property and its inverse label
	 * (openspec/changes/archive/2026-12-05-relation-types-with-inverses).
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function used(string $id, string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		$purposeRefusal = $this->purposeRefusalForRoute(table: new RegisterSchemaRef(register: $register, schema: $schema), objectService: $objectService);
		if ($purposeRefusal !== null) {
			return $purposeRefusal;
		}

		// REGISTER FIRST. `setSchema()` scopes its slug lookup to whatever
		// register is currently set, and ObjectService is reused across many
		// operations in one process, so naming the schema first resolves it
		// against a register an unrelated call left behind.
		$objectService->setRegister(register: $register);
		$objectService->setSchema(schema: $schema);

		try {
			$result = $objectService->getObjectUsedBy(objectId: $id, query: $this->relationQuery());
		} catch (MultipleObjectsReturnedException $e) {
			return $this->ambiguousIdentifierResponse(id: $id);
		}

		// Stamp resourceUrls (deep-links) and return the result from ObjectService.
		return new JSONResponse(data: $this->stampObjectUrls(result: $result));
	}//end used()

	/**
	 * The search query of a uses or used-by request: its parameters without the route's own.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function relationQuery(): array {
		$query = $this->request->getParams();
		unset($query['id'], $query['_route']);

		return $query;
	}//end relationQuery()

	/**
	 * Lock an object
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID/UUID of the object to lock
	 *
	 * @return JSONResponse JSON response with lock result
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function lock(string $register, string $schema, string $id): JSONResponse {
		try {
			// Set the schema and register to the object service.
			$this->objectService->setRegister(register: $register);
			$this->objectService->setSchema(schema: $schema);

			return $this->takeLock(id: $id);
		} catch (\Throwable $e) {
			return $this->lockFailure(failure: $e, id: $id);
		}
	}//end lock()

	/**
	 * The answer for a lock that could not be taken.
	 *
	 * @param \Throwable $failure What taking the lock threw.
	 * @param string     $id      The object ID or UUID.
	 *
	 * @return JSONResponse 423 naming the holder, 404, 409 for an ambiguous identifier, 403, or a 500 without detail.
	 */
	private function lockFailure(\Throwable $failure, string $id): JSONResponse {
		if ($failure instanceof LockedException) {
			// Another holder has the lock: the canonical 423 naming them, as a write gets.
			return $this->lockedResponse(exception: $failure);
		}

		if ($failure instanceof \OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		if ($failure instanceof MultipleObjectsReturnedException) {
			return $this->ambiguousIdentifierResponse(id: $id);
		}

		if ($failure instanceof NotAuthorizedException) {
			return new JSONResponse(data: ['error' => $failure->getMessage()], statusCode: 403);
		}

		// SEC-CTRL-7: do not leak internal exception detail on 500.
		return $this->errorResponse(e: $failure);
	}//end lockFailure()

	/**
	 * Lock an object for the process and duration the request names.
	 *
	 * @param string $id The object ID or UUID.
	 *
	 * @return JSONResponse The lock, with whether it is held.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function takeLock(string $id): JSONResponse {
		$data = $this->request->getParams();

		$lockResult = $this->objectService->lockObject(
			request: new LockRequest(identifier: $id, process: ($data['process'] ?? null), duration: self::lockDuration(data: $data))
		);

		// 🔴 `locked` WAS THE LITERAL `true`, WHICH IS WHY THE STEP
		// ASSERTING IT COULD NOT FAIL. `LockHandler` now reports whether
		// the lock it took is actually held, read back off the entity, and
		// that is what goes on the wire. The advisory (pre-creation) path
		// has no entity to read, so it keeps the old answer.
		$held = ($lockResult['held'] ?? true);
		unset($lockResult['held']);

		return new JSONResponse(data: array_merge($lockResult, ['locked' => $held]));
	}//end takeLock()

	/**
	 * The lock duration a request names.
	 *
	 * @param array $data The request parameters.
	 *
	 * @return int|null The duration, or null when none is set.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function lockDuration(array $data): int|null {
		if (($data['duration'] ?? null) !== null) {
			return (int)$data['duration'];
		}

		return null;
	}//end lockDuration()

	/**
	 * Unlock an object
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object to unlock
	 *
	 * @return JSONResponse A JSON response containing the unlocked object
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function unlock(string $register, string $schema, string $id): JSONResponse {
		// Authorization: anonymous callers cannot unlock anything; the
		// per-object permission check (lock-holder OR owner OR schema-manage
		// OR admin) lives in LockHandler::unlock and surfaces a permission
		// error message we map to 403 here. This closes the wave-3 C14
		// "any authenticated user can unlock anything" finding.
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: 401);
		}

		try {
			$this->scopeObjectService(register: $register, schema: $schema);
			$released = $this->objectService->unlockObject(request: new UnlockRequest(identifier: $id));
		} catch (\Exception $e) {
			return $this->lockLookupFailure(exception: $e, id: $id) ?? self::unlockFailureResponse(message: $e->getMessage());
		}

		return self::unlockResponse(released: $released, id: $id);
	}//end unlock()

	/**
	 * Point the object service at the register and schema of the route, register first.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema   The schema slug or identifier.
	 *
	 * @return void
	 */
	private function scopeObjectService(string $register, string $schema): void {
		$this->objectService->setRegister(register: $register);
		$this->objectService->setSchema(schema: $schema);
	}//end scopeObjectService()

	/**
	 * The answer for an unlock or lock break whose object could not be found, or null for any other failure.
	 *
	 * @param \Exception $exception What the lock action threw.
	 * @param string     $id        The object ID or UUID.
	 *
	 * @return JSONResponse|null 404 for a missing object, 409 for an ambiguous identifier.
	 */
	private function lockLookupFailure(\Exception $exception, string $id): ?JSONResponse {
		if ($exception instanceof \OCP\AppFramework\Db\DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		if ($exception instanceof MultipleObjectsReturnedException) {
			return $this->ambiguousIdentifierResponse(id: $id);
		}

		return null;
	}//end lockLookupFailure()

	/**
	 * Break another holder's lock as an administrator, recorded as `lock.broken`.
	 *
	 * Plain `/unlock` stays for releasing one's own lock. This route is what an
	 * administrator uses to free a lock held by another user or flow run: the
	 * audit trail names the displaced holder and run.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema   The schema slug or identifier
	 * @param string $id       The ID of the object whose lock is broken
	 *
	 * @return JSONResponse 200 when a lock was broken, 404 when there was none, 403 for a non-administrator
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-an-administrator-may-break-a-lock-and-the-break-is-recorded
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function breakLock(string $register, string $schema, string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: 401);
		}

		// A scoped token is a scoped caller, its administrator included.
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(data: ['error' => 'Only an administrator may break a lock'], statusCode: 403);
		}

		try {
			$this->scopeObjectService(register: $register, schema: $schema);
			$broken = $this->objectService->breakObjectLock(identifier: $id);
		} catch (\Exception $e) {
			return $this->lockLookupFailure(exception: $e, id: $id) ?? self::breakFailureResponse(message: $e->getMessage());
		}

		return self::unlockResponse(released: $broken, id: $id);
	}//end breakLock()

	/**
	 * The answer to a failed break: 403 when the caller may not break, else 500.
	 *
	 * @param string $message The failure message.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-an-administrator-may-break-a-lock-and-the-break-is-recorded
	 */
	private static function breakFailureResponse(string $message): JSONResponse {
		if (str_contains($message, 'Only an administrator may break a lock') === true) {
			return new JSONResponse(data: ['error' => $message], statusCode: 403);
		}

		return new JSONResponse(data: ['error' => $message], statusCode: 500);
	}//end breakFailureResponse()

	/**
	 * The answer to a failed unlock: 403 for a permission error, else 500.
	 *
	 * @param string $message The failure message.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function unlockFailureResponse(string $message): JSONResponse {
		if (str_contains($message, 'does not have permission to unlock') === true) {
			return new JSONResponse(data: ['error' => $message], statusCode: 403);
		}

		return new JSONResponse(data: ['error' => $message], statusCode: 500);
	}//end unlockFailureResponse()

	/**
	 * The answer to an unlock that ran.
	 *
	 * @param bool   $released Whether a lock was released.
	 * @param string $id       The object ID or UUID.
	 *
	 * @return JSONResponse
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the fact this response reports
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function unlockResponse(bool $released, string $id): JSONResponse {
		// 🔴 404 MEANS THIS OBJECT WAS NOT LOCKED, AND IT IS A FACT RATHER THAN
		// A MISSING ROUTE. A client that releases a lock when its editor closes
		// has to be able to tell "I handed mine back" from "somebody had
		// already taken it away", and a 200 for both is how a UI reports
		// success on a lock it never held. `@conduction/nextcloud-vue`'s
		// `useObjectLock.release()` already reads 404 as "already released;
		// idempotent" — before this, that branch was being fed a 404 from the
		// ROUTER, on a verb this app did not declare, so it was right by
		// accident and would have gone on being right if the lock had never
		// worked at all (nextcloud-vue#1202).
		//
		// It is not an error: nothing was refused and nothing threw. The status
		// carries the fact, the body names it, and `locked: false` is true
		// either way, so a client that only reads that keeps working.
		if ($released === false) {
			return self::notLockedResponse(id: $id);
		}

		// Return response with locked status for test compatibility.
		return new JSONResponse(
			data: [
				'message' => 'Object unlocked successfully',
				'locked' => false,
				'released' => true,
				'uuid' => $id,
			]
		);
	}//end unlockResponse()

	/**
	 * The 404 for an unlock of an object that was not locked: a fact, not an error.
	 *
	 * @param string $id The object ID or UUID.
	 *
	 * @return JSONResponse
	 */
	private static function notLockedResponse(string $id): JSONResponse {
		return new JSONResponse(
			data: [
				'message' => 'This object was not locked, so no lock was released.',
				'error' => 'not-locked',
				'locked' => false,
				'released' => false,
				'uuid' => $id,
			],
			statusCode: 404
		);
	}//end notLockedResponse()

	/**
	 * Whether a row exists in other registers, and nothing about the row.
	 *
	 * 🔴 IT IS NOT A SEARCH WITH FIELDS REMOVED. The answer is assembled from
	 * named values, so a schema that grows a property grows nothing here. The
	 * question purpose limitation actually allows is "is this person already
	 * known elsewhere", and answering it by handing over rows and trusting the
	 * caller to discard them puts the decision in code the register's owner
	 * never sees.
	 *
	 * Authorisation is the read it replaces: every probe goes through the same
	 * RBAC the search does, so this can never answer about a register the
	 * caller could not have searched. A refused probe says REFUSED rather than
	 * "nothing exists" — reporting a refusal as an absence would itself be an
	 * answer the caller was not entitled to.
	 *
	 * @return JSONResponse The per-probe answers, or a 4xx.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt the probe names no object id; the guard is in
	 *       CrossRegisterExistenceService::probe(), which sends every probe
	 *       through the search with `_rbac: true` and answers REFUSED rather
	 *       than "nothing exists" when the caller could not have searched that
	 *       register.
	 *
	 * @psalm-suppress PossiblyUnusedMethod
	 *
	 * @spec openspec/specs/cross-register-existence-query/spec.md#requirement-a-caller-can-ask-whether-a-row-exists-without-reading-it
	 */
	#[NoAdminRequired]
	public function exists(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			// Before anything is asked. An anonymous caller learning that a
			// register holds nothing about a person has still learned something.
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: 401);
		}

		$service = $this->container->get(\OCA\OpenRegister\Service\CrossRegisterExistenceService::class);
		$answer = $service->probe(probes: $this->askedProbes());

		if (isset($answer['error']) === true) {
			return new JSONResponse(data: $answer, statusCode: 422);
		}

		return new JSONResponse(data: $answer);
	}//end exists()

	/**
	 * The `probes` request parameter of an existence check, or none when it is not a list.
	 *
	 * @return array The probes asked.
	 */
	private function askedProbes(): array {
		$probes = $this->request->getParam('probes', []);
		if (is_array($probes) === false) {
			return [];
		}

		return $probes;
	}//end askedProbes()

	/**
	 * Move an object to another register and schema, keeping who it is.
	 *
	 * 🔴 NOT A COPY. Every side table — the audit trail, the versions, the
	 * files, the notes, the watchers, the favourites, the presence, the timers
	 * — is keyed on the uuid, and the uuid does not change. A copy would mint a
	 * second identity and orphan all of them silently, which is what "close it
	 * and refile it" does today and what this replaces.
	 *
	 * Authorised on BOTH SIDES: the object is read under the caller's own
	 * permissions, and {@see mayMove()} asks for update on it and create on the
	 * target schema before anything is written.
	 *
	 * @param string $register The source register.
	 * @param string $schema The source schema.
	 * @param string $id The object.
	 *
	 * @return JSONResponse The outcome, or a 4xx naming what stood in the way.
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-suppress PossiblyUnusedMethod
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
	 */
	#[NoAdminRequired]
	public function move(string $register, string $schema, string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: 401);
		}

		$object = $this->presenceObjectOrRefusal(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
		if ($object instanceof JSONResponse) {
			return $object;
		}

		return $this->moveToRequestedTarget(object: $object, source: [$register, $schema]);
	}//end move()

	/**
	 * Copy an object: a new object, with a new uuid, from the source's fields and the overrides.
	 *
	 * 🔴 A COPY IS A NEW IDENTITY, NOT A MOVE. It starts its own audit trail,
	 * versions, files and notes; {@see move()} is the act that keeps them.
	 *
	 * The source is read under the caller's own permissions (404 when it
	 * cannot be read), the caller needs `create` on the schema (403), and the
	 * body goes through the normal create path, so every create rule and
	 * validation applies (a refused body writes nothing). The identity, the
	 * `@self` metadata and platform-minted properties are never copied
	 * ({@see \OCA\OpenRegister\Service\Object\CopyPayload}). With `include`
	 * the copy also takes along the source's relation rows (`relationRows`) and
	 * a place beside the source in array references to it (`incoming`), each
	 * under the caller's own rights and reported per link
	 * ({@see \OCA\OpenRegister\Service\Object\CopyObject}). The create and
	 * the links share one transaction: a refused create leaves nothing behind.
	 * With `files` the attached files are copied after that transaction
	 * commits, each reported on its own. A link kind the copy does not know is
	 * refused with 422 rather than silently left out.
	 *
	 * @param string                    $register      The register.
	 * @param string                    $schema        The schema.
	 * @param string                    $id            The object to copy.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse 201 with `{object, links}`, or a 4xx naming what stood in the way.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	#[NoAdminRequired]
	public function copy(string $register, string $schema, string $id, ObjectOperationsInterface $objectService): JSONResponse {
		$source = $this->copySourceOrRefusal(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
		if ($source instanceof JSONResponse) {
			return $source;
		}

		$resolved = $this->copyTargetOrRefusal(target: new RegisterSchemaRef(register: $register, schema: $schema), objectService: $objectService);
		if ($resolved instanceof JSONResponse) {
			return $resolved;
		}

		$body     = $this->copyBody(source: $source, schema: $resolved['schemaEntity']);
		$controls = new ObjectCreateControls(request: $this->request, caller: $this->caller());
		$create   = new ObjectCreate(object: $body, resolved: $resolved, objectService: $objectService, controls: $controls);

		return $this->runCopy(copy: new CopyRun(source: $source, create: $create, include: $this->copyInclude()));
	}//end copy()

	/**
	 * The object to copy, or the refusal when the caller may not copy or cannot read it.
	 *
	 * @param ObjectRef $ref The register, schema and id from the route.
	 *
	 * @return ObjectEntity|JSONResponse The source object, or the refusal.
	 */
	private function copySourceOrRefusal(ObjectRef $ref): ObjectEntity|JSONResponse {
		return $this->copyCallerRefusal() ?? $this->presenceObjectOrRefusal(ref: $ref);
	}//end copySourceOrRefusal()

	/**
	 * Create the copy, and link it to the source's relations when the request asks for any.
	 *
	 * @param CopyRun $copy The source, the create and the relations to copy.
	 *
	 * @return JSONResponse The copy's answer.
	 */
	private function runCopy(CopyRun $copy): JSONResponse {
		if ($copy->include === []) {
			return $this->copyAnswer(created: $this->createdResponse(create: $copy->create), links: []);
		}

		return $this->copyWithLinks(copy: $copy);
	}//end runCopy()

	/**
	 * The resolved register and schema a copy lands in, or the 404 or 403 that stops it.
	 *
	 * @param RegisterSchemaRef         $target        The register and schema of the copy.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return array<string, mixed>|JSONResponse The resolved register and schema, or the refusal.
	 */
	private function copyTargetOrRefusal(RegisterSchemaRef $target, ObjectOperationsInterface $objectService): array|JSONResponse {
		try {
			$resolved = $this->resolveRegisterSchemaRef(ref: $target, objectService: $objectService);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: 404);
		}

		$permissions = $this->container->get(\OCA\OpenRegister\Service\Object\PermissionHandlerInterface::class);
		if ($permissions->hasPermission(ask: new PermissionAsk(schema: $resolved['schemaEntity'], action: 'create')) === false) {
			return new JSONResponse(data: ['error' => 'You may not create objects in this schema.'], statusCode: 403);
		}

		return $resolved;
	}//end copyTargetOrRefusal()

	/**
	 * Refuse a copy for an anonymous caller or a malformed request.
	 *
	 * @return JSONResponse|null 401 or the request's refusal; null when the copy may go on.
	 */
	private function copyCallerRefusal(): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: 401);
		}

		return $this->copyRequestRefusal();
	}//end copyCallerRefusal()

	/**
	 * The body of the copy: the source's data with the caller's overrides.
	 *
	 * @param ObjectEntity $source The object to copy.
	 * @param Schema       $schema The schema entity of the copy.
	 *
	 * @return array<string, mixed>
	 */
	private function copyBody(ObjectEntity $source, Schema $schema): array {
		$overrides = $this->request->getParam('overrides', []);
		if (is_array($overrides) === false) {
			$overrides = [];
		}

		return (new CopyPayload())->of(
			source: $source->getObject(),
			overrides: $overrides,
			schema: $schema
		);
	}//end copyBody()

	/**
	 * Create the copy and its links in one transaction.
	 *
	 * A refused create, or a failure while writing a link, rolls everything
	 * back. A link refused for the caller's rights is reported and skipped,
	 * not a rollback. Files are copied after the commit, each reported on its
	 * own (design D-2).
	 *
	 * @param CopyRun $copy The source, the create and the link kinds.
	 *
	 * @return JSONResponse 201 with `{object, links}`, or the create's refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	private function copyWithLinks(CopyRun $copy): JSONResponse {
		$done = $this->copyInTransaction(copy: $copy);
		if ($done instanceof JSONResponse) {
			return $done;
		}

		[$created, $copied, $links] = $done;

		// Design D-2: files after the commit, each reported on its own; a
		// failed file does not undo the committed copy.
		if (in_array('files', $copy->include, true) === true) {
			$links['files'] = $this->container->get(\OCA\OpenRegister\Kernel\Contracts\ObjectFileCopierInterface::class)->copy(
				source: $copy->source,
				copy: $copied
			);
		}

		return $this->copyAnswer(created: $created, links: $links);
	}//end copyWithLinks()

	/**
	 * Create the copy and write its links inside one transaction.
	 *
	 * @param CopyRun $copy The source, the create and the link kinds.
	 *
	 * @return JSONResponse|array The create's refusal or the rolled-back answer, else [created response, copied object, links].
	 */
	private function copyInTransaction(CopyRun $copy): JSONResponse|array {
		$db = $this->container->get(\OCP\IDBConnection::class);
		$db->beginTransaction();
		try {
			$done = $this->createCopyAndLinks(copy: $copy);
			// A refused create undoes the transaction; a finished copy commits it.
			$this->settleCopy(db: $db, refused: $done instanceof JSONResponse);
		} catch (\Throwable $e) {
			$db->rollBack();
			return $this->copyRolledBack(exception: $e);
		}//end try

		return $done;
	}//end copyInTransaction()

	/**
	 * Roll the copy transaction back when the create was refused, else commit it.
	 *
	 * @param \OCP\IDBConnection $db      The connection holding the open transaction.
	 * @param bool                $refused Whether the create was refused.
	 *
	 * @return void
	 */
	private function settleCopy(\OCP\IDBConnection $db, bool $refused): void {
		if ($refused === true) {
			$db->rollBack();
			return;
		}

		$db->commit();
	}//end settleCopy()

	/**
	 * Create the copy and write its links; the caller owns the transaction.
	 *
	 * @param CopyRun $copy The source, the create and the link kinds.
	 *
	 * @return JSONResponse|array The create's refusal, else [created response, copied object, links].
	 */
	private function createCopyAndLinks(CopyRun $copy): JSONResponse|array {
		$created = $this->createdResponse(create: $copy->create);
		if ($created->getStatus() !== 201) {
			return $created;
		}

		$copied = $this->createdCopy(created: $created, create: $copy->create);
		$links  = $this->container->get(\OCA\OpenRegister\Service\Object\CopyObject::class)->links(
			pair: new ObjectCopyLinks(source: $copy->source, copy: $copied, objects: $copy->create->objectService),
			include: $copy->include
		);

		return [$created, $copied, $links];
	}//end createCopyAndLinks()

	/**
	 * The answer to a copy whose transaction was rolled back.
	 *
	 * @param \Throwable $exception What failed.
	 *
	 * @return JSONResponse 500, nothing written.
	 */
	private function copyRolledBack(\Throwable $exception): JSONResponse {
		$this->logger->error(
			message: '[ObjectsController] A copy with links failed and was rolled back',
			context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $exception->getMessage()]
		);
		return new JSONResponse(data: ['error' => 'The copy could not be made; nothing was written.'], statusCode: 500);
	}//end copyRolledBack()

	/**
	 * The new object behind a create answer.
	 *
	 * @param JSONResponse $created The 201 answer of the create.
	 * @param ObjectCreate $create  The create.
	 *
	 * @return ObjectEntity The copy.
	 *
	 * @throws \RuntimeException When the copy cannot be read back.
	 */
	private function createdCopy(JSONResponse $created, ObjectCreate $create): ObjectEntity {
		$uuid = self::createdUuid(created: $created);
		$copy = $create->objectService->find(
			id: $uuid,
			options: new ObjectFindOptions(register: $create->resolved['registerEntity']->getId(), schema: $create->resolved['schemaEntity']->getId()),
			_rbac: false,
			_multitenancy: false
		);
		if ($uuid === '' || $copy === null) {
			throw new RuntimeException('The copy could not be read back.');
		}

		return $copy;
	}//end createdCopy()

	/**
	 * The uuid a create answered with: its @self id, else its top-level id, else ''.
	 *
	 * @param JSONResponse $created The create's answer.
	 *
	 * @return string
	 */
	private static function createdUuid(JSONResponse $created): string {
		$data = (array) $created->getData();
		$self = [];
		if (is_array($data['@self'] ?? null) === true) {
			$self = $data['@self'];
		}

		return (string) ($self['id'] ?? ($data['id'] ?? ''));
	}//end createdUuid()

	/**
	 * The copy's answer: the create's refusal, or 201 with the object and every link's outcome.
	 *
	 * @param JSONResponse                            $created The create's answer.
	 * @param array<string, list<array<string, mixed>>> $links   The link outcomes per kind.
	 *
	 * @return JSONResponse
	 */
	private function copyAnswer(JSONResponse $created, array $links): JSONResponse {
		if ($created->getStatus() !== 201) {
			return $created;
		}

		return new JSONResponse(
			data: ['object' => $created->getData(), 'links' => array_merge(['relationRows' => [], 'incoming' => [], 'files' => []], $links)],
			statusCode: 201
		);
	}//end copyAnswer()

	/**
	 * The link kinds the request asks a copy to take along.
	 *
	 * @return array<int, string>
	 */
	private function copyInclude(): array {
		$include = $this->request->getParam('include', []);
		if (is_array($include) === false) {
			return [];
		}

		return array_values(array_unique(array_filter($include, 'is_string')));
	}//end copyInclude()

	/**
	 * The refusal of a copy request that asks for what a copy does not do.
	 *
	 * @return JSONResponse|null 422 for an unknown link kind or an upsert key; null when the request may proceed.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CopyObject is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function copyRequestRefusal(): ?JSONResponse {
		$include = $this->request->getParam('include', []);
		if (is_array($include) === false) {
			return new JSONResponse(data: ['error' => 'include must be a list of relationRows, incoming or files.'], statusCode: 422);
		}

		$unknown = \OCA\OpenRegister\Service\Object\CopyObject::unknownKinds(include: $include);
		if ($unknown !== []) {
			return new JSONResponse(data: ['error' => 'Unknown link kind: '.implode(', ', $unknown).'.'], statusCode: 422);
		}

		if (trim((string) $this->request->getParam('_upsertOn', '')) !== '') {
			return new JSONResponse(data: ['error' => 'A copy always creates a new object; it cannot upsert.'], statusCode: 422);
		}

		return null;
	}//end copyRequestRefusal()

	/**
	 * Move an object to the register and schema the request names.
	 *
	 * @param ObjectEntity $object The object.
	 * @param array        $source The register and schema it is in.
	 *
	 * @return JSONResponse The move's outcome, or the refusal.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function moveToRequestedTarget(ObjectEntity $object, array $source): JSONResponse {
		$target = $this->requestedMoveTarget();
		if ($target === null) {
			return new JSONResponse(data: ['error' => 'Name the register and the schema this object is moving to.'], statusCode: 422);
		}

		$ends = $this->moveEnds(source: $source, target: $target);
		if ($ends === null) {
			return new JSONResponse(data: ['error' => 'No such register or schema'], statusCode: 404);
		}

		if ($this->mayMove(object: $object, schemas: [$ends['from']['schema'], $ends['to']['schema']]) === false) {
			return new JSONResponse(data: ['error' => 'You may not move this object there.'], statusCode: 403);
		}

		return $this->performMove(object: $object, ends: $ends);
	}//end moveToRequestedTarget()

	/**
	 * The register and schema the request moves the object to, or null when either is blank.
	 *
	 * @return array{0: string, 1: string}|null The target register and schema references.
	 */
	private function requestedMoveTarget(): ?array {
		$targetRegister = trim((string)$this->request->getParam('targetRegister', ''));
		$targetSchema = trim((string)$this->request->getParam('targetSchema', ''));
		if ($targetRegister === '' || $targetSchema === '') {
			return null;
		}

		return [$targetRegister, $targetSchema];
	}//end requestedMoveTarget()

	/**
	 * Move the object between the resolved ends, as the signed-in user.
	 *
	 * @param ObjectEntity $object The object.
	 * @param array        $ends   The `from` and `to` register and schema entities.
	 *
	 * @return JSONResponse The move's outcome.
	 */
	private function performMove(ObjectEntity $object, array $ends): JSONResponse {
		$outcome = $this->container->get(\OCA\OpenRegister\Service\Object\MoveObjectInterface::class)->perform(
			move: new ObjectMove(
				object: $object,
				source: new MoveAddress(register: $ends['from']['register'], schema: $ends['from']['schema']),
				target: new MoveAddress(register: $ends['to']['register'], schema: $ends['to']['schema']),
				actor: $this->userSession->getUser()->getUID()
			)
		);

		return self::moveResponse(outcome: $outcome);
	}//end performMove()

	/**
	 * The registers and schemas a move goes from and to.
	 *
	 * @param array $source The source register and schema references.
	 * @param array $target The target register and schema references.
	 *
	 * @return array|null `from` and `to`, or null when one of them does not exist.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function moveEnds(array $source, array $target): array|null {
		$registers = $this->services->store->registerMapper;
		try {
			$fromRegister = $registers->find($source[0]);
			$toRegister = $registers->find($target[0]);
			return [
				'from' => ['register' => $fromRegister, 'schema' => $this->schemaInRegister(schemaRef: $source[1], register: $fromRegister)],
				'to' => ['register' => $toRegister, 'schema' => $this->schemaInRegister(schemaRef: $target[1], register: $toRegister)],
			];
		} catch (\Throwable $e) {
			return null;
		}
	}//end moveEnds()

	/**
	 * A schema reference resolved inside the register the caller named.
	 *
	 * A slug is looked up among the register's own schemas first: the global
	 * `find()` matches `LOWER(slug)` across every register and returns whichever
	 * row its tie-break orders first, so a generic slug such as `agent` landed in
	 * another app's register. A numeric id or a uuid is no slug and goes straight
	 * to `find()`, as does a slug the register does not carry (the pattern of
	 * `ObjectService::setSchema()`, class (b) of register-scoped-schema-slug-resolution).
	 *
	 * @param string|int    $schemaRef The schema's id, uuid or slug.
	 * @param Register|null $register  The register the caller named, when known.
	 *
	 * @return Schema The schema.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the schema does not exist.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function schemaInRegister(string|int $schemaRef, ?Register $register): Schema {
		$schemas = $this->services->store->schemaMapper;
		if ($register !== null && $this->isSchemaSlug(schemaRef: $schemaRef) === true) {
			$scoped = $schemas->findBySlugInIds(slug: $schemaRef, schemaIds: $register->getSchemas());
			if ($scoped !== null) {
				return $scoped;
			}
		}

		return $schemas->find($schemaRef);
	}//end schemaInRegister()

	/**
	 * Whether a schema reference is a slug (a non-numeric string) rather than an id.
	 *
	 * @param string|int $schemaRef The schema's id, uuid or slug.
	 *
	 * @return bool True for a slug or uuid.
	 *
	 * @psalm-assert-if-true string $schemaRef
	 */
	private function isSchemaSlug(string|int $schemaRef): bool {
		return is_string($schemaRef) === true && is_numeric($schemaRef) === false;
	}//end isSchemaSlug()

	/**
	 * The register a reference names, or null when it cannot be read.
	 *
	 * @param string|int $registerRef The register's id, uuid or slug.
	 *
	 * @return Register|null The register.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function registerOrNull(string|int $registerRef): ?Register {
		try {
			return $this->services->store->registerMapper->find($registerRef);
		} catch (\Throwable $e) {
			return null;
		}
	}//end registerOrNull()

	/**
	 * The answer to a move that ran.
	 *
	 * @param array $outcome The move's outcome.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private static function moveResponse(array $outcome): JSONResponse {
		if ($outcome['moved'] === false) {
			// 422, not 400: the request is well formed and the object does not
			// fit where it was asked to go, which is the caller's to act on.
			return new JSONResponse(data: $outcome, statusCode: 422);
		}

		return new JSONResponse(data: $outcome);
	}//end moveResponse()

	/**
	 * Whether the caller may take this object out of its schema and create it in the target.
	 *
	 * The rights a migration asks for: update on the object, create on the target schema.
	 *
	 * @param ObjectEntity                $object  The object.
	 * @param array{0: Schema, 1: Schema} $schemas The source and the target schema.
	 *
	 * @return bool True when both rights are held.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
	 */
	private function mayMove(ObjectEntity $object, array $schemas): bool {
		$permissions = $this->container->get(\OCA\OpenRegister\Service\Object\PermissionHandlerInterface::class);

		return $permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schemas[0], action: 'update'))
				->askedBy(userId: null, objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		)
			&& $permissions->hasPermission(ask: new PermissionAsk(schema: $schemas[1], action: 'create'));
	}//end mayMove()

	/**
	 * Note, and discard, a cause a request tried to name for itself.
	 *
	 * 🔴 A CLIENT THAT CAN CLAIM ITS WRITE WAS A MIGRATION CAN HIDE A WRITE. An
	 * administrator filtering out the noise of a bulk load would filter out
	 * exactly the entry somebody wanted buried. So a `cause` in a request is
	 * never stored, and the ATTEMPT is recorded, because a caller trying to
	 * label its own writes is itself worth knowing about.
	 *
	 * Called from the write doors. It changes nothing about the request: the
	 * key is already stripped from the payload by the `_`-prefix filter or
	 * ignored by validation, so this only notices.
	 *
	 * @param ObjectEntity $object The object this write is for; only its audit rows carry the mark.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-every-audit-entry-names-the-cause-of-the-write-req-rcn-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause is a request-wide frame stack every writer shares by design; an injected instance
	 * would split it.
	 */
	private function noteClientSuppliedCause(ObjectEntity $object): void {
		if ($this->requestNamesItsCause() === true) {
			(new WriteCause())->noteClientAttempt(objectUuid: (string)$object->getUuid());
		}
	}//end noteClientSuppliedCause()

	/**
	 * The body of a create, marked when the request tried to name its own cause.
	 *
	 * The create door cannot note the attempt itself: the object has no uuid
	 * yet, and the objects nested in it are saved and audited first. The mark
	 * rides on this object's own `@self`, and the save takes it off and notes
	 * it for the uuid it wrote. See {@see WriteCause::CLIENT_ATTEMPT_KEY}.
	 *
	 * @param array<string, mixed> $object The filtered request body.
	 *
	 * @return array<string, mixed> The body to save.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-every-audit-entry-names-the-cause-of-the-write-req-rcn-001
	 */
	private function withClientCauseAttempt(array $object): array {
		if ($this->requestNamesItsCause() === false) {
			return $object;
		}

		$self = ($object['@self'] ?? []);
		if (is_array($self) === false) {
			$self = [];
		}

		$object['@self'] = array_merge($self, [\OCA\OpenRegister\Service\WriteCause::CLIENT_ATTEMPT_KEY => true]);

		return $object;
	}//end withClientCauseAttempt()

	/**
	 * Whether this request tried to name its own cause. Logs the attempt.
	 *
	 * @return boolean True when a cause key is in the request.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-every-audit-entry-names-the-cause-of-the-write-req-rcn-001
	 */
	private function requestNamesItsCause(): bool {
		foreach (['cause', '_cause', 'causeRun', '_causeRun'] as $key) {
			if ($this->request->getParam($key) !== null) {
				$this->logger->warning(
					message: '[ObjectsController] a request supplied its own audit cause; it was ignored',
					context: ['file' => __FILE__, 'line' => __LINE__, 'key' => $key]
				);

				return true;
			}
		}

		return false;
	}//end requestNamesItsCause()

	/**
	 * Say that the caller still has this object open.
	 *
	 * 🔴 A HEARTBEAT, NOT A CONNECTION (D-1). notify_push tells the server
	 * nothing about who is looking at what, so the client says so every 30
	 * seconds and the server stops believing it after 90. Missing two beats
	 * reads as gone, which survives a lost socket where connection tracking
	 * does not.
	 *
	 * Reads the object first, so presence is under the object's own RBAC: a
	 * caller who cannot read it cannot appear on it, and cannot learn from the
	 * answer that it exists.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema The schema slug or identifier.
	 * @param string $id The object.
	 *
	 * @return JSONResponse Who else is present.
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-suppress PossiblyUnusedMethod
	 *
	 * @spec openspec/specs/realtime-updates/spec.md#requirement-an-object-knows-who-has-it-open
	 */
	#[NoAdminRequired]
	public function presenceBeat(string $register, string $schema, string $id): JSONResponse {
		$caller = $this->presenceCaller();
		if ($caller === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: 401);
		}

		return $this->recordBeat(ref: new ObjectRef(register: $register, schema: $schema, id: $id), caller: $caller);
	}//end presenceBeat()

	/**
	 * Record a signed-in caller's beat on an object they can read, and answer who else is present.
	 *
	 * @param ObjectRef $ref    The object, as the caller addressed it.
	 * @param string    $caller The caller's user id.
	 *
	 * @return JSONResponse Who else is present and the beat interval, or the refusal to read the object.
	 */
	private function recordBeat(ObjectRef $ref, string $caller): JSONResponse {
		$object = $this->presenceObjectOrRefusal(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		$service = $this->container->get(ObjectPresenceInterface::class);
		$arrived = $service->beat(userId: $caller, objectUuid: $ref->id);
		$present = $service->present(objectUuid: $ref->id, exceptUser: $caller);
		if ($arrived === true) {
			$this->pushArrival(object: $object, objectUuid: $ref->id);
		}

		return new JSONResponse(data: ['present' => $present, 'beatSeconds' => ObjectPresenceInterface::BEAT_SECONDS]);
	}//end recordBeat()

	/**
	 * Push who is present on an object after someone arrived on it.
	 *
	 * ONLY on an arrival. A renewal that changed nothing is silent, which is
	 * the whole of D-2 and the reason `beat()` reports which it was rather
	 * than leaving the caller to work it out.
	 *
	 * @param ObjectEntity $object     The object arrived on.
	 * @param string       $objectUuid The object's identifier as the caller gave it.
	 *
	 * @return void
	 */
	private function pushArrival(ObjectEntity $object, string $objectUuid): void {
		$present = $this->container->get(ObjectPresenceInterface::class)->present(objectUuid: $objectUuid);
		$this->container->get(\OCA\OpenRegister\Kernel\Contracts\Core\PresencePushInterface::class)
			->pushPresence(object: $object, present: $present);
	}//end pushArrival()

	/**
	 * Say that the caller has closed this object.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema The schema slug or identifier.
	 * @param string $id The object.
	 *
	 * @return JSONResponse Who is left.
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-suppress PossiblyUnusedMethod
	 *
	 * @spec openspec/specs/realtime-updates/spec.md#requirement-an-object-knows-who-has-it-open
	 */
	#[NoAdminRequired]
	public function presenceDepart(string $register, string $schema, string $id): JSONResponse {
		$caller = $this->presenceCaller();
		if ($caller === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: 401);
		}

		$left = $this->container->get(ObjectPresenceInterface::class)->depart(userId: $caller, objectUuid: $id);

		$object = $this->departedObject(ref: new ObjectRef(register: $register, schema: $schema, id: $id));

		// Who else has an object open is only told to a caller who may read it.
		if ($object === null) {
			return new JSONResponse(data: ['present' => []]);
		}

		// A departure by somebody who was not there pushes nothing: there is no
		// change to tell anybody about, and a page unmounting twice is ordinary.
		if ($left === true) {
			$this->pushPresenceOf(object: $object, objectUuid: $id);
		}

		return new JSONResponse(data: ['present' => $this->presentOthers(objectUuid: $id, caller: $caller)]);
	}//end presenceDepart()

	/**
	 * Who else has the object open, leaving out the caller.
	 *
	 * @param string $objectUuid The identifier presence is keyed by.
	 * @param string $caller     The signed-in user.
	 *
	 * @return array The other users present.
	 */
	private function presentOthers(string $objectUuid, string $caller): array {
		return $this->container->get(ObjectPresenceInterface::class)->present(objectUuid: $objectUuid, exceptUser: $caller);
	}//end presentOthers()

	/**
	 * The object a departure was from, or null when it cannot be read or the identifier is ambiguous.
	 *
	 * The departure is already done and keyed by the identifier as sent, so an ambiguous
	 * identifier only means there is no object to push to: the answer stays 200.
	 *
	 * @param ObjectRef $ref The register, schema and id from the route.
	 *
	 * @return ObjectEntity|null The object.
	 */
	private function departedObject(ObjectRef $ref): ?ObjectEntity {
		try {
			return $this->presenceObject(ref: $ref);
		} catch (MultipleObjectsReturnedException $e) {
			return null;
		}
	}//end departedObject()

	/**
	 * Push who now has the object open to everybody watching it.
	 *
	 * @param ObjectEntity $object     The object.
	 * @param string       $objectUuid The identifier presence is keyed by.
	 *
	 * @return void
	 */
	private function pushPresenceOf(ObjectEntity $object, string $objectUuid): void {
		$present = $this->container->get(ObjectPresenceInterface::class)->present(objectUuid: $objectUuid);
		$this->container->get(\OCA\OpenRegister\Kernel\Contracts\Core\PresencePushInterface::class)->pushPresence(object: $object, present: $present);
	}//end pushPresenceOf()

	/**
	 * Say that the caller has closed this object, from a closing tab.
	 *
	 * A closing tab can only send a beacon, and a beacon is always a POST, so
	 * it cannot reach the DELETE route above. The client marks the request with
	 * `_method=DELETE` and this route honours exactly that and nothing else:
	 * a POST without the marker is refused, so a stray POST never makes a
	 * reader vanish from everybody else's screen. CSRF stays on; the client
	 * sends the request token in the beacon's form body.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema The schema slug or identifier.
	 * @param string $id The object.
	 *
	 * @return JSONResponse Who is left, or 400 without the DELETE marker.
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-suppress PossiblyUnusedMethod
	 *
	 * @spec openspec/specs/realtime-updates/spec.md#requirement-a-closing-tab-can-say-it-left
	 *
	 * @no-admin-idor-exempt Guarded in presenceDepart(), which this route only forwards to after the _method=DELETE check:
	 *   it removes only the caller's own presence entry and names who else is present only when the caller can read
	 *   the object (presenceObject, read RBAC).
	 */
	#[NoAdminRequired]
	public function presenceDepartByBeacon(string $register, string $schema, string $id): JSONResponse {
		$override = $this->request->getParam('_method');
		if (is_string($override) === false || strtoupper($override) !== 'DELETE') {
			return new JSONResponse(data: ['error' => 'POST on presence only departs, with _method=DELETE'], statusCode: 400);
		}

		return $this->presenceDepart(register: $register, schema: $schema, id: $id);
	}//end presenceDepartByBeacon()

	/**
	 * Who has this object open.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema The schema slug or identifier.
	 * @param string $id The object.
	 *
	 * @return JSONResponse The present readers.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @psalm-suppress PossiblyUnusedMethod
	 *
	 * @spec openspec/specs/realtime-updates/spec.md#requirement-an-object-knows-who-has-it-open
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function presenceList(string $register, string $schema, string $id): JSONResponse {
		$caller = $this->presenceCaller();
		if ($caller === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: 401);
		}

		$object = $this->presenceObjectOrRefusal(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
		if ($object instanceof JSONResponse) {
			return $object;
		}

		$present = $this->container->get(ObjectPresenceInterface::class)->present(objectUuid: $id, exceptUser: $caller);
		return new JSONResponse(data: ['present' => $present]);
	}//end presenceList()

	/**
	 * The signed-in caller's uid, or null.
	 *
	 * @return string|null The uid.
	 */
	private function presenceCaller(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end presenceCaller()

	/**
	 * Read the object under the caller's own RBAC, or null.
	 *
	 * 🔴 THIS IS THE AUTHORISATION, AND IT IS A REAL READ. Presence is served to
	 * whoever may read the object (D-3), so the check is performing that read
	 * rather than asking a second question that could answer differently. A
	 * caller who cannot read the object gets 404 and learns nothing, including
	 * whether it exists.
	 *
	 * @param ObjectRef $ref The register, schema and object.
	 *
	 * @return ObjectEntity|null The object, or null when it cannot be read.
	 *
	 * @throws MultipleObjectsReturnedException When the identifier matches more than one object.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-only-a-person-opening-an-object-counts-as-recently-opened
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause is a request-wide frame stack every writer shares by design; an injected instance
	 * would split it.
	 */
	private function presenceObject(ObjectRef $ref): ?ObjectEntity {
		try {
			$this->objectService->setRegister(register: $ref->register);
			$this->objectService->setSchema(schema: $ref->schema);
			$found = (new WriteCause())->asLookup(fn () => $this->objectService->find($ref->id));
		} catch (MultipleObjectsReturnedException $e) {
			// Not "cannot be read": the caller can act on it, by asking with the uuid.
			throw $e;
		} catch (\Throwable $e) {
			return null;
		}

		if ($found instanceof ObjectEntity) {
			return $found;
		}

		return null;
	}//end presenceObject()

	/**
	 * The object on a route as {@see presenceObject()} reads it, or the answer when it cannot be read.
	 *
	 * @param ObjectRef $ref The register, schema and object.
	 *
	 * @return ObjectEntity|JSONResponse The object, or 409 for an ambiguous id and 404 when it cannot be read.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-only-a-person-opening-an-object-counts-as-recently-opened
	 */
	private function presenceObjectOrRefusal(ObjectRef $ref): ObjectEntity|JSONResponse {
		try {
			$object = $this->presenceObject(ref: $ref);
		} catch (MultipleObjectsReturnedException $e) {
			return $this->ambiguousIdentifierResponse(id: $ref->id);
		}

		return $object ?? new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
	}//end presenceObjectOrRefusal()

	/**
	 * Merge two objects
	 *
	 * This method merges object A into object B within the same register and schema.
	 * It handles merging of properties, files, and relations based on user preferences.
	 *
	 * @param string $id The ID of object A (source object to merge from)
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with merge result or error
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function merge(string $id, string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		// Set the schema and register to the object service.
		$objectService->setRegister($register);
		$objectService->setSchema($schema);

		// Merging large objects with many references can take a long time.
		set_time_limit(0);

		try {
			return $this->checkedMerge(
				source: new ObjectRef(register: $register, schema: $schema, id: $id),
				objectService: $objectService
			);
		} catch (\Exception $exception) {
			return self::mergeFailure(exception: $exception);
		}
	}//end merge()

	/**
	 * The response for a merge that threw: 404 for a missing object, 400 for a bad request, else 500.
	 *
	 * @param \Exception $exception What the merge threw.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function mergeFailure(\Exception $exception): JSONResponse {
		if ($exception instanceof DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		if ($exception instanceof \InvalidArgumentException) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 400);
		}

		return new JSONResponse(data: ['error' => 'Internal server error'], statusCode: 500);
	}//end mergeFailure()

	/**
	 * Run the merge once the request is valid and the caller may touch both objects.
	 *
	 * @param ObjectRef                 $source        The object to merge from.
	 * @param ObjectOperationsInterface $objectService The object service, set to the source's register and schema.
	 *
	 * @return JSONResponse The merge result, or a 400/403/404 refusal.
	 */
	private function checkedMerge(ObjectRef $source, ObjectOperationsInterface $objectService): JSONResponse {
		// Get merge data from request body.
		$requestParams = $this->request->getParams();

		// Validate required parameters.
		$refusal = self::mergeRefusal(params: $requestParams);
		if ($refusal !== null) {
			return new JSONResponse(data: ['error' => $refusal], statusCode: 400);
		}

		// The merge reads and writes both objects without RBAC, so the
		// caller's own rights on them are checked before it runs.
		$denied = $this->mergeAccessRefusal(source: $source, targetId: (string)$requestParams['target']);
		if ($denied !== null) {
			return $denied;
		}

		// Perform the merge operation with the new payload structure.
		$mergeResult = $objectService->mergeObjects(sourceObjectId: $source->id, mergeData: $requestParams);
		return new JSONResponse(data: $mergeResult);
	}//end checkedMerge()

	/**
	 * Why the caller may not merge these two objects, or null when they may.
	 *
	 * Both objects must be readable to the caller (otherwise they do not exist
	 * for them: 404), the target must be theirs to update and the source theirs
	 * to delete, because a merge overwrites the one and removes the other.
	 *
	 * @param ObjectRef $source   The register, schema and object merged away.
	 * @param string    $targetId The object merged into, in the same register and schema.
	 *
	 * @return JSONResponse|null The refusal, or null when the merge may run.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function mergeAccessRefusal(ObjectRef $source, string $targetId): ?JSONResponse {
		$sourceObject = $this->presenceObject(ref: $source);
		$target = $this->presenceObject(ref: new ObjectRef(register: $source->register, schema: $source->schema, id: $targetId));
		if (in_array(null, [$sourceObject, $target], true) === true) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		$schemaEntity = $this->schemaInRegister(schemaRef: $source->schema, register: $this->registerOrNull(registerRef: $source->register));
		$mayUpdateTarget = $this->mayActOn(object: $target, ask: new PermissionAsk(schema: $schemaEntity, action: 'update'));
		$mayDeleteSource = $this->mayActOn(object: $sourceObject, ask: new PermissionAsk(schema: $schemaEntity, action: 'delete'));
		if (in_array(false, [$mayUpdateTarget, $mayDeleteSource], true) === true) {
			return new JSONResponse(data: ['error' => 'You may not merge these objects.'], statusCode: 403);
		}

		return null;
	}//end mergeAccessRefusal()

	/**
	 * Whether the signed-in user may take the asked action on the object, as its owner sees it.
	 *
	 * @param ObjectEntity  $object The object acted on.
	 * @param PermissionAsk $ask    The schema and action asked about.
	 *
	 * @return bool True when the permission handler allows it.
	 */
	private function mayActOn(ObjectEntity $object, PermissionAsk $ask): bool {
		$permissions = $this->container->get(\OCA\OpenRegister\Service\Object\PermissionHandlerInterface::class);
		return $permissions->hasPermission(
			ask: $ask->askedBy(userId: null, objectOwner: $object->getOwner())->about(object: $object, register: null)
		);
	}//end mayActOn()


	/**
	 * What a merge request is missing.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return string|null The refusal, or null when the request is complete.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function mergeRefusal(array $params): string|null {
		if (isset($params['target']) === false) {
			return 'Target object ID is required';
		}

		if (empty($params['object']) === true) {
			return 'Object data is required';
		}

		return null;
	}//end mergeRefusal()

	/**
	 * Migrate objects between registers and/or schemas
	 *
	 * This method migrates multiple objects from one register/schema combination
	 * to another register/schema combination with property mapping.
	 *
	 * @param ObjectOperationsInterface $objectService The object service
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with migration result or error
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function migrate(ObjectOperationsInterface $objectService): JSONResponse {
		try {
			return $this->runMigration(params: $this->request->getParams(), objectService: $objectService);
		} catch (NotAuthorizedException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 403);
		} catch (DoesNotExistException $exception) {
			return new JSONResponse(data: ['error' => 'Register or schema not found'], statusCode: 404);
		} catch (\InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 400);
		} catch (\Exception $exception) {
			return new JSONResponse(data: ['error' => 'Internal server error'], statusCode: 500);
		}//end try
	}//end migrate()

	/**
	 * Run the migration a request asks for, when it is complete.
	 *
	 * @param array                     $params        The request parameters.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The result, or the refusal.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function runMigration(array $params, ObjectOperationsInterface $objectService): JSONResponse {
		$refusal = self::migrationRefusal(params: $params);
		if ($refusal !== null) {
			return new JSONResponse(data: ['error' => $refusal], statusCode: 400);
		}

		$migrationResult = $objectService->migrate(
			migration: new ObjectMigration(
				source: new RegisterSchemaRef(register: $params['sourceRegister'], schema: $params['sourceSchema']),
				target: new RegisterSchemaRef(register: $params['targetRegister'], schema: $params['targetSchema']),
				objectIds: $params['objects'],
				mapping: $params['mapping']
			)
		);

		return new JSONResponse(data: $migrationResult);
	}//end runMigration()

	/**
	 * What a migration request is missing.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return string|null The refusal, or null when the request is complete.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private static function migrationRefusal(array $params): string|null {
		if (isset($params['sourceRegister'], $params['sourceSchema']) === false) {
			return 'Source register and schema are required';
		}

		if (isset($params['targetRegister'], $params['targetSchema']) === false) {
			return 'Target register and schema are required';
		}

		if (empty($params['objects']) === true) {
			return 'At least one object ID is required';
		}

		if (empty($params['mapping']) === true) {
			return 'Property mapping is required';
		}

		return null;
	}//end migrationRefusal()

	/**
	 * Start batch vectorization of objects
	 *
	 * @return JSONResponse JSON response with batch vectorization results
	 *
	 * @auth admin-only batch vectorization is an instance-wide maintenance job, so only an administrator starts it
	 *
	 * @psalm-suppress NoValue
	 *
	 * @psalm-return JSONResponse<200|500, array{success: bool, error?: string, data?: mixed}, array{}>
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function vectorizeBatch(): JSONResponse {
		try {
			$result = $this->vectorizedBatch(data: $this->request->getParams());
			return new JSONResponse(data: ['success' => true, 'data' => $result]);
		} catch (\Throwable $e) {
			return $this->vectorizationFailureResponse(failure: $e);
		}
	}//end vectorizeBatch()

	/**
	 * Vectorize one batch of objects as the request asks: its views, batch size (25) and offset (0).
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return mixed The vectorizer's result.
	 */
	private function vectorizedBatch(array $data): mixed {
		$views = $this->vectorizationViews(views: $data['views'] ?? null);
		$page  = ['batchSize' => (int)($data['batchSize'] ?? 25), 'offset' => (int)($data['offset'] ?? 0)];

		return $this->container->get(ObjectVectorizerInterface::class)->vectorizeObjects(views: $views, page: $page);
	}//end vectorizedBatch()

	/**
	 * Get object vectorization statistics
	 *
	 * @return JSONResponse Vectorization statistics
	 *
	 * @auth admin-only vectorization statistics count objects across every register, so only an administrator reads them
	 *
	 * @NoCSRFRequired
	 *
	 * @psalm-suppress NoValue
	 *
	 * @psalm-return JSONResponse<200|500, array{success: bool, error?: string, stats?: mixed}, array{}>
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function getObjectVectorizationStats(): JSONResponse {
		try {
			$views = $this->vectorizationViews(views: $this->request->getParam(key: 'views'));
			$total = $this->container->get(ObjectVectorizerInterface::class)->countObjects(views: $views);

			return new JSONResponse(
				data: ['success' => true, 'stats' => ['total_objects' => $total, 'views' => $views]]
			);
		} catch (\Throwable $e) {
			return $this->vectorizationFailureResponse(failure: $e);
		}
	}//end getObjectVectorizationStats()

	/**
	 * The view ids a vectorization request names: a list, a JSON-encoded list or a
	 * comma-separated string; null (every object) when it names none.
	 *
	 * @param mixed $views The views parameter as the request carries it
	 *
	 * @return array|null The view ids, null for every object
	 */
	private function vectorizationViews(mixed $views): ?array {
		if (is_string($views) === true) {
			$views = $this->viewsOfString(views: $views);
		}

		if (is_array($views) === false) {
			return null;
		}

		$views = array_values(array_filter($views, $this->isNamedView(...)));
		if ($views === []) {
			return null;
		}

		return $views;
	}//end vectorizationViews()

	/**
	 * Whether a view entry names a view (neither empty nor null).
	 *
	 * @param mixed $view The entry.
	 *
	 * @return bool True when it names a view.
	 */
	private function isNamedView(mixed $view): bool {
		return $view !== '' && $view !== null;
	}//end isNamedView()

	/**
	 * The view ids a string names: a JSON-encoded list, else a comma-separated list.
	 *
	 * @param string $views The views parameter.
	 *
	 * @return array The view ids, untrimmed of empties.
	 */
	private function viewsOfString(string $views): array {
		$decoded = json_decode($views, true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return array_map('trim', explode(',', $views));
	}//end viewsOfString()

	/**
	 * Validate all objects for a register/schema combination
	 *
	 * This endpoint validates all objects in a specific schema, ensuring they conform
	 * to the schema definition and updating metadata like name, description, etc.
	 * It rewrites objects of every organisation in the table, so it is for
	 * instance administrators only.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with validation results, or 403 for a caller who is no administrator
	 *
	 * @psalm-return JSONResponse
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function validate(): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return self::refusedValidation(error: 'Validating every object of a schema is for administrators.', status: Http::STATUS_FORBIDDEN);
		}

		try {
			$window = new ValidationWindow(request: $this->request);
			if ($window->isComplete() === false) {
				return self::refusedValidation(error: 'Register and schema parameters are required', status: 400);
			}

			return $this->validationResponse(window: $window, result: $this->validatedChunk(window: $window));
		} catch (\Exception $e) {
			return $this->validationFailureResponse(failure: $e);
		}
	}//end validate()

	/**
	 * The refusal of a bulk validation, in the `{success: false, error}` shape its client reads.
	 *
	 * @param string $error  Why it was refused.
	 * @param int    $status The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private static function refusedValidation(string $error, int $status): JSONResponse {
		return new JSONResponse(data: ['success' => false, 'error' => $error], statusCode: $status);
	}//end refusedValidation()

	/**
	 * Validate and save one chunk of a schema's objects, logging start and end.
	 *
	 * @param ValidationWindow $window The register, schema and chunk.
	 *
	 * @return array The validation result.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function validatedChunk(ValidationWindow $window): array {
		$scope = ['file' => __FILE__, 'line' => __LINE__, 'register' => $window->register, 'schema' => $window->schema];
		$start = '[ObjectsController] Starting bulk validation for schema';
		$this->logger->info(message: $start, context: $scope + ['limit' => $window->limit, 'offset' => $window->offset]);

		// Validate and save objects in the schema to update metadata.
		$result = $this->objectService->validateAndSaveTable(
			table: new RegisterSchemaRef(register: (int)$window->register, schema: (int)$window->schema),
			query: new ListQuery(limit: ($window->limit ?? ListQuery::UNBOUNDED), offset: $window->offset)
		);

		$done = '[ObjectsController] Bulk validation and save completed';
		$this->logger->info(message: $done, context: $scope + $this->validationCounts(result: $result));

		return $result;
	}//end validatedChunk()

	/**
	 * The processed, updated and failed counts of a validation result.
	 *
	 * @param array $result The validation result.
	 *
	 * @return array{processed: mixed, updated: mixed, failed: mixed} The counts.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function validationCounts(array $result): array {
		return [
			'processed' => ($result['processed'] ?? 0),
			'updated' => ($result['updated'] ?? 0),
			'failed' => ($result['failed'] ?? 0),
		];
	}//end validationCounts()

	/**
	 * The answer to a completed bulk validation.
	 *
	 * @param ValidationWindow $window The register, schema and chunk.
	 * @param array            $result The validation result.
	 *
	 * @return JSONResponse The statistics, pagination and errors.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function validationResponse(ValidationWindow $window, array $result): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Validation completed successfully',
				'statistics' => ($this->validationCounts(result: $result) + ['total' => ($result['total'] ?? null)]),
				'pagination' => ['limit' => $window->limit, 'offset' => $window->offset],
				'errors' => ($result['errors'] ?? []),
			]
		);
	}//end validationResponse()

	/**
	 * Log a failed bulk validation and answer it.
	 *
	 * @param \Exception $failure The failure.
	 *
	 * @return JSONResponse The 500 answer.
	 *
	 * @throws DbalObjectSourceException|DbalWriteException For ObjectSourceErrorMiddleware to answer.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function validationFailureResponse(\Exception $failure): JSONResponse {
		$this->rethrowExternalSourceFailure(failure: $failure);
		$this->logger->error(
			message: '[ObjectsController] Bulk validation failed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $failure->getMessage(), 'trace' => $failure->getTraceAsString()]
		);

		return new JSONResponse(
			data: ['success' => false, 'error' => 'Internal server error', 'message' => 'Validation failed'],
			statusCode: 500
		);
	}//end validationFailureResponse()

	/**
	 * Log a failed vectorization route and answer it without the failure's text.
	 *
	 * @param \Throwable $failure The failure.
	 *
	 * @return JSONResponse The 500 answer.
	 *
	 * @throws DbalObjectSourceException|DbalWriteException For ObjectSourceErrorMiddleware to answer.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function vectorizationFailureResponse(\Throwable $failure): JSONResponse {
		$this->rethrowExternalSourceFailure(failure: $failure);
		$this->logger->error(
			message: '[ObjectsController] Vectorization route failed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $failure->getMessage()]
		);

		return new JSONResponse(data: ['success' => false, 'error' => 'Internal server error'], statusCode: 500);
	}//end vectorizationFailureResponse()

	/**
	 * Let an external source's failure leave the route: ObjectSourceErrorMiddleware answers it with its own status.
	 *
	 * @param \Throwable $failure The failure a route caught.
	 *
	 * @return void
	 *
	 * @throws DbalObjectSourceException|DbalWriteException When the failure is one of these.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function rethrowExternalSourceFailure(\Throwable $failure): void {
		if ($failure instanceof DbalObjectSourceException || $failure instanceof DbalWriteException) {
			throw $failure;
		}
	}//end rethrowExternalSourceFailure()

	/**
	 * Collect UUID-to-name mappings for all related objects in a response.
	 *
	 * This method extracts all UUIDs from the response data (relations, extended objects)
	 * and resolves them to human-readable names using the CacheHandler.
	 *
	 * @param array $renderedData The rendered object data.
	 * @param \OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface|null $cacheHandler The cache handler for name resolution.
	 *
	 * @return array<string, string> Map of UUID to name.
	 */
	private function collectNamesForResponse(
		array $renderedData,
		?\OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface $cacheHandler,
	): array {
		if ($cacheHandler === null) {
			return [];
		}

		$uuids = array_unique((new RenderedObjectUuids())->inRendered(rendered: $renderedData));
		if ($uuids === []) {
			return [];
		}

		return $cacheHandler->getMultipleObjectNames($uuids);
	}//end collectNamesForResponse()

	/**
	 * Build the structured HTTP 403 response for a folder-access denial.
	 *
	 * Per the `self-folder-access-control` capability spec, every save
	 * endpoint that propagates `FolderAccessDeniedException` MUST return
	 * status 403 with body `{ "error": "folder_access_denied" }`.
	 *
	 * The body does NOT echo the attempted folder ID. Doing so would add
	 * an enumeration oracle: a caller probing `@self.folder` with sequential
	 * integers could distinguish "folder exists but I can't read it" (403)
	 * from "folder does not exist" (auto-create / no-op) just by observing
	 * the response shape. Returning a uniform 403 with no folder context
	 * forces the attacker to rely on the status code alone — which is already
	 * a documented privacy property of the spec — and removes the body-level
	 * confirmation. The caller already knows which folder ID they sent.
	 *
	 * The exception's `getAttemptedFolderId()` still carries the ID for
	 * server-side logging and the audit trail.
	 *
	 * Centralised here so the three save endpoints (create / update / postPatch)
	 * stay in sync without copy-pasting the response shape.
	 *
	 * @param FolderAccessDeniedException $exception The denial exception carrying the attempted folder ID.
	 *
	 * @return JSONResponse HTTP 403 with the structured body.
	 */
	private function folderAccessDeniedResponse(FolderAccessDeniedException $exception): JSONResponse {
		// Side-effect: ensure the attempted ID is recorded server-side
		// (visible in the audit trail via logFolderAccessDenied + the
		// exception message) even though we do NOT echo it back to the
		// caller. `$exception` is referenced only to make the audit
		// intent clear; the structured body is intentionally minimal.
		$this->logger->info(
			'[ObjectsController] Folder access denied — returning 403',
			[
				'attemptedFolderId' => $exception->getAttemptedFolderId(),
			]
		);

		return new JSONResponse(
			data: ['error' => 'folder_access_denied'],
			statusCode: FolderAccessDeniedException::HTTP_STATUS
		);
	}//end folderAccessDeniedResponse()

	/**
	 * The flow run this write is being made for, or null when a person is
	 * writing.
	 *
	 * A run-scoped lock refuses every caller but the holding run, so a guard
	 * that cannot name the caller's run refuses the run that took the lock.
	 * Resolved from the container rather than injected because the ambient
	 * stack is a shared service and this is the only thing here that needs it.
	 *
	 * A container that cannot serve it answers "a person", which is the
	 * FAIL-CLOSED direction: a run lock refuses a caller with no run uuid, so
	 * the worst outcome is a refusal, never a lock walked through.
	 *
	 * @return string|null The executing run's uuid, or null.
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-ownership-is-decided-by-one-predicate
	 */
	private function callerRunUuid(): ?string {
		try {
			$flowContext = $this->container->get(CurrentFlowRunInterface::class);
		} catch (\Throwable $unavailable) {
			return null;
		}

		if ($flowContext instanceof CurrentFlowRunInterface === false) {
			return null;
		}

		return $flowContext->currentRunUuid();
	}//end callerRunUuid()

	/**
	 * Restore the stored form of string-typed properties the read path decoded.
	 *
	 * ONE helper for both patch doors, and it holds no rule of its own: the
	 * rule lives in `SchemaTypeConverter::restoreStringTypedValues()`, beside
	 * the decode it undoes. All this does is find the schema's property
	 * declarations and say which keys the caller sent.
	 *
	 * Why it is needed at all: the magic-table read decodes a `type: string`
	 * value that looks like JSON, so `$existingObject->getObject()` hands back
	 * an ARRAY where the schema declares a string. Merging that array into the
	 * payload and saving it makes validation refuse a PATCH that never
	 * mentioned the property — the "only the provided fields change" promise in
	 * this method's own docblock, broken by a property nobody named.
	 *
	 * If the schema entity is not resolvable the data is returned unchanged,
	 * leaving today's loud validation refusal in place rather than guessing.
	 *
	 * @param array $mergedData The merged object data about to be saved.
	 * @param StringTypedPatch $patch The resolved schema and the keys the caller sent.
	 *
	 * @return array The data with untouched string-typed JSON values restored.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	private function restoreStringTypedValues(array $mergedData, StringTypedPatch $patch): array {
		if (($patch->schema instanceof Schema) === false) {
			return $mergedData;
		}

		$converter = $this->stringTypeConverter();
		if ($converter === null) {
			return $mergedData;
		}

		return $converter->restoreStringTypedValues(
			data: $mergedData,
			properties: array_diff_key($patch->schema->getProperties(), array_flip($patch->suppliedKeys))
		);
	}//end restoreStringTypedValues()

	/**
	 * The converter from the container, or null when it answers with anything else.
	 *
	 * A container may answer with something other than a converter, or with
	 * nothing at all. Having none keeps the pre-existing refusal; calling a
	 * method on null would turn a patch into a fatal.
	 *
	 * @return SchemaTypeConverterInterface|null The converter.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	private function stringTypeConverter(): ?SchemaTypeConverterInterface {
		try {
			$converter = $this->container->get(SchemaTypeConverterInterface::class);
		} catch (NotFoundExceptionInterface|ContainerExceptionInterface $unavailable) {
			return null;
		}

		if (($converter instanceof SchemaTypeConverterInterface) === false) {
			return null;
		}

		return $converter;
	}//end stringTypeConverter()

	/**
	 * Refuse a write to a locked object, or return null when it may proceed.
	 *
	 * ONE guard for all three write doors. PUT carried this inline and PATCH
	 * and POST-patch carried nothing, so the two doors to the same object gave
	 * two different answers: 423 naming the holder on PUT, and on PATCH
	 * whatever the payload happened to produce first — 400 from validation, or
	 * 500 when the payload was valid and the service-layer guard's untyped
	 * exception fell through to the generic handler. Neither said anything
	 * about a lock.
	 *
	 * The condition is not restated here: `isLockedBySomeoneElse()` is the
	 * single predicate (openregister#3454), run identity reaches it ambiently
	 * through `FlowRunContext::currentRunUuid()`, and the refusal itself is
	 * built by `LockedException::forObject()` so the words and the holder
	 * fields are the same wherever a lock refuses a write.
	 *
	 * Callers MUST invoke this immediately after the existence pre-read and
	 * BEFORE merging, validating or saving. A caller who is told their payload
	 * is malformed when the real answer is "someone else holds this" has been
	 * sent to fix the wrong thing.
	 *
	 * @param ObjectEntity $existingObject The object as stored, from the pre-read.
	 *
	 * @return JSONResponse|null The 423 refusal, or null when the caller may write.
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-a-lock-refuses-a-write-and-names-its-holder
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) LockedException is built through its named constructor.
	 */
	private function lockRefusalResponse(ObjectEntity $existingObject): ?JSONResponse {
		try {
			$callerUserId = $this->container->get('userId');
		} catch (NotFoundExceptionInterface|ContainerExceptionInterface $unavailable) {
			// No resolvable caller identity. A user lock is held against
			// "nobody" just as it is against anyone who is not the holder, so
			// the predicate still answers correctly with a null user id.
			$callerUserId = null;
		}

		if ($existingObject->isLockedBySomeoneElse(userId: $callerUserId, runUuid: $this->callerRunUuid()) === false) {
			return null;
		}

		return $this->lockedResponse(exception: LockedException::forObject($existingObject));
	}//end lockRefusalResponse()

	/**
	 * Render a lock refusal as the canonical 423 response body.
	 *
	 * Kept separate from `lockRefusalResponse()` so a catch site that receives
	 * a `LockedException` thrown further down (the service-layer guard in
	 * `SaveObject::findAndValidateExistingObject()`) answers with the SAME body
	 * rather than a second spelling of it.
	 *
	 * The `error` string keeps the wording PUT has always returned, because
	 * clients match on it.
	 *
	 * @param LockedException $exception The refusal carrying the holder.
	 *
	 * @return JSONResponse The 423 response naming the lock holder.
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-a-lock-refuses-a-write-and-names-its-holder
	 */
	private function lockedResponse(LockedException $exception): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'Object is locked by ' . (string)$exception->getHolder(),
				'lockedBy' => $exception->getLockedBy(),
				'lockedByRun' => $exception->getLockedByRun(),
			],
			statusCode: LockedException::HTTP_STATUS
		);
	}//end lockedResponse()
	/**
	 * Add the per-sub-resource unread counts to a single object's `@self`.
	 *
	 * One map, from one read, so the detail page renders every tab badge
	 * without a call per tab. Absent entirely for an anonymous read and when
	 * there is nothing to badge, because an empty map and "no badges here" are
	 * the same claim and neither should be rendered as a nought.
	 *
	 * Resolved through the container rather than the constructor, the same lazy
	 * posture the render layer uses for the same primitive: a read-state lookup
	 * must never be able to take out an object read.
	 *
	 * @param array<string, mixed> $self The `@self` envelope as rendered.
	 * @param ObjectEntity $object The object being read.
	 *
	 * @return array<string, mixed> The envelope, with the counts when there are any.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private function withUnreadCounts(array $self, ObjectEntity $object): array {
		try {
			$counts = $this->unreadCounts(object: $object);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[ObjectsController] unread counts skipped: %s', $e->getMessage())
			);
			return $self;
		}

		if ($counts !== []) {
			$self['unreadCounts'] = $counts;
		}

		return $self;
	}//end withUnreadCounts()

	/**
	 * The signed-in caller's unread counts of an object; nothing for an anonymous read.
	 *
	 * @param ObjectEntity $object The object being read.
	 *
	 * @return array<string, mixed> The counts.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private function unreadCounts(ObjectEntity $object): array {
		$readState = $this->container->get(ReadStateServiceInterface::class);
		if ($readState->callerUid() === null) {
			return [];
		}

		return $readState->unreadCounts(object: $object);
	}//end unreadCounts()

	/**
	 * Read the records that reference this object, grouped by schema.
	 *
	 * The reverse of `uses`: an address, an asset or a licence read as the thing
	 * several cases hinge on. Each group carries its own total and one page of
	 * records, each with its title, its status and when it last changed. The
	 * caller's access is applied inside the query, so a caller who may read one
	 * of three gets one of three and a total of one.
	 *
	 * @param string $id The object being read as the hinge.
	 * @param string $register The register slug or identifier.
	 * @param string $schema The schema slug or identifier.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The grouped reverse view, or 404 when the object is gone.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function referencedBy(
		string $id,
		string $register,
		string $schema,
		ObjectOperationsInterface $objectService,
	): JSONResponse {
		$objectEntity = $this->referencedByHinge(
			ref: new ObjectRef(register: $register, schema: $schema, id: $id),
			objectService: $objectService
		);
		if ($objectEntity instanceof JSONResponse) {
			return $objectEntity;
		}

		return new JSONResponse(data: $this->referencingGroups(object: $objectEntity));
	}//end referencedBy()

	/**
	 * The hinge object for the referenced-by view, or the refusal: the schema's
	 * purpose binding first, then the object read under the caller's access.
	 *
	 * @param ObjectRef                 $ref           The register, schema and id from the route.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return ObjectEntity|JSONResponse The hinge object, or the refusal.
	 */
	private function referencedByHinge(ObjectRef $ref, ObjectOperationsInterface $objectService): ObjectEntity|JSONResponse {
		$table          = new RegisterSchemaRef(register: $ref->register, schema: $ref->schema);
		$purposeRefusal = $this->purposeRefusalForRoute(table: $table, objectService: $objectService);
		if ($purposeRefusal !== null) {
			return $purposeRefusal;
		}

		return $this->readableObject(ref: $ref, objectService: $objectService, rbac: ($this->isCurrentUserAdmin() === false));
	}//end referencedByHinge()

	/**
	 * The referencing groups for a hinge object, read with the request's own query.
	 *
	 * The caller's access is applied inside the query unless the caller is an admin.
	 *
	 * @param ObjectEntity $object The hinge object, already read under the caller's access.
	 *
	 * @return array<string, mixed> The grouped reverse view.
	 */
	private function referencingGroups(ObjectEntity $object): array {
		$rbac  = ($this->isCurrentUserAdmin() === false);
		$query = $this->request->getParams();
		unset($query['id'], $query['register'], $query['schema'], $query['_route']);

		return $this->container->get(ReferencedByServiceInterface::class)->getReferencingGroups(
			object: $object,
			request: new ReferencedByRequest(query: $query, rbac: $rbac)
		);
	}//end referencingGroups()

	/**
	 * Read this object's map features, its own and the ones it inherits.
	 *
	 * Each inherited feature names the relation it arrived through, and a feature
	 * the record holds itself outranks an inherited one for the same purpose. The
	 * inherited one is still returned, marked superseded, because "where did the
	 * other pin go" is a question worth an answer.
	 *
	 * @param string $id The object whose features are read.
	 * @param string $register The register slug or identifier.
	 * @param string $schema The schema slug or identifier.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse A GeoJSON FeatureCollection, or 404 when the object is gone.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function geoFeatures(string $id, string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		$purposeRefusal = $this->purposeRefusalForRoute(table: new RegisterSchemaRef(register: $register, schema: $schema), objectService: $objectService);
		if ($purposeRefusal !== null) {
			return $purposeRefusal;
		}

		$rbac = ($this->isCurrentUserAdmin() === false);
		$ref = new ObjectRef(register: $register, schema: $schema, id: $id);
		$objectEntity = $this->readableObject(ref: $ref, objectService: $objectService, rbac: $rbac);
		if ($objectEntity instanceof JSONResponse) {
			return $objectEntity;
		}

		$collector = $this->container->get(InheritedGeoCollectorInterface::class);
		return new JSONResponse(data: $collector->collect(object: $objectEntity, schema: $this->geoSchemaOf(object: $objectEntity), _rbac: $rbac));
	}//end geoFeatures()

	/**
	 * The schema of an object for its geo features, or null when it cannot be read.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null
	 */
	private function geoSchemaOf(ObjectEntity $object): ?Schema {
		try {
			return $this->services->store->schemaMapper->find(
				id: $object->getSchema(),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[ObjectsController] geo features without a schema: %s', $e->getMessage())
			);
		}

		return null;
	}//end geoSchemaOf()

	/**
	 * The object on a route as this caller may read it, without files or rendering.
	 *
	 * @param ObjectRef                 $ref           The register, schema and object.
	 * @param ObjectOperationsInterface $objectService The object service.
	 * @param bool                      $rbac          Whether RBAC and multitenancy apply.
	 *
	 * @return ObjectEntity|JSONResponse The object, or 409 for an ambiguous id and 404 when it cannot be read.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause is a request-wide frame stack every writer shares by design; an injected instance
	 * would split it.
	 */
	private function readableObject(ObjectRef $ref, ObjectOperationsInterface $objectService, bool $rbac): ObjectEntity|JSONResponse {
		try {
			$objectEntity = (new WriteCause())->asLookup(
				fn () => $objectService->find(id: $ref->id, options: self::unrenderedFindOptions(ref: $ref), _rbac: $rbac, _multitenancy: $rbac)
			);
		} catch (MultipleObjectsReturnedException $e) {
			return $this->ambiguousIdentifierResponse(id: $ref->id);
		} catch (\Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_NOT_FOUND);
		}

		return $objectEntity ?? new JSONResponse(
			data: ['error' => "Object with id {$ref->id} not found"],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end readableObject()

	/**
	 * The find options for reading the object a reference names: its register and schema, unrendered.
	 *
	 * @param ObjectRef $ref The register, schema and id.
	 *
	 * @return ObjectFindOptions
	 */
	private static function unrenderedFindOptions(ObjectRef $ref): ObjectFindOptions {
		return new ObjectFindOptions(register: $ref->register, schema: $ref->schema, render: false);
	}//end unrenderedFindOptions()

	/**
	 * Put any soft-uniqueness warnings this write produced onto the response.
	 *
	 * Under `@warnings`, beside `@self`: it is metadata about this write, not a
	 * property of the object, and it must never be mistaken for one. The status
	 * code is untouched, because the hint is an ALERT and the write succeeded.
	 * Turning it into a 4xx would make it the refusal the spec explicitly does
	 * not want, and a schema that needs a refusal declares
	 * `x-openregister-dedup.onCreate: "block"` instead.
	 *
	 * The collector is drained, so a bulk request cannot hand a later row the
	 * warnings of an earlier one.
	 *
	 * @param array<string, mixed> $body The serialised object.
	 *
	 * @return array<string, mixed> The body, with `@warnings` when there are any.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-nominated-property-warns-when-its-value-already-exists-req-dmd-004
	 */
	private function withUniqueHintWarnings(array $body): array {
		if ($this->governance->uniqueHintWarnings === null) {
			return $body;
		}

		$warnings = $this->governance->uniqueHintWarnings->drain();
		if (count($warnings) === 0) {
			return $body;
		}

		$body['@warnings'] = $warnings;

		return $body;
	}//end withUniqueHintWarnings()

	/**
	 * The actions whose successful answers link to the schema's SHACL shapes.
	 *
	 * @return list<string> The action names.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	#[\Override]
	public function shapesGraphActions(): array {
		return ['index', 'show'];
	}//end shapesGraphActions()
}//end class
