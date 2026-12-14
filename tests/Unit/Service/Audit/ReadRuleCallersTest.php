<?php

/**
 * ReadRuleCallers: the session reader with their groups and administrator flag, or an anonymous one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\ReadRuleCallers;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class ReadRuleCallersTest extends TestCase {
	public function testAnAnonymousSessionIsAReaderWithoutGroups(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('getUserGroupIds');

		$caller = (new ReadRuleCallers(userSession: $session, groupManager: $groups))->current();

		$this->assertNull($caller->userId);
		$this->assertSame([], $caller->groups);
		$this->assertFalse($caller->isAdministrator());
		$this->assertSame(['public'], $caller->principals());
	}

	public function testASignedInReaderCarriesTheirGroupsAndAdministratorFlag(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->with($user)->willReturn(['staff']);
		$groups->method('isAdmin')->with('anna')->willReturn(true);

		$caller = (new ReadRuleCallers(userSession: $session, groupManager: $groups))->current();

		$this->assertSame('anna', $caller->userId);
		$this->assertSame(['staff'], $caller->groups);
		$this->assertTrue($caller->isAdministrator());
	}
}
