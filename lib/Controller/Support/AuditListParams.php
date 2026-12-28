<?php

/**
 * OpenRegister audit list parameters
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTimeZone;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCP\IRequest;
use Psr\Log\NullLogger;

/**
 * Reads the audit-trail list parameters from a request: paging, sorting, filters, period and category.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditListParams {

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

	/**
	 * The request.
	 *
	 * @var IRequest
	 */
	private readonly IRequest $request;

	/**
	 * Reads the period bounds.
	 *
	 * @var DateTimeNormalizerInterface
	 */
	private readonly DateTimeNormalizerInterface $dates;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request The request to read.
	 * @param DateTimeNormalizerInterface $dates   Reads the period bounds.
	 */
	public function __construct(
		IRequest $request,
		DateTimeNormalizerInterface $dates = new DateTimeNormalizer(logger: new NullLogger()),
	) {
		$this->request = $request;
		$this->dates   = $dates;
	}//end __construct()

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
	public function extractRequestParameters(): array {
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
	public function buildFiltersFromParams(array $params): array {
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
	public function listScope(array $filters): array {
		$params = $this->request->getParams();
		unset($filters['dateFrom'], $filters['dateTo']);

		foreach (['register', 'schema'] as $key) {
			$value = ($params[$key] ?? null);
			if (is_scalar($value) === true && ctype_digit((string) $value) === true) {
				$filters[$key] = (int) $value;
			}
		}

		$bounds = $this->periodBounds(params: $params);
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
	private function periodBounds(array $params): array {
		$bounds = [];
		$from   = trim((string) ($params['dateFrom'] ?? $params['from'] ?? ''));
		if ($from !== '') {
			$bounds['gte'] = $this->periodBound(value: $from, endOfDay: false);
		}

		$till = trim((string) ($params['dateTo'] ?? $params['to'] ?? ''));
		if ($till !== '') {
			$bounds['lte'] = $this->periodBound(value: $till, endOfDay: true);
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
	private function periodBound(string $value, bool $endOfDay): string {
		$date = $this->dates->normalize(value: $value);
		if ($date === null) {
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
	public function wantsCursor(): bool {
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
	public function pageFilters(): array {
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
	public static function withActionPrefix(array $filters): array {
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
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
	 */
	public function requestedCategory(): ?string {
		$asked = $this->request->getParam('category');
		if ($asked === null || $asked === '') {
			return AuditCategory::DOMAIN;
		}

		if (AuditCategory::isCategory(value: $asked) === false) {
			return null;
		}

		return $asked;
	}//end requestedCategory()
}//end class
