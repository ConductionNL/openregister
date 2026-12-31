<?php

/**
 * The page window of a unified search: the limit is capped at 25 and the
 * cursor is a non-negative integer offset.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Search\ObjectsSearchWindow;
use OCP\Search\ISearchQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\ObjectsSearchWindow::class)]
class ObjectsSearchWindowTest extends TestCase {

	/**
	 * A search query with the given limit and cursor.
	 *
	 * @param int        $limit  The requested page size.
	 * @param int|string|null $cursor The cursor Nextcloud passes.
	 *
	 * @return ISearchQuery The query.
	 */
	private function query(int $limit, int|string|null $cursor): ISearchQuery {
		$query = $this->createStub(ISearchQuery::class);
		$query->method('getLimit')->willReturn($limit);
		$query->method('getCursor')->willReturn($cursor);

		return $query;
	}//end query()

	public function testAFirstPageStartsAtZeroWithTheDefaultLimit(): void {
		self::assertSame([25, 0], (new ObjectsSearchWindow())->pageWindow(query: $this->query(0, null)));
	}//end testAFirstPageStartsAtZeroWithTheDefaultLimit()

	public function testASmallerLimitIsKept(): void {
		self::assertSame([10, 0], (new ObjectsSearchWindow())->pageWindow(query: $this->query(10, null)));
	}//end testASmallerLimitIsKept()

	public function testALargerLimitIsCappedAtTwentyFive(): void {
		self::assertSame([25, 0], (new ObjectsSearchWindow())->pageWindow(query: $this->query(500, null)));
	}//end testALargerLimitIsCappedAtTwentyFive()

	public function testANumericCursorIsTheOffset(): void {
		self::assertSame([25, 50], (new ObjectsSearchWindow())->pageWindow(query: $this->query(25, '50')));
		self::assertSame([25, 75], (new ObjectsSearchWindow())->pageWindow(query: $this->query(25, 75)));
	}//end testANumericCursorIsTheOffset()

	public function testANegativeCursorStartsAtZero(): void {
		self::assertSame([25, 0], (new ObjectsSearchWindow())->pageWindow(query: $this->query(25, '-10')));
	}//end testANegativeCursorStartsAtZero()

	public function testANonNumericCursorStartsAtZero(): void {
		self::assertSame([5, 0], (new ObjectsSearchWindow())->pageWindow(query: $this->query(5, 'next-page')));
	}//end testANonNumericCursorStartsAtZero()
}//end class
