<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\RegisterSearch;
use PHPUnit\Framework\TestCase;

/**
 * RegisterSearch::listing() turns a search into the mapper's listing.
 */
class RegisterSearchListingTest extends TestCase {

	public function testABoundedSearchKeepsItsPageFiltersAndConditions(): void {
		$search = new RegisterSearch(
			query: new ListQuery(limit: 20, offset: 40, filters: ['title' => 'a']),
			searchConditions: ['c'],
			searchParams: ['p' => 1],
			extend: ['schemas']
		);

		$listing = $search->listing(multitenancy: false);

		$this->assertSame(20, $listing->query->limit);
		$this->assertSame(40, $listing->query->offset);
		$this->assertSame(['title' => 'a'], $listing->query->filters);
		$this->assertSame(['c'], $listing->searchConditions);
		$this->assertSame(['p' => 1], $listing->searchParams);
		$this->assertFalse($listing->multitenancy);
	}//end testABoundedSearchKeepsItsPageFiltersAndConditions()

	public function testAnUnboundedSearchWithoutOffsetAsksForEveryRowFromTheStart(): void {
		$search = new RegisterSearch(query: new ListQuery(limit: ListQuery::UNBOUNDED));

		$listing = $search->listing(multitenancy: true);

		$this->assertSame(ListQuery::UNBOUNDED, $listing->query->limit);
		$this->assertSame(0, $listing->query->offset);
		$this->assertTrue($listing->asksEveryRow());
		$this->assertTrue($listing->multitenancy);
	}//end testAnUnboundedSearchWithoutOffsetAsksForEveryRowFromTheStart()
}//end class
