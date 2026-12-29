<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of request parsing (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTime;
use OCA\OpenRegister\Controller\Support\SearchTrailQueryParams;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * How a search-trail list request is read: position, filters, sort, search and dates.
 */
class SearchTrailQueryParamsTest extends TestCase {

	/**
	 * Read the parameters of a request carrying the given query.
	 *
	 * @param array<string, mixed> $query The request parameters.
	 *
	 * @return array<string, mixed> What the reader made of them.
	 */
	private function read(array $query): array {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn(value: $query);

		return (new SearchTrailQueryParams(request: $request, dates: new \OCA\OpenRegister\Service\DateTimeNormalizer(new \Psr\Log\NullLogger())))->all();
	}//end read()

	/**
	 * Without parameters: twenty from the start, newest first, no filters, no dates.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$this->assertEquals(
			expected: [
				'limit' => 20, 'offset' => null, 'page' => null, 'filters' => [],
				'sort' => ['created' => 'DESC'], 'search' => null, 'from' => null, 'to' => null,
			],
			actual: $this->read(query: [])
		);
	}//end testDefaults()

	/**
	 * A page becomes an offset of whole pages; an explicit offset wins.
	 *
	 * @return void
	 */
	public function testAPageBecomesAnOffsetUnlessOneIsGiven(): void {
		$paged = $this->read(query: ['_limit' => '10', '_page' => '3']);
		$this->assertSame(expected: [10, 20, 3], actual: [$paged['limit'], $paged['offset'], $paged['page']]);

		$offset = $this->read(query: ['limit' => 10, 'page' => 3, 'offset' => 5]);
		$this->assertSame(expected: 5, actual: $offset['offset']);
	}//end testAPageBecomesAnOffsetUnlessOneIsGiven()

	/**
	 * Every parameter that is not a position, sort, search, date or route key is a filter.
	 *
	 * @return void
	 */
	public function testTheRemainingParametersAreFilters(): void {
		$read = $this->read(
			query: ['register' => '4', 'user' => 'ann', '_limit' => 5, 'search' => 'x', '_order' => 'ASC', 'from' => '2026-01-01', '_route' => 'r', 'id' => 9]
		);

		$this->assertSame(expected: ['register' => '4', 'user' => 'ann'], actual: $read['filters']);
	}//end testTheRemainingParametersAreFilters()

	/**
	 * A sort field joins the newest-first default, in its own order or descending.
	 *
	 * @return void
	 */
	public function testASortFieldJoinsTheDefault(): void {
		$this->assertSame(expected: ['created' => 'DESC', 'term' => 'ASC'], actual: $this->read(query: ['_sort' => 'term', '_order' => 'ASC'])['sort']);
		$this->assertSame(expected: ['created' => 'DESC', 'hits' => 'DESC'], actual: $this->read(query: ['sort' => 'hits'])['sort']);
		$this->assertSame(expected: ['created' => 'ASC'], actual: $this->read(query: ['sort' => 'created', 'order' => 'ASC'])['sort']);
	}//end testASortFieldJoinsTheDefault()

	/**
	 * The underscored search wins over the plain one.
	 *
	 * @return void
	 */
	public function testTheUnderscoredSearchWins(): void {
		$this->assertSame(expected: 'a', actual: $this->read(query: ['_search' => 'a', 'search' => 'b'])['search']);
		$this->assertSame(expected: 'b', actual: $this->read(query: ['search' => 'b'])['search']);
	}//end testTheUnderscoredSearchWins()

	/**
	 * A readable date becomes a DateTime; an empty or unreadable one is left out.
	 *
	 * @return void
	 */
	public function testDatesAreReadOrLeftOut(): void {
		$read = $this->read(query: ['from' => '2026-02-03 04:05:06', 'to' => 'not a date']);

		$this->assertEquals(expected: new DateTime('2026-02-03 04:05:06'), actual: $read['from']);
		$this->assertNull(actual: $read['to']);
		$this->assertNull(actual: $this->read(query: ['from' => '  '])['from']);
	}//end testDatesAreReadOrLeftOut()

	/**
	 * Reading an optional date directly: blank is no date, not an error.
	 *
	 * @return void
	 */
	public function testABlankOptionalDateIsNoDate(): void {
		$reader = new SearchTrailQueryParams(request: $this->createMock(originalClassName: IRequest::class), dates: new \OCA\OpenRegister\Service\DateTimeNormalizer(new \Psr\Log\NullLogger()));

		$this->assertNull(actual: $reader->optionalDate(value: ' '));
		$this->assertNull(actual: $reader->optionalDate(value: null));
		$this->assertEquals(expected: new DateTime('2026-01-02'), actual: $reader->optionalDate(value: '2026-01-02'));
	}//end testABlankOptionalDateIsNoDate()

	/**
	 * A value the DateTimeNormalizer cannot read is an error, so the cleanup answers 400.
	 *
	 * @return void
	 */
	public function testAnUnreadableOptionalDateThrows(): void {
		$reader = new SearchTrailQueryParams(request: $this->createMock(originalClassName: IRequest::class), dates: new \OCA\OpenRegister\Service\DateTimeNormalizer(new \Psr\Log\NullLogger()));

		$this->expectException(exception: \InvalidArgumentException::class);
		$reader->optionalDate(value: 'not a date at all');
	}//end testAnUnreadableOptionalDateThrows()
}//end class
