<?php

/**
 * TaskListDirectory: which calendars of the caller's home are writable task lists, and how each is described.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\Task\TaskListDirectory;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use PHPUnit\Framework\TestCase;

/**
 * The list entries built from CalDAV calendar rows.
 */
class TaskListDirectoryTest extends TestCase {
	private const SET   = '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set';
	private const OWNER = '{http://owncloud.org/ns}owner-principal';
	private const RO    = '{http://owncloud.org/ns}read-only';
	private const COLOR = '{http://apple.com/ns/ical/}calendar-color';

	/**
	 * The directory over a backend answering the given rows for `principals/users/ruben`.
	 *
	 * @param array<int, array<string, mixed>> $rows The calendar rows.
	 *
	 * @return TaskListDirectory The directory.
	 */
	private function directory(array $rows): TaskListDirectory {
		if (class_exists(CalDavBackend::class) === false) {
			$this->markTestSkipped('CalDavBackend not available');
		}

		$backend = $this->createMock(CalDavBackend::class);
		$backend->method('getCalendarsForUser')->willReturnCallback(
			fn (string $principal): array => $principal === 'principals/users/ruben' ? $rows : []
		);

		return new TaskListDirectory(calDavBackend: $backend, locator: new VtodoCalendarLocator(calDavBackend: $backend));
	}

	public function testAColorIsAnsweredAsAStringAndAMissingNameFallsBackToTheUri(): void {
		$lists = $this->directory(rows: [
			['id' => '5', 'uri' => 'werk', self::SET => 'VTODO', self::COLOR => '#0082C9'],
		])->writableLists(caller: 'ruben', owner: 'ruben');

		$this->assertSame(
			[['id' => 5, 'uri' => 'werk', 'displayName' => 'werk', 'color' => '#0082C9', 'owner' => 'ruben', 'shared' => false]],
			$lists
		);
	}

	public function testAWritableShareIsMarkedSharedAndAReadOnlyShareIsLeftOut(): void {
		$directory = $this->directory(rows: [
			['id' => 7, 'uri' => 'team', self::SET => 'VTODO', '{DAV:}displayname' => 'Team', self::OWNER => 'principals/users/annemiek', self::RO => false],
			['id' => 8, 'uri' => 'prive', self::SET => 'VTODO', '{DAV:}displayname' => 'Privé', self::OWNER => 'principals/users/annemiek', self::RO => true],
			['id' => 9, 'uri' => 'agenda', self::SET => 'VEVENT', self::OWNER => 'principals/users/annemiek'],
		]);

		$this->assertSame(
			[['id' => 7, 'uri' => 'team', 'displayName' => 'Team', 'color' => null, 'owner' => 'annemiek', 'shared' => true]],
			$directory->writableLists(caller: 'ruben', owner: 'annemiek')
		);
		$this->assertSame([7], $directory->writableCalendarIds(caller: 'ruben'));
	}

	public function testAReadOnlyFlagOnTheCallersOwnListDoesNotHideIt(): void {
		$ids = $this->directory(rows: [
			['id' => 3, 'uri' => 'eigen', self::SET => 'VTODO', self::RO => true],
		])->writableCalendarIds(caller: 'ruben');

		$this->assertSame([3], $ids);
	}
}
