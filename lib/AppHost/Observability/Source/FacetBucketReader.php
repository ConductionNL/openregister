<?php

/**
 * FacetBucketReader — the values in a facet answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Observability\Source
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

namespace OCA\OpenRegister\AppHost\Observability\Source;

/**
 * Reads the bucket values of one field out of a facet answer.
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.2
 */
final class FacetBucketReader {

	/**
	 * The non-empty bucket values of one field in a facet answer, as strings.
	 *
	 * @param array<string, mixed> $facets The facet answer.
	 * @param string               $field  The faceted field.
	 *
	 * @return array<int, string> Distinct values.
	 */
	public function valuesOf(array $facets, string $field): array {
		return $this->bucketValues(buckets: $this->bucketsOf(facets: $facets, field: $field));
	}//end valuesOf()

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
	public function bucketsOf(array $facets, string $field): array {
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
	public function bucketValues(array $buckets): array {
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
