<?php

/**
 * Unit tests for TaskSessionCaller.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskSessionCaller;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(TaskSessionCaller::class)]
class TaskSessionCallerTest extends TestCase {

	/**
	 * A session whose user has this uid.
	 *
	 * @param string|null $uid The uid, or null for no session.
	 *
	 * @return IUserSession The session.
	 */
	private function session(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()

	/**
	 * Uid is the session user or null.
	 *
	 * @return void
	 */
	public function testUidIsTheSessionUserOrNull(): void {
		$this->assertSame('alice', (new TaskSessionCaller(userSession: $this->session('alice'), groupManager: null))->uid());
		$this->assertNull((new TaskSessionCaller(userSession: $this->session(null), groupManager: null))->uid());
	}//end testUidIsTheSessionUserOrNull()

	/**
	 * Audience carries groups admin and scope.
	 *
	 * @return void
	 */
	public function testAudienceCarriesGroupsAdminAndScope(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['staff', 'team-a']);
		$groups->method('isAdmin')->with('alice')->willReturn(true);

		$audience = (new TaskSessionCaller(userSession: $this->session('alice'), groupManager: $groups))->audience(uid: 'alice', scope: 'candidate');

		$this->assertSame('alice', $audience->uid);
		$this->assertSame(['staff', 'team-a'], $audience->groupIds);
		$this->assertTrue($audience->isAdmin);
		$this->assertSame('candidate', $audience->scope);
	}//end testAudienceCarriesGroupsAdminAndScope()

	/**
	 * Audience is fail closed without backend for another uid or on failure.
	 *
	 * @return void
	 */
	public function testAudienceIsFailClosedWithoutBackendForAnotherUidOrOnFailure(): void {
		$none = (new TaskSessionCaller(userSession: $this->session('alice'), groupManager: null))->audience(uid: 'alice', scope: 'assigned');
		$this->assertSame([], $none->groupIds);
		$this->assertFalse($none->isAdmin);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['staff']);
		$other = (new TaskSessionCaller(userSession: $this->session('alice'), groupManager: $groups))->audience(uid: 'bob', scope: 'assigned');
		$this->assertSame([], $other->groupIds);

		$broken = $this->createMock(IGroupManager::class);
		$broken->method('getUserGroupIds')->willThrowException(new RuntimeException('down'));
		$broken->method('isAdmin')->willThrowException(new RuntimeException('down'));
		$failed = (new TaskSessionCaller(userSession: $this->session('alice'), groupManager: $broken))->audience(uid: 'alice', scope: 'assigned');
		$this->assertSame([], $failed->groupIds);
		$this->assertFalse($failed->isAdmin);
	}//end testAudienceIsFailClosedWithoutBackendForAnotherUidOrOnFailure()
}//end class
