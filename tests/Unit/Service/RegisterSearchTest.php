<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\RegisterListing;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\RegisterSearch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * RegisterSearch puts a page on a search and turns it into the mapper's listing.
 */
#[CoversClass(RegisterSearch::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\RegisterListing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class RegisterSearchTest extends TestCase {
	/**
	 * A search without a query reads every row from the start.
	 *
	 * @return void
	 */
	public function testASearchWithoutAQueryReadsEveryRow(): void {
		$search = new RegisterSearch();

		$this->assertSame(expected: ListQuery::UNBOUNDED, actual: $search->query->limit);
		$this->assertSame(expected: 0, actual: $search->query->offset);
	}//end testASearchWithoutAQueryReadsEveryRow()

	/**
	 * paged() keeps conditions, params and extensions and sets the page and filters.
	 *
	 * @return void
	 */
	public function testPagedKeepsTheRestAndSetsThePage(): void {
		$search = (new RegisterSearch(searchConditions: ['c'], searchParams: ['p' => 2], extend: ['schemas']))
			->paged(limit: 10, offset: 5, filters: ['a' => 1]);

		$this->assertEquals(expected: new ListQuery(limit: 10, offset: 5, filters: ['a' => 1]), actual: $search->query);
		$this->assertSame(expected: ['c'], actual: $search->searchConditions);
		$this->assertSame(expected: ['p' => 2], actual: $search->searchParams);
		$this->assertSame(expected: ['schemas'], actual: $search->extend);
	}//end testPagedKeepsTheRestAndSetsThePage()

	/**
	 * A null limit and null filters mean every row and no filters.
	 *
	 * @return void
	 */
	public function testNullLimitAndFiltersMeanEveryRowAndNoFilters(): void {
		$search = (new RegisterSearch())->paged(limit: null, offset: null, filters: null);

		$this->assertEquals(expected: new ListQuery(limit: ListQuery::UNBOUNDED, offset: null, filters: []), actual: $search->query);
	}//end testNullLimitAndFiltersMeanEveryRowAndNoFilters()

	/**
	 * The listing carries the page with offset 0 for none, the conditions and the multitenancy flag.
	 *
	 * @return void
	 */
	public function testTheListingCarriesThePageConditionsAndMultitenancy(): void {
		$search = new RegisterSearch(query: new ListQuery(limit: 3, filters: ['slug' => 's']), searchConditions: ['c'], searchParams: ['p' => 1]);

		$this->assertEquals(
			expected: new RegisterListing(
				query: new ListQuery(limit: 3, offset: 0, filters: ['slug' => 's']),
				searchConditions: ['c'],
				searchParams: ['p' => 1],
				multitenancy: false
			),
			actual: $search->listing(multitenancy: false)
		);
	}//end testTheListingCarriesThePageConditionsAndMultitenancy()
}//end class
