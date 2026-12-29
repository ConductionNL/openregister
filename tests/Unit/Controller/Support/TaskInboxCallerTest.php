<?php

/**
 * Unit tests for TaskInboxCaller: who is asking for the task inbox.
 *
 * Pins that the audience carries the uid, the scope, the signed-in user's
 * groups and whether the uid is an administrator, and that every failure to
 * learn the groups or the admin flag fails closed: no groups, not an admin.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-user-wide-task-aggregate-endpoint
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\TaskInboxCaller;
use OCA\OpenRegister\Controller\Support\TasksControllerServices;
use OCA\OpenRegister\Controller\Support\TasksDomain;
use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(TaskInboxCaller::class)]
#[UsesClass(TaskInboxAudience::class)]
#[UsesClass(TasksControllerServices::class)]
#[UsesClass(TasksDomain::class)]
#[UsesClass(TasksPlatform::class)]
final class TaskInboxCallerTest extends TestCase {

	private function caller(?IUserSession $session, ?IGroupManager $groups): TaskInboxCaller {
		return new TaskInboxCaller(
			new TasksControllerServices(
				domain: new TasksDomain(
					taskService: $this->createMock(ObjectCalendarTasksInterface::class),
					objectService: $this->createMock(ObjectOperationsInterface::class)
				),
				platform: new TasksPlatform(userSession: $session, groupManager: $groups)
			)
		);
	}

	private function signedIn(): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		return $session;
	}

	public function testTheAudienceCarriesTheUidScopeGroupsAndAdminFlag(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['finance', 'ops']);
		$groups->expects($this->once())->method('isAdmin')->with('alice')->willReturn(true);

		$audience = $this->caller($this->signedIn(), $groups)->audience('alice', 'group');

		$this->assertSame(
			['alice', ['finance', 'ops'], true, 'group'],
			[$audience->uid, $audience->groupIds, $audience->isAdmin, $audience->scope]
		);
	}

	public function testANonAdminIsNotAnAdmin(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);
		$groups->method('isAdmin')->willReturn(false);

		$this->assertFalse($this->caller($this->signedIn(), $groups)->audience('bob', 'assigned')->isAdmin);
	}

	public function testNoSignedInUserHasNoGroupsAndTheGroupsAreNotAskedFor(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('getUserGroupIds');
		$groups->method('isAdmin')->willReturn(false);

		$this->assertSame([], $this->caller($session, $groups)->audience('bob', 'assigned')->groupIds);
	}

	public function testAFailingGroupLookupGivesNoGroups(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willThrowException(new RuntimeException('ldap down'));
		$groups->method('isAdmin')->willReturn(false);

		$this->assertSame([], $this->caller($this->signedIn(), $groups)->audience('bob', 'assigned')->groupIds);
	}

	public function testAFailingAdminCheckIsNotAnAdmin(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['admin']);
		$groups->method('isAdmin')->willThrowException(new RuntimeException('ldap down'));

		$audience = $this->caller($this->signedIn(), $groups)->audience('bob', 'assigned');

		$this->assertFalse($audience->isAdmin);
		$this->assertSame(['admin'], $audience->groupIds);
	}

	public function testASignedInCallerWithoutGroupManagerHasNoGroupsAndIsNoAdmin(): void {
		$audience = $this->caller($this->signedIn(), null)->audience('bob', 'assigned');

		$this->assertSame([[], false], [$audience->groupIds, $audience->isAdmin]);
	}

	public function testWithoutSessionOrGroupManagerTheCallerHasNoGroupsAndIsNoAdmin(): void {
		$audience = $this->caller(null, null)->audience('bob', 'assigned');

		$this->assertSame([[], false], [$audience->groupIds, $audience->isAdmin]);
	}
}//end class
