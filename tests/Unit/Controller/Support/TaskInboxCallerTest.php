<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TaskInboxCaller, directly: the audience of the task aggregate carries the
 * caller's uid and scope, the session user's groups and the admin fact, and
 * falls back to no groups and no admin when a backend is missing or fails.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\TaskInboxCaller;
use OCA\OpenRegister\Controller\Support\TasksControllerServices;
use OCA\OpenRegister\Controller\Support\TasksDomain;
use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class TaskInboxCallerTest extends TestCase
{
    private function caller(?IUserSession $session, ?IGroupManager $groups): TaskInboxCaller
    {
        $services = new TasksControllerServices(
            domain: new TasksDomain(
                taskService: $this->createMock(ObjectCalendarTasksInterface::class),
                objectService: $this->createMock(ObjectOperationsInterface::class),
            ),
            platform: new TasksPlatform(userSession: $session, groupManager: $groups),
        );

        return new TaskInboxCaller(services: $services);
    }

    private function sessionWith(?IUser $user): IUserSession
    {
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        return $session;
    }

    public function testAudienceCarriesGroupsAdminUidAndScope(): void
    {
        $user   = $this->createMock(IUser::class);
        $groups = $this->createMock(IGroupManager::class);
        $groups->expects($this->once())->method('getUserGroupIds')->with($user)->willReturn(['team-a', 'team-b']);
        $groups->expects($this->once())->method('isAdmin')->with('jan')->willReturn(true);

        $audience = $this->caller($this->sessionWith($user), $groups)->audience(uid: 'jan', scope: 'all');

        $this->assertSame('jan', $audience->uid);
        $this->assertSame(['team-a', 'team-b'], $audience->groupIds);
        $this->assertTrue($audience->isAdmin);
        $this->assertSame('all', $audience->scope);
    }

    public function testANonAdminIsNotAdmin(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('getUserGroupIds')->willReturn(['team-a']);
        $groups->method('isAdmin')->with('ines')->willReturn(false);

        $audience = $this->caller($this->sessionWith($this->createMock(IUser::class)), $groups)->audience(uid: 'ines', scope: 'assigned');

        $this->assertFalse($audience->isAdmin);
        $this->assertSame(['team-a'], $audience->groupIds);
    }

    public function testNoSessionUserMeansNoGroups(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->expects($this->never())->method('getUserGroupIds');
        $groups->method('isAdmin')->willReturn(false);

        $audience = $this->caller($this->sessionWith(null), $groups)->audience(uid: 'jan', scope: 'assigned');

        $this->assertSame([], $audience->groupIds);
    }

    public function testWithoutBackendsTheAudienceHasNoGroupsAndNoAdmin(): void
    {
        $audience = $this->caller(null, null)->audience(uid: 'jan', scope: 'assigned');

        $this->assertSame('jan', $audience->uid);
        $this->assertSame([], $audience->groupIds);
        $this->assertFalse($audience->isAdmin);
        $this->assertSame('assigned', $audience->scope);
    }

    public function testASessionWithoutGroupManagerHasNoGroups(): void
    {
        $audience = $this->caller($this->sessionWith($this->createMock(IUser::class)), null)->audience(uid: 'jan', scope: 'assigned');

        $this->assertSame([], $audience->groupIds);
        $this->assertFalse($audience->isAdmin);
    }

    public function testFailingGroupBackendFallsBackToNoGroupsAndNoAdmin(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('getUserGroupIds')->willThrowException(new RuntimeException('LDAP down'));
        $groups->method('isAdmin')->willThrowException(new RuntimeException('LDAP down'));

        $audience = $this->caller($this->sessionWith($this->createMock(IUser::class)), $groups)->audience(uid: 'jan', scope: 'assigned');

        $this->assertSame([], $audience->groupIds);
        $this->assertFalse($audience->isAdmin);
    }
}
