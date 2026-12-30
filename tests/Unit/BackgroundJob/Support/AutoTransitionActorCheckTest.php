<?php

/**
 * The captured user of queued automatic moves may act only while it exists and is enabled.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\AutoTransitionActorCheck;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(AutoTransitionActorCheck::class)]
final class AutoTransitionActorCheckTest extends TestCase {

	/**
	 * A session-less origin has no account to check and may act.
	 *
	 * @return void
	 */
	public function testASessionLessOriginMayAct(): void {
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertTrue((new AutoTransitionActorCheck($users, $logger))->isUsable(userId: null));
	}//end testASessionLessOriginMayAct()

	/**
	 * An enabled user may act, and nothing is logged.
	 *
	 * @return void
	 */
	public function testAnEnabledUserMayAct(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertTrue((new AutoTransitionActorCheck($this->usersReturning($this->user(enabled: true)), $logger))->isUsable(userId: 'sanne'));
	}//end testAnEnabledUserMayAct()

	/**
	 * A disabled user may not act, and the skip is logged with the user id.
	 *
	 * @return void
	 */
	public function testADisabledUserMayNotActAndIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('gone or disabled'), $this->callback(static fn (array $context): bool => $context['userId'] === 'mark'));

		$this->assertFalse((new AutoTransitionActorCheck($this->usersReturning($this->user(enabled: false)), $logger))->isUsable(userId: 'mark'));
	}//end testADisabledUserMayNotActAndIsLogged()

	/**
	 * A user that no longer exists may not act, and the skip is logged.
	 *
	 * @return void
	 */
	public function testAGoneUserMayNotActAndIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertFalse((new AutoTransitionActorCheck($this->usersReturning(null), $logger))->isUsable(userId: 'gone'));
	}//end testAGoneUserMayNotActAndIsLogged()

	/**
	 * A user manager whose lookup answers the given user.
	 *
	 * @param IUser|null $user The user the lookup answers.
	 *
	 * @return IUserManager
	 */
	private function usersReturning(?IUser $user): IUserManager {
		$users = $this->createStub(IUserManager::class);
		$users->method('get')->willReturn($user);
		return $users;
	}//end usersReturning()

	/**
	 * A user that is enabled or not.
	 *
	 * @param bool $enabled Whether the account is enabled.
	 *
	 * @return IUser
	 */
	private function user(bool $enabled): IUser {
		$user = $this->createStub(IUser::class);
		$user->method('isEnabled')->willReturn($enabled);
		return $user;
	}//end user()
}//end class
