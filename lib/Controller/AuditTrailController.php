<?php

/**
 * Class AuditTrailController
 *
 * Controller for managing audit trail operations in the OpenRegister app.
 * Provides functionality to retrieve audit trails related to objects within registers and schemas.
 * Includes hash chain verification, verwerkingsregister, and immutability enforcement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
 * @spec openspec/specs/audit-hash-chain/spec.md
 * @spec openspec/specs/audit-trail-immutable/spec.md
 * @spec openspec/specs/audit-trail-immutable/spec.md
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use OCA\OpenRegister\BackgroundJob\ComplianceJobHandlesInterface;
use OCA\OpenRegister\Controller\Support\AdministratorOnlyGate;
use OCA\OpenRegister\Controller\Support\AuditorOrAdminGate;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Controller\Support\AuditObjectRef;
use OCA\OpenRegister\Controller\Support\AuditTrailControllerServices;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Audit\AuditTrailPageServiceInterface;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReadersInterface;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;
use OCA\OpenRegister\Service\Audit\TrailPageOptions;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use OCA\OpenRegister\Service\LogService;
use OCA\OpenRegister\Kernel\Contracts\Core\ExplicitRevealTrailMaskerInterface;
use OCA\OpenRegister\Controller\Support\ResultWindow;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use OCA\OpenRegister\Service\ObjectSource\DbalWriteException;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use Psr\Log\LoggerInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Class AuditTrailController
 *
 * Handles all audit trail related operations.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Controller covers audit trail, verification, verwerkingsregister
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Necessary service dependencies
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     One public method per audit trail route
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Audit-trail surface fans out into hash-verify,
 *     verwerkingsregister, inzageverzoek, export, immutability + admin-gating; the controller's
 *     overall cyclomatic complexity sits one step above the default threshold (51 vs 50) after
 *     the wave-3 C6 admin-only gates on index()/show() were added. Splitting the controller
 *     would force a route-table reshuffle without removing any actual branching.
 */
class AuditTrailController extends Controller {
	/**
	 * Request parameters that steer paging, sorting, routing or the export and
	 * are therefore never a column filter.
	 *
	 * @var list<string>
	 */
	private const NON_FILTER_PARAMS = [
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
		'register',
		'schema',
		'format',
		'from',
		'to',
		'identifier',
		// The scoped list's cursor is where a walk resumes, not a column.
		'cursor',
		'_cursor',
		// Validated and set by index() itself (REQ-HSA-011).
		'category',
	];

	use HandlesExceptionsTrait;

	/**
	 * The log service
	 *
	 * @var LogService
	 */
	private readonly LogService $logService;

	/**
	 * The audit trail mapper
	 *
	 * @var AuditTrailMapperInterface
	 */
	private readonly AuditTrailMapperInterface $auditTrailMapper;

	/**
	 * The audit hash chain service
	 *
	 * @var AuditHashServiceInterface
	 */
	private readonly AuditHashServiceInterface $auditHashService;

	/**
	 * Active user session for caller identity.
	 *
	 * @var \OCP\IUserSession
	 */
	private readonly \OCP\IUserSession $userSession;

	/**
	 * Group manager for admin / role checks.
	 *
	 * @var \OCP\IGroupManager
	 */
	private readonly \OCP\IGroupManager $groupManager;

	/**
	 * Lists the trail within one caller's read scope.
	 *
	 * @var ReadableAuditTrailListerInterface
	 */
	private readonly ReadableAuditTrailListerInterface $readableLister;

	/**
	 * The audit page's keyset list and export.
	 *
	 * @var AuditTrailPageServiceInterface
	 */
	private readonly AuditTrailPageServiceInterface $auditPage;

	/**
	 * One object's history for a non-admin reader of it.
	 *
	 * @var ObjectHistoryForReadersInterface
	 */
	private readonly ObjectHistoryForReadersInterface $historyForReaders;

	/**
	 * Masks explicit-reveal values in the admin lists.
	 *
	 * @var ?ExplicitRevealTrailMaskerInterface
	 */
	private readonly ?ExplicitRevealTrailMaskerInterface $revealMasker;

	/**
	 * Logs a failed object history lookup; HandlesExceptionsTrait reads it to log a failed request.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * The auditor group that reads the instance-wide trails besides administrators (#2001).
	 *
	 * @var AuditorGroupInterface|null
	 */
	private readonly ?AuditorGroupInterface $auditorGroup;

	/**
	 * Constructor for AuditTrailController
	 *
	 * @param IRequest $request The request object
	 * @param AuditTrailControllerServices $services The audit trail controller services.
	 */
	public function __construct(
		IRequest $request,
		AuditTrailControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->logService = $services->log->logService;
		$this->auditTrailMapper = $services->mappers->auditTrailMapper;
		$this->auditHashService = $services->log->auditHashService;
		$this->userSession = $services->platform->userSession;
		$this->groupManager = $services->platform->groupManager;
		$this->auditorGroup = $services->platform->auditorGroup;
		$this->logger = $services->log->logger;
		$this->readableLister = $services->log->readableLister;
		$this->auditPage = $services->log->auditPage;
		$this->historyForReaders = $services->readers->historyForReaders;
		$this->revealMasker = $services->readers->revealMasker;
	}//end __construct()

	/**
	 * Gate destructive / bulk-export / bulk-read audit operations on admin membership.
	 *
	 * SECURITY: the audit table is a chain of trust for AVG/GDPR Art 30
	 * reviews and cannot be cleared (#1774). `export` dumps every row in
	 * bulk and is an obvious recon path across tenants. `index` and
	 * `show` expose cross-tenant audit-trail rows (per-row diffs of
	 * every object change in every register/schema, frequently PII or
	 * IP-heavy); without this gate any authenticated user — including
	 * users restricted to a single app group — could enumerate every
	 * other tenant's change history (wave-3 C6). All surfaces are
	 * admin-only at the framework level for sensitive routes (no
	 * `@NoAdminRequired`) and this body-level helper stays as
	 * defence-in-depth so removing the framework gate by accident does
	 * not silently open the surface.
	 *
	 * @return JSONResponse|null 401/403 response when blocked, null when allowed.
	 */
	private function requireAdmin(): ?JSONResponse {
		$gate = new AdministratorOnlyGate(userSession: $this->userSession, groupManager: $this->groupManager);

		return $gate->refusal(forbidden: 'Forbidden: this audit-trail operation is admin-only');
	}//end requireAdmin()

	/**
	 * Gate the instance-wide audit-trail reads on administrators and the auditor group.
	 *
	 * A privacy officer or security analyst reads these without being made a
	 * server administrator; writing, exporting and deleting stay admin-only
	 * through requireAdmin(). Without an auditor group this admits
	 * administrators only (#2001).
	 *
	 * @return JSONResponse|null 401/403 response when blocked, null when allowed.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	private function requireAuditorOrAdmin(): ?JSONResponse {
		$gate = new AuditorOrAdminGate(userSession: $this->userSession, groupManager: $this->groupManager, auditors: $this->auditorGroup);

		return $gate->refusal(forbidden: 'Forbidden: this audit-trail read is for administrators and the auditor group');
	}//end requireAuditorOrAdmin()

	/**
	 * Extract pagination, filter, and search parameters from request
	 *
	 * @return array The extracted request parameters
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Request parameter extraction requires many conditional checks
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Each of limit/offset/page supports
	 *   two alternative parameter names (with and without underscore prefix); the resulting
	 *   if/else-if pairs are required to preserve backward compatibility with both formats.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 */
	private function extractRequestParameters(): array {
		// Get request parameters for filtering and pagination.
		$params = $this->request->getParams();

		[$limit, $offset, $page] = $this->paginationFromParams(params: $params);

		return [
			'limit' => $limit,
			'offset' => $offset,
			'page' => $page,
			'filters' => $this->buildFiltersFromParams(params: $params),
			'sort' => $this->buildSortFromParams(params: $params),
			'search' => $params['search'] ?? $params['_search'] ?? null,
		];
	}//end extractRequestParameters()

	/**
	 * Limit, offset and page of a request: the plain key before its underscore twin, limit 20 by
	 * default, and a page without an offset turned into the offset of that page.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{0: int, 1: int|null, 2: int|null} [limit, offset, page]
	 */
	private function paginationFromParams(array $params): array {
		$limit = ($this->firstIntParam(params: $params, keys: ['limit', '_limit']) ?? 20);
		$offset = $this->firstIntParam(params: $params, keys: ['offset', '_offset']);
		$page = $this->firstIntParam(params: $params, keys: ['page', '_page']);

		if ($page !== null && $offset === null) {
			$offset = ($page - 1) * $limit;
		}

		return [$limit, $offset, $page];
	}//end paginationFromParams()

	/**
	 * A paging parameter as an int, read from its plain key before its underscore twin.
	 *
	 * @param array    $params The request parameters.
	 * @param string[] $keys   The plain key, then the underscore key.
	 *
	 * @return int|null The value, or null when neither key is set.
	 */
	private function firstIntParam(array $params, array $keys): int|null {
		foreach ($keys as $key) {
			if (($params[$key] ?? null) !== null) {
				return (int)$params[$key];
			}
		}

		return null;
	}//end firstIntParam()

	/**
	 * Build a sort map from raw request params.
	 *
	 * Supports bracket format `_sort[field]=ASC|DESC` and flat format
	 * `sort=field&order=ASC|DESC`. Defaults to `created DESC`.
	 *
	 * @param array<string,mixed> $params Raw request params.
	 *
	 * @return array<string,string>
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Sort format normalisation
	 *     inherently branches on array vs. scalar vs. absent.
	 */
	private function buildSortFromParams(array $params): array {
		$sortRaw = $params['sort'] ?? $params['_sort'] ?? null;
		$sort = $this->sortFromRaw(sortRaw: $sortRaw, params: $params);

		if (empty($sort) === true) {
			$sort['created'] = 'DESC';
		}

		return $sort;
	}//end buildSortFromParams()

	/**
	 * The sort a `sort` parameter asks for.
	 *
	 * @param mixed $sortRaw The `sort` (or `_sort`) parameter.
	 * @param array $params  The request parameters, for `order` / `_order`.
	 *
	 * @return array Field => 'ASC'|'DESC', empty when no sort was asked for.
	 */
	private function sortFromRaw(mixed $sortRaw, array $params): array {
		if (is_array($sortRaw) === true) {
			// Bracket format: _sort[created]=DESC.
			return $this->sortMap(sortRaw: $sortRaw);
		}

		if ($sortRaw === null) {
			return [];
		}

		// Flat format: sort=created&order=DESC.
		$sort = [];
		$sortOrder = $params['order'] ?? $params['_order'] ?? 'DESC';
		$sort[$sortRaw] = 'DESC';
		if (strtoupper($sortOrder) === 'ASC') {
			$sort[$sortRaw] = 'ASC';
		}

		return $sort;
	}//end sortFromRaw()

	/**
	 * A field => direction map, every direction but ASC read as DESC.
	 *
	 * @param array $sortRaw The map.
	 *
	 * @return array
	 */
	private function sortMap(array $sortRaw): array {
		$sort = [];
		foreach ($sortRaw as $field => $direction) {
			$sort[$field] = 'DESC';
			if (strtoupper($direction) === 'ASC') {
				$sort[$field] = 'ASC';
			}
		}

		return $sort;
	}//end sortMap()

	/**
	 * Strip pagination/system keys from raw request params to produce a
	 * filter map for mapper queries.
	 *
	 * @param array<string,mixed> $params Raw request params.
	 *
	 * @return array<string,mixed>
	 */
	private function buildFiltersFromParams(array $params): array {
		$systemKeys = self::NON_FILTER_PARAMS;

		return array_filter(
			$params,
			function ($key) use ($systemKeys) {
				return in_array($key, $systemKeys, true) === false;
			},
			ARRAY_FILTER_USE_KEY
		);
	}//end buildFiltersFromParams()

	/**
	 * The instance-wide list's register, schema and period, read from the query.
	 *
	 * `extractRequestParameters()` drops `register` and `schema` because an
	 * object's own trail carries them as route slugs; the instance-wide list
	 * takes them from the query, where the audit page sends the ids. The
	 * period comes as `dateFrom`/`dateTo` (or `from`/`to`), and a bare date as
	 * the end means the whole of that day. Without this the page's register,
	 * schema and date filters were silently dropped and the list answered the
	 * whole trail.
	 *
	 * @param array<string, mixed> $filters The column filters read so far.
	 *
	 * @return array<string, mixed> The filters with the scope and the period.
	 *
	 * @throws \InvalidArgumentException When a bound is not a date.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-audit-trail-page-browses-filters-and-exports-entries-req-ads-001
	 */
	private function listScope(array $filters): array {
		$params = $this->request->getParams();
		unset($filters['dateFrom'], $filters['dateTo']);

		foreach (['register', 'schema'] as $key) {
			$value = ($params[$key] ?? null);
			if (is_scalar($value) === true && ctype_digit((string) $value) === true) {
				$filters[$key] = (int) $value;
			}
		}

		$bounds = self::periodBounds(params: $params);
		if ($bounds !== []) {
			$filters['created'] = $bounds;
		}

		return $filters;
	}//end listScope()

	/**
	 * The `created` bounds the request's dateFrom/from and dateTo/to name, whole days inclusive.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{gte?: string, lte?: string} The bounds that were given.
	 *
	 * @throws \InvalidArgumentException When a bound is not a date.
	 */
	private static function periodBounds(array $params): array {
		$bounds = [];
		$from   = trim((string) ($params['dateFrom'] ?? $params['from'] ?? ''));
		if ($from !== '') {
			$bounds['gte'] = self::periodBound(value: $from, endOfDay: false);
		}

		$till = trim((string) ($params['dateTo'] ?? $params['to'] ?? ''));
		if ($till !== '') {
			$bounds['lte'] = self::periodBound(value: $till, endOfDay: true);
		}

		return $bounds;
	}//end periodBounds()

	/**
	 * A period bound as a UTC `Y-m-d H:i:s`; a bare date as the end is the end of that day.
	 *
	 * @param string $value    The bound as given (an ISO 8601 datetime or a date).
	 * @param bool   $endOfDay Whether a bare date means the end of the day.
	 *
	 * @return string The bound.
	 *
	 * @throws \InvalidArgumentException When the value is not a date.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-audit-trail-page-browses-filters-and-exports-entries-req-ads-001
	 */
	private static function periodBound(string $value, bool $endOfDay): string {
		try {
			$date = new DateTimeImmutable($value);
		} catch (\Exception) {
			throw new InvalidArgumentException(sprintf('"%s" is not a date.', $value));
		}

		if ($endOfDay === true && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
			$date = $date->setTime(23, 59, 59);
		}

		return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
	}//end periodBound()

	/**
	 * Whether the caller asked for the keyset-paged list.
	 *
	 * @return bool True when `cursor` (or `_cursor`) is present, even empty for the first page.
	 */
	private function wantsCursor(): bool {
		$params = $this->request->getParams();
		return array_key_exists('cursor', $params) === true || array_key_exists('_cursor', $params) === true;
	}//end wantsCursor()

	/**
	 * The audit page's filters, read from the request.
	 *
	 * Actor, period, action, register, schema and object. `user` is accepted
	 * as a synonym of `actor`. `tool`, `actionPrefix` and `toolPrefix` narrow
	 * the list to assistant tool calls (an exact tool id, or a prefix).
	 *
	 * @return array<string, mixed> The filters for AuditTrailPageQuery.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-instance-wide-audit-list-with-filters
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-audit-trail-page-browses-filters-and-exports-entries-req-ads-001
	 */
	private function pageFilters(): array {
		$params = $this->request->getParams();
		$filters = self::withActionPrefix(filters: self::requestedFilters(params: $params));

		// A known category the request names narrows the page and its export to it.
		$category = ($params['category'] ?? null);
		if (is_string($category) === true && AuditCategory::isCategory(value: $category) === true) {
			$filters['category'] = $category;
		}

		return array_filter($filters, static fn ($value): bool => $value !== null && $value !== '');
	}//end pageFilters()

	/**
	 * The page filters as the request names them, null where it names none.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The filters.
	 */
	private static function requestedFilters(array $params): array {
		$filters = [
			'actor' => ($params['actor'] ?? $params['user'] ?? null),
			// The audit page sends its period as dateFrom/dateTo.
			'from' => ($params['from'] ?? $params['dateFrom'] ?? null),
			'to' => ($params['to'] ?? $params['dateTo'] ?? null),
		];
		foreach (['action', 'register', 'schema', 'object', 'tool', 'actionPrefix', 'toolPrefix'] as $key) {
			$filters[$key] = ($params[$key] ?? null);
		}

		return $filters;
	}//end requestedFilters()

	/**
	 * The list reads `action=settings.*` as a prefix; the page query reads it as actionPrefix.
	 *
	 * @param array<string, mixed> $filters The filters, with an `action` key.
	 *
	 * @return array<string, mixed> The filters, a wildcard action moved to actionPrefix.
	 */
	private static function withActionPrefix(array $filters): array {
		if (is_string($filters['action']) === true && str_ends_with($filters['action'], '.*') === true) {
			$filters['actionPrefix'] ??= substr($filters['action'], 0, -1);
			$filters['action'] = null;
		}

		return $filters;
	}//end withActionPrefix()

	/**
	 * The category the list is asked for: `domain` unless the request names
	 * `administrative`; null for any other value (REQ-HSA-011).
	 *
	 * Only index() reads it, and index() is administrator-only, so the
	 * administrative rows never reach anyone else through this list. The
	 * export keeps exporting whatever its filters select.
	 *
	 * @return string|null The category, or null when the request names an unknown one.
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/specs/history-schema-and-settings-edits-audited/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
	 */
	private function requestedCategory(): ?string {
		$asked = $this->request->getParam('category');
		if ($asked === null || $asked === '') {
			return AuditCategory::DOMAIN;
		}

		if (AuditCategory::isCategory(value: $asked) === false) {
			return null;
		}

		return $asked;
	}//end requestedCategory()

	/**
	 * One keyset page of the instance-wide audit trail.
	 *
	 * @return JSONResponse The rows, newest first, and the cursor of the next page.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-instance-wide-audit-list-with-filters
	 */
	private function cursorPage(): JSONResponse {
		try {
			$page = $this->requestedCursorPage(params: $this->request->getParams());
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if ($this->revealMasker !== null && is_array($page['results'] ?? null) === true) {
			$page['results'] = $this->revealMasker->mask(entries: $page['results']);
		}

		return new JSONResponse(data: $page);
	}//end cursorPage()

	/**
	 * Read the keyset page the request parameters ask for.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @throws \InvalidArgumentException When the filters or cursor are invalid.
	 */
	private function requestedCursorPage(array $params): array {
		return $this->auditPage->page(
			query: $this->auditPage->query(
				filters: ($this->pageFilters() + ['category' => $this->requestedCategory()]),
				search: ($params['search'] ?? $params['_search'] ?? null)
			),
			limit: (int)($params['limit'] ?? $params['_limit'] ?? 50),
			cursor: (int)($params['cursor'] ?? $params['_cursor'] ?? 0)
		);
	}//end requestedCursorPage()

	/**
	 * Get all audit trail logs
	 *
	 * Open to administrators and the auditor group an administrator names
	 * (#2001): @NoAdminRequired lets the call through to `requireAuditorOrAdmin()`.
	 * The cross-tenant audit-trail index leaks per-row diffs of every object change
	 * across every register/schema — wave-3 C6. Returns 200 on
	 * success, 401 when anonymous, 403 when non-admin.
	 *
	 * @return JSONResponse JSON response containing list of audit trails
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-audit-trail-page-browses-filters-and-exports-entries-req-ads-001
	 */
	public function index(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		// REQ-HSA-011: one category at a time, record history unless asked.
		$category = $this->requestedCategory();
		if ($category === null) {
			return self::unknownCategory();
		}

		// The audit page asks by cursor: keyset paging over the six filters,
		// no count of the table. Asked without a cursor the list answers as
		// it always has, so existing callers keep their shape.
		if ($this->wantsCursor() === true) {
			return $this->cursorPage();
		}

		return $this->offsetPage(category: $category);
	}//end index()

	/**
	 * The 400 for a category that is neither domain nor administrative.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function unknownCategory(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'category must be "' . AuditCategory::DOMAIN . '" or "' . AuditCategory::ADMINISTRATIVE . '"'],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end unknownCategory()

	/**
	 * The 401 for a request without a session user.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function authenticationRequired(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Authentication required'],
			statusCode: 401
		);
	}//end authenticationRequired()

	/**
	 * The instance-wide list paged by offset, with the total the page belongs to.
	 *
	 * @param string $category The validated audit category (REQ-HSA-011).
	 *
	 * @return JSONResponse The page of entries, or 400 for an invalid scope.
	 */
	private function offsetPage(string $category): JSONResponse {
		// Extract common parameters.
		$params = $this->extractRequestParameters();
		try {
			$params['filters'] = $this->listScope(filters: $params['filters']);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}
		$params['filters']['category'] = $category;

		// Get logs from service. An explicit-reveal value reads masked for an
		// administrator too (property-explicit-reveal).
		$logs = $this->logService->getAllLogs($params);
		if ($this->revealMasker !== null) {
			$logs = $this->revealMasker->mask(entries: $logs);
		}

		// Get total count for pagination.
		$total = $this->logService->countAllLogs($params['filters']);

		return new JSONResponse(data: ['results' => $logs] + $this->paging(total: $total, params: $params));
	}//end offsetPage()

	/**
	 * Where a page of an offset-paged list sits in the whole.
	 *
	 * @param int|float $total  How many entries the whole list holds.
	 * @param array     $params The parsed paging parameters (page, limit, offset).
	 *
	 * @return array<string,mixed> total, page, pages, limit and offset.
	 */
	private function paging(int|float $total, array $params): array {
		return [
			'total' => $total,
			'page' => $params['page'],
			'pages' => ceil($total / $params['limit']),
			'limit' => $params['limit'],
			'offset' => $params['offset'],
		];
	}//end paging()

	/**
	 * Get the audit trail as far as the calling user may read it
	 *
	 * A SECOND, NARROWER PATH — not a relaxation of index(). index() stays
	 * admin-only for the reason written above it, and nothing here touches
	 * it, so an error in this method cannot make that one wider than it was.
	 *
	 * What this returns is the entries of the objects the caller may read,
	 * decided by the object read path itself (RBAC and the organisation
	 * boundary), with the properties the caller may not see removed. An entry
	 * whose object is gone, whose schema is gone, or whose readability cannot
	 * be decided is absent: every unknown hides a row. `session`, `request`
	 * and `ipAddress` are withheld, because they answer "who else was on this
	 * instance" rather than "what happened to this object".
	 *
	 * The page is cursor-based and the table is never counted. `nextCursor`
	 * comes back null when the trail is exhausted and a sealed cursor
	 * otherwise, including when the scan budget ran out before the page
	 * filled, so a short page is not the end of the list. The cursor is sealed
	 * because the offset it holds counts rows the caller may not read.
	 *
	 * @return JSONResponse The scoped page, or 401 when anonymous.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded in-body and downstream: the lister reads every row's object
	 *     through ObjectHistoryForReaders::readerEntries(), which is ObjectReadAccess::readableUnlogged()
	 *     (ObjectService::find with _rbac and _multitenancy on, as the object GET, without the `read`
	 *     audit entry) for the SESSION's
	 *     user, and takes no object identifier from the request that could name somebody else's row.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function readable(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return self::authenticationRequired();
		}

		return new JSONResponse(data: $this->readablePage(userId: $user->getUID()));
	}//end readable()

	/**
	 * The page of the trail the user may read, as the request filters and pages it.
	 *
	 * @param string $userId The session user's id.
	 *
	 * @return array<string, mixed> The page.
	 */
	private function readablePage(string $userId): array {
		$params = $this->extractRequestParameters();

		return $this->readableLister->page(
			userId: $userId,
			options: new TrailPageOptions(
				limit: (int)$params['limit'],
				cursor: $this->readableCursor(),
				query: $this->readableLister->query(filters: $this->readableFilters(filters: ($params['filters'] ?? [])), search: ($params['search'] ?? null))
			)
		);
	}//end readablePage()

	/**
	 * The cursor the request resumes the readable list at, or null to start at the top.
	 *
	 * Only a cursor this list handed out resumes a walk. An offset is not
	 * accepted: where a walk resumes in the raw trail is never the client's
	 * choice, because the raw trail counts rows the client may not read.
	 *
	 * @return string|null The cursor, or null when none (or an empty one) was given.
	 */
	private function readableCursor(): ?string {
		$requested = ($this->request->getParam(key: 'cursor') ?? $this->request->getParam(key: '_cursor'));
		if ($requested === null || $requested === '') {
			return null;
		}

		return (string)$requested;
	}//end readableCursor()

	/**
	 * The scoped list's column filters, with `register` when it names a register id.
	 *
	 * The shared parameter reader leaves `register` out of the column filters,
	 * so an app that lists the entries of its own register passes its register
	 * id here. Anything other than a whole number is ignored, as before. It
	 * narrows the list only: every row still passes the caller's read scope.
	 *
	 * @param array<string, mixed> $filters The column filters from the request.
	 *
	 * @return array<string, mixed> The filters, with the register id when one was given.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-readable-audit-list-can-be-narrowed-to-one-register
	 */
	private function readableFilters(array $filters): array {
		$register = $this->request->getParam(key: 'register');
		if (is_scalar($register) === true && ctype_digit((string)$register) === true) {
			$filters['register'] = (int)$register;
		}

		return $filters;
	}//end readableFilters()

	/**
	 * Get lifetime audit trail counts, optionally scoped to a register/schema
	 *
	 * Feeds the audit-trail page's statistics panel. Counts are lifetime (not
	 * windowed) so they line up with the audit-trail list next to them, and
	 * the keys are singular — the windowed, plural-keyed variant lives on the
	 * dashboard surface (`dashboard#getAuditTrailStatistics`).
	 *
	 * Open to administrators and the auditor group an administrator names
	 * (#2001): @NoAdminRequired lets the call through to `requireAuditorOrAdmin()`.
	 * Per-register/schema activity volumes are a recon signal across
	 * tenants, so nobody else reads them. Returns 200 on success, 401 when
	 * anonymous, 403 otherwise.
	 *
	 * @param int|null $register Optional register ID to scope the counts to
	 * @param int|null $schema Optional schema ID to scope the counts to
	 *
	 * @return JSONResponse JSON response containing the counts per action
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * Written as a UNION OF CONCRETE JSONResponse TYPES rather than one
	 * JSONResponse whose template arguments are themselves unions: the
	 * template parameters of JSONResponse are invariant, so a single
	 * `JSONResponse<200|401|403, array{error?: string, total?: int, ...}>`
	 * is satisfied by no return statement at all — not even the ones it
	 * was written to describe. One member per branch is the expressible
	 * form, and each member is the exact type its branch produces.
	 *
	 * @psalm-return JSONResponse<200, array{total: int, create: int, update: int, delete: int, read: int}, array{}>
	 *     |JSONResponse<401, array{error: string}, array{}>
	 *     |JSONResponse<403, array{error: string}, array{}>
	 *
	 * @spec exclude Read-only aggregation passthrough: delegates straight to
	 *     AuditTrailMapper::getActionCounts() behind the shared admin gate and
	 *     adds no audit-trail behaviour of its own.
	 */
	public function statistics(?int $register = null, ?int $schema = null): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return new JSONResponse(
			data: $this->auditTrailMapper->getActionCounts(
				registerId: $register,
				schemaId: $schema
			)
		);
	}//end statistics()

	/**
	 * Get a specific audit trail log by ID
	 *
	 * Open to administrators and the auditor group an administrator names
	 * (#2001): @NoAdminRequired lets the call through to `requireAuditorOrAdmin()`.
	 * Without the gate,
	 * any authed caller could fetch any audit-trail row by ID — and
	 * IDs are sequential, so this is also a trivial enumeration path
	 * across every tenant's change history (wave-3 C6). Returns 200
	 * on success, 401 when anonymous, 403 when non-admin, 404 if
	 * the row does not exist.
	 *
	 * @param int $id The audit trail ID
	 *
	 * @return JSONResponse A JSON response containing the log
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function show(int $id): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		try {
			$log = $this->logService->getLog($id);
			// The single entry shows explicit-reveal values masked, like the lists.
			$masked = $this->logService->maskExplicitReveal(entries: [$log]);
			return new JSONResponse(data: $masked[0]);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return new JSONResponse(data: ['error' => 'Audit trail not found'], statusCode: 404);
		}
	}//end show()

	/**
	 * Reject audit trail modification (immutability enforcement).
	 *
	 * @param int $id The audit trail ID
	 *
	 * @return JSONResponse HTTP 405 Method Not Allowed
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Immutability stub: returns HTTP 405 unconditionally and
	 *   performs no object read or write, so there is no per-object resource to guard.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $id is required by the OCP Controller
	 *   route contract; the method intentionally ignores it to enforce immutability.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 */
	public function update(int $id): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Audit trail entries cannot be modified'],
			statusCode: Http::STATUS_METHOD_NOT_ALLOWED
		);
	}//end update()

	/**
	 * Get logs for an object
	 *
	 * The history of an object is readable by whoever may read that object
	 * (decision 14 Oct 2026), and by nobody else. An administrator reads it as
	 * before. Any other caller goes through ObjectHistoryForReaders, which asks
	 * the object read path itself whether this caller may read the object
	 * (RBAC, multitenancy, drafts, deleted objects), answers 404 when the object
	 * GET would, runs the same doelbinding guard, withholds `session`, `request`
	 * and `ipAddress`, and removes from each entry's `changed` the properties
	 * the caller may not see on the object. That per-object read check is what
	 * closes the wave-3 C7 IDOR now, instead of the admin gate: an arbitrary
	 * object id answers 404 unless its object is readable to the caller.
	 *
	 * @param string $register The register identifier
	 * @param string $schema The schema identifier
	 * @param string $id The object ID
	 *
	 * @return JSONResponse JSON response containing audit trails for specific object
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded in-body: a non-admin is answered only through
	 *     ObjectHistoryForReaders::page(), which resolves the object with ObjectReadAccess::readable()
	 *     (ObjectService::find with _rbac and _multitenancy on, as the object GET) for the SESSION's
	 *     user and returns null, answered 404, when that read is refused.
	 *
	 * @psalm-return JSONResponse<200|400|401|403|404|409,
	 *     array{error?: string,
	 *     results?: array<array|\OCA\OpenRegister\Db\AuditTrail>,
	 *     total?: int<0, max>, page?: int|null, pages?: float, limit?: int,
	 *     offset?: int|null}, array<never, never>>
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
	 */
	public function objects(string $register, string $schema, string $id): JSONResponse {
		return $this->trailOfObject(object: new AuditObjectRef(register: $register, schema: $schema, id: $id));
	}//end objects()

	/**
	 * The trail of one object: everything for an administrator, the readable part for anyone else signed in.
	 *
	 * @param AuditObjectRef $object The object the route names.
	 *
	 * @return JSONResponse The logs, or 401 without a session user.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	private function trailOfObject(AuditObjectRef $object): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return self::authenticationRequired();
		}

		if ($this->groupManager->isAdmin($user->getUID()) === false) {
			return $this->objectsForReader(object: $object);
		}

		// DOELBINDING (#3976): an administrator's read of the history answers the object's
		// data as the object GET does, so it needs the purpose the object GET needs.
		$refusal = $this->purposeRefusal(register: $object->register, schema: $object->schema);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->adminObjectLogs(object: $object, params: $this->extractRequestParameters());
	}//end trailOfObject()

	/**
	 * An administrator's read of one object's audit trail, read events included.
	 *
	 * @param AuditObjectRef $object The object the history is of.
	 * @param array          $params The parsed paging, sort, search and filter parameters.
	 *
	 * @return JSONResponse The page of entries, or 400 / 404 / 409.
	 */
	private function adminObjectLogs(AuditObjectRef $object, array $params): JSONResponse {
		try {
			return new JSONResponse(data: $this->adminObjectLogsPage(object: $object, params: $params));
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		} catch (\OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
			return $this->ambiguousIdentifier(id: $object->id);
		}//end try
	}//end adminObjectLogs()

	/**
	 * One page of an object's history for an administrator, with the paging of the same list.
	 *
	 * @param AuditObjectRef $object The object the history is of.
	 * @param array          $params The parsed paging, sort, search and filter parameters.
	 *
	 * @return array<string, mixed> The results, the paging and `readEventsVisible`.
	 */
	private function adminObjectLogsPage(AuditObjectRef $object, array $params): array {
		$scope = ['register' => $object->register, 'schema' => $object->schema, 'id' => $object->id, 'config' => $params];
		$logs  = $this->logService->getLogs(...$scope);

		// The total under the SAME parameters the page above was fetched with, so
		// `total` and `pages` describe the list the caller is actually paging through.
		$total = $this->logService->count(...$scope);

		// An administrator always sees read entries, and explicit-reveal values
		// masked, like every other reader.
		$results = $this->logService->maskExplicitReveal(entries: $logs);

		return ['results' => $results] + $this->paging(total: $total, params: $params) + ['readEventsVisible' => true];
	}//end adminObjectLogsPage()

	/**
	 * The 409 an identifier two objects of the register and schema hold answers.
	 *
	 * Same body as the object routes (#4037): neither object's history is returned,
	 * and no uuid is named.
	 *
	 * @param string $id The identifier from the path.
	 *
	 * @return JSONResponse HTTP 409 `ambiguous-identifier`.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private function ambiguousIdentifier(string $id): JSONResponse {
		return new JSONResponse(
			data: [
				'message' => sprintf('Identifier "%s" matches more than one object in this register and schema', $id),
				'error' => 'ambiguous-identifier',
			],
			statusCode: 409
		);
	}//end ambiguousIdentifier()

	/**
	 * One object's history for a non-admin, when they may read the object.
	 *
	 * @param AuditObjectRef $object The object the history is of.
	 *
	 * @return JSONResponse 200 with the filtered page, 404 when the object is not readable
	 *     to this caller, or the doelbinding refusal.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
	 */
	private function objectsForReader(AuditObjectRef $object): JSONResponse {
		try {
			$page = $this->historyForReaders->page(
				ref: new ObjectRef(register: $object->register, schema: $object->schema, id: $object->id),
				params: $this->extractRequestParameters()
			);
		} catch (PurposeRefusedException $refusal) {
			return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
		} catch (\OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
			// A reader gets the 409 an administrator gets: the identifier is ambiguous
			// whoever asks, and the body names neither object.
			return $this->ambiguousIdentifier(id: $object->id);
		}

		if ($page === null) {
			// The answer the object GET gives a caller who may not read the
			// object, so this route does not confirm that it exists.
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		return new JSONResponse(data: $page);
	}//end objectsForReader()

	/**
	 * One object's history on the object API route `/api/objects/{register}/{schema}/{id}/logs`.
	 *
	 * Whoever may read the object reads its history, redacted like the audit-trails route: a
	 * non-admin is answered by the reader history (404 when the object GET would be, the
	 * doelbinding guard, and no `session`, `request`, `ipAddress` or property the caller may
	 * not see). An administrator reads the stored log of the object, masked for
	 * explicit-reveal values. Moved here from ObjectsController::logs() unchanged.
	 *
	 * @param string                    $id            The ID of the object to retrieve logs for.
	 * @param string                    $register      The register slug or identifier.
	 * @param string                    $schema        The schema slug or identifier.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse JSON response with object audit logs.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Guarded in-body: a non-admin is answered only through
	 *     ReadableObjectHistoryInterface::page(), which resolves the object with the caller's
	 *     read access and returns null, answered 404, when that read is refused.
	 *
	 * @psalm-return JSONResponse<200|404|409,
	 *     array{results?: array<int, mixed>, total?: int<0, max>,
	 *     page?: float|int<1, max>, pages?: 1|float, limit?: int<1, max>,
	 *     offset?: int<0, max>, next?: string, prev?: string,
	 *     message?: string, error?: string},
	 *     array<never, never>>
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
	 */
	public function objectLogs(string $id, string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		$ref = new ObjectRef(register: $register, schema: $schema, id: $id);
		if ($this->inAdminGroup() === false) {
			return $this->logsForReader(ref: $ref);
		}

		$refusal = $this->adminLogsRefusal(ref: $ref, objectService: $objectService);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->logsPage(id: $id, objectService: $objectService);
	}//end objectLogs()

	/**
	 * Why an administrator may not read this object's logs: the purpose (DOELBINDING #3976,
	 * as on the audit-trails route) or the object's lookup; null when the page may be read.
	 *
	 * @param ObjectRef                 $ref           The object.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	private function adminLogsRefusal(ObjectRef $ref, ObjectOperationsInterface $objectService): ?JSONResponse {
		$refusal = $this->purposeRefusal(register: (string)$ref->register, schema: (string)$ref->schema);
		if ($refusal !== null) {
			return $refusal;
		}

		$object = $this->historyObjectAt(ref: $ref, objectService: $objectService);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		return null;
	}//end adminLogsRefusal()

	/**
	 * The object of a register/schema-scoped history route, or the error response.
	 *
	 * Sets the register and schema context first, fetches the object by ID/UUID only (no
	 * register/schema filter yet) and answers 404 when it lives elsewhere.
	 *
	 * @param ObjectRef                 $ref           The register, schema and object id of the route.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the error response.
	 */
	private function historyObjectAt(ObjectRef $ref, ObjectOperationsInterface $objectService): ObjectEntity|JSONResponse {
		$register = (string)$ref->register;
		$schema   = (string)$ref->schema;
		$objectService->setRegister(register: $register);
		$objectService->setSchema(schema: $schema);

		$object = $this->historyObject(id: $ref->id, objectService: $objectService);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		if (self::livesAt(object: $object, route: self::resolvedRoute(route: [$register, $schema], objectService: $objectService)) === false) {
			$msg = 'Object does not belong to specified register/schema';
			return new JSONResponse(data: ['message' => $msg], statusCode: 404);
		}

		return $object;
	}//end historyObjectAt()

	/**
	 * The refusal when the caller's purpose does not cover the route's register and schema.
	 *
	 * @param string $register The register of the route.
	 * @param string $schema   The schema of the route.
	 *
	 * @return JSONResponse|null The refusal, or null when the purpose is allowed.
	 */
	private function purposeRefusal(string $register, string $schema): ?JSONResponse {
		try {
			$this->historyForReaders->enforcePurposeOnRoute(register: $register, schema: $schema);
		} catch (PurposeRefusedException $refusal) {
			return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
		}

		return null;
	}//end purposeRefusal()

	/**
	 * Whether the session user is in the `admin` group, as the object API decides it.
	 *
	 * @return bool False without a session user.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	private function inAdminGroup(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return AdministratorCheck::isAdministrator(groupManager: $this->groupManager, user: $user);
	}//end inAdminGroup()

	/**
	 * The paging, filters, order and search of this request, as the object API reads them.
	 *
	 * @return array{query: ListQuery, page: int|null, search: string|null} The request's listing.
	 */
	private function listingConfig(): array {
		$params = $this->request->getParams();

		unset($params['id']);
		unset($params['_route']);

		$listing = ['query' => ListQuery::fromParams(params: $params), 'page' => null, 'search' => null];
		if (($params['page'] ?? $params['_page'] ?? null) !== null) {
			$listing['page'] = (int)($params['page'] ?? $params['_page']);
		}

		if (($params['_search'] ?? null) !== null) {
			$listing['search'] = (string)$params['_search'];
		}

		return $listing;
	}//end listingConfig()

	/**
	 * The object whose history an administrator asks for.
	 *
	 * @param string                    $id            The object ID or UUID.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the answer when it cannot be read.
	 */
	private function historyObject(string $id, ObjectOperationsInterface $objectService): ObjectEntity|JSONResponse {
		try {
			$object = WriteCause::asLookup(fn () => $objectService->find(id: $id));
		} catch (MultipleObjectsReturnedException $e) {
			return $this->ambiguousIdentifier(id: $id);
		} catch (\Exception $e) {
			return $this->historyLookupFailure(failure: $e);
		}

		return ($object ?? new JSONResponse(data: ['message' => 'Object not found'], statusCode: 404));
	}//end historyObject()

	/**
	 * Answer an object history lookup that failed with a 404, logging anything but a plain miss.
	 *
	 * @param \Exception $failure The failure.
	 *
	 * @return JSONResponse The 404 answer.
	 *
	 * @throws DbalObjectSourceException|DbalWriteException For ObjectSourceErrorMiddleware to answer.
	 */
	private function historyLookupFailure(\Exception $failure): JSONResponse {
		if ($failure instanceof DbalObjectSourceException || $failure instanceof DbalWriteException) {
			throw $failure;
		}

		if ($failure instanceof DoesNotExistException === false) {
			$this->logger->error(
				message: '[AuditTrailController] Object history lookup failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $failure->getMessage()]
			);
		}

		return new JSONResponse(data: ['message' => 'Object not found'], statusCode: 404);
	}//end historyLookupFailure()

	/**
	 * Whether an object's stored register and schema are the given ones, ignoring case.
	 *
	 * @param ObjectEntity $object The object.
	 * @param array        $route  The register and schema to compare with.
	 *
	 * @return bool
	 */
	private static function livesAt(ObjectEntity $object, array $route): bool {
		return strtolower((string)$object->getRegister()) === strtolower($route[0])
			&& strtolower((string)$object->getSchema()) === strtolower($route[1]);
	}//end livesAt()

	/**
	 * The ids a route's register and schema resolved to; a part that did not resolve stays as named.
	 *
	 * @param array                     $route         The register and schema on the route.
	 * @param ObjectOperationsInterface $objectService The object service, with the route set.
	 *
	 * @return array The register and schema.
	 */
	private static function resolvedRoute(array $route, ObjectOperationsInterface $objectService): array {
		return [
			(string)($objectService->getCurrentRegisterEntity()?->getId() ?? $route[0]),
			(string)($objectService->getCurrentSchemaEntity()?->getId() ?? $route[1]),
		];
	}//end resolvedRoute()

	/**
	 * One page of an object's audit log, masked for explicit-reveal values.
	 *
	 * @param string                    $id            The object ID or UUID.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The page.
	 */
	private function logsPage(string $id, ObjectOperationsInterface $objectService): JSONResponse {
		$config = $this->listingConfig();
		$query = $config['query'];
		$logs = $objectService->getLogs(uuid: $id, filters: $query->filters);

		// An explicit-reveal value reads masked for an administrator too.
		if ($this->revealMasker !== null) {
			$logs = $this->revealMasker->mask(entries: $logs);
		}

		$window = new ResultWindow(total: count($logs), limit: $query->limit, offset: $query->offset, page: $config['page']);
		$paginated = $window->over(results: $logs);

		return new JSONResponse(data: array_merge($paginated, $this->pageLinks(page: (int)$paginated['page'], pages: (int)$paginated['pages'])));
	}//end logsPage()

	/**
	 * The `next` link while a later page exists and the `prev` link past the first, on this request's URI.
	 *
	 * @param int $page  The current page.
	 * @param int $pages The number of pages.
	 *
	 * @return array{next?: string, prev?: string} The links that apply.
	 */
	private function pageLinks(int $page, int $pages): array {
		$targets = [];
		if ($page < $pages) {
			$targets['next'] = ($page + 1);
		}

		if ($page > 1) {
			$targets['prev'] = ($page - 1);
		}

		$uri = $this->request->getRequestUri();

		return array_map(
			static fn (int $target): string => self::linkToPage(uri: $uri, target: $target),
			$targets
		);
	}//end pageLinks()

	/**
	 * The URI with its `page` (or `_page`) parameter set to the target page, appended when absent.
	 *
	 * @param string $uri    The request URI.
	 * @param int    $target The page to link to.
	 *
	 * @return string The link.
	 */
	private static function linkToPage(string $uri, int $target): string {
		$count  = 0;
		$linked = (string)preg_replace('/([?&]_?page=)[^&]*/', '${1}'.$target, $uri, -1, $count);
		if ($count > 0) {
			return $linked;
		}

		$separator = '?';
		if (str_contains($linked, '?') === true) {
			$separator = '&';
		}

		return $linked.$separator.'page='.$target;
	}//end linkToPage()

	/**
	 * One object's history for a non-admin on the object API route, when they may read the object.
	 *
	 * @param ObjectRef $ref The register, the schema and the object ID or UUID, as the route names them.
	 *
	 * @return JSONResponse 200 with the redacted page, 404 when the object is not readable to this caller,
	 *                      or the doelbinding refusal.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
	 */
	private function logsForReader(ObjectRef $ref): JSONResponse {
		try {
			$page = $this->historyForReaders->page(ref: $ref, params: $this->readerPageParams());
		} catch (ReadPurposeRefusalInterface $refusal) {
			return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
		} catch (MultipleObjectsReturnedException $e) {
			// The 409 an administrator gets on this route (#4037), not a 500.
			return $this->ambiguousIdentifier(id: $ref->id);
		}

		if ($page === null) {
			// The answer the object GET gives a caller who may not read the object.
			return new JSONResponse(data: ['message' => 'Object not found'], statusCode: 404);
		}

		return new JSONResponse(data: $page);
	}//end logsForReader()

	/**
	 * The paging, filter, sort and search parameters of a reader's history page, from the listing config.
	 *
	 * @return array{limit: mixed, offset: mixed, page: mixed, filters: mixed, sort: mixed, search: mixed}
	 */
	private function readerPageParams(): array {
		$config = $this->listingConfig();
		$query  = $config['query'];

		return [
			'limit' => $query->limit,
			'offset' => $query->offset,
			'page' => $config['page'],
			'filters' => $query->filters,
			'sort' => $query->sort,
			'search' => $config['search'],
		];
	}//end readerPageParams()

	/**
	 * Export audit trail logs in specified format
	 *
	 * Admin-only at the framework level (no @NoAdminRequired). Body
	 * `requireAdmin()` stays as defence-in-depth.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with export data or error
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function export(): JSONResponse {
		$denial = $this->requireAdmin();
		if ($denial !== null) {
			return $denial;
		}

		// Get export specific parameters.
		$format = $this->request->getParam('format', 'csv');
		$includeChanges = filter_var($this->request->getParam('includeChanges', true), FILTER_VALIDATE_BOOLEAN);

		if ($this->wantsCursor() === true || $this->pageFilters() !== []) {
			return $this->exportPage(format: (string)$format, includeChanges: $includeChanges);
		}

		return $this->exportAll(format: $format, exportConfig: $this->exportAllConfig(includeChanges: $includeChanges));
	}//end export()

	/**
	 * The export configuration of an unfiltered export: the list filters and search of
	 * the request, and whether changes and metadata are included.
	 *
	 * @param bool $includeChanges Whether the changes are included.
	 *
	 * @return array<string, mixed> The export configuration.
	 */
	private function exportAllConfig(bool $includeChanges): array {
		$params = $this->extractRequestParameters();

		return [
			'filters' => $params['filters'],
			'search' => $params['search'],
			'includeChanges' => $includeChanges,
			'includeMetadata' => filter_var($this->request->getParam('includeMetadata', false), FILTER_VALIDATE_BOOLEAN),
		];
	}//end exportAllConfig()

	/**
	 * Export every matching entry in one answer.
	 *
	 * @param mixed $format       The export format.
	 * @param array $exportConfig The filters, search and include flags of the export.
	 *
	 * @return JSONResponse The export, or 400 for an unknown format, or 500.
	 */
	private function exportAll(mixed $format, array $exportConfig): JSONResponse {
		try {
			// Export logs using service.
			$exportResult = $this->logService->exportLogs(format: $format, config: $exportConfig);

			return new JSONResponse(data: ['success' => true, 'data' => self::exportData(exportResult: $exportResult)]);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(
				data: [
					'error' => 'Invalid export format: ' . $e->getMessage(),
				],
				statusCode: 400
			);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Export failed');
		}//end try
	}//end exportAll()

	/**
	 * The `data` of an export answer: the content, its file name, content type and size in bytes.
	 *
	 * @param array $exportResult The log service's export result.
	 *
	 * @return array{content: mixed, filename: mixed, contentType: mixed, size: int}
	 */
	private static function exportData(array $exportResult): array {
		$content     = $exportResult['content'];
		$contentSize = 0;
		if (is_string($content) === true) {
			$contentSize = strlen($content);
		}

		return [
			'content' => $content,
			'filename' => $exportResult['filename'],
			'contentType' => $exportResult['contentType'],
			'size' => $contentSize,
		];
	}//end exportData()

	/**
	 * Export the audit page's filtered list, with the chain fields on every row.
	 *
	 * Up to AuditTrailExportJob::INLINE_LIMIT rows the file is answered in the
	 * request; past it the export is queued and the requester is notified
	 * when the file is in their Files (202).
	 *
	 * @param string $format         csv, json, xml or txt.
	 * @param bool   $includeChanges Whether to include the change summary.
	 *
	 * @return JSONResponse The file, a 202 for a queued export, or a refusal.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-filtered-audit-list-exports-with-its-hash-chain
	 */
	private function exportPage(string $format, bool $includeChanges): JSONResponse {
		$filters = $this->pageFilters();
		$search = ($this->request->getParam('search') ?? $this->request->getParam('_search'));

		try {
			$outcome = $this->auditPage->export(
				query: $this->auditPage->query(filters: $filters, search: $search),
				format: $format,
				includeChanges: $includeChanges,
				actor: $this->userSession->getUser()?->getUID()
			);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if ($outcome['queued'] === true) {
			return $this->queuedExportResponse();
		}

		return $this->inlineExportResponse(outcome: $outcome);
	}//end exportPage()

	/**
	 * The 202 of an export too large to answer in the request.
	 *
	 * @return JSONResponse Says the file arrives in the requester's Files.
	 */
	private function queuedExportResponse(): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'queued' => true,
				'message' => sprintf(
					'More than %d entries match. The export runs in the background and you get a notification when the file is in your Files under "%s".',
					ComplianceJobHandlesInterface::AUDIT_TRAIL_EXPORT_INLINE_LIMIT,
					ComplianceJobHandlesInterface::AUDIT_TRAIL_EXPORT_FOLDER
				),
			],
			statusCode: Http::STATUS_ACCEPTED
		);
	}//end queuedExportResponse()

	/**
	 * The file of an export answered in the request.
	 *
	 * @param array $outcome The export outcome: its `file` and `rows`.
	 *
	 * @return JSONResponse The file content, name, type, size and row count.
	 */
	private function inlineExportResponse(array $outcome): JSONResponse {
		$file = $outcome['file'];

		return new JSONResponse(
			data: [
				'success' => true,
				'data' => [
					'content' => $file['content'],
					'filename' => $file['filename'],
					'contentType' => $file['contentType'],
					'size' => strlen((string)$file['content']),
					'rows' => $outcome['rows'],
				],
			]
		);
	}//end inlineExportResponse()

	/**
	 * Reject audit trail deletion (immutability enforcement).
	 *
	 * @param int $id The audit trail ID
	 *
	 * @return JSONResponse HTTP 405 Method Not Allowed
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Immutability stub: returns HTTP 405 unconditionally and
	 *   performs no object read or write, so there is no per-object resource to guard.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $id is required by the OCP Controller
	 *   route contract; the method intentionally ignores it to enforce immutability.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 */
	public function destroy(int $id): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Audit trail entries cannot be deleted'],
			statusCode: Http::STATUS_METHOD_NOT_ALLOWED
		);
	}//end destroy()

	/**
	 * Reject audit trail bulk deletion (immutability enforcement).
	 *
	 * @return JSONResponse HTTP 405 Method Not Allowed
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Immutability stub: returns HTTP 405 unconditionally and
	 *   performs no object read or write, so there is no per-object resource to guard.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 */
	public function destroyMultiple(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Audit trail entries cannot be deleted'],
			statusCode: Http::STATUS_METHOD_NOT_ALLOWED
		);
	}//end destroyMultiple()

	/**
	 * Refuse to clear the audit trail: entries cannot be deleted, not even all at once (#1774).
	 *
	 * The route stays so a caller hears why, with the same 405 as destroy()
	 * and destroyMultiple(). Ruben's decision (8 Dec 2026): no clear-all.
	 *
	 * @return JSONResponse A 405.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-has-no-clear-all-req-immu-002
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function clearAll(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Audit trail entries cannot be deleted'],
			statusCode: Http::STATUS_METHOD_NOT_ALLOWED
		);
	}//end clearAll()

	/**
	 * Report hash-chain seal coverage without verifying it.
	 *
	 * Backs the log-integrity card in admin settings. Separate from verify()
	 * because they cost wildly different amounts: this is three COUNT queries,
	 * verify() rehashes the entire table. Binding the page to verify() would
	 * make opening settings an expensive operation, and would tempt an admin to
	 * stop opening it.
	 *
	 * Open to administrators and the auditor group an administrator names
	 * (#2001): @NoAdminRequired lets the call through to `requireAuditorOrAdmin()`.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Seal coverage counts.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function integrity(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		try {
			return new JSONResponse(data: $this->auditHashService->getIntegrityStatus());
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Integrity status failed');
		}

	}//end integrity()

	/**
	 * Verify the integrity of the audit trail hash chain.
	 *
	 * Open to administrators and the auditor group an administrator names
	 * (#2001): @NoAdminRequired lets the call through to `requireAuditorOrAdmin()`.
	 * Validates the tenant-wide audit hash chain across all
	 * registers/schemas; reading the result changes nothing.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Verification result with valid/invalid status
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function verify(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		$fromInt = $this->intParamOrNull(name: 'from');
		$toInt   = $this->intParamOrNull(name: 'to');

		try {
			$result = $this->auditHashService->verifyChain($fromInt, $toInt);
			return new JSONResponse(data: $result);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Verification failed');
		}
	}//end verify()

	/**
	 * A request parameter as an integer, or null when the request does not carry it.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return int|null The value.
	 */
	private function intParamOrNull(string $name): ?int {
		$value = $this->request->getParam($name);
		if ($value === null) {
			return null;
		}

		return (int)$value;
	}//end intParamOrNull()

	/**
	 * Get the processing-activities (Dutch: verwerkingsregister) overview.
	 *
	 * Returns distinct processing activities from the audit trail with counts
	 * and date ranges, for GDPR Art 30 compliance.
	 *
	 * Renamed from `verwerkingsregister()` by the `verwerkingsregister-i18n` change.
	 *
	 * Open to administrators and the auditor group an administrator names
	 * (#2001): @NoAdminRequired lets the call through to `requireAuditorOrAdmin()`.
	 * The counts cover every entry of
	 * the trail, whichever organisation it belongs to, and `organisationId`
	 * names any organisation.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse List of processing activities
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Large OCP/NC annotation block
	 *   (@NoAdminRequired, @NoCSRFRequired, @psalm-return) inflates the reported line
	 *   count; the actual executable body is 12 lines.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 * @spec openspec/specs/verwerkingsregister-api/spec.md#requirement-the-instance-wide-audit-reads-are-admin-only
	 */
	public function processingActivities(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		$organisationId = $this->request->getParam('organisationId');

		try {
			$results = $this->auditTrailMapper->getProcessingActivities($organisationId);
			return new JSONResponse(data: $results);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to retrieve processing activities');
		}
	}//end processingActivities()

	/**
	 * Handle a data subject access request (Dutch: inzageverzoek, Art 15 AVG).
	 *
	 * Searches audit trail entries by identifier in the changed JSON field,
	 * grouped by schema. Distinct from `DsarController::access()`, which
	 * searches the PII entity index rather than audit-trail entries.
	 *
	 * Renamed from `inzageverzoek()` by the `verwerkingsregister-i18n` change.
	 *
	 * Open to administrators and the auditor group an administrator names
	 * (#2001): @NoAdminRequired lets the call through to `requireAuditorOrAdmin()`.
	 * The search runs over every entry of the trail and answers whole rows,
	 * so it is the instance-wide index by another door. A non-admin reads the entries of the objects they may read through
	 * `GET /api/audit-trails/readable?search=`.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Matching audit trail entries grouped by schema
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 * @spec openspec/specs/verwerkingsregister-api/spec.md#requirement-the-instance-wide-audit-reads-are-admin-only
	 */
	public function subjectAuditTrail(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		$identifier = $this->request->getParam('identifier');

		if ($identifier === null || $identifier === '') {
			return new JSONResponse(
				data: ['error' => 'identifier parameter is required'],
				statusCode: 400
			);
		}

		return $this->subjectTrailResponse(identifier: $identifier);
	}//end subjectAuditTrail()

	/**
	 * The masked trail of one subject, or the API error when the lookup fails.
	 *
	 * @param string $identifier The subject identifier (BSN, KvK, e-mail, ...).
	 *
	 * @return JSONResponse The trail or the error.
	 */
	private function subjectTrailResponse(string $identifier): JSONResponse {
		try {
			return new JSONResponse(data: $this->maskedSubjectTrail(identifier: $identifier));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Subject audit-trail lookup failed');
		}
	}//end subjectTrailResponse()

	/**
	 * A subject's audit trail, each schema's rows masked.
	 *
	 * Explicit-reveal values leave masked here as on every trail route. The
	 * mapper answers raw rows grouped by schema id, `changed` as JSON text.
	 *
	 * @param mixed $identifier The subject identifier.
	 *
	 * @return array Schema id => rows.
	 */
	private function maskedSubjectTrail(mixed $identifier): array {
		$results = $this->auditTrailMapper->findByIdentifier($identifier);
		foreach ($results as $schemaId => $rows) {
			if (is_array($rows) === true) {
				$results[$schemaId] = $this->logService->maskExplicitReveal(entries: $rows);
			}
		}

		return $results;
	}//end maskedSubjectTrail()
}//end class
