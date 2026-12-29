<?php

/**
 * DeclaredDateSearchFilterTest — which generated events a calendar search matches.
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

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Calendar\CalendarSearchCriteria;
use OCA\OpenRegister\Calendar\CalendarSearchPage;
use OCA\OpenRegister\Calendar\CalendarSearchQuery;
use OCA\OpenRegister\Calendar\DeclaredDateSearchFilter;
use OCA\OpenRegister\Calendar\VeventSearchShape;
use OCA\OpenRegister\Service\Calendar\ObjectDateEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The pattern and timerange rules of a declared-date calendar search.
 */
#[CoversClass(DeclaredDateSearchFilter::class)]
#[UsesClass(VeventSearchShape::class)]
#[UsesClass(CalendarSearchQuery::class)]
#[UsesClass(CalendarSearchCriteria::class)]
#[UsesClass(CalendarSearchPage::class)]
#[UsesClass(ObjectDateEvents::class)]
class DeclaredDateSearchFilterTest extends TestCase {

	/**
	 * The filter under test.
	 *
	 * @var DeclaredDateSearchFilter
	 */
	private DeclaredDateSearchFilter $filter;

	/**
	 * The events the vevents belong to.
	 *
	 * @var ObjectDateEvents
	 */
	private ObjectDateEvents $events;

	/**
	 * Build the filter.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->events = new ObjectDateEvents(name: 'Zittingen', timeZone: new DateTimeZone(timezone: 'Europe/Amsterdam'), events: []);
		$this->filter = new DeclaredDateSearchFilter(shape: new VeventSearchShape(), events: $this->events);
	}//end setUp()

	/**
	 * A VEVENT on one date with a summary.
	 *
	 * @param string $summary The summary.
	 * @param string $date    The date as Ymd.
	 *
	 * @return array<string, mixed>
	 */
	private function vevent(string $summary, string $date): array {
		return ['SUMMARY' => [$summary, []], 'DTSTART' => [$date, ['VALUE' => 'DATE']]];
	}//end vevent()

	/**
	 * A search with a pattern and options.
	 *
	 * @param string               $pattern The pattern.
	 * @param array<string, mixed> $options The options.
	 *
	 * @return CalendarSearchQuery
	 */
	private function query(string $pattern, array $options=[]): CalendarSearchQuery {
		return new CalendarSearchQuery(criteria: new CalendarSearchCriteria(pattern: $pattern, options: $options));
	}//end query()

	/**
	 * Whether the filter matches a VEVENT of the test's events.
	 *
	 * @param array<string, mixed> $vevent The VEVENT.
	 * @param CalendarSearchQuery  $query  The search.
	 *
	 * @return bool
	 */
	private function filterMatches(array $vevent, CalendarSearchQuery $query): bool {
		return $this->filter->matches(vevent: $vevent, query: $query);
	}//end filterMatches()

	/**
	 * An empty pattern and no timerange match every event.
	 *
	 * @return void
	 */
	public function testAnEmptySearchMatchesEveryEvent(): void {
		$this->assertTrue(condition: $this->filterMatches(vevent: $this->vevent(summary: 'Zitting', date: '20261015'), query: $this->query(pattern: '')));
	}//end testAnEmptySearchMatchesEveryEvent()

	/**
	 * The pattern matches the summary case-insensitively, and a summary without it is left out.
	 *
	 * @return void
	 */
	public function testThePatternMatchesTheSummaryIgnoringCase(): void {
		$vevent = $this->vevent(summary: 'Zitting raad', date: '20261015');

		$this->assertTrue(condition: $this->filterMatches(vevent: $vevent, query: $this->query(pattern: 'RAAD')));
		$this->assertFalse(condition: $this->filterMatches(vevent: $vevent, query: $this->query(pattern: 'commissie')));
	}//end testThePatternMatchesTheSummaryIgnoringCase()

	/**
	 * An event inside the timerange matches; one outside it does not.
	 *
	 * @return void
	 */
	public function testTheTimerangeKeepsOnlyOverlappingEvents(): void {
		$end   = new DateTimeImmutable(datetime: '2026-10-31T00:00:00Z');
		$query = $this->query(pattern: '', options: ['timerange' => ['start' => '2026-10-01T00:00:00Z', 'end' => $end]]);

		$this->assertTrue(condition: $this->filterMatches(vevent: $this->vevent(summary: 'Zitting', date: '20261015'), query: $query));
		$this->assertFalse(condition: $this->filterMatches(vevent: $this->vevent(summary: 'Zitting', date: '20261115'), query: $query));
	}//end testTheTimerangeKeepsOnlyOverlappingEvents()

	/**
	 * An unreadable bound is open, and an event without a readable start is left out of a timerange search.
	 *
	 * @return void
	 */
	public function testAnUnreadableBoundIsOpenAndAnUndatedEventIsLeftOut(): void {
		$query = $this->query(pattern: '', options: ['timerange' => ['start' => 'not a date', 'end' => '']]);

		$this->assertTrue(condition: $this->filterMatches(vevent: $this->vevent(summary: 'Zitting', date: '20261015'), query: $query));
		$this->assertFalse(condition: $this->filterMatches(vevent: ['SUMMARY' => ['Zitting', []]], query: $query));
	}//end testAnUnreadableBoundIsOpenAndAnUndatedEventIsLeftOut()
}//end class
