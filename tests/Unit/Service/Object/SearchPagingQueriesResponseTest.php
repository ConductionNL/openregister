<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\QueryHandler;
use OCA\OpenRegister\Service\Object\SearchPaging;
use OCA\OpenRegister\Service\Search\HistoryPredicate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The parts of SearchPaging that SearchPagingWindowTest leaves out: the default and clamped limit,
 * the page an offset falls on, the queries handed to the mapper and the paged answer.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SearchPaging::class)]
final class SearchPagingQueriesResponseTest extends TestCase {

	public function testAnEmptyQueryAsksTheFirstPageOfTheDefaultSize(): void {
		$this->assertSame(
			['limit' => QueryHandler::DEFAULT_PAGE_SIZE, 'offset' => 0, 'page' => 1],
			(new SearchPaging())->window([])
		);
	}

	public function testAnOversizedLimitIsClampedAndANegativeOneIsZero(): void {
		$paging = new SearchPaging();

		$this->assertSame(QueryHandler::MAX_PAGE_SIZE, $paging->window(['_limit' => QueryHandler::MAX_PAGE_SIZE + 1])['limit']);
		$this->assertSame(0, $paging->window(['_limit' => '-5'])['limit']);
	}

	public function testAnOffsetGivesThePageItFallsOn(): void {
		$this->assertSame(['limit' => 10, 'offset' => 25, 'page' => 3], (new SearchPaging())->window(['_limit' => 10, '_offset' => 25]));
	}

	public function testAZeroLimitWithAnOffsetStaysOnTheFirstPage(): void {
		$this->assertSame(1, (new SearchPaging())->window(['_limit' => 0, '_offset' => 40])['page']);
	}

	public function testAPageBelowOneIsTheFirstPage(): void {
		$this->assertSame(['limit' => 10, 'offset' => 0, 'page' => 1], (new SearchPaging())->window(['_limit' => 10, '_page' => '0']));
	}

	public function testAPageBesideAnOffsetIsKeptAsAskedAndTheOffsetWins(): void {
		$this->assertSame(['limit' => 10, 'offset' => 5, 'page' => '4'], (new SearchPaging())->window(['_limit' => 10, '_offset' => 5, '_page' => '4']));
	}

	public function testTheQueriesDropTheControlAndHistoryKeys(): void {
		$query = [
			'status'                          => 'open',
			'_limit'                          => '50',
			'_offset'                         => '3',
			'_page'                           => '2',
			'_facetable'                      => true,
			'_extend'                         => ['owner'],
			'_order'                          => ['title' => 'asc'],
			HistoryPredicate::WAS_EVER        => ['status' => 'closed'],
			HistoryPredicate::CHANGED_BETWEEN => ['2026-01-01', '2026-02-01'],
		];

		$queries = (new SearchPaging())->queries($query, ['limit' => 10, 'offset' => 20, 'page' => 3]);

		$this->assertSame(['status' => 'open', '_limit' => 10, '_offset' => 20, '_order' => ['title' => 'asc']], $queries['search']);
		$this->assertSame(['status' => 'open', '_order' => ['title' => 'asc']], $queries['count']);
	}

	public function testTheResponseCountsThePagesAndEchoesTheWindow(): void {
		$answer = (new SearchPaging())->response(
			['results' => [['id' => 1], ['id' => 2]], 'total' => 21, 'source' => 'index'],
			['limit' => 10, 'offset' => 20, 'page' => 3]
		);

		$this->assertSame(
			[
				'results' => [['id' => 1], ['id' => 2]],
				'total'   => 21,
				'page'    => 3,
				'pages'   => 3,
				'limit'   => 10,
				'offset'  => 20,
				'facets'  => [],
				'@self'   => ['source' => 'index'],
			],
			$answer
		);
	}

	public function testAnEmptyResultStillHasOnePageFromTheDatabase(): void {
		$answer = (new SearchPaging())->response(['results' => [], 'total' => 0], ['limit' => 10, 'offset' => 0, 'page' => 1]);

		$this->assertSame(1, $answer['pages']);
		$this->assertSame(['source' => 'database'], $answer['@self']);
	}

	public function testAZeroLimitAnswersNoPages(): void {
		$this->assertSame(0, (new SearchPaging())->response(['results' => [], 'total' => 7], ['limit' => 0, 'offset' => 0, 'page' => 1])['pages']);
	}
}
