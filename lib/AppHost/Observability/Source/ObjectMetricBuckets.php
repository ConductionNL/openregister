<?php

/**
 * OpenRegister AppHost — Object Metric Buckets
 *
 * Turns an object metric's `groupBy` JSON fields into labelled buckets, one per
 * distinct value, discovered through OpenRegister's facet layer (no JSON SQL).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Observability\Source
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Observability\Source;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Splits an object-metric query into one labelled bucket per group-by value, using OR's facet layer.
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.2
 */
final class ObjectMetricBuckets {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService OR object service (facets).
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Expand group-by fields into labelled buckets. For each field we facet
	 * every bucket so far to discover its distinct values, and split it into
	 * one bucket per value, pinned as an equality filter. Buckets keep the
	 * depth-first order of the fields and values. Pure OR aggregation: no
	 * JSON SQL here.
	 *
	 * @param array<string, mixed> $baseQuery Base query.
	 * @param string[]             $groupBy   Group-by JSON fields.
	 *
	 * @return array<int, array{query: array<string, mixed>, labels: array<string, string>}>
	 *
	 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.2
	 */
	public function bucketsFor(array $baseQuery, array $groupBy): array {
		$buckets = [['query' => $baseQuery, 'labels' => []]];
		foreach ($groupBy as $groupField) {
			$buckets = $this->split(buckets: $buckets, groupField: $groupField);
		}

		return $buckets;
	}//end bucketsFor()

	/**
	 * Split every bucket into one bucket per distinct value of a field.
	 *
	 * @param array<int, array{query: array<string, mixed>, labels: array<string, string>}> $buckets    The buckets so far.
	 * @param string                                                                          $groupField The field to split on.
	 *
	 * @return array<int, array{query: array<string, mixed>, labels: array<string, string>}>
	 */
	private function split(array $buckets, string $groupField): array {
		$children = [];
		foreach ($buckets as $bucket) {
			foreach ($this->facetValues(query: $bucket['query'], field: $groupField) as $bucketValue) {
				$scoped = $bucket['query'];
				$scoped[$groupField] = $bucketValue;
				$children[] = ['query' => $scoped, 'labels' => ($bucket['labels'] + [$groupField => (string)$bucketValue])];
			}
		}

		return $children;
	}//end split()

	/**
	 * Discover the distinct values of a field via OR's facet layer.
	 *
	 * @param array<string, mixed> $query Current query.
	 * @param string $field Field to facet.
	 *
	 * @return array<int, string> Distinct values.
	 */
	private function facetValues(array $query, string $field): array {
		$facetQuery = $query;
		$facetQuery['_facets'] = [$field => ['type' => 'terms']];

		$facets = $this->objectService->getFacetsForObjects(query: $facetQuery);

		return $this->bucketValues(buckets: $this->bucketsOf(facets: $facets, field: $field));
	}//end facetValues()

	/**
	 * The buckets of one field in a facet answer.
	 *
	 * FacetHandler answers { "facets": { "<field>": { data: { buckets: [{value,count}] } } } }
	 * (a metadata field is listed as "_<field>"). Reading the top level instead found no
	 * node, so every grouped metric emitted no samples at all (#2308). The top-level
	 * shapes stay accepted for a facet layer that answers without the envelope.
	 *
	 * @param array<string, mixed> $facets The facet answer.
	 * @param string               $field  The faceted field.
	 *
	 * @return array<int, array<string, mixed>> The buckets, empty when the field has none.
	 */
	private function bucketsOf(array $facets, string $field): array {
		$listed = $facets['facets'] ?? [];
		if (is_array($listed) === false) {
			$listed = [];
		}

		$node = $listed[$field] ?? $listed['_' . $field] ?? $facets['_' . $field] ?? $facets[$field] ?? null;
		return $node['data']['buckets'] ?? $node['buckets'] ?? [];
	}//end bucketsOf()

	/**
	 * The non-empty values of facet buckets, as strings.
	 *
	 * @param array<int, array<string, mixed>> $buckets The buckets.
	 *
	 * @return array<int, string> Distinct values.
	 */
	private function bucketValues(array $buckets): array {
		$values = [];
		foreach ($buckets as $bucket) {
			$value = $bucket['value'] ?? $bucket['key'] ?? null;
			if ($value !== null && $value !== '') {
				$values[] = (string)$value;
			}
		}

		return $values;
	}//end bucketValues()
}//end class
