<?php

/**
 * Tests of the browse query: the search text, path and page of a schema import browse.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\BrowseResult;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A browse query reads its parameters leniently and pages a candidate list of fifty.
 */
#[CoversClass(BrowseQuery::class)]
#[UsesClass(BrowseResult::class)]
#[UsesClass(UpstreamVersion::class)]
final class BrowseQueryTest extends TestCase {

	/**
	 * No parameters give an empty search at the first page.
	 *
	 * @return void
	 */
	public function testNoParametersGiveTheFirstPageOfEverything(): void {
		$query = BrowseQuery::fromArray(params: []);

		$this->assertSame(expected: '', actual: $query->query);
		$this->assertSame(expected: '', actual: $query->path);
		$this->assertSame(expected: 1, actual: $query->page);
		$this->assertSame(expected: 0, actual: $query->offset());
	}//end testNoParametersGiveTheFirstPageOfEverything()

	/**
	 * The search text is trimmed and the path loses surrounding slashes.
	 *
	 * @return void
	 */
	public function testTheSearchTextAndPathAreTrimmed(): void {
		$query = BrowseQuery::fromArray(params: ['q' => '  person  ', 'path' => '/schemas/core/']);

		$this->assertSame(expected: 'person', actual: $query->query);
		$this->assertSame(expected: 'schemas/core', actual: $query->path);
	}//end testTheSearchTextAndPathAreTrimmed()

	/**
	 * A value that is not text reads as empty, and a number reads as its text.
	 *
	 * @return void
	 */
	public function testValuesThatAreNotTextAreReadSafely(): void {
		$query = BrowseQuery::fromArray(params: ['q' => ['person'], 'path' => 42]);

		$this->assertSame(expected: '', actual: $query->query);
		$this->assertSame(expected: '42', actual: $query->path);
	}//end testValuesThatAreNotTextAreReadSafely()

	/**
	 * The page is a number of at least one, and the offset follows it.
	 *
	 * @param mixed $page           The page parameter.
	 * @param int   $expectedPage   The page that is read.
	 * @param int   $expectedOffset The offset of that page.
	 *
	 * @return void
	 */
	#[DataProvider('pages')]
	public function testThePageIsAtLeastOneAndSetsTheOffset(mixed $page, int $expectedPage, int $expectedOffset): void {
		$query = BrowseQuery::fromArray(params: ['page' => $page]);

		$this->assertSame(expected: $expectedPage, actual: $query->page);
		$this->assertSame(expected: $expectedOffset, actual: $query->offset());
	}//end testThePageIsAtLeastOneAndSetsTheOffset()

	/**
	 * Page parameters, the page they give and its offset.
	 *
	 * @return array<string, array{0: mixed, 1: int, 2: int}>
	 */
	public static function pages(): array {
		return [
			'a number'               => [3, 3, (2 * BrowseQuery::PER_PAGE)],
			'a numeric string'       => ['2', 2, BrowseQuery::PER_PAGE],
			'zero'                   => [0, 1, 0],
			'a negative number'      => [-4, 1, 0],
			'something not numeric'  => ['next', 1, 0],
		];
	}//end pages()

	/**
	 * The page of a candidate list is its slice of fifty, with whether more follow.
	 *
	 * @return void
	 */
	public function testPageOfSlicesTheCandidatesAndSaysWhetherMoreFollow(): void {
		$candidates = [];
		for ($index = 1; $index <= 120; $index++) {
			$candidates['key' . $index] = 'schema' . $index;
		}

		$version = new UpstreamVersion(record: ['version' => '1.0']);

		$first = BrowseQuery::fromArray(params: ['page' => 1])->pageOf(candidates: $candidates, upstreamVersion: $version);
		$this->assertCount(expectedCount: 50, haystack: $first->items);
		$this->assertSame(expected: 'schema1', actual: $first->items[0]);
		$this->assertTrue(condition: $first->hasMore);
		$this->assertSame(expected: $version, actual: $first->upstreamVersion);

		$last = BrowseQuery::fromArray(params: ['page' => 3])->pageOf(candidates: $candidates, upstreamVersion: $version);
		$this->assertCount(expectedCount: 20, haystack: $last->items);
		$this->assertSame(expected: 'schema101', actual: $last->items[0]);
		$this->assertFalse(condition: $last->hasMore);
	}//end testPageOfSlicesTheCandidatesAndSaysWhetherMoreFollow()

	/**
	 * A list that fills the page exactly has no further page, and a page past the end is empty.
	 *
	 * @return void
	 */
	public function testAFullFinalPageAndAPagePastTheEnd(): void {
		$candidates = range(1, 50);
		$version    = new UpstreamVersion(record: ['version' => '1.0']);

		$exact = BrowseQuery::fromArray(params: ['page' => 1])->pageOf(candidates: $candidates, upstreamVersion: $version);
		$this->assertCount(expectedCount: 50, haystack: $exact->items);
		$this->assertFalse(condition: $exact->hasMore);

		$past = BrowseQuery::fromArray(params: ['page' => 2])->pageOf(candidates: $candidates, upstreamVersion: $version);
		$this->assertSame(expected: [], actual: $past->items);
		$this->assertFalse(condition: $past->hasMore);
	}//end testAFullFinalPageAndAPagePastTheEnd()
}//end class
