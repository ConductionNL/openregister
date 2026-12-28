<?php

/**
 * BarAccounts tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\BarAccounts;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The account questions the bar endpoints ask.
 */
final class BarAccountsTest extends TestCase {

	/**
	 * An account the user manager knows exists; one it does not know does not.
	 *
	 * @return void
	 */
	public function testAnAccountExistsOnlyWhenTheUserManagerKnowsIt(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => $uid === 'alice');
		$accounts = new BarAccounts(userSession: $this->createMock(IUserSession::class), users: $users);

		$this->assertTrue($accounts->exists(userId: 'alice'));
		$this->assertFalse($accounts->exists(userId: 'ghost'));
	}//end testAnAccountExistsOnlyWhenTheUserManagerKnowsIt()

	/**
	 * The caller is the signed-in administrator.
	 *
	 * @return void
	 */
	public function testTheCallerIsTheSignedInAdministrator(): void {
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($admin);
		$accounts = new BarAccounts(userSession: $session, users: $this->createMock(IUserManager::class));

		$this->assertSame('admin', $accounts->callerId());
	}//end testTheCallerIsTheSignedInAdministrator()

	/**
	 * Without a session the caller is the empty id.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheCallerIsEmpty(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$accounts = new BarAccounts(userSession: $session, users: $this->createMock(IUserManager::class));

		$this->assertSame('', $accounts->callerId());
	}//end testWithoutASessionTheCallerIsEmpty()
}//end class
