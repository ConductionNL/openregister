<?php

/**
 * FacetEntry carries the missing bucket into the standardised facet response.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/search-quality-operators-and-facets/specs/faceting-configuration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\FacetEntry;
use PHPUnit\Framework\TestCase;

final class FacetEntryMissingBucketTest extends TestCase {
	private function entry(): FacetEntry {
		$definition = [
			'title' => 'Result type',
			'description' => 'object field: resultType',
			'data_type' => 'string',
			'index_field' => 'resultType',
			'index_type' => 'string',
			'enabled' => true,
		];

		return (new FacetEntry(name: 'resultType', definition: $definition))->from(source: 'object', queryParameter: 'resultType')->placed(order: 1);
	}

	public function testTheMissingBucketIsCountedBesideTheValueBuckets(): void {
		$data = $this->entry()->build(facetData: [
			'type' => 'terms',
			'buckets' => [['key' => 'toegekend', 'results' => 3], ['key' => 'afgewezen', 'results' => 2]],
			'missing' => ['results' => 2],
		])['data'];

		$this->assertSame(['count' => 2], $data['missing']);
		$this->assertSame(['toegekend', 'afgewezen'], array_column($data['buckets'], 'value'));
		$this->assertSame(2, $data['total_count'], 'the missing bucket is not one of the value buckets');
	}

	public function testAnEmptyMissingBucketReadsZero(): void {
		$data = $this->entry()->build(facetData: ['type' => 'terms', 'buckets' => [], 'missing' => ['results' => 0]])['data'];

		$this->assertSame(['count' => 0], $data['missing']);
	}

	public function testAFacetComputedWithoutAMissingBucketHasNone(): void {
		$data = $this->entry()->build(facetData: ['type' => 'date_histogram', 'buckets' => [['key' => '2026-12', 'results' => 1]]])['data'];

		$this->assertArrayNotHasKey('missing', $data);
	}
}
