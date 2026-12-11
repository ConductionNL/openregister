<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\LoginSecondFactorGate;
use OCP\Authentication\TwoFactorAuth\IRegistry;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Whether a user has, or must have, a second factor (REQ-PPC-004).
 */
final class LoginSecondFactorGateTest extends TestCase {
	private function gate(IConfig $config, array $states = []): LoginSecondFactorGate {
		$registry = $this->createMock(IRegistry::class);
		$registry->method('getProviderStates')->willReturn($states);

		return new LoginSecondFactorGate(
			registry: $registry,
			config: $config,
			groupManager: $this->createMock(IGroupManager::class),
			logger: $this->createMock(LoggerInterface::class),
		);
	}

	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		return $user;
	}

	public function testUnreadableEnforcementSettingsFailClosed(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willThrowException(new RuntimeException('config unreadable'));

		$this->assertTrue($this->gate($config)->requiresSecondFactor($this->user()));
	}

	public function testNoFactorAndNoEnforcementNeedsNoSecondFactor(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnArgument(1);

		$this->assertFalse($this->gate($config, ['totp' => false])->requiresSecondFactor($this->user()));
	}

	public function testAnEnabledFactorNeedsNoConfigLookup(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->never())->method('getSystemValue');

		$this->assertTrue($this->gate($config, ['totp' => true])->requiresSecondFactor($this->user()));
	}
}
