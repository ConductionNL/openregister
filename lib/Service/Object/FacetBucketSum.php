<?php

/**
 * FacetBucketSum: add the facets of two disjoint sets of objects.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-facets-of-a-content-search-count-both-arms
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Adds the facets of a second, disjoint set of objects to a first.
 *
 * A facet is a node with `buckets` (each `key`, `results`, `label`) and an
 * optional `missing.results`; facets nest under keys such as `@self`. Buckets
 * with the same key add their counts, a bucket only the second set has is
 * appended, and a facet only the second set has is taken as it is. Only valid
 * for disjoint sets: an object in both would be counted twice.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-facets-of-a-content-search-count-both-arms
 */
final class FacetBucketSum {

	/**
	 * The facets of both sets.
	 *
	 * @param array<mixed> $facets The facets of the first set.
	 * @param array<mixed> $more   The facets of the second set.
	 *
	 * @return array<mixed> The facets of the union.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-facets-of-a-content-search-count-both-arms
	 */
	public function sum(array $facets, array $more): array {
		if (isset($facets['buckets']) === true && is_array($facets['buckets']) === true
			&& is_array($more['buckets'] ?? null) === true
		) {
			return $this->sumFacet(facet: $facets, more: $more);
		}

		foreach ($more as $key => $value) {
			if (array_key_exists($key, $facets) === false) {
				$facets[$key] = $value;
				continue;
			}

			if (is_array($facets[$key]) === true && is_array($value) === true) {
				$facets[$key] = $this->sum(facets: $facets[$key], more: $value);
			}
		}

		return $facets;
	}//end sum()

	/**
	 * One facet of both sets: buckets added by key, missing counts added.
	 *
	 * @param array<mixed> $facet The facet of the first set.
	 * @param array<mixed> $more  The same facet of the second set.
	 *
	 * @return array<mixed> The facet of the union.
	 */
	private function sumFacet(array $facet, array $more): array {
		$position = [];
		foreach ($facet['buckets'] as $index => $bucket) {
			$position[$this->keyOf(bucket: $bucket)] = $index;
		}

		foreach ($more['buckets'] as $bucket) {
			$key = $this->keyOf(bucket: $bucket);
			if (isset($position[$key]) === false) {
				$position[$key]      = count($facet['buckets']);
				$facet['buckets'][] = $bucket;
				continue;
			}

			foreach (['results', 'count'] as $counter) {
				if (isset($bucket[$counter]) === true && is_numeric($bucket[$counter]) === true) {
					$facet['buckets'][$position[$key]][$counter] = (int)($facet['buckets'][$position[$key]][$counter] ?? 0) + (int)$bucket[$counter];
				}
			}
		}

		if (is_numeric($more['missing']['results'] ?? null) === true) {
			$facet['missing']['results'] = (int)($facet['missing']['results'] ?? 0) + (int)$more['missing']['results'];
		}

		return $facet;
	}//end sumFacet()

	/**
	 * A bucket's key as a string that tells every key apart.
	 *
	 * @param mixed $bucket The bucket.
	 *
	 * @return string
	 */
	private function keyOf(mixed $bucket): string {
		$key = null;
		if (is_array($bucket) === true) {
			$key = ($bucket['key'] ?? null);
		}

		return (string)json_encode($key);
	}//end keyOf()
}//end class
