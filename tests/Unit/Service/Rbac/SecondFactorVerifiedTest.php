<?php

/**
 * Direct tests for SecondFactorReadGate::hasVerifiedSecondFactor().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Rbac\SecondFactorProviders;
use OCA\OpenRegister\Service\Rbac\SecondFactorReadGate;
use OCP\Authentication\TwoFactorAuth\IRegistry;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\SecondFactorReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SecondFactorProviders::class)]
final class SecondFactorVerifiedTest extends TestCase {

	/**
	 * An anonymous or blank caller has no second factor, and nothing is looked up.
	 *
	 * @return void
	 */
	public function testAnonymousHasNone(): void {
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->never())->method('get');
		$gate = $this->gate($this->createMock(IRegistry::class), $users, $this->session(null));

		$this->assertFalse($gate->hasVerifiedSecondFactor(null));
		$this->assertFalse($gate->hasVerifiedSecondFactor(''));
	}

	/**
	 * An enabled provider in a browser session counts, and the answer is cached per user.
	 *
	 * @return void
	 */
	public function testEnabledProviderInABrowserSessionCounts(): void {
		$registry = $this->createMock(IRegistry::class);
		$registry->expects($this->once())->method('getProviderStates')
			->willReturn(['backup_codes' => true, 'totp' => true]);

		$gate = $this->gate($registry, $this->users(), $this->session(null));

		$this->assertTrue($gate->hasVerifiedSecondFactor('alice'));
		$this->assertTrue($gate->hasVerifiedSecondFactor('alice'));
	}

	/**
	 * Backup codes alone, or only disabled providers, do not count.
	 *
	 * @return void
	 */
	public function testBackupCodesOrDisabledProvidersDoNotCount(): void {
		$onlyBackup = $this->createMock(IRegistry::class);
		$onlyBackup->method('getProviderStates')->willReturn(['backup_codes' => true, 'totp' => false]);

		$this->assertFalse($this->gate($onlyBackup, $this->users(), $this->session(null))->hasVerifiedSecondFactor('alice'));
	}

	/**
	 * An app-password session does not count, even with an enabled provider.
	 *
	 * @return void
	 */
	public function testAppPasswordSessionDoesNotCount(): void {
		$registry = $this->createMock(IRegistry::class);
		$registry->method('getProviderStates')->willReturn(['totp' => true]);

		$this->assertFalse($this->gate($registry, $this->users(), $this->session('token'))->hasVerifiedSecondFactor('alice'));
	}

	/**
	 * An unknown user has none, without asking the registry or logging a failure.
	 *
	 * @return void
	 */
	public function testUnknownUserHasNone(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn(null);
		$registry = $this->createMock(IRegistry::class);
		$registry->expects($this->never())->method('getProviderStates');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$gate = new SecondFactorReadGate(new SecondFactorProviders(registry: $registry, users: $users), $this->session(null), $this->createMock(RegisterMapperInterface::class), $logger);

		$this->assertFalse($gate->hasVerifiedSecondFactor('ghost'));
	}

	/**
	 * A registry that cannot be read fails closed and logs a warning naming the user.
	 *
	 * @return void
	 */
	public function testUnreadableRegistryFailsClosed(): void {
		$registry = $this->createMock(IRegistry::class);
		$registry->method('getProviderStates')->willThrowException(new RuntimeException('db weg'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with($this->stringContains('could not be read'), $this->equalTo(['user' => 'alice', 'error' => 'db weg']));

		$gate = new SecondFactorReadGate(new SecondFactorProviders(registry: $registry, users: $this->users()), $this->session(null), $this->createMock(RegisterMapperInterface::class), $logger);

		$this->assertFalse($gate->hasVerifiedSecondFactor('alice'));
	}

	/**
	 * A gate over the given collaborators.
	 *
	 * @param IRegistry    $registry The two-factor registry.
	 * @param IUserManager $users    The user manager.
	 * @param ISession     $session  The session.
	 *
	 * @return SecondFactorReadGate
	 */
	private function gate(IRegistry $registry, IUserManager $users, ISession $session): SecondFactorReadGate {
		return new SecondFactorReadGate(
			new SecondFactorProviders(registry: $registry, users: $users),
			$session,
			$this->createMock(RegisterMapperInterface::class),
			$this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * A user manager that knows every user.
	 *
	 * @return IUserManager
	 */
	private function users(): IUserManager {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($this->createMock(IUser::class));

		return $users;
	}

	/**
	 * A session holding the given app-password marker.
	 *
	 * @param string|null $appPassword The app_password value, or null for a browser login.
	 *
	 * @return ISession
	 */
	private function session(?string $appPassword): ISession {
		$session = $this->createMock(ISession::class);
		$session->method('get')->willReturnMap([['app_password', $appPassword]]);

		return $session;
	}
}
