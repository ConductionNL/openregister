<?php

/**
 * A caller the user manager does not know is still the organizer, by uid only;
 * a list's colour is reported as text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\Task\ObjectTaskAssignment;
use OCA\OpenRegister\Service\Task\TaskListDirectory;
use OCA\OpenRegister\Service\Task\TaskParty;
use OCA\OpenRegister\Service\Task\TaskTargetResolver;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskTargetResolver::class)]
#[CoversClass(TaskListDirectory::class)]
#[UsesClass(VtodoCalendarLocator::class)]
#[UsesClass(ObjectTaskAssignment::class)]
#[UsesClass(TaskParty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TaskTargetResolverUnknownCallerTest extends TestCase {

	private const SET = '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set';
	private const OWNER = '{http://owncloud.org/ns}owner-principal';

	private TaskListDirectory $lists;
	private TaskTargetResolver $resolver;

	protected function setUp(): void {
		if (class_exists(CalDavBackend::class) === false) {
			$this->markTestSkipped('CalDavBackend not available');
		}

		$backend = $this->createMock(CalDavBackend::class);
		$backend->method('getCalendarsForUser')->willReturnCallback(fn (string $principal): array => match ($principal) {
			'principals/users/ghost' => [
				['id' => 5, 'uri' => 'tasks', self::SET => 'VTODO', '{http://apple.com/ns/ical/}calendar-color' => 0xff0000],
				['id' => 6, 'uri' => 'shared', self::SET => 'VTODO', self::OWNER => 'principals/users/annemiek'],
			],
			default => [],
		});

		$annemiek = $this->createMock(IUser::class);
		$annemiek->method('getDisplayName')->willReturn('Annemiek Vos');
		$annemiek->method('getEMailAddress')->willReturn(null);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => $uid === 'annemiek' ? $annemiek : null);

		$locator        = new VtodoCalendarLocator(calDavBackend: $backend);
		$this->lists    = new TaskListDirectory(calDavBackend: $backend, locator: $locator);
		$this->resolver = new TaskTargetResolver(lists: $this->lists, locator: $locator, userManager: $users);
	}

	public function testAnUnknownCallerIsTheOrganizerByUidOnly(): void {
		$target = $this->resolver->resolve(caller: 'ghost', data: ['assignee' => 'annemiek', 'calendarId' => '6']);

		$this->assertSame(6, $target['calendarId']);
		$this->assertSame('ghost', $target['assignment']->organizer->uid);
		$this->assertSame('', $target['assignment']->organizer->name);
		$this->assertSame('Annemiek Vos', $target['assignment']->assignee->name);
	}

	public function testAListColourIsReportedAsText(): void {
		$lists = $this->lists->writableLists(caller: 'ghost', owner: 'ghost');

		$this->assertSame([['id' => 5, 'uri' => 'tasks', 'displayName' => 'tasks', 'color' => '16711680', 'owner' => 'ghost', 'shared' => false]], $lists);
	}
}
