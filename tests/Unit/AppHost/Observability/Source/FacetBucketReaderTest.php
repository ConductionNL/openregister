<?php

/**
 * Unit tests for FacetBucketReader: finding a field's buckets in every facet shape and reading their values.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source;

use OCA\OpenRegister\AppHost\Observability\Source\FacetBucketReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * bucketsOf() per facet shape, bucketValues() per bucket shape, and valuesOf() end to end.
 */
class FacetBucketReaderTest extends TestCase {

	/**
	 * Facet shapes that hold the field's buckets.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function shapes(): array {
		$buckets = [['value' => 'open']];
		return [
			'listed, data.buckets'      => [['facets' => ['status' => ['data' => ['buckets' => $buckets]]]]],
			'listed, buckets'           => [['facets' => ['status' => ['buckets' => $buckets]]]],
			'listed under _field'       => [['facets' => ['_status' => ['buckets' => $buckets]]]],
			'top level under _field'    => [['_status' => ['data' => ['buckets' => $buckets]]]],
			'top level under the field' => [['status' => ['buckets' => $buckets]]],
			'facets not a list'         => [['facets' => 'none', 'status' => ['buckets' => $buckets]]],
		];
	}//end shapes()

	/**
	 * The buckets are found wherever the facet shape puts them.
	 *
	 * @param array<string, mixed> $facets The facets.
	 *
	 * @return void
	 */
	#[DataProvider('shapes')]
	public function testFindsBucketsInEveryShape(array $facets): void {
		$this->assertSame(expected: [['value' => 'open']], actual: (new FacetBucketReader())->bucketsOf(facets: $facets, field: 'status'));
	}//end testFindsBucketsInEveryShape()

	/**
	 * A field that is absent, or has no buckets, gives none.
	 *
	 * @return void
	 */
	public function testMissingFieldGivesNoBuckets(): void {
		$reader = new FacetBucketReader();

		$this->assertSame(expected: [], actual: $reader->bucketsOf(facets: [], field: 'status'));
		$this->assertSame(expected: [], actual: $reader->bucketsOf(facets: ['facets' => ['status' => ['count' => 3]]], field: 'status'));
	}//end testMissingFieldGivesNoBuckets()

	/**
	 * Values come from value, else key, as strings; null and empty values are skipped.
	 *
	 * @return void
	 */
	public function testBucketValues(): void {
		$buckets = [
			['value' => 'open', 'key' => 'ignored'],
			['key' => 'closed'],
			['value' => 2024],
			['value' => null],
			['value' => ''],
			['count' => 5],
		];

		$this->assertSame(expected: ['open', 'closed', '2024'], actual: (new FacetBucketReader())->bucketValues(buckets: $buckets));
	}//end testBucketValues()

	/**
	 * valuesOf() reads the field's buckets and returns their values.
	 *
	 * @return void
	 */
	public function testBucketValuesAreReadFromValueOrKey(): void {
		$facets = ['facets' => ['status' => ['buckets' => [['value' => 'open'], ['key' => 'closed']]]]];

		$this->assertSame(expected: ['open', 'closed'], actual: (new FacetBucketReader())->valuesOf(facets: $facets, field: 'status'));
	}//end testBucketValuesAreReadFromValueOrKey()

}//end class
