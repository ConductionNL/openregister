<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Calendar selection by uid: the first VTODO-capable calendar of the NAMED
 * user, and a named exception when there is none.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\NoVtodoCalendarException;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use PHPUnit\Framework\TestCase;

class VtodoCalendarLocatorTest extends TestCase {
	private const COMPONENTS = '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set';

	public function testItPicksTheFirstVtodoCalendarOfTheNamedUser(): void {
		$backend = $this->createMock(\OCA\DAV\CalDAV\CalDavBackend::class);
		$backend->expects($this->once())->method('getCalendarsForUser')
			->with('principals/users/approver')
			->willReturn([
				['id' => 7, 'uri' => 'birthdays', self::COMPONENTS => 'VEVENT'],
				['id' => 9, 'uri' => 'personal', self::COMPONENTS => 'VEVENT,VTODO'],
				['id' => 11, 'uri' => 'tasks', self::COMPONENTS => 'VTODO'],
			]);

		$calendar = (new VtodoCalendarLocator($backend))->forUser('approver');

		$this->assertSame(['id' => 9, 'uri' => 'personal'], $calendar);
	}

	public function testNoVtodoCalendarIsANamedException(): void {
		$backend = $this->createMock(\OCA\DAV\CalDAV\CalDavBackend::class);
		$backend->method('getCalendarsForUser')->willReturn([
			['id' => 7, 'uri' => 'birthdays', self::COMPONENTS => 'VEVENT'],
		]);

		$this->expectException(NoVtodoCalendarException::class);
		$this->expectExceptionMessage('No VTODO-supporting calendar found for user nocal');

		(new VtodoCalendarLocator($backend))->forUser('nocal');
	}

	public function testItReadsEveryComponentSetShape(): void {
		$locator = new VtodoCalendarLocator($this->createMock(\OCA\DAV\CalDAV\CalDavBackend::class));

		$this->assertTrue($locator->supportsVtodo('VEVENT,VTODO'));
		$this->assertTrue($locator->supportsVtodo(['VEVENT', 'vtodo']));
		$this->assertFalse($locator->supportsVtodo(['VEVENT']));
		$this->assertFalse($locator->supportsVtodo(null));

		$object = new class {
			public function getValue(): array {
				return ['VTODO'];
			}
		};
		$this->assertTrue($locator->supportsVtodo($object));
	}

	/**
	 * No task list yet: one is made, taking tasks only, under a free uri (#977).
	 */
	public function testEnsureMakesATaskOnlyListUnderAFreeUri(): void {
		$backend = $this->createMock(\OCA\DAV\CalDAV\CalDavBackend::class);
		$made = ['id' => 9, 'uri' => 'tasks-2', '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => 'VTODO'];
		$backend->method('getCalendarsForUser')->willReturnOnConsecutiveCalls(
			[['id' => 1, 'uri' => 'tasks', '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => 'VEVENT']],
			[['id' => 1, 'uri' => 'tasks', '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => 'VEVENT']],
			[['id' => 1, 'uri' => 'tasks'], $made]
		);
		$backend->expects($this->once())->method('createCalendar')->with(
			'principals/users/newbie',
			'tasks-2',
			$this->callback(static fn (array $props): bool => $props['{DAV:}displayname'] === 'Taken'
				&& $props['components'] === 'VTODO')
		);

		$list = (new VtodoCalendarLocator($backend))->ensureForUser('newbie', 'Taken');

		$this->assertSame(['id' => 9, 'uri' => 'tasks-2', 'created' => true], $list);
	}

	/**
	 * A task list exists: it is returned and nothing is made.
	 */
	public function testEnsureKeepsAnExistingList(): void {
		$backend = $this->createMock(\OCA\DAV\CalDAV\CalDavBackend::class);
		$backend->method('getCalendarsForUser')->willReturn(
			[['id' => 4, 'uri' => 'mine', '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => 'VTODO']]
		);
		$backend->expects($this->never())->method('createCalendar');

		$this->assertSame(['id' => 4, 'uri' => 'mine', 'created' => false], (new VtodoCalendarLocator($backend))->ensureForUser('u', 'Tasks'));
	}
}
