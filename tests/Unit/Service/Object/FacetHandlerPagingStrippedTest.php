<?php

/**
 * Facets describe the whole filtered dataset, not the current page.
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
 * @spec openspec/specs/faceting-configuration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\FacetHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Asserts which query keys reach the facet calculation.
 */
class FacetHandlerPagingStrippedTest extends TestCase {

	/**
	 * What the facet calculation receives for `$query`.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return array<string, mixed> The query without its paging keys.
	 */
	private function facetQuery(array $query): array {
		$handler = (new ReflectionClass(FacetHandler::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(FacetHandler::class, 'withoutPaging'))->invoke($handler, $query);
	}//end facetQuery()

	/**
	 * `_limit`, `_offset`, `_page` and `_facetable` are removed; filters stay.
	 *
	 * @return void
	 */
	public function testFacetCountsReflectTheFullDatasetNotTheCurrentPage(): void {
		$query = ['_facets' => ['status'], '_limit' => 30, '_offset' => 0, '_page' => 1, '_facetable' => true, 'status' => 'open'];

		$this->assertSame(['_facets' => ['status'], 'status' => 'open'], $this->facetQuery($query));
	}//end testFacetCountsReflectTheFullDatasetNotTheCurrentPage()

	/**
	 * Page 1 and page 3 of one filter yield the identical facet query.
	 *
	 * @return void
	 */
	public function testChangingPageLeavesTheFacetQueryUnchanged(): void {
		$pageOne   = ['status' => 'open', '_limit' => 30, '_page' => 1];
		$pageThree = ['status' => 'open', '_limit' => 30, '_page' => 3, '_offset' => 60];

		$this->assertSame($this->facetQuery($pageOne), $this->facetQuery($pageThree));
	}//end testChangingPageLeavesTheFacetQueryUnchanged()
}//end class
