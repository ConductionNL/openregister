<?php

/**
 * OpenRegister KanbanColumnDiscovery
 *
 * Resolves the schema a kanban board groups on and refuses a grouping the
 * caller may not read.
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
 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;

/**
 * The columns of a kanban board that declares none: the distinct values the facet machinery observes.
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
 */
class KanbanColumnDiscovery {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object service scoped to the board
	 * @param LoggerInterface           $logger  Logger for error tracking
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Discover the distinct observed values of a field via the existing
	 * facet machinery (never a bespoke "SELECT DISTINCT" query, and never a
	 * full-table scan — facets are computed over the existing search index).
	 *
	 * @param string $groupByField The property whose distinct values are the columns
	 * @param array<string, mixed> $baseQuery Base object query (filters/sort) to scope discovery
	 *
	 * @return array<int, mixed> The distinct observed values
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
	 */
	public function values(string $groupByField, array $baseQuery): array {
		try {
			$facetQuery = $baseQuery;
			$facetQuery['_facets'] = [$groupByField => ['type' => 'terms']];
			$facets = $this->objects->getFacetsForObjects(query: $facetQuery);
		} catch (\Throwable $e) {
			$this->logger->error(
				message: '[ViewPresentationService] Failed to discover distinct kanban column values: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'groupByField' => $groupByField]
			);
			return [];
		}

		return $this->bucketValues(facets: $facets, field: $groupByField);
	}//end values()

	/**
	 * The non-null bucket values (or keys) of one field's terms facet.
	 *
	 * @param array<string, mixed> $facets       The facets answer.
	 * @param string               $field  The faceted field.
	 *
	 * @return array<int, mixed>
	 */
	private function bucketValues(array $facets, string $field): array {
		$buckets = $facets['facets'][$field]['data']['buckets'] ?? $facets['facets'][$field]['buckets'] ?? [];
		$values = array_map(static fn ($bucket) => $bucket['value'] ?? $bucket['key'] ?? null, $buckets);

		return array_values(array_filter($values, static fn ($value) => $value !== null));
	}//end bucketValues()
}//end class
