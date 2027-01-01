<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ConditionUser::of directly: the signed-in user's uid and group ids, and an
 * empty uid with no groups when nobody is signed in (no group lookup then).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Lifecycle\ConditionUser;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class ConditionUserTest extends TestCase
{
    public function testSignedInUserGivesUidAndGroups(): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('ines');
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $groups = $this->createMock(IGroupManager::class);
        $groups->expects($this->once())->method('getUserGroupIds')->with($user)->willReturn(['vth', 'admin']);

        $this->assertSame(['uid' => 'ines', 'groups' => ['vth', 'admin']], ConditionUser::of($session, $groups));
    }

    public function testNobodySignedInGivesEmptyUidAndNoGroups(): void
    {
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn(null);
        $groups = $this->createMock(IGroupManager::class);
        $groups->expects($this->never())->method('getUserGroupIds');

        $this->assertSame(['uid' => '', 'groups' => []], ConditionUser::of($session, $groups));
    }
}
