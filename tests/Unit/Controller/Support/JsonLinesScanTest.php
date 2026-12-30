<?php

/**
 * JsonLinesScan: the cursor pages a JSON Lines listing reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\JsonLinesScan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\JsonLinesScan::class)]
final class JsonLinesScanTest extends TestCase {

	/**
	 * The listing loses its own order, paging and cursor; `_limit` becomes the cap.
	 *
	 * @return void
	 */
	public function testTheListingLosesItsOwnOrderAndPaging(): void {
		$scan = JsonLinesScan::of(
			listing: ['scope' => 'x', 'params' => ['_order' => ['a' => 'DESC'], '_limit' => '7', '_page' => 2, '_offset' => 3, 'q' => 1, '@self' => ['uuid' => ['gt' => 'old']]]],
			start: 'c-1'
		);

		$this->assertSame(['scope' => 'x', 'params' => ['q' => 1, '@self' => []]], $scan->listing);
		$this->assertSame(7, $scan->cap);
		$this->assertSame('c-1', $scan->start);
	}//end testTheListingLosesItsOwnOrderAndPaging()

	/**
	 * Other uuid filters stay; without `_limit` there is no cap.
	 *
	 * @return void
	 */
	public function testOtherUuidFiltersStay(): void {
		$scan = JsonLinesScan::of(listing: ['params' => ['@self' => ['uuid' => ['gt' => 'x', 'in' => ['a']]]]], start: '');

		$this->assertSame(['params' => ['@self' => ['uuid' => ['in' => ['a']]]]], $scan->listing);
		$this->assertSame(0, $scan->cap);
	}//end testOtherUuidFiltersStay()

	/**
	 * A page is ordered by UUID, capped in size, and starts after the cursor when there is one.
	 *
	 * @return void
	 */
	public function testAPageStartsAfterTheCursor(): void {
		$scan = new JsonLinesScan(listing: ['params' => ['q' => 1]], cap: 0, start: '');

		$this->assertSame(['params' => ['q' => 1, '_order' => ['@self.uuid' => 'ASC'], '_limit' => 500]], $scan->page(cursor: '', size: 500));
		$this->assertSame(
			['params' => ['q' => 1, '_order' => ['@self.uuid' => 'ASC'], '_limit' => 20, '@self' => ['uuid' => ['gt' => 'u-9']]]],
			$scan->page(cursor: 'u-9', size: 20)
		);
	}//end testAPageStartsAfterTheCursor()

	/**
	 * A page reads 500 rows, or what is left under the cap.
	 *
	 * @return void
	 */
	public function testThePageSize(): void {
		$this->assertSame(500, (new JsonLinesScan(listing: [], cap: 0, start: ''))->pageSize(written: 1500));
		$this->assertSame(500, (new JsonLinesScan(listing: [], cap: 1200, start: ''))->pageSize(written: 500));
		$this->assertSame(200, (new JsonLinesScan(listing: [], cap: 1200, start: ''))->pageSize(written: 1000));
	}//end testThePageSize()

	/**
	 * Another page follows while there is a cursor and the cap is not reached.
	 *
	 * @return void
	 */
	public function testAnotherPageFollows(): void {
		$uncapped = new JsonLinesScan(listing: [], cap: 0, start: '');
		$capped = new JsonLinesScan(listing: [], cap: 10, start: '');

		$this->assertTrue($uncapped->continues(cursor: 'u', written: 5000));
		$this->assertFalse($uncapped->continues(cursor: '', written: 1));
		$this->assertTrue($capped->continues(cursor: 'u', written: 9));
		$this->assertFalse($capped->continues(cursor: 'u', written: 10));
	}//end testAnotherPageFollows()
}//end class
