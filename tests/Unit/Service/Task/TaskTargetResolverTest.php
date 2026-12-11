<?php

/**
 * Where a new standalone object task goes and who it is for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use InvalidArgumentException;
use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Exception\TaskListAccessDeniedException;
use OCA\OpenRegister\Service\Task\ObjectTaskAssignment;
use OCA\OpenRegister\Service\Task\TaskListDirectory;
use OCA\OpenRegister\Service\Task\TaskParty;
use OCA\OpenRegister\Service\Task\TaskTargetResolver;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * The caller is `ruben`. His home lists: his own Taken (1) and a calendar of
 * events only (2); Annemiek's Wdto team (10) shared with write access, her
 * Privé (11) shared read-only, and Joost's Team (20) shared with write access.
 */
class TaskTargetResolverTest extends TestCase {

	private const SET = '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set';
	private const OWNER = '{http://owncloud.org/ns}owner-principal';
	private const RO = '{http://owncloud.org/ns}read-only';

	private TaskListDirectory $lists;
	private TaskTargetResolver $resolver;

	protected function setUp(): void {
		if (class_exists(CalDavBackend::class) === false) {
			$this->markTestSkipped('CalDavBackend not available');
		}

		$backend = $this->createMock(CalDavBackend::class);
		$backend->method('getCalendarsForUser')->willReturnCallback(fn (string $principal): array => $principal === 'principals/users/ruben' ? [
			['id' => 2, 'uri' => 'personal', self::SET => 'VEVENT', '{DAV:}displayname' => 'Personal'],
			['id' => 1, 'uri' => 'tasks', self::SET => 'VEVENT,VTODO', '{DAV:}displayname' => 'Taken', self::OWNER => 'principals/users/ruben'],
			['id' => 10, 'uri' => 'wdto_shared_by_annemiek', self::SET => 'VTODO', '{DAV:}displayname' => 'Wdto team', self::OWNER => 'principals/users/annemiek', self::RO => false],
			['id' => 11, 'uri' => 'prive_shared_by_annemiek', self::SET => 'VTODO', '{DAV:}displayname' => 'Privé', self::OWNER => 'principals/users/annemiek', self::RO => true],
			['id' => 20, 'uri' => 'team_shared_by_joost', self::SET => 'VTODO', '{DAV:}displayname' => 'Team', self::OWNER => 'principals/users/joost'],
			['id' => 30, 'uri' => 'room', self::SET => 'VTODO', self::OWNER => 'principals/calendar-rooms/zaal-1'],
		] : []);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => match ($uid) {
			'ruben' => $this->user(name: 'Ruben', mail: 'ruben@example.org'),
			'annemiek' => $this->user(name: 'Annemiek Vos', mail: 'annemiek@example.org'),
			'joost' => $this->user(name: 'Joost', mail: null),
			default => null,
		});

		$locator = new VtodoCalendarLocator(calDavBackend: $backend);
		$this->lists = new TaskListDirectory(calDavBackend: $backend, locator: $locator);
		$this->resolver = new TaskTargetResolver(lists: $this->lists, locator: $locator, userManager: $users);
	}

	private function user(string $name, ?string $mail): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getDisplayName')->willReturn($name);
		$user->method('getEMailAddress')->willReturn($mail);
		return $user;
	}

	public function testTheCallersListsAreTheOwnTaskListsOnly(): void {
		$lists = $this->lists->writableLists(caller: 'ruben', owner: 'ruben');

		$this->assertSame([['id' => 1, 'uri' => 'tasks', 'displayName' => 'Taken', 'color' => null, 'owner' => 'ruben', 'shared' => false]], $lists);
	}

	public function testAnotherPersonsListsAreTheirWritableSharesOnly(): void {
		$lists = $this->lists->writableLists(caller: 'ruben', owner: 'annemiek');

		$this->assertSame([10], array_column($lists, 'id'));
		$this->assertTrue($lists[0]['shared']);
		$this->assertSame('annemiek', $lists[0]['owner']);
	}

	public function testAPersonWhoSharedNothingHasNoLists(): void {
		$this->assertSame([], $this->lists->writableLists(caller: 'ruben', owner: 'nobody'));
	}

	public function testWithoutAssigneeOrListTheTaskIsTheCallersInTheirFirstList(): void {
		$target = $this->resolver->resolve(caller: 'ruben', data: ['summary' => 'x']);

		$this->assertSame(1, $target['calendarId']);
		$this->assertNull($target['assignment'], 'no assignee named: the document stays as it always was');
	}

	public function testTheCallerAsAssigneeIsRecordedWithoutOrganizerOrAttendee(): void {
		$target = $this->resolver->resolve(caller: 'ruben', data: ['assignee' => 'ruben', 'calendarId' => 1]);

		$this->assertSame(['X-OPENREGISTER-ASSIGNEE:ruben'], $target['assignment']->lines());
	}

	public function testATaskForAnotherPersonGoesIntoTheirSharedListWithOrganizerAndAttendee(): void {
		$target = $this->resolver->resolve(caller: 'ruben', data: ['assignee' => 'annemiek', 'calendarId' => '10']);

		$this->assertSame(10, $target['calendarId']);
		$this->assertSame([
			'X-OPENREGISTER-ASSIGNEE:annemiek',
			'ORGANIZER;CN="Ruben":mailto:ruben@example.org',
			'ATTENDEE;CN="Annemiek Vos";PARTSTAT=NEEDS-ACTION:mailto:annemiek@example.org',
		], $target['assignment']->lines());
	}

	public function testWithoutAListATaskForAnotherPersonGoesIntoTheirFirstWritableList(): void {
		$this->assertSame(10, $this->resolver->resolve(caller: 'ruben', data: ['assignee' => 'annemiek'])['calendarId']);
	}

	public function testATaskForSomeoneWhoSharedNoListGoesIntoTheCallersOwnList(): void {
		$target = $this->resolver->resolve(caller: 'ruben', data: ['assignee' => 'joost', 'calendarId' => '1']);

		$this->assertSame(1, $target['calendarId']);
		$this->assertSame(['X-OPENREGISTER-ASSIGNEE:joost'], $target['assignment']->lines(), 'Joost has no mail address, so no ATTENDEE');
	}

	public function testAReadOnlyShareIsRefused(): void {
		$this->expectException(TaskListAccessDeniedException::class);
		$this->resolver->resolve(caller: 'ruben', data: ['assignee' => 'annemiek', 'calendarId' => '11']);
	}

	public function testAWritableListOfAThirdPersonIsRefused(): void {
		$this->expectException(TaskListAccessDeniedException::class);
		$this->resolver->resolve(caller: 'ruben', data: ['assignee' => 'annemiek', 'calendarId' => '20']);
	}

	public function testAListOutsideTheCallersHomeIsRefused(): void {
		$this->expectException(TaskListAccessDeniedException::class);
		$this->resolver->resolve(caller: 'ruben', data: ['calendarId' => '999']);
	}

	public function testACalendarOwnedByARoomIsNoOnesList(): void {
		$this->expectException(TaskListAccessDeniedException::class);
		$this->resolver->resolve(caller: 'ruben', data: ['calendarId' => '30']);
	}

	public function testAnUnknownAssigneeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->resolver->resolve(caller: 'ruben', data: ['assignee' => 'ghost']);
	}

	public function testANameCannotBreakOutOfItsParameter(): void {
		$assignment = new ObjectTaskAssignment(
			assignee: new TaskParty(uid: 'a', name: "Evil\"\r\nATTENDEE:x", mail: "a@example.org\r\nX:y"),
			organizer: new TaskParty(uid: 'b', name: 'B', mail: 'b@example.org')
		);

		foreach ($assignment->lines() as $line) {
			$this->assertStringNotContainsString("\n", $line);
		}

		$this->assertSame('ATTENDEE;CN="Evil\'  ATTENDEE:x";PARTSTAT=NEEDS-ACTION:mailto:a@example.orgX:y', $assignment->lines()[2]);
	}
}
