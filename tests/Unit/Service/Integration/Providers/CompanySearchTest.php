<?php

/**
 * Unit tests for CompanySearch.
 *
 * Pins the trimmed free text, the criteria a narrowed copy carries without
 * touching the original, and the paging clamp of the lookup it starts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-company-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\CompanyLookupRun;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the text, the narrowing and the paging clamp of a company search.
 */
final class CompanySearchTest extends TestCase {

	/**
	 * The free text loses its surrounding whitespace.
	 *
	 * @return void
	 */
	public function testTextIsTrimmed(): void {
		$search = new CompanySearch(query: "  Conduction B.V.\n", limit: 10, page: 1);

		$this->assertSame(expected: 'Conduction B.V.', actual: $search->text());
	}//end testTextIsTrimmed()

	/**
	 * Whitespace-only text reads as empty.
	 *
	 * @return void
	 */
	public function testBlankTextIsEmpty(): void {
		$search = new CompanySearch(query: " \t ", limit: 10, page: 1);

		$this->assertSame(expected: '', actual: $search->text());
	}//end testBlankTextIsEmpty()

	/**
	 * A fresh search has no criteria.
	 *
	 * @return void
	 */
	public function testNewSearchHasNoCriteria(): void {
		$search = new CompanySearch(query: 'x', limit: 10, page: 1);

		$this->assertSame(expected: [], actual: $search->criteria);
	}//end testNewSearchHasNoCriteria()

	/**
	 * Narrowing returns a copy with the criteria and leaves the original as it was.
	 *
	 * @return void
	 */
	public function testNarrowedByReturnsACopyWithTheCriteria(): void {
		$search   = new CompanySearch(query: ' acme ', limit: 25, page: 3);
		$criteria = ['kvkNummer' => '12345678', 'city' => 'Amsterdam'];

		$narrowed = $search->narrowedBy(criteria: $criteria);

		$this->assertNotSame(expected: $search, actual: $narrowed);
		$this->assertSame(expected: $criteria, actual: $narrowed->criteria);
		$this->assertSame(expected: [], actual: $search->criteria);
		$this->assertSame(expected: 'acme', actual: $narrowed->text());

		$run = $narrowed->run(operation: 'search');
		$this->assertSame(expected: 25, actual: $run->limit);
		$this->assertSame(expected: 3, actual: $run->page);
	}//end testNarrowedByReturnsACopyWithTheCriteria()

	/**
	 * Narrowing again replaces the earlier criteria rather than merging them.
	 *
	 * @return void
	 */
	public function testNarrowingAgainReplacesTheCriteria(): void {
		$search = (new CompanySearch(query: 'x', limit: 10, page: 1))
			->narrowedBy(criteria: ['city' => 'Utrecht'])
			->narrowedBy(criteria: ['postcode' => '1234AB']);

		$this->assertSame(expected: ['postcode' => '1234AB'], actual: $search->criteria);
	}//end testNarrowingAgainReplacesTheCriteria()

	/**
	 * The lookup carries the operation name and the clamped paging.
	 *
	 * @param int $limit         The page size asked for.
	 * @param int $page          The page asked for.
	 * @param int $expectedLimit The page size the lookup uses.
	 * @param int $expectedPage  The page the lookup uses.
	 *
	 * @return void
	 */
	#[DataProvider('pagingCases')]
	public function testRunClampsThePaging(int $limit, int $page, int $expectedLimit, int $expectedPage): void {
		$run = (new CompanySearch(query: 'acme', limit: $limit, page: $page))->run(operation: 'searchCompanies');

		$this->assertInstanceOf(expected: CompanyLookupRun::class, actual: $run);
		$this->assertSame(expected: 'searchCompanies', actual: $run->operation);
		$this->assertSame(expected: $expectedLimit, actual: $run->limit);
		$this->assertSame(expected: $expectedPage, actual: $run->page);
	}//end testRunClampsThePaging()

	/**
	 * Paging asked for, and what the lookup makes of it.
	 *
	 * @return array<string,array{int,int,int,int}>
	 */
	public static function pagingCases(): array {
		return [
			'within bounds'          => [20, 2, 20, 2],
			'limit at the floor'     => [1, 1, 1, 1],
			'limit at the ceiling'   => [100, 1, 100, 1],
			'limit above 100'        => [500, 1, 100, 1],
			'zero limit'             => [0, 1, 1, 1],
			'negative limit'         => [-5, 1, 1, 1],
			'zero page'              => [10, 0, 10, 1],
			'negative page'          => [10, -3, 10, 1],
			'both out of range'      => [1000, -1, 100, 1],
		];
	}//end pagingCases()

	/**
	 * The clamped paging shows in the lookup's answer.
	 *
	 * @return void
	 */
	public function testRunAnswerCarriesTheClampedPaging(): void {
		$answer = (new CompanySearch(query: 'acme', limit: 250, page: 0))
			->run(operation: 'searchCompanies')
			->found(rows: [['name' => 'Acme']]);

		$this->assertSame(
			expected: ['results' => [['name' => 'Acme']], 'total' => 1, 'limit' => 100, 'page' => 1],
			actual: $answer
		);
	}//end testRunAnswerCarriesTheClampedPaging()
}//end class
