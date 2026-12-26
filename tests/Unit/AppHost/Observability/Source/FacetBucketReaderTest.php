<?php

/**
 * Unit test for reading facet buckets out of an object search answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source;

use OCA\OpenRegister\AppHost\Observability\Source\FacetBucketReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The reader finds a field's buckets in each of the facet shapes the search can answer with,
 * and turns them into string values, skipping empty ones.
 */
#[CoversClass(FacetBucketReader::class)]
class FacetBucketReaderTest extends TestCase {

	/**
	 * The unit under test.
	 *
	 * @var FacetBucketReader
	 */
	private FacetBucketReader $reader;

	/**
	 * Build the reader.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader = new FacetBucketReader();
	}//end setUp()

	/**
	 * Buckets under `facets.<field>.data.buckets` are read.
	 *
	 * @return void
	 */
	public function testReadsNestedDataBuckets(): void {
		$facets = ['facets' => ['status' => ['data' => ['buckets' => [['key' => 'open'], ['key' => 'closed']]]]]];

		$this->assertSame(['open', 'closed'], $this->reader->valuesOf(facets: $facets, field: 'status'));
	}//end testReadsNestedDataBuckets()

	/**
	 * The underscore-prefixed metadata field is found inside and outside `facets`.
	 *
	 * @return void
	 */
	public function testReadsUnderscoreFieldInsideAndOutsideFacets(): void {
		$inside = ['facets' => ['_register' => ['buckets' => [['value' => 7]]]]];
		$outside = ['_register' => ['buckets' => [['value' => 8]]]];

		$this->assertSame(['7'], $this->reader->valuesOf(facets: $inside, field: 'register'));
		$this->assertSame(['8'], $this->reader->valuesOf(facets: $outside, field: 'register'));
	}//end testReadsUnderscoreFieldInsideAndOutsideFacets()

	/**
	 * A field directly at the top level is read when nothing else matches.
	 *
	 * @return void
	 */
	public function testReadsTopLevelField(): void {
		$facets = ['type' => ['buckets' => [['key' => 'zaak']]]];

		$this->assertSame([['key' => 'zaak']], $this->reader->bucketsOf(facets: $facets, field: 'type'));
	}//end testReadsTopLevelField()

	/**
	 * The listed field wins over the same field at the top level.
	 *
	 * @return void
	 */
	public function testListedFieldWinsOverTopLevel(): void {
		$facets = [
			'facets' => ['type' => ['buckets' => [['key' => 'listed']]]],
			'type'   => ['buckets' => [['key' => 'top']]],
		];

		$this->assertSame(['listed'], $this->reader->valuesOf(facets: $facets, field: 'type'));
	}//end testListedFieldWinsOverTopLevel()

	/**
	 * A missing field, or a `facets` entry that is not an array, gives no buckets.
	 *
	 * @return void
	 */
	public function testMissingFieldGivesNoBuckets(): void {
		$this->assertSame([], $this->reader->bucketsOf(facets: ['facets' => 'none'], field: 'status'));
		$this->assertSame([], $this->reader->valuesOf(facets: [], field: 'status'));
	}//end testMissingFieldGivesNoBuckets()

	/**
	 * `value` is preferred over `key`; null and empty values are skipped.
	 *
	 * @return void
	 */
	public function testBucketValuesPreferValueAndSkipEmpty(): void {
		$buckets = [
			['value' => 'a', 'key' => 'ignored'],
			['key' => 'b'],
			['value' => ''],
			['value' => null],
			['count' => 3],
			['key' => 0],
		];

		$this->assertSame(['a', 'b', '0'], $this->reader->bucketValues(buckets: $buckets));
	}//end testBucketValuesPreferValueAndSkipEmpty()
}//end class
