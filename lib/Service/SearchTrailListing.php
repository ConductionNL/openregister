<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Lists and reads search trails: query processing, paging and register and schema names.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
 */
final class SearchTrailListing {

	/**
	 * Turns request parameters into mapper arguments.
	 *
	 * @var SearchTrailQueryConfig
	 */
	private readonly SearchTrailQueryConfig $queryConfig;

	/**
	 * Adds register and schema names to trails.
	 *
	 * @var SearchTrailNameEnricher
	 */
	private readonly SearchTrailNameEnricher $nameEnricher;

	/**
	 * @param SearchTrailMapperInterface $searchTrailMapper The trail rows.
	 * @param RegisterMapperInterface    $registerMapper    Names the registers of the trails.
	 * @param SchemaMapperInterface      $schemaMapper      Names the schemas of the trails.
	 */
	public function __construct(
		private readonly SearchTrailMapperInterface $searchTrailMapper,
		RegisterMapperInterface $registerMapper,
		SchemaMapperInterface $schemaMapper,
	) {
		$this->queryConfig  = new SearchTrailQueryConfig();
		$this->nameEnricher = new SearchTrailNameEnricher(registerMapper: $registerMapper, schemaMapper: $schemaMapper);
	}//end __construct()

	/**
	 * One page of trails with the total and the paging.
	 *
	 * @param array $config Query parameters: limit, offset, page, filters, sort, search, from, to.
	 *
	 * @return array{results: array, total: int, page: float|int, pages: int, limit: int, offset: int}
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
	 */
	public function page(array $config): array {
		$query          = $this->queryConfig->process(config: $config);
		$enrichedTrails = $this->nameEnricher->enrich(trails: $this->findTrails(query: $query));
		$total          = $this->countTrails(query: $query);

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
	 * One trail by id, with register and schema names.
	 *
	 * @param int $id The search trail ID.
	 *
	 * @return SearchTrail The trail.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
	 */
	public function one(int $id): SearchTrail {
		$trail = $this->searchTrailMapper->find($id);

		return $this->nameEnricher->enrich(trails: [$trail])[0];
	}//end one()

	/**
	 * Fetch one page of trails for processed query parameters.
	 *
	 * @param array $query Processed configuration
	 *
	 * @return SearchTrail[]
	 */
	private function findTrails(array $query): array {
		return $this->searchTrailMapper->findAll(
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
		return $this->searchTrailMapper->count(criteria: $this->criteria(query: $query));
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
