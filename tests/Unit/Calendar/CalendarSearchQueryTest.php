<?php

/**
 * CalendarSearchQueryTest — the search query carries its criteria and page unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\CalendarSearchCriteria;
use OCA\OpenRegister\Calendar\CalendarSearchPage;
use OCA\OpenRegister\Calendar\CalendarSearchQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The pattern, options and paging of one calendar search reach the query as given.
 */
#[CoversClass(CalendarSearchQuery::class)]
#[CoversClass(CalendarSearchCriteria::class)]
#[CoversClass(CalendarSearchPage::class)]
class CalendarSearchQueryTest extends TestCase {

	/**
	 * A query built from criteria and a page exposes every value it was given.
	 *
	 * @return void
	 */
	public function testQueryCarriesCriteriaAndPage(): void {
		$options = ['timerange' => ['start' => '2026-10-01', 'end' => '2026-10-31']];
		$query   = new CalendarSearchQuery(
			criteria: new CalendarSearchCriteria(pattern: 'deadline', options: $options),
			page: new CalendarSearchPage(limit: 25, offset: 50)
		);

		$this->assertSame('deadline', $query->pattern);
		$this->assertSame($options, $query->options);
		$this->assertSame(25, $query->limit);
		$this->assertSame(50, $query->offset);
	}//end testQueryCarriesCriteriaAndPage()

	/**
	 * A query without arguments matches every event, unpaged.
	 *
	 * @return void
	 */
	public function testEmptyQueryMatchesEverythingUnpaged(): void {
		$query = new CalendarSearchQuery();

		$this->assertSame('', $query->pattern);
		$this->assertSame([], $query->options);
		$this->assertNull($query->limit);
		$this->assertNull($query->offset);
	}//end testEmptyQueryMatchesEverythingUnpaged()

	/**
	 * Criteria without a page keep the paging open, and a page alone keeps the pattern empty.
	 *
	 * @return void
	 */
	public function testCriteriaAndPageDefaultIndependently(): void {
		$criteriaOnly = new CalendarSearchQuery(criteria: new CalendarSearchCriteria(pattern: 'x'));
		$pageOnly     = new CalendarSearchQuery(page: new CalendarSearchPage(offset: 10));

		$this->assertSame('x', $criteriaOnly->pattern);
		$this->assertNull($criteriaOnly->limit);
		$this->assertSame('', $pageOnly->pattern);
		$this->assertNull($pageOnly->limit);
		$this->assertSame(10, $pageOnly->offset);
	}//end testCriteriaAndPageDefaultIndependently()
}//end class
