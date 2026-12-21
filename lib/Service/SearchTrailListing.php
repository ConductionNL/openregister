<?php

/**
 * OpenRegister SearchTrailListing
 *
 * The paged and single read of search trails, with register and schema names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Lists search trails page by page, or reads one, each named after its
 * register and schema.
 *
 * Built by {@see SearchTrailService}.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
 */
final class SearchTrailListing {

	/**
	 * Turns request parameters into the query.
	 *
	 * @var SearchTrailQueryConfig
	 */
	private readonly SearchTrailQueryConfig $queryConfig;

	/**
	 * Constructor.
	 *
	 * @param SearchTrailMapperInterface $mapper       The search trail store.
	 * @param SearchTrailNameEnricher    $nameEnricher Names the registers and schemas of the trails.
	 */
	public function __construct(
		private readonly SearchTrailMapperInterface $mapper,
		private readonly SearchTrailNameEnricher $nameEnricher,
	) {
		$this->queryConfig = new SearchTrailQueryConfig();
	}//end __construct()

	/**
	 * Get paginated search trail logs
	 *
	 * @param array $config Configuration array containing:
	 *                      - limit: Maximum number of results to return
	 *                      - offset: Number of results to skip
	 *                      - page: Page number (alternative to offset)
	 *                      - filters: Filter criteria
	 *                      - sort: Sort criteria
	 *                      - search: Search term
	 *                      - from: Start date filter
	 *                      - to: End date filter
	 *
	 * @return (array|float|int)[]
	 *
	 * @psalm-return array{results: array, total: int, page: float|int<1, max>, pages: int, limit: int<1, max>, offset: int}
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
	 */
	public function page(array $config = []): array {
		$query = $this->queryConfig->process(config: $config);
		$enrichedTrails = $this->nameEnricher->enrich(trails: $this->findTrails(query: $query));
		$total = $this->countTrails(query: $query);

		return [
			'results' => $enrichedTrails,
			'total' => $total,
			'page' => $query['page'],
			'pages' => $this->calculatePages(total: $total, limit: $query['limit']),
			'limit' => $query['limit'],
			'offset' => $query['offset'],
		];
	}//end page()

	/**
	 * Get a specific search trail by ID
	 *
	 * @param int $id The search trail ID
	 *
	 * @return SearchTrail The search trail entity
	 *
	 * @throws DoesNotExistException If the search trail is not found
	 *
	 * @spec exclude Thin find-by-id then name-enrich of a single trail; no analytics or orchestration.
	 */
	public function one(int $id): SearchTrail {
		$trail = $this->mapper->find($id);

		// Enrich single trail with register and schema names.
		$enrichedTrails = $this->nameEnricher->enrich(trails: [$trail]);

		return $enrichedTrails[0];
	}//end one()

	/**
	 * Fetch one page of trails for processed query parameters.
	 *
	 * @param array $query Processed configuration
	 *
	 * @return SearchTrail[]
	 */
	private function findTrails(array $query): array {
		return $this->mapper->findAll(
			query: new ListQuery(limit: ($query['limit'] ?? ListQuery::UNBOUNDED), offset: $query['offset'], sort: $query['sort']),
			criteria: $this->criteria(query: $query)
		);
	}//end findTrails()

	/**
	 * The filters, search term and created window of processed query parameters.
	 *
	 * @param array $query Processed configuration
	 *
	 * @return SearchTrailCriteria
	 */
	private function criteria(array $query): SearchTrailCriteria {
		return new SearchTrailCriteria(
			filters: $query['filters'],
			search: $query['search'],
			from: $query['from'],
			to: $query['to']
		);
	}//end criteria()

	/**
	 * Count all trails matching processed query parameters.
	 *
	 * @param array $query Processed configuration
	 *
	 * @return int
	 */
	private function countTrails(array $query): int {
		return $this->mapper->count(criteria: $this->criteria(query: $query));
	}//end countTrails()

	/**
	 * Calculate total number of pages
	 *
	 * @param int $total Total number of items
	 * @param int $limit Items per page
	 *
	 * @return int Total number of pages
	 */
	private function calculatePages(int $total, int $limit): int {
		if ($limit <= 0) {
			return 0;
		}

		return (int)ceil($total / $limit);
	}//end calculatePages()
}//end class
