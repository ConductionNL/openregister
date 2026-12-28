<?php

/**
 * Unit tests for ObjectDateCalendar: read-only, and its search asks the shared generator.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\CalendarSearchCriteria;
use OCA\OpenRegister\Calendar\CalendarSearchPage;
use OCA\OpenRegister\Calendar\CalendarSearchQuery;
use OCA\OpenRegister\Calendar\DeclaredDateCalendars;
use OCA\OpenRegister\Calendar\ObjectDateCalendar;
use OCA\OpenRegister\Calendar\ObjectDateCalendarLabel;
use OCA\OpenRegister\Calendar\ObjectDateCalendarListing;
use OCA\OpenRegister\Calendar\ObjectDateCalendarScope;
use OCA\OpenRegister\Calendar\ObjectDateCalendarTarget;
use OCA\OpenRegister\Db\CalendarFeedToken;
use OCP\Calendar\Exceptions\CalendarException;
use OCP\Calendar\ICalendarIsWritable;
use OCP\Calendar\ICreateFromString;
use OCP\Constants;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VEvent;

class ObjectDateCalendarTest extends TestCase {

	/**
	 * @var DeclaredDateCalendars&MockObject
	 */
	private DeclaredDateCalendars $source;

	private ObjectDateCalendarScope $scope;

	private ObjectDateCalendar $calendar;

	protected function setUp(): void {
		parent::setUp();

		$this->source = $this->createMock(DeclaredDateCalendars::class);
		$this->scope  = new ObjectDateCalendarScope(
			label: new ObjectDateCalendarLabel(displayName: 'Bezwaren', color: '#123456'),
			listing: new ObjectDateCalendarListing(
				target: new ObjectDateCalendarTarget(scopeType: CalendarFeedToken::SCOPE_SCHEMA, scopeId: '9'),
				principalUri: 'principals/users/alice'
			)
		);
		$this->calendar = new ObjectDateCalendar($this->scope, $this->source);
	}

	public function testItDescribesItselfFromItsScope(): void {
		$this->assertSame('openregister-schema-9', $this->calendar->getKey());
		$this->assertSame('openregister-schema-9', $this->calendar->getUri());
		$this->assertSame('Bezwaren', $this->calendar->getDisplayName());
		$this->assertSame('#123456', $this->calendar->getDisplayColor());
		$this->assertFalse($this->calendar->isDeleted());
	}

	public function testItIsReadOnly(): void {
		$this->assertSame(Constants::PERMISSION_READ, $this->calendar->getPermissions());
		$this->assertInstanceOf(ICalendarIsWritable::class, $this->calendar);
		$this->assertFalse($this->calendar->isWritable());
	}

	public function testAClientWriteIsRefusedNotAccepted(): void {
		$this->assertInstanceOf(ICreateFromString::class, $this->calendar);
		$this->source->expects($this->never())->method($this->anything());

		$this->expectException(CalendarException::class);
		$this->expectExceptionMessage(ObjectDateCalendar::READ_ONLY_MESSAGE);

		$this->calendar->createFromString('moved.ics', "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n");
	}

	public function testAMinimalClientWriteIsRefusedToo(): void {
		$this->expectException(CalendarException::class);
		$this->expectExceptionMessage(ObjectDateCalendar::READ_ONLY_MESSAGE);

		$this->calendar->createFromStringMinimal('moved.ics', "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n");
	}

	public function testSearchAsksTheSourceForThisScopeWithTheQuery(): void {
		$result = [['id' => 'uid-1', 'type' => 'VEVENT']];
		$this->source->expects($this->once())->method('searchResults')
			->with(
				$this->identicalTo($this->scope),
				$this->callback(
					static function (CalendarSearchQuery $query): bool {
						return $query->pattern === 'bezwaar'
							&& $query->options === ['timerange' => ['start' => '2026-10-01']]
							&& $query->limit === 10
							&& $query->offset === 5;
					}
				)
			)
			->willReturn($result);

		$this->assertSame(
			$result,
			$this->calendar->search('bezwaar', ['SUMMARY'], ['timerange' => ['start' => '2026-10-01']], 10, 5)
		);
	}
	public function testTheCalDavWrapperGetsComponentsOfEveryEvent(): void {
		$rows = [
			[
				'id' => 'u-1',
				'type' => 'VEVENT',
				'objects' => [['UID' => ['u-1', []], 'DTSTART' => ['20261020', ['VALUE' => 'DATE']], 'SUMMARY' => ['Termijn', []]]],
			],
			[
				'id' => 'u-2',
				'type' => 'VEVENT',
				'objects' => [['UID' => ['u-2', []], 'DTSTART' => ['20261021', ['VALUE' => 'DATE']]]],
			],
		];
		// One read for the listing and every lookup by UID or filename after it:
		// AppCalendar looks up each listed entry, and each lookup used to read
		// the whole calendar again.
		$this->source->expects($this->once())->method('searchResults')
			->with(
				$this->identicalTo($this->scope),
				$this->callback(
					static function (CalendarSearchQuery $query): bool {
						// The wrapper's own pattern is a UID or a filename, never a summary text.
						return $query->pattern === '' && $query->options === [] && $query->limit === null && $query->offset === null;
					}
				)
			)
			->willReturn($rows);

		$all = $this->calendar->search('');
		$this->assertCount(2, $all);
		$this->assertInstanceOf(VEvent::class, $all[0]);
		$this->assertSame('u-1', (string)$all[0]['UID']);
		$this->assertSame('Termijn', (string)$all[0]->SUMMARY);

		$byUid = $this->calendar->search('u-2', ['UID']);
		$this->assertCount(1, $byUid);
		$this->assertSame('u-2', (string)$byUid[0]->UID);

		$byName = $this->calendar->search('u-1.ics', ['X-FILENAME']);
		$this->assertCount(1, $byName);
		$this->assertSame('u-1', (string)$byName[0]->UID);
	}

	public function testATextSearchStillAsksTheSourceEachTime(): void {
		$this->source->expects($this->exactly(3))->method('searchResults')->willReturn([]);

		$this->calendar->search('');
		$this->calendar->search('bezwaar', ['SUMMARY']);
		$this->calendar->search('bezwaar', ['SUMMARY']);
	}
}
