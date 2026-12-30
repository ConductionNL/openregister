<?php

/**
 * ViewObjectQueries: a calendar view's objects in a range, and a view's base object query.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Service\CalendarRange;
use OCA\OpenRegister\Search\Service\ViewObjectQueries;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/saved-search-views/spec.md#requirement-calendar-plots-objects-by-a-date-field-over-a-range-req-view-cal-04
 */
class ViewObjectQueriesTest extends TestCase {

	/**
	 * The object search.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The queries the search was asked, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $asked = [];

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
	}

	/**
	 * @param array<string, mixed> $calendar The calendar block of the presentation.
	 * @param array<string, mixed> $query    The view's stored query.
	 *
	 * @return View The view.
	 */
	private static function view(array $calendar, array $query = ['registers' => ['r'], 'schemas' => ['s']]): View {
		$view = new View();
		$view->setPresentation(['viewType' => 'calendar', 'calendar' => $calendar]);
		$view->setQuery($query);

		return $view;
	}

	/**
	 * @param list<list<mixed>> $pages The results each search returns, in order.
	 *
	 * @return void
	 */
	private function searchReturns(array $pages): void {
		$this->objects->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query) use (&$pages): array {
				$this->asked[] = $query;
				return ['results' => array_shift($pages) ?? []];
			}
		);
	}

	public function testAStartOnlyCalendarAsksOneRangeQueryInTheViewsScope(): void {
		$this->objects->expects(self::once())->method('setRegister')->with('r');
		$this->objects->expects(self::once())->method('setSchema')->with('s');
		$this->searchReturns([[['id' => 1, 'title' => 'Meeting']]]);

		$result = (new ViewObjectQueries(objects: $this->objects))->calendarObjects(
			view: self::view(calendar: ['dateField' => 'start']),
			range: new CalendarRange(start: '2026-01-01', end: '2026-01-31')
		);

		self::assertSame([['start' => ['gte' => '2026-01-01', 'lte' => '2026-01-31']]], $this->asked);
		self::assertSame(
			[
				'viewType' => 'calendar',
				'dateField' => 'start',
				'endDateField' => null,
				'rangeStart' => '2026-01-01',
				'rangeEnd' => '2026-01-31',
				'objects' => [['id' => 1, 'title' => 'Meeting']],
				'total' => 1,
			],
			$result
		);
	}

	public function testAnEndDateAddsTheSpanningQueryAndAnObjectFoundTwiceCountsOnce(): void {
		$this->searchReturns([[['id' => 1], ['uuid' => 'u-2']], [['id' => 1], ['id' => 3]]]);

		$result = (new ViewObjectQueries(objects: $this->objects))->calendarObjects(
			view: self::view(calendar: ['dateField' => 'start', 'endDateField' => 'end']),
			range: new CalendarRange(start: 'A', end: 'B')
		);

		self::assertSame(['start' => ['lte' => 'B'], 'end' => ['gte' => 'A']], $this->asked[1]);
		self::assertSame(3, $result['total']);
		self::assertSame([['id' => 1], ['uuid' => 'u-2'], ['id' => 3]], $result['objects']);
	}

	public function testTheSameEntityHydratedTwiceCountsOnce(): void {
		$first = new ObjectEntity();
		$first->setUuid('same-uuid');
		$second = new ObjectEntity();
		$second->setUuid('same-uuid');
		$this->searchReturns([[$first], [$second]]);

		$result = (new ViewObjectQueries(objects: $this->objects))->calendarObjects(
			view: self::view(calendar: ['dateField' => 'start', 'endDateField' => 'end']),
			range: new CalendarRange(start: 'A', end: 'B')
		);

		self::assertSame(1, $result['total']);
	}

	public function testAViewThatIsNoCalendarIsRefused(): void {
		$view = new View();
		$view->setPresentation(['viewType' => 'kanban']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('View is not a calendar view (viewType is "kanban")');

		(new ViewObjectQueries(objects: $this->objects))->calendarObjects(view: $view, range: new CalendarRange(start: 'A', end: 'B'));
	}

	public function testACalendarWithoutADateFieldIsRefused(): void {
		$this->expectExceptionMessage('Calendar view is missing calendar.dateField');

		(new ViewObjectQueries(objects: $this->objects))->calendarObjects(view: self::view(calendar: []), range: new CalendarRange(start: 'A', end: 'B'));
	}

	public function testACalendarWithoutARegisterAndSchemaIsRefused(): void {
		$this->expectExceptionMessage('Calendar view requires a register and schema in its query');

		(new ViewObjectQueries(objects: $this->objects))->calendarObjects(
			view: self::view(calendar: ['dateField' => 'start'], query: ['registers' => ['r']]),
			range: new CalendarRange(start: 'A', end: 'B')
		);
	}

	public function testTheBaseQueryKeepsTheFiltersAndSortButDropsTheReaderKeys(): void {
		$query = (new ViewObjectQueries(objects: $this->objects))->baseObjectQuery(
			query: ['filters' => ['status' => 'open', '_unreadFor' => 'ann'], 'sort' => ['title' => 'asc'], 'registers' => ['r']]
		);

		self::assertSame(['status' => 'open', '_order' => ['title' => 'asc']], $query);
	}
}
