<?php

/**
 * The metadata facets under `@self` and the paging-independent facet counts, as the API answers them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-metadata-facets-via-self-namespace
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-response-standardized-format
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectSearchInterface;
use OCA\OpenRegister\Service\Object\FacetCalculation;
use OCA\OpenRegister\Service\Object\FacetHandler;
use OCA\OpenRegister\Service\Object\FacetListing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionMethod;

/**
 * Asserts the response form of the `_schema` and `_register` facets, and that page 1 and page 3 of one
 * filter give the same facets.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\FacetListing::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\FacetCalculation::class)]
class FacetListingMetadataScenariosTest extends TestCase {

	/**
	 * The `@self.schema` facet is answered as `_schema`, filtered by `@self[schema]`, one bucket per schema.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#scenario-schema-metadata-facet-shows-type-distribution
	 *
	 * @return void
	 */
	public function testTheSchemaFacetShowsTheTypeDistribution(): void {
		$facets = (new FacetListing(facetableConfig: []))->format(facets: [
			'@self' => [
				'schema' => [
					'type' => 'terms',
					'buckets' => [
						['key' => 1, 'results' => 50],
						['key' => 2, 'results' => 30],
						['key' => 3, 'results' => 20],
					],
				],
			],
		]);

		$this->assertArrayHasKey('_schema', $facets);
		$this->assertSame('@self[schema]', $facets['_schema']['queryParameter']);
		$this->assertSame('metadata', $facets['_schema']['source']);
		$this->assertSame(
			[
				['value' => 1, 'count' => 50, 'label' => '1'],
				['value' => 2, 'count' => 30, 'label' => '2'],
				['value' => 3, 'count' => 20, 'label' => '3'],
			],
			$facets['_schema']['data']['buckets']
		);
	}//end testTheSchemaFacetShowsTheTypeDistribution()

	/**
	 * The `register` definition is disabled, yet `_register` stays in the response carrying `enabled: false`.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#scenario-disabled-metadata-facets-excluded-from-response
	 *
	 * @return void
	 */
	public function testADisabledMetadataFacetStaysInTheResponseMarkedDisabled(): void {
		$facets = (new FacetListing(facetableConfig: []))->format(facets: [
			'@self' => [
				'register' => ['type' => 'terms', 'buckets' => [['key' => 7, 'results' => 4]]],
				'schema' => ['type' => 'terms', 'buckets' => []],
			],
		]);

		$this->assertArrayHasKey('_register', $facets);
		$this->assertFalse($facets['_register']['enabled']);
		$this->assertTrue($facets['_schema']['enabled']);
		$this->assertSame([['value' => 7, 'count' => 4, 'label' => '7']], $facets['_register']['data']['buckets']);
	}//end testADisabledMetadataFacetStaysInTheResponseMarkedDisabled()

	/**
	 * Page 1 and page 3 of `status=nieuw` reach the mapper as the same query and answer the same facets,
	 * with `performance_metadata.strategy` naming the calculation.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#scenario-changing-page-does-not-alter-facet-counts
	 *
	 * @return void
	 */
	public function testChangingPageDoesNotAlterTheFacetCounts(): void {
		$seen = [];
		$mapper = $this->createMock(MagicObjectSearchInterface::class);
		$mapper->method('getSimpleFacets')->willReturnCallback(
			static function (array $query) use (&$seen): array {
				$seen[] = $query;
				// The count follows every key the mapper is given, so a paging key that leaked would change it.
				return ['status' => ['type' => 'terms', 'buckets' => [['key' => 'nieuw', 'results' => 30 + count($query)]]]];
			}
		);
		$calculation = new FacetCalculation(mapper: $mapper, logger: new NullLogger());
		$handler = (new ReflectionClass(FacetHandler::class))->newInstanceWithoutConstructor();
		$withoutPaging = new ReflectionMethod(FacetHandler::class, 'withoutPaging');

		$pageOne = $calculation->calculate(
			facetQuery: $withoutPaging->invoke($handler, ['status' => 'nieuw', '_limit' => 30, '_page' => 1]),
			facetableConfig: []
		);
		$pageThree = $calculation->calculate(
			facetQuery: $withoutPaging->invoke($handler, ['status' => 'nieuw', '_limit' => 30, '_page' => 3, '_offset' => 60]),
			facetableConfig: []
		);

		$this->assertSame([['status' => 'nieuw'], ['status' => 'nieuw']], $seen);
		$this->assertSame($pageOne['facets'], $pageThree['facets']);
		$this->assertSame(31, $pageThree['facets']['status']['data']['buckets'][0]['count']);
		$this->assertSame('filtered', $pageOne['performance_metadata']['strategy']);
		$this->assertSame('filtered', $pageThree['performance_metadata']['strategy']);
	}//end testChangingPageDoesNotAlterTheFacetCounts()
}//end class
