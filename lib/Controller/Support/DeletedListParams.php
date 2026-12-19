<?php

/**
 * DeletedListParams — the paging, sort, search and filter params of the deleted-objects list.
 *
 * Reads `limit`/`offset`/`page` (with their `_`-prefixed aliases), `sort`/`order`, `search` and
 * the remaining free filters from the request, exactly as `GET /api/deleted` has always read them.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IRequest;

/**
 * The request params of the deleted-objects list, as one array.
 */
final class DeletedListParams {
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
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Helper method to extract request parameters for deleted objects
	 *
	 * @return array Request parameters including pagination and filters
	 */
	public function extractRequestParameters(): array {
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
}//end class
