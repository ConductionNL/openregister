<?php

/**
 * ExampleSetTaskCalendar gives a set task's assignee the Personal calendar
 * Nextcloud writes at the first sign-in, when the account has no calendar
 * that takes tasks, so the task engine can copy the task into it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 * @author   Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskCalendar;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskCalendar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\VtodoCalendarLocator::class)]
class ExampleSetTaskCalendarTest extends TestCase {

	private const COMPONENTS = '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set';

	/**
	 * @var CalDavBackend&MockObject
	 */
	private CalDavBackend&MockObject $caldav;

	/**
	 * Class under test.
	 *
	 * @var ExampleSetTaskCalendar
	 */
	private ExampleSetTaskCalendar $calendar;

	/**
	 * Wire the container to the calendar store mock and the real VTODO lookup.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->caldav = $this->createMock(CalDavBackend::class);
		$container    = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[CalDavBackend::class, $this->caldav],
				[\OCA\OpenRegister\Kernel\Contracts\VtodoCalendarCheckInterface::class, new VtodoCalendarLocator($this->caldav)],
			]
		);
		$this->calendar = new ExampleSetTaskCalendar($container);
	}

	/**
	 * A fresh account (no calendar at all) gets the Personal calendar.
	 *
	 * @return void
	 */
	public function testAccountWithoutCalendarGetsPersonal(): void {
		$this->caldav->method('getCalendarsForUser')->with('principals/users/hans')->willReturn([]);
		$this->caldav->expects($this->once())->method('createCalendar')
			->with('principals/users/hans', 'personal', ['{DAV:}displayname' => 'Personal'])
			->willReturn(12);

		$this->assertTrue($this->calendar->ensureFor('hans'));
	}

	/**
	 * Only a birthday calendar (events only) is not one that takes tasks.
	 *
	 * @return void
	 */
	public function testEventsOnlyCalendarIsNotEnough(): void {
		$this->caldav->method('getCalendarsForUser')->willReturn(
			[['id' => 3, 'uri' => 'contact_birthdays', self::COMPONENTS => 'VEVENT']]
		);
		$this->caldav->expects($this->once())->method('createCalendar')->willReturn(13);

		$this->assertTrue($this->calendar->ensureFor('hans'));
	}

	/**
	 * An account with a calendar that takes tasks keeps what it has.
	 *
	 * @return void
	 */
	public function testCalendarTakingTasksIsKept(): void {
		$this->caldav->method('getCalendarsForUser')->willReturn(
			[['id' => 4, 'uri' => 'werk', self::COMPONENTS => 'VEVENT,VTODO']]
		);
		$this->caldav->expects($this->never())->method('createCalendar');

		$this->assertFalse($this->calendar->ensureFor('hans'));
	}

	/**
	 * A Personal calendar that does not take tasks is the account's choice: no second one is tried.
	 *
	 * @return void
	 */
	public function testPersonalWithoutTasksIsLeftAlone(): void {
		$this->caldav->method('getCalendarsForUser')->willReturn(
			[['id' => 5, 'uri' => 'personal', self::COMPONENTS => 'VEVENT']]
		);
		$this->caldav->expects($this->never())->method('createCalendar');

		$this->assertFalse($this->calendar->ensureFor('hans'));
	}

	/**
	 * No assignee: nothing is looked up or written.
	 *
	 * @return void
	 */
	public function testNoAssigneeDoesNothing(): void {
		$this->caldav->expects($this->never())->method('getCalendarsForUser');
		$this->caldav->expects($this->never())->method('createCalendar');

		$this->assertFalse($this->calendar->ensureFor(''));
	}

	/**
	 * A calendar store that fails never refuses the task.
	 *
	 * @return void
	 */
	public function testFailingStoreIsBestEffort(): void {
		$this->caldav->method('getCalendarsForUser')->willReturn([]);
		$this->caldav->method('createCalendar')->willThrowException(new RuntimeException('dav down'));

		$this->assertFalse($this->calendar->ensureFor('hans'));
	}
}
