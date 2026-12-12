<?php

/**
 * Who may see the operations widget.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Dashboard;

use OCA\OpenRegister\Dashboard\OperationsViewer;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class OperationsViewerTest extends TestCase {

	public function testNobodySignedInIsNoAdministrator(): void {
		$this->assertFalse($this->viewer(signedIn: null)->isAdministrator());
	}//end testNobodySignedInIsNoAdministrator()

	public function testASignedInAdministratorIsOne(): void {
		$this->assertTrue($this->viewer(signedIn: 'admin')->isAdministrator());
	}//end testASignedInAdministratorIsOne()

	public function testASignedInUserIsNoAdministrator(): void {
		$this->assertFalse($this->viewer(signedIn: 'anna')->isAdministrator());
	}//end testASignedInUserIsNoAdministrator()

	public function testAnyUserIsJudgedByTheGroupManager(): void {
		$viewer = $this->viewer(signedIn: null);

		$this->assertTrue($viewer->isAdmin(userId: 'admin'));
		$this->assertFalse($viewer->isAdmin(userId: 'anna'));
	}//end testAnyUserIsJudgedByTheGroupManager()

	private function viewer(?string $signedIn): OperationsViewer {
		$user = null;
		if ($signedIn !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($signedIn);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');

		return new OperationsViewer(session: $session, groups: $groups);
	}//end viewer()
}//end class
