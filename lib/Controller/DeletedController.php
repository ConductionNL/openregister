<?php

/**
 * Class DeletedController
 *
 * Controller for managing soft deleted objects in the OpenRegister app.
 * Provides functionality for listing, filtering, restoring, and permanently deleting objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 * @spec openspec/specs/deletion-audit-trail/spec.md
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

namespace OCA\OpenRegister\Controller;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use DateTimeImmutable;
use JsonSerializable;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use OCA\OpenRegister\Controller\Support\BatchOutcome;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DestroyedTombstones;
use OCA\OpenRegister\Controller\Support\PurgeRequest;
use OCA\OpenRegister\Controller\Support\SyncWatermark;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreResult;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindowInterface;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\DestructionActionInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Deletion\RecordDestructionCommand;
use OCA\OpenRegister\Service\Deletion\DeletionWindowQuery;

/**
 * Class DeletedController
 *
 * Controller for managing soft deleted objects
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) One over, from the archival
 * gate: refusing a retained record needs the Schema it is declared on and the
 * ArchivalImmutableException that carries the wire contract. Both come from the
 * sanctioned delete path, which is the point — the alternative to that coupling
 * is a second, quietly different rule.
 */

class DeletedController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * How many users the top deleters list names at most.
	 *
	 * @var int
	 */
	private const TOP_DELETERS = 10;

	/**
	 * Special parameters and system fields that are never a listing filter.
	 *
	 * @var list<string>
	 */
	private const LIST_CONTROL_PARAMS = [
		'limit',
		'_limit',
		'offset',
		'_offset',
		'page',
		'_page',
		'search',
		'_search',
		'sort',
		'_sort',
		'order',
		'_order',
		'_route',
		'id',
	];

	/**
	 * The verb a bulk outcome message uses, by the key its done count is reported under.
	 *
	 * @var array<string, string>
	 */
	private const BATCH_VERBS = [
		'restored' => 'Restored',
		'deleted'  => 'Permanently deleted',
	];

	/**
	 * The controller's injected services.
	 *
	 * @var DeletedControllerServices
	 */
	private readonly DeletedControllerServices $services;

	/**
	 * Logger, read by HandlesExceptionsTrait to log the detail of a failure.
	 *
	 * @var LoggerInterface|null
	 */
	protected readonly ?LoggerInterface $logger;

	/**
	 * Constructor for the DeletedController
	 *
	 * @param IRequest $request The request object
	 * @param DeletedControllerServices $services The deleted controller services.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		DeletedControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->logger   = $services->access->logger;
	}//end __construct()

	/**
	 * Helper method to extract request parameters for deleted objects
	 *
	 * @return array Request parameters including pagination and filters
	 */
	private function extractRequestParameters(): array {
		$params = $this->request->getParams();

		// Extract pagination parameters.
		$limit = (int)($params['limit'] ?? $params['_limit'] ?? 20);

		return [
			'limit' => $limit,
			'offset' => $this->requestedOffset(params: $params, limit: $limit),
			'page' => $this->aliasedInt(params: $params, name: 'page'),
			'filters' => $this->listFilters(params: $params),
			'sort' => $this->requestedSort(params: $params),
			'search' => $params['search'] ?? $params['_search'] ?? null,
		];
	}//end extractRequestParameters()

	/**
	 * A parameter given under its plain name or its underscore alias, as an integer.
	 *
	 * @param array  $params The request parameters.
	 * @param string $name   The plain name (`offset`, `page`).
	 *
	 * @return integer|null The value, or null when neither name carries one.
	 */
	private function aliasedInt(array $params, string $name): ?int {
		foreach ([$name, '_' . $name] as $key) {
			if (($params[$key] ?? null) !== null) {
				return (int)$params[$key];
			}
		}

		return null;
	}//end aliasedInt()

	/**
	 * The requested offset; a page without an offset is converted with the limit.
	 *
	 * @param array   $params The request parameters.
	 * @param integer $limit  The page size.
	 *
	 * @return integer|null The offset, or null when neither an offset nor a page is given.
	 */
	private function requestedOffset(array $params, int $limit): ?int {
		$offset = $this->aliasedInt(params: $params, name: 'offset');
		if ($offset !== null) {
			return $offset;
		}

		$page = $this->aliasedInt(params: $params, name: 'page');
		if ($page === null) {
			return null;
		}

		return ($page - 1) * $limit;
	}//end requestedOffset()

	/**
	 * The requested sort, by updated (last modified) DESC when none is given.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return array<string, string> One field mapped to its order.
	 */
	private function requestedSort(array $params): array {
		if (($params['sort'] ?? null) === null && ($params['_sort'] ?? null) === null) {
			// Default sort by updated (last modified) which includes soft delete time.
			// Note: Cannot sort by 'deleted' directly as it's a JSON column in PostgreSQL.
			return ['updated' => 'DESC'];
		}

		$sortField = $params['sort'] ?? $params['_sort'] ?? 'updated';
		$sortOrder = $params['order'] ?? $params['_order'] ?? 'DESC';
		return [$sortField => $sortOrder];
	}//end requestedSort()

	/**
	 * The request parameters minus the special parameters and system fields.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return array The filters.
	 */
	private function listFilters(array $params): array {
		return array_filter(
			$params,
			function ($key) {
				return !in_array($key, self::LIST_CONTROL_PARAMS);
			},
			ARRAY_FILTER_USE_KEY
		);
	}//end listFilters()

	/**
	 * Attach the published recovery window to every row of a trash listing.
	 *
	 * A window that lives only as a `purgeDate` inside the deletion blob is
	 * one nobody reads. Each row is returned as its serialised form plus a
	 * `deletionWindow` naming the destroyable-from date, the days remaining
	 * and the rule that set the retention.
	 *
	 * @param array<int, ObjectEntity> $objects The soft-deleted rows.
	 *
	 * @return array<int, array<string, mixed>> The rows with their window.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function withWindows(array $objects): array {
		$rows = [];
		foreach ($objects as $object) {
			$row = $object->jsonSerialize();
			$window = $this->services->store->deletion->window->windowOf(
				query: new DeletionWindowQuery(object: $object, schema: $this->services->access->authorizer->resolveSchema(object: $object))
			);

			$row['deletionWindow'] = null;
			if ($window !== null) {
				$row['deletionWindow'] = $window->toArray();
			}

			$rows[] = $row;
		}

		return $rows;
	}//end withWindows()

	/**
	 * Get all soft deleted objects
	 *
	 * @return JSONResponse JSON response containing deleted objects
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @psalm-return JSONResponse<200|400|404|500,
	 *     array{error?: string, parameter?: string,
	 *     results?: list<array<string, mixed>>, total?: int,
	 *     page?: int, pages?: 1|float, limit?: int|null, offset?: int|null,
	 *     destroyedCoverageFrom?: string|null},
	 *     array<never, never>>
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-list-responses-carry-a-server-side-sync-watermark-req-sync-004
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-trash-list-reads-its-page-and-its-total-in-one-walk
	 */
	public function index(): JSONResponse {
		// REQ-SYNC-004: taken before the query, so a write during the read is in the next run.
		$watermark = new SyncWatermark();
		$params    = $this->extractRequestParameters();

		// Read-scoped for a non-admin, as the object list is (openregister#4078).
		$scoped = ($this->services->access->authorizer->isCurrentUserAdmin() === false);

		$filter = $this->listFilter(scoped: $scoped);
		if ($filter instanceof JSONResponse) {
			return $filter;
		}

		try {
			$data = $this->listing(params: $params, filter: $filter, scoped: $scoped);

			return $watermark->stamp(response: new JSONResponse(data: $data));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to retrieve deleted objects');
		}
	}//end index()

	/**
	 * The deleted list's filters, or the refusal: a filter is applied or
	 * refused, never ignored (REQ-SYNC-002), since an ignored filter returns the
	 * whole bin, which reads as "everything was deleted"; and an unbounded scan
	 * of every destruction is not a sync read (REQ-SYNC-003).
	 *
	 * @param bool $scoped Whether the caller is read-scoped (not an administrator).
	 *
	 * @return DeletedFilter|JSONResponse The filter, or the refusal.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private function listFilter(bool $scoped): DeletedFilter|JSONResponse {
		$filter = $this->deletedFilter(scoped: $scoped);
		if ($filter instanceof JSONResponse) {
			return $filter;
		}

		if (self::isUnboundedScan(includeDestroyed: $this->includeDestroyed(), filter: $filter) === true) {
			return self::unboundedScanRefusal();
		}

		return $filter;
	}//end listFilter()

	/**
	 * The deleted list's body: the bin rows of the page, the tombstones that
	 * follow them when asked for, and the page fields.
	 *
	 * @param array<string, mixed> $params The page parameters.
	 * @param DeletedFilter        $filter The deleted list's filters.
	 * @param bool                 $scoped Whether the caller is read-scoped (not an administrator).
	 *
	 * @return array<string, mixed> The response body, in response order.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private function listing(array $params, DeletedFilter $filter, bool $scoped): array {
		['results' => $results, 'total' => $total] = $this->trashPage(params: $params, filter: $filter, scoped: $scoped);
		$coverage = [];
		if ($this->includeDestroyed() === true) {
			$destroyed = $this->destroyedListing(filter: $filter, scoped: $scoped, deletedTotal: $total, params: $params);
			$results   = array_merge($results, $destroyed['results']);
			$total    += $destroyed['total'];
			$coverage  = ['destroyedCoverageFrom' => $destroyed['destroyedCoverageFrom']];
		}

		return ['results' => $results, 'total' => $total] + self::pagination(total: $total, params: $params) + $coverage;
	}//end listing()

	/**
	 * The rendered bin rows of one page and how many the filter matches.
	 *
	 * Objects live in per-register/schema magic tables, so there is no single
	 * table for searchObjectsPaginated() to query without a register/schema
	 * context; every magic table is scanned for soft-deleted rows directly, the
	 * page and its total in one walk.
	 *
	 * @param array<string, mixed> $params The page parameters.
	 * @param DeletedFilter        $filter The deleted list's filters.
	 * @param bool                 $scoped Whether the caller is read-scoped (not an administrator).
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int} The page.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-trash-list-reads-its-page-and-its-total-in-one-walk
	 */
	private function trashPage(array $params, DeletedFilter $filter, bool $scoped): array {
		$deleted = $this->services->store->objectEntityMapper->findDeletedPageAcrossAllMagicTables(
			limit: $params['limit'],
			offset: $params['offset'],
			_rbac: $scoped,
			_multitenancy: $scoped,
			filter: $filter
		);

		return ['results' => $this->renderedRows(objects: $deleted['objects'], scoped: $scoped), 'total' => $deleted['total']];
	}//end trashPage()

	/**
	 * Whether tombstones are asked for without a `deletedSince` bound: an
	 * unbounded scan of every destruction, which is not a sync read (REQ-SYNC-003).
	 *
	 * @param bool          $includeDestroyed Whether tombstones are asked for.
	 * @param DeletedFilter $filter           The deleted list's filters.
	 *
	 * @return bool True for the refused, unbounded request.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private static function isUnboundedScan(bool $includeDestroyed, DeletedFilter $filter): bool {
		return $includeDestroyed === true && $filter->deletedSince === null;
	}//end isUnboundedScan()

	/**
	 * The 400 that refuses tombstones asked for without a `deletedSince` bound.
	 *
	 * @return JSONResponse The refusal, naming the missing parameter.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private static function unboundedScanRefusal(): JSONResponse {
		return new JSONResponse(
			data: ['error' => '_includeDestroyed needs deletedSince, an ISO 8601 date-time such as 2026-10-05T00:00:00+00:00', 'parameter' => 'deletedSince'],
			statusCode: 400
		);
	}//end unboundedScanRefusal()

	/**
	 * The bin rows of a page as they are rendered: through the same render
	 * boundary as a live row (no write-only or unreadable property leaves),
	 * each with its deletion window.
	 *
	 * @param array<array-key, mixed> $objects The page's deleted rows.
	 * @param bool                    $scoped  Whether the caller is read-scoped (not an administrator).
	 *
	 * @return array<int, array<string, mixed>> The rendered rows.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function renderedRows(array $objects, bool $scoped): array {
		$objects = array_values($objects);
		$this->services->access->renderObject->redactWriteOnlyFromRows(rows: $objects, _rbac: $scoped);

		return $this->withWindows(objects: $objects);
	}//end renderedRows()

	/**
	 * The page fields of the deleted list: page, pages, limit and offset.
	 *
	 * @param int|float            $total  Every row the listing matches.
	 * @param array<string, mixed> $params The page parameters.
	 *
	 * @return array{page: mixed, pages: int|float, limit: mixed, offset: mixed} The page fields, in response order.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private static function pagination(int|float $total, array $params): array {
		$pages = 1;
		if (($params['limit'] ?? null) !== null && ($params['limit'] > 0) === true) {
			$pages = ceil($total / $params['limit']);
		}

		return [
			'page' => $params['page'] ?? 1,
			'pages' => $pages,
			'limit' => $params['limit'],
			'offset' => $params['offset'],
		];
	}//end pagination()

	/**
	 * Whether the caller asked for tombstones of destroyed objects (`_includeDestroyed=true`).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private function includeDestroyed(): bool {
		$raw = $this->request->getParam('_includeDestroyed');

		return ($raw === true || $raw === 1 || (is_string($raw) === true && in_array(strtolower($raw), ['true', '1'], true) === true));
	}//end includeDestroyed()

	/**
	 * The tombstones of destroyed objects that follow the bin rows on this page.
	 *
	 * @param DeletedFilter        $filter       The deleted list's filters, with `deletedSince`.
	 * @param bool                 $scoped       Whether the caller is read-scoped (not an administrator).
	 * @param int                  $deletedTotal How many bin rows the filter matches.
	 * @param array<string, mixed> $params       The page parameters.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int, destroyedCoverageFrom: string|null}
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private function destroyedListing(DeletedFilter $filter, bool $scoped, int $deletedTotal, array $params): array {
		$actor = $this->scopedActor(scoped: $scoped);
		$tombstones = $this->destroyedTombstones();

		$query = $tombstones->queryFor(filter: $filter, actor: $actor);
		if ($query === null) {
			return ['results' => [], 'total' => 0, 'destroyedCoverageFrom' => null];
		}

		return $tombstones->listing(
			query: $query,
			deletedTotal: $deletedTotal,
			limit: (int)($params['limit'] ?? 0),
			offset: (int)($params['offset'] ?? 0)
		);
	}//end destroyedListing()

	/**
	 * The actor a read-scoped tombstone listing is limited to, or null for an administrator.
	 *
	 * @param bool $scoped Whether the caller is read-scoped (not an administrator).
	 *
	 * @return string|null The caller's uid ('' without a user) when scoped, null otherwise.
	 */
	private function scopedActor(bool $scoped): ?string {
		if ($scoped === false) {
			return null;
		}

		return (string)$this->services->access->userSession->getUser()?->getUID();
	}//end scopedActor()

	/**
	 * The tombstone reader over the audit trail, read-scoped by the deleted-object authorizer.
	 *
	 * @return DestroyedTombstones The reader.
	 */
	private function destroyedTombstones(): DestroyedTombstones {
		return new DestroyedTombstones(
			auditTrailMapper: $this->services->store->auditTrailMapper,
			authorizer: $this->services->access->authorizer
		);
	}//end destroyedTombstones()

	/**
	 * The `register`, `schema` and `deletedSince` filters of the deleted list, or the refusal.
	 *
	 * A register or schema is named by id or slug and must exist for the caller
	 * (404 otherwise). `deletedSince` must be an ISO 8601 date-time (400 naming
	 * it otherwise).
	 *
	 * @param bool $scoped Whether the caller is read-scoped (not an administrator).
	 *
	 * @return DeletedFilter|JSONResponse The filter, or the refusal.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
	 */
	private function deletedFilter(bool $scoped): DeletedFilter|JSONResponse {
		$since = $this->deletedSince();
		if ($since === false) {
			return self::badDeletedSince();
		}

		$registerId = $this->filterId(parameter: 'register', scoped: $scoped);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		$schemaId = $this->filterId(parameter: 'schema', scoped: $scoped);
		if ($schemaId instanceof JSONResponse) {
			return $schemaId;
		}

		return new DeletedFilter(registerId: $registerId, schemaId: $schemaId, deletedSince: $since);
	}//end deletedFilter()

	/**
	 * The 400 refusal of a `deletedSince` that is not an ISO 8601 date-time.
	 *
	 * @return JSONResponse The refusal naming the parameter.
	 */
	private static function badDeletedSince(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'deletedSince must be an ISO 8601 date-time, such as 2026-10-05T00:00:00+00:00', 'parameter' => 'deletedSince'],
			statusCode: 400
		);
	}//end badDeletedSince()

	/**
	 * The `deletedSince` moment: null when absent, false when it is not ISO 8601.
	 *
	 * @return DateTimeImmutable|null|false
	 */
	private function deletedSince(): DateTimeImmutable|null|false {
		$raw = $this->request->getParam('deletedSince');
		if (self::isAbsent(raw: $raw) === true) {
			return null;
		}

		if (self::isIsoDateTime(raw: $raw) === false) {
			return false;
		}

		return self::strictMoment(raw: $raw);
	}//end deletedSince()

	/**
	 * Whether a query parameter was left out: not sent, or sent empty.
	 *
	 * @param mixed $raw The raw parameter.
	 *
	 * @return bool True for null or ''.
	 */
	private static function isAbsent(mixed $raw): bool {
		return $raw === null || $raw === '';
	}//end isAbsent()

	/**
	 * Whether a raw value has the shape of an ISO 8601 date or date-time.
	 *
	 * @param mixed $raw The raw parameter.
	 *
	 * @return bool True for a string of that shape.
	 */
	private static function isIsoDateTime(mixed $raw): bool {
		$pattern = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

		return is_string($raw) === true && preg_match($pattern, $raw) === 1;
	}//end isIsoDateTime()

	/**
	 * The moment an ISO 8601 string names, or false when it does not parse or
	 * parses only with a warning (an overflowing day or hour).
	 *
	 * @param string $raw The date-time.
	 *
	 * @return DateTimeImmutable|false The moment, or false.
	 */
	private static function strictMoment(string $raw): DateTimeImmutable|false {
		try {
			$moment = new DateTimeImmutable($raw);
		} catch (\Exception $e) {
			return false;
		}

		$errors = DateTimeImmutable::getLastErrors();
		if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
			return false;
		}

		return $moment;
	}//end strictMoment()

	/**
	 * The id of the register or schema a filter names, null when absent, or a 404.
	 *
	 * @param string $parameter `register` or `schema`.
	 * @param bool   $scoped    Whether to resolve it as the caller (not an administrator).
	 *
	 * @return int|JSONResponse|null
	 */
	private function filterId(string $parameter, bool $scoped): int|JSONResponse|null {
		$raw = $this->request->getParam($parameter);
		if (self::isAbsent(raw: $raw) === true) {
			return null;
		}

		$notFound = new JSONResponse(data: ['error' => 'Unknown ' . $parameter, 'parameter' => $parameter], statusCode: 404);
		if (is_scalar($raw) === false) {
			return $notFound;
		}

		try {
			return $this->foundFilterId(parameter: $parameter, scoped: $scoped) ?? $notFound;
		} catch (DoesNotExistException $e) {
			return $notFound;
		}
	}//end filterId()

	/**
	 * The id of the register or schema the (present, scalar) filter parameter
	 * names, or null when there is no schema mapper to resolve a schema with.
	 *
	 * @param string $parameter `register` or `schema`.
	 * @param bool   $scoped    Whether to resolve it as the caller (not an administrator).
	 *
	 * @return int|null The id.
	 *
	 * @throws DoesNotExistException When the caller has no such register or schema.
	 */
	private function foundFilterId(string $parameter, bool $scoped): ?int {
		$id = (string)$this->request->getParam($parameter);
		if ($parameter === 'register') {
			return (int)$this->services->store->registerMapper->find(id: $id, _rbac: $scoped, _multitenancy: $scoped)->getId();
		}

		$schemas = $this->services->store->schemaMapper;
		if ($schemas === null) {
			return null;
		}

		return (int)$schemas->find(id: $id, _rbac: $scoped, _multitenancy: $scoped)->getId();
	}//end foundFilterId()

	/**
	 * Get statistics for deleted objects
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with deletion statistics
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-object-data/tasks.md#task-16
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-a-window-only-when-the-wider-one-holds-rows
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 */
	public function statistics(): JSONResponse {
		try {
			return new JSONResponse(data: self::statisticsData(counts: $this->deletedCounts()));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to get statistics');
		}
	}//end statistics()

	/**
	 * The bin's total, the last seven days, today and the oldest deletion,
	 * read-scoped (#4078), from one walk over the magic tables.
	 *
	 * The dedicated cross-table count is required: countAll() with no
	 * register/schema context returns 0 (it cannot pick a table). Each table's
	 * deleted markers are read once.
	 *
	 * @return array{total: int, since: array{week: int, today: int}, oldest: \DateTimeInterface|null} The counts.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 */
	private function deletedCounts(): array {
		$scoped = ($this->services->access->authorizer->isCurrentUserAdmin() === false);
		$today  = new DateTimeImmutable('today');

		return $this->services->store->objectEntityMapper->countDeletedSinceAcrossAllMagicTables(
			since: ['week' => $today->modify('-7 days'), 'today' => $today],
			_rbac: $scoped,
			_multitenancy: $scoped
		);
	}//end deletedCounts()

	/**
	 * The statistics body from the counts; an empty trash is 0 days old.
	 *
	 * @param array{total: int, since: array{week: int, today: int}, oldest: \DateTimeInterface|null} $counts The counts.
	 *
	 * @return array{totalDeleted: int, deletedToday: int, deletedThisWeek: int, oldestDays: int} The body, in response order.
	 */
	private static function statisticsData(array $counts): array {
		$oldestDays = 0;
		if ($counts['oldest'] !== null) {
			$oldestDays = (int) $counts['oldest']->diff(new DateTimeImmutable())->days;
		}

		return [
			'totalDeleted' => $counts['total'],
			'deletedToday' => $counts['since']['today'],
			'deletedThisWeek' => $counts['since']['week'],
			'oldestDays' => $oldestDays,
		];
	}//end statisticsData()

	/**
	 * Get top deleters statistics
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with top deleters data
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-object-data/tasks.md#task-16
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function topDeleters(): JSONResponse {
		// SEC-CTRL: admin-only — cross-user deletion analytics (usernames are
		// PII); a tenant-wide management surface, not per-user data.
		if ($this->services->access->authorizer->isCurrentUserAdmin() === false) {
			return new JSONResponse(data: ['error' => 'Admin privileges required'], statusCode: 403);
		}

		try {
			// The admin reads the whole trash: one walk over every table's
			// deleted markers, counted per deleting user.
			$counts = $this->services->store->objectEntityMapper->countDeletedSinceAcrossAllMagicTables(
				since: [],
				_rbac: false,
				_multitenancy: false
			);

			return new JSONResponse(data: self::rankDeleters(byDeleter: $counts['byDeleter']));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to get top deleters');
		}
	}//end topDeleters()

	/**
	 * The users who deleted the most objects, most first, at most TOP_DELETERS of them.
	 *
	 * Users with the same count are ordered by name, so the list is stable.
	 *
	 * @param array<string, int> $byDeleter The deleted objects per deleting user.
	 *
	 * @return list<array{user: string, count: int}>
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	private static function rankDeleters(array $byDeleter): array {
		$ranked = [];
		foreach ($byDeleter as $user => $count) {
			$ranked[] = ['user' => (string) $user, 'count' => $count];
		}

		usort(
			$ranked,
			static fn (array $left, array $right): int => [$right['count'], $left['user']] <=> [$left['count'], $right['user']]
		);

		return array_slice($ranked, 0, self::TOP_DELETERS);
	}//end rankDeleters()

	/**
	 * Restore a deleted object
	 *
	 * @param string $id The ID or UUID of the object to restore
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with restore result
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restore(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return new JSONResponse(
				data: ['error' => 'Not authenticated'],
				statusCode: 401
			);
		}

		try {
			return $this->restoreFound(object: $this->services->store->objectEntityMapper->find($id, null, null, true));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to restore object');
		}//end try
	}//end restore()

	/**
	 * Restore one soft-deleted object, the caller's update right in front, and record it.
	 *
	 * @param ObjectEntity $object The full stored row.
	 *
	 * @return JSONResponse The outcome: 200, or 400 when not deleted, 403 without the right
	 *                      (on the object or on one of its cascade), 409 over the cascade cap.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function restoreFound(ObjectEntity $object): JSONResponse {
		$refusal = $this->restoreRefusal(object: $object);
		if ($refusal !== null) {
			return $refusal;
		}

		$window = $this->windowOfObject(object: $object);

		$result = $this->runRestore(object: $object);
		if ($result instanceof JSONResponse) {
			return $result;
		}

		// A restore is one act, and it is recorded with its actor. Without
		// this the trail shows an object deleted and then, without
		// explanation, present again.
		$this->recordRestore(object: $object, window: $window, extra: $this->restoreCounts(result: $result));
		$this->recordDependantRestores(object: $object, result: $result);

		return new JSONResponse(data: self::restoredData(window: $window, result: $result));
	}//end restoreFound()

	/**
	 * The recovery window of a stored row, under its own schema.
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return DeletionWindowInterface|null The window, or null when none applies.
	 */
	private function windowOfObject(ObjectEntity $object): ?DeletionWindowInterface {
		return $this->services->store->deletion->window->windowOf(
			query: new DeletionWindowQuery(object: $object, schema: $this->services->access->authorizer->resolveSchema(object: $object))
		);
	}//end windowOfObject()

	/**
	 * Why this object may not be restored by the caller, or null when it may:
	 * 400 when it is not deleted, 403 without the update right (restoring is a write).
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function restoreRefusal(ObjectEntity $object): ?JSONResponse {
		if ($object->isSoftDeleted() === false) {
			return new JSONResponse(data: ['error' => 'Object is not deleted'], statusCode: 400);
		}

		if ($this->services->access->authorizer->userMayActOnDeletedObject(object: $object, action: 'update') === false) {
			return new JSONResponse(data: ['error' => 'User does not have permission to restore this object'], statusCode: 403);
		}

		return null;
	}//end restoreRefusal()

	/**
	 * Record the restore of each dependant a cascade brought back, naming the root.
	 *
	 * @param ObjectEntity              $object The restored root.
	 * @param CascadeRestoreResult|null $result The cascade outcome, null when restored alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function recordDependantRestores(ObjectEntity $object, ?CascadeRestoreResult $result): void {
		if ($result === null) {
			return;
		}

		foreach ($result->dependants as $dependant) {
			$this->recordRestore(object: $dependant, window: null, extra: ['restoredWith' => (string)$object->getUuid()]);
		}
	}//end recordDependantRestores()

	/**
	 * The body of a successful restore: the window it was restored within and the cascade outcome.
	 *
	 * @param DeletionWindowInterface|null $window The deletion window, when known.
	 * @param CascadeRestoreResult|null    $result The cascade outcome, null when restored alone.
	 *
	 * @return array<string, mixed> The body.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private static function restoredData(?DeletionWindowInterface $window, ?CascadeRestoreResult $result): array {
		$data = [
			'success' => true,
			'message' => 'Object restored successfully',
		];
		if ($window !== null) {
			$data['restoredWithin'] = $window->toArray();
		}

		if ($result !== null) {
			$data += $result->toArray();
		}

		return $data;
	}//end restoredData()

	/**
	 * Restore the object, with its cascade when the cascade service is wired.
	 *
	 * @param ObjectEntity $object The soft-deleted row.
	 *
	 * @return CascadeRestoreResult|JSONResponse|null The cascade outcome, the refusal
	 *                                                 answer, or null when restored alone.
	 */
	private function runRestore(ObjectEntity $object): CascadeRestoreResult|JSONResponse|null {
		$cascadeRestore = $this->services->store->deletion->cascadeRestore;
		if ($cascadeRestore === null) {
			// Objects live in per-register/schema magic tables, so the restore goes through MagicMapper.
			$this->services->store->objectEntityMapper->restoreObject(uuid: (string)$object->getUuid());
			return null;
		}

		try {
			return $cascadeRestore->restore(root: $object, cascade: $this->cascadeRequested());
		} catch (CascadeRestoreRefusedException $refusal) {
			return new JSONResponse(data: ['error' => $refusal->getMessage()] + $refusal->details, statusCode: $refusal->status);
		}
	}//end runRestore()

	/**
	 * Whether the caller asked for the cascade, which is the default.
	 *
	 * `cascade: false` (or "false", "0", 0) restores the object alone, as before.
	 *
	 * @return bool True unless the request turned the cascade off.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function cascadeRequested(): bool {
		$cascade = $this->request->getParam('cascade', true);
		if (is_bool($cascade) === true) {
			return $cascade;
		}

		return in_array(strtolower(trim((string)$cascade)), ['false', '0', 'no', 'off'], true) === false;
	}//end cascadeRequested()

	/**
	 * The counts a cascade restore adds to the root's restore entry.
	 *
	 * @param CascadeRestoreResult|null $result The cascade outcome, null when restored alone.
	 *
	 * @return array<string, mixed> restored and relinked, or nothing.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function restoreCounts(?CascadeRestoreResult $result): array {
		if ($result === null) {
			return [];
		}

		$counts = $result->toArray();

		return ['restored' => $counts['restored'], 'relinked' => $counts['relinked']];
	}//end restoreCounts()

	/**
	 * Preview what restoring a deleted object with its cascade would bring back.
	 *
	 * Writes nothing. Lists the dependants that would be restored, the
	 * references that would be put back, and those that would not, each with
	 * its reason. Objects the caller may not restore are counted per schema,
	 * never named.
	 *
	 * @param string $id The ID or UUID of the deleted object.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The plan: 200, or 400 when not deleted, 403 without the right, 404, 409 over the cap.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restorePreview(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		try {
			$object = $this->services->store->objectEntityMapper->find(identifier: $id, register: null, schema: null, includeDeleted: true);

			return $this->previewFound(object: $object);
		} catch (CascadeRestoreRefusedException $refusal) {
			return new JSONResponse(data: ['error' => $refusal->getMessage()] + $refusal->details, statusCode: $refusal->status);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		} catch (\Exception $e) {
			return self::previewFailed(e: $e);
		}//end try
	}//end restorePreview()

	/**
	 * The 500 answer of a restore preview that failed unexpectedly.
	 *
	 * @param \Exception $e The failure.
	 *
	 * @return JSONResponse The error naming the failure.
	 */
	private static function previewFailed(\Exception $e): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Failed to preview the restore: ' . $e->getMessage()],
			statusCode: 500
		);
	}//end previewFailed()

	/**
	 * The restore preview of one stored row, or why the caller may not restore it.
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return JSONResponse The plan, `cascadeKnown: false` without the cascade service, or the refusal.
	 *
	 * @throws CascadeRestoreRefusedException Over the cascade cap.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function previewFound(ObjectEntity $object): JSONResponse {
		$refusal = $this->restoreRefusal(object: $object);
		if ($refusal !== null) {
			return $refusal;
		}

		$cascadeRestore = $this->services->store->deletion->cascadeRestore;
		if ($cascadeRestore === null) {
			return new JSONResponse(data: ['root' => (string)$object->getUuid(), 'cascadeKnown' => false]);
		}

		return new JSONResponse(data: $cascadeRestore->preview(root: $object)->toArray());
	}//end previewFound()

	/**
	 * Record a restore with the actor who made it.
	 *
	 * Failure is logged into the response path rather than thrown: a restore
	 * that succeeded must not be reported as failed because its record could
	 * not be written. That is the opposite trade-off to a DESTRUCTION, which
	 * refuses when unrecordable, and the difference is that a restore is
	 * reversible and a destruction is not.
	 *
	 * @param ObjectEntity $object The object restored.
	 * @param DeletionWindowInterface|null $window The window it was restored inside.
	 * @param array<string, mixed> $extra Added context: the cascade's counts on the root, the root on a dependant.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function recordRestore(ObjectEntity $object, mixed $window, array $extra=[]): void {
		$actor = $this->restoringActor();
		$context = ['restoredBy' => $actor->id] + self::restoreContext(object: $object, window: $window) + $extra;

		try {
			$this->services->store->auditTrailMapper->recordObjectEvent(
				event: new ObjectAuditEvent(
					object: $object,
					action: 'object.restored',
					context: $context,
					options: new ObjectAuditEventOptions(actor: $actor)
				)
			);
		} catch (\Throwable $e) {
			// Swallowed on purpose, see the docblock.
		}
	}//end recordRestore()

	/**
	 * The actor a restore is recorded under: the signed-in user, or the system.
	 *
	 * @return NamedActor The actor's uid and display name.
	 */
	private function restoringActor(): NamedActor {
		$user = $this->services->access->userSession->getUser();
		if ($user === null) {
			return new NamedActor(id: 'system', name: 'System');
		}

		return new NamedActor(id: $user->getUID(), name: $user->getDisplayName());
	}//end restoringActor()

	/**
	 * The context of a restore record after its actor: when, which object and inside which window.
	 *
	 * @param ObjectEntity                 $object The object restored.
	 * @param DeletionWindowInterface|null $window The window it was restored inside.
	 *
	 * @return array<string, mixed> The record context, `restoredWithin` only with a window.
	 */
	private static function restoreContext(ObjectEntity $object, mixed $window): array {
		$context = [
			'restoredAt' => (new DateTime())->format(DateTime::ATOM),
			'objectUuid' => (string)$object->getUuid(),
		];
		if ($window !== null) {
			$context['restoredWithin'] = $window->toArray();
		}

		return $context;
	}//end restoreContext()

	/**
	 * Restore multiple deleted objects
	 *
	 * Each soft-deleted object is gated through PermissionHandlerInterface with the
	 * `update` action against the object's resolved schema. Admins bypass.
	 * Objects whose schema cannot be resolved or for which the caller lacks
	 * `update` permission are skipped (counted as `failed`) so a partial
	 * cross-tenant bulk restore cannot succeed silently. This closes the
	 * wave-3 C4 finding (no RBAC on `restoreMultiple`).
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with multiple restore result
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restoreMultiple(): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		$ids = $this->request->getParam('ids', []);
		if (empty($ids) === true) {
			return $this->noObjectIdsProvided();
		}

		try {
			return $this->restoreFoundBatch(ids: $ids);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to restore objects');
		}
	}//end restoreMultiple()

	/**
	 * Restore every soft-deleted object among the requested uuids and report the counts.
	 *
	 * Resolve across ALL magic tables, including deleted rows. findAll()
	 * without register/schema context returns [] (it cannot know which
	 * magic table to query), so a UUID-keyed cross-table lookup is
	 * required to actually find the soft-deleted objects.
	 *
	 * @param array $ids The requested uuids.
	 *
	 * @return JSONResponse The restored, failed and not-found counts.
	 */
	private function restoreFoundBatch(array $ids): JSONResponse {
		$objects = $this->services->store->objectEntityMapper->findMultipleAcrossAllMagicTables(
			uuids: $ids,
			includeDeleted: true
		);

		$restored = $this->restoreEach(objects: $objects);
		$notFound = $this->notFoundCount(ids: $ids, objects: $objects);
		$outcome  = new BatchOutcome(done: $restored, failed: count($objects) - $restored + $notFound, notFound: $notFound);

		return $this->batchResponse(outcome: $outcome, doneKey: 'restored');
	}//end restoreFoundBatch()

	/**
	 * Restore each found row of a bulk restore.
	 *
	 * @param ObjectEntity[] $objects The slim rows the lookup found.
	 *
	 * @return integer How many were restored; every other row failed.
	 */
	private function restoreEach(array $objects): int {
		$restored = 0;
		foreach ($objects as $object) {
			if ($this->restoredInBatch(object: $object) === true) {
				$restored++;
			}
		}

		return $restored;
	}//end restoreEach()

	/**
	 * Restore one row of a bulk restore, the way the single route does.
	 *
	 * The lookup's rows are slim: each is read in full and restored as the single route does.
	 *
	 * @param ObjectEntity $object The slim row the lookup found.
	 *
	 * @return boolean Whether it was restored; a failure of any kind counts as not.
	 */
	private function restoredInBatch(ObjectEntity $object): bool {
		try {
			return $this->restoreFound(object: $this->fullDeletedRow(uuid: (string)$object->getUuid()))->getStatus() === 200;
		} catch (\Exception $e) {
			return false;
		}
	}//end restoredInBatch()

	/**
	 * Permanently delete an object
	 *
	 * Gated through PermissionHandlerInterface with the `delete` action against the
	 * resolved schema (admins bypass). When register/schema context cannot
	 * be derived the call is refused fail-closed. This closes the wave-3 C4
	 * finding (no RBAC on `destroy`).
	 *
	 * @param string $id The ID or UUID of the object to permanently delete
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with deletion result
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destroy(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		try {
			return $this->destroyFound(object: $this->fullDeletedRow(uuid: $id));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to permanently delete object');
		}//end try
	}//end destroy()

	/**
	 * Destroy one soft-deleted object, every refusal in front, and record it; `force` waives the open window.
	 *
	 * @param ObjectEntity $object The full stored row.
	 *
	 * @return JSONResponse The destruction record, or the refusal naming its rule.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function destroyFound(ObjectEntity $object): JSONResponse {
		// An archival record is refused BEFORE the trash check, so a caller
		// holding a live archival record is told the record is immutable
		// rather than "not deleted yet". Then a purge only empties the
		// trash, never a live object.
		$refusal = $this->refuseUndestroyable(object: $object);
		if ($refusal !== null) {
			return $refusal;
		}

		$purge = $this->purgeRequestFor(object: $object);

		// The right, both retention clocks and the open recovery window each
		// refuse in turn, naming the rule that refused.
		$refusal = $this->refuseDestruction(purge: $purge);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->performDestruction(purge: $purge);
	}//end destroyFound()

	/**
	 * The purge of one stored row: its schema, its recovery window and the caller's `force` waiver.
	 *
	 * @param ObjectEntity $object The full stored row.
	 *
	 * @return PurgeRequest The purge to judge and perform.
	 */
	private function purgeRequestFor(ObjectEntity $object): PurgeRequest {
		$schema = $this->services->access->authorizer->resolveSchema(object: $object);

		return new PurgeRequest(
			object: $object,
			schema: $schema,
			window: $this->services->store->deletion->window->windowOf(query: new DeletionWindowQuery(object: $object, schema: $schema)),
			force: filter_var($this->request->getParam('force', false), FILTER_VALIDATE_BOOLEAN)
		);
	}//end purgeRequestFor()

	/**
	 * The stored row of an object, deleted or not, with every column.
	 *
	 * @param string $uuid The id or uuid.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function fullDeletedRow(string $uuid): ObjectEntity {
		return $this->services->store->objectEntityMapper->find(identifier: $uuid, register: null, schema: null, includeDeleted: true);
	}//end fullDeletedRow()

	/**
	 * Refuse a purge of an object that is not a destroyable trash row.
	 *
	 * Two refusals, in order: an archival record is immutable, and a purge only
	 * empties the trash so a row that is not soft-deleted is never destroyed.
	 * `getDeleted() === null` never answered the trash question — the property
	 * defaults to `[]` and a live row keeps that default — so the check goes
	 * through ObjectEntity::isSoftDeleted().
	 *
	 * @param ObjectEntity $object The object being purged.
	 *
	 * @return JSONResponse|null The refusal, or null when the purge may proceed.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	private function refuseUndestroyable(ObjectEntity $object): ?JSONResponse {
		$refusal = $this->services->access->authorizer->archivalRefusal(object: $object);
		if ($refusal !== null) {
			return new JSONResponse(
				data: $refusal->toResponseBody(),
				statusCode: 403
			);
		}

		if ($object->isSoftDeleted() === false) {
			return self::notDeletedRefusal();
		}

		return null;
	}//end refuseUndestroyable()

	/**
	 * The 400 refusal of a purge of an object that is not in the trash.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function notDeletedRefusal(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'Object is not deleted',
			],
			statusCode: 400
		);
	}//end notDeletedRefusal()

	/**
	 * Refuse a destruction that the right, the clocks or the window forbid.
	 *
	 * Three refusals, in order: DESTROYING IS A RIGHT, NOT AN ADMIN CHECK, so a
	 * caller lacking it is refused with the rule named; A HOLD OUTRANKS BOTH
	 * CLOCKS, and two clocks that disagree refuse rather than pick a winner in
	 * silence; and THE WINDOW IS A REFUSAL, NOT DECORATION — inside it the
	 * object can still come back, so destroying it needs the window waived
	 * explicitly and the refusal says how long is left.
	 *
	 * @param PurgeRequest $purge The object, its schema, its recovery window and the caller's waiver.
	 *
	 * @return JSONResponse|null The refusal, or null when the destruction may proceed.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function refuseDestruction(PurgeRequest $purge): ?JSONResponse {
		$object = $purge->object;
		$refusal = $this->services->store->deletion->destroyRight->refusalFor(object: $object, schema: $purge->schema);
		if ($refusal !== null) {
			return $this->destructionRefused(refusal: $refusal);
		}

		$clockRefusal = $this->services->store->deletion->clock->refusalFor(object: $object);
		if ($clockRefusal !== null) {
			return $this->destructionRefused(refusal: $clockRefusal);
		}

		if ($purge->windowRefuses() === true) {
			return self::windowOpenRefusal(purge: $purge);
		}

		return null;
	}//end refuseDestruction()

	/**
	 * The 409 refusal of a destruction inside the open recovery window, naming how long is left.
	 *
	 * @param PurgeRequest $purge The purge whose window refuses.
	 *
	 * @return JSONResponse The refusal with the window.
	 */
	private static function windowOpenRefusal(PurgeRequest $purge): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'DESTRUCTION_REFUSED',
				'rule' => 'recovery-window-open',
				'message' => 'This object can still be restored until '
					. $purge->window->destroyableFrom()->format('Y-m-d') . '. Destroying it before then '
					. 'requires the window to be waived explicitly.',
				'deletionWindow' => $purge->window->toArray(),
			],
			statusCode: 409
		);
	}//end windowOpenRefusal()

	/**
	 * Preview the scope, record the destruction, then carry it out.
	 *
	 * The record is written before the object is deleted, so a crash between
	 * them leaves an over-recorded destruction rather than an unrecorded one. A
	 * scope this instance cannot honour refuses before anything is touched.
	 *
	 * @param PurgeRequest $purge The object, its schema, its recovery window and the caller's waiver.
	 *
	 * @return JSONResponse The destruction record, or the scope refusal.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function performDestruction(PurgeRequest $purge): JSONResponse {
		try {
			$record = $this->scopeAndRecordDestruction(purge: $purge);
		} catch (DestructionRefusedException $e) {
			return $this->destructionRefused(refusal: $e);
		}

		// Permanently delete the object. The record above is already
		// written, so a crash here leaves an over-recorded destruction
		// rather than an unrecorded one.
		$this->services->store->objectEntityMapper->delete($purge->object);

		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Object permanently deleted',
				'destruction' => $record,
			]
		);
	}//end performDestruction()

	/**
	 * Destroy the declared scope of a purge and write its destruction record.
	 *
	 * @param PurgeRequest $purge The object, its schema, its recovery window and the caller's waiver.
	 *
	 * @return array<string, mixed> The destruction record.
	 *
	 * @throws DestructionRefusedException When the scope cannot be honoured or the record not written.
	 */
	private function scopeAndRecordDestruction(PurgeRequest $purge): array {
		$destruction = $this->services->store->deletion->destruction;
		$scopeReport = $destruction->scope->destroy(object: $purge->object, schema: $purge->schema);

		return $destruction->recorder->recordDestruction(
			command: new RecordDestructionCommand(
				object: $purge->object,
				scope: $scopeReport,
				rule: 'destroy-right-granted',
				context: [
					'deletionWindow' => $purge->window?->toArray(),
					'windowWaived' => ($purge->force === true),
				]
			)
		);
	}//end scopeAndRecordDestruction()

	/**
	 * Preview what a destruction would take with the object.
	 *
	 * Answers before the act, with a count per declared scope member, so
	 * nobody has to infer destruction from a foreign key. A scope naming a
	 * member this instance cannot honour comes back `destroyable: false` with
	 * the member named, which is the same answer the act itself gives.
	 *
	 * @param string $id The ID or UUID of the soft-deleted object.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The preview, the window and both clocks.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destructionPreview(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		try {
			$object = $this->services->store->objectEntityMapper->find(identifier: $id, register: null, schema: null, includeDeleted: true);

			return $this->destructionPreviewOf(object: $object);
		} catch (DoesNotExistException $e) {
			// The lookup is read-scoped: an unreadable object is absent, not a server error.
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to preview the destruction');
		}//end try
	}//end destructionPreview()

	/**
	 * The destruction preview of one stored row, or the refusal of the destroy right.
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return JSONResponse The preview, the window and both clocks, or the refusal.
	 */
	private function destructionPreviewOf(ObjectEntity $object): JSONResponse {
		$schema = $this->services->access->authorizer->resolveSchema(object: $object);

		$refusal = $this->services->store->deletion->destroyRight->refusalFor(object: $object, schema: $schema);
		if ($refusal !== null) {
			return $this->destructionRefused(refusal: $refusal);
		}

		return $this->destructionPreviewResponse(object: $object, schema: $schema);
	}//end destructionPreviewOf()

	/**
	 * The destruction preview of a row the caller may destroy: the scope, the window and both clocks.
	 *
	 * @param ObjectEntity $object The stored row.
	 * @param mixed        $schema Its schema, as the authorizer resolved it.
	 *
	 * @return JSONResponse The preview.
	 */
	private function destructionPreviewResponse(ObjectEntity $object, mixed $schema): JSONResponse {
		$deletion = $this->services->store->deletion;
		$window = $deletion->window->windowOf(query: new DeletionWindowQuery(object: $object, schema: $schema));

		return new JSONResponse(
			data: [
				'objectUuid' => (string)$object->getUuid(),
				'preview' => $deletion->destruction->scope->preview(object: $object, schema: $schema),
				'deletionWindow' => $window?->toArray(),
				'clocks' => $deletion->clock->clocksFor(object: $object),
			]
		);
	}//end destructionPreviewResponse()

	/**
	 * Read the destruction records of an object, including one whose object is
	 * already gone.
	 *
	 * Keyed on the UUID rather than the register/schema path the audit-trail
	 * endpoint uses, because that path resolves through the object row and a
	 * destroyed object has none. A destruction record with no object is the
	 * point, so it needs a door that does not go through the object.
	 *
	 * @param string $id The UUID of the destroyed object.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The destruction records, newest first.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destructionRecord(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return new JSONResponse(
				data: ['error' => 'Not authenticated'],
				statusCode: 401
			);
		}

		try {
			return new JSONResponse(data: self::destructionListing(id: $id, records: $this->destructionRecords(id: $id)));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to read the destruction record');
		}
	}//end destructionRecord()

	/**
	 * The destruction records of one object the caller may read.
	 *
	 * @param string $id The UUID of the destroyed object.
	 *
	 * @return array<int, AuditRecordInterface> The readable records, newest first.
	 */
	private function destructionRecords(string $id): array {
		return $this->services->access->authorizer->readableDestructionRecords(
			records: $this->services->store->auditTrailMapper->findObjectActions(
				objectUuid: $id,
				options: new ActionLookupOptions(actions: [DestructionActionInterface::DESTRUCTION_ACTION])
			)
		);
	}//end destructionRecords()

	/**
	 * The destruction-record body: the object, the count and the serialised records.
	 *
	 * @param string                           $id      The UUID of the destroyed object.
	 * @param array<int, AuditRecordInterface> $records The readable records.
	 *
	 * @return array{objectUuid: string, total: int, results: array<int, array<string, mixed>>} The body.
	 */
	private static function destructionListing(string $id, array $records): array {
		return [
			'objectUuid' => $id,
			'total' => count($records),
			'results' => array_map(
				static fn (AuditRecordInterface $record): array => self::serialisedRecord(record: $record),
				$records
			),
		];
	}//end destructionListing()

	/**
	 * Permanently delete multiple objects
	 *
	 * Each soft-deleted object is gated through PermissionHandlerInterface with the
	 * `delete` action against the object's resolved schema. Admins bypass.
	 * Objects whose schema cannot be resolved or for which the caller lacks
	 * `delete` permission are skipped (counted as `failed`) so a partial
	 * cross-tenant bulk wipe cannot succeed silently. This closes the
	 * wave-3 C4 finding (no RBAC on `destroyMultiple`).
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with multiple deletion result
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destroyMultiple(): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		$ids = $this->request->getParam('ids', []);
		if (empty($ids) === true) {
			return $this->noObjectIdsProvided();
		}

		try {
			return $this->destroyFoundBatch(ids: $ids);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to permanently delete objects');
		}
	}//end destroyMultiple()

	/**
	 * Permanently delete every destroyable object among the requested uuids and report the counts.
	 *
	 * Resolve across ALL magic tables, including deleted rows. findAll()
	 * without register/schema context returns [], so a UUID-keyed
	 * cross-table lookup is required to find the soft-deleted objects.
	 *
	 * @param array $ids The requested uuids.
	 *
	 * @return JSONResponse The deleted, failed and not-found counts.
	 */
	private function destroyFoundBatch(array $ids): JSONResponse {
		$objects = $this->services->store->objectEntityMapper->findMultipleAcrossAllMagicTables(
			uuids: $ids,
			includeDeleted: true
		);

		$deleted  = $this->destroyEach(objects: $objects);
		$notFound = $this->notFoundCount(ids: $ids, objects: $objects);
		$outcome  = new BatchOutcome(done: $deleted, failed: count($objects) - $deleted + $notFound, notFound: $notFound);

		return $this->batchResponse(outcome: $outcome, doneKey: 'deleted');
	}//end destroyFoundBatch()

	/**
	 * Permanently delete each found row of a bulk destroy.
	 *
	 * @param ObjectEntity[] $objects The slim rows the lookup found.
	 *
	 * @return integer How many were deleted; every other row failed.
	 */
	private function destroyEach(array $objects): int {
		$deleted = 0;
		foreach ($objects as $object) {
			if ($this->destroyedInBatch(object: $object) === true) {
				$deleted++;
			}
		}

		return $deleted;
	}//end destroyEach()

	/**
	 * Destroy one row of a bulk destroy: the delete right, then every refusal of the single route.
	 *
	 * The lookup's rows are slim: each is read in full first.
	 *
	 * @param ObjectEntity $object The slim row the lookup found.
	 *
	 * @return boolean Whether it was deleted; a refusal or failure of any kind counts as not.
	 */
	private function destroyedInBatch(ObjectEntity $object): bool {
		try {
			$full = $this->fullDeletedRow(uuid: (string)$object->getUuid());
			if ($this->services->access->authorizer->userMayActOnDeletedObject(object: $full, action: 'delete') === false) {
				return false;
			}

			return $this->destroyFound(object: $full)->getStatus() === 200;
		} catch (\Exception $e) {
			return false;
		}
	}//end destroyedInBatch()

	/**
	 * How many requested uuids the lookup did not find.
	 *
	 * @param array          $ids     The requested uuids.
	 * @param ObjectEntity[] $objects The rows the lookup found.
	 *
	 * @return integer The count of requested uuids with no row.
	 */
	private function notFoundCount(array $ids, array $objects): int {
		$foundIds = [];
		foreach ($objects as $object) {
			$foundIds[] = $object->getUuid();
		}

		return count(array_diff($ids, $foundIds));
	}//end notFoundCount()

	/**
	 * The response of a finished bulk restore or destroy.
	 *
	 * @param BatchOutcome $outcome The counts.
	 * @param string       $doneKey The key the done count is reported under (`restored`, `deleted`).
	 *
	 * @return JSONResponse The counts and their message.
	 */
	private function batchResponse(BatchOutcome $outcome, string $doneKey): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				$doneKey => $outcome->done,
				'failed' => $outcome->failed,
				'notFound' => $outcome->notFound,
				'message' => $outcome->message(verb: self::BATCH_VERBS[$doneKey]),
			]
		);
	}//end batchResponse()

	/**
	 * The answer to a destruction the rules refuse: the refusal's body under its status.
	 *
	 * @param DestructionRefusedException $refusal The refusal.
	 *
	 * @return JSONResponse
	 */
	private function destructionRefused(DestructionRefusedException $refusal): JSONResponse {
		return new JSONResponse(
			data: $refusal->toResponseBody(),
			statusCode: $refusal->getStatusCode()
		);
	}//end destructionRefused()

	/**
	 * The 401 of a bulk request without a signed-in user.
	 *
	 * @return JSONResponse The error response.
	 */
	private function notAuthenticated(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Not authenticated'],
			statusCode: 401
		);
	}//end notAuthenticated()

	/**
	 * The 400 of a bulk request without object ids.
	 *
	 * @return JSONResponse The error response.
	 */
	private function noObjectIdsProvided(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'No object IDs provided',
			],
			statusCode: 400
		);
	}//end noObjectIdsProvided()

	/**
	 * One destruction record as JSON; a record that cannot serialise itself answers empty.
	 *
	 * @param AuditRecordInterface $record The audit record.
	 *
	 * @return array<string, mixed> The record's JSON form.
	 */
	private static function serialisedRecord(AuditRecordInterface $record): array {
		if ($record instanceof JsonSerializable === false) {
			return [];
		}

		$json = $record->jsonSerialize();
		if (is_array($json) === true) {
			return $json;
		}

		return [];
	}//end serialisedRecord()
}//end class
