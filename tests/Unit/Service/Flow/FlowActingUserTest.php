<?php

/**
 * Unit tests for FlowActingUser: the acting identity a flow message is sent as.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowActingUser;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowActingUser::class)]
final class FlowActingUserTest extends TestCase {

	private function actingUser(?IUser $user): FlowActingUser {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);
		return new FlowActingUser(userManager: $users);
	}

	private function user(bool $enabled): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn($enabled);
		return $user;
	}

	public function testAnEnabledAccountIsTheSenderTrimmed(): void {
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->once())->method('get')->with('alice')->willReturn($this->user(enabled: true));
		$acting = new FlowActingUser(userManager: $users);

		$this->assertSame('alice', $acting->resolve(context: ['runAs' => '  alice ']));
	}

	public function testARunWithoutRunAsSendsNothing(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no acting identity');
		$this->actingUser(user: $this->user(enabled: true))->resolve(context: []);
	}

	public function testABlankOrNonStringRunAsSendsNothing(): void {
		foreach (['   ', 42, null, ['alice']] as $runAs) {
			try {
				$this->actingUser(user: $this->user(enabled: true))->resolve(context: ['runAs' => $runAs]);
				$this->fail('A run with runAs '.var_export($runAs, true).' must not resolve.');
			} catch (RuntimeException $e) {
				$this->assertStringContainsString('no acting identity', $e->getMessage());
			}
		}
	}

	public function testAnUnknownAccountSendsNothing(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"ghost" (runAs) is not a user account');
		$this->actingUser(user: null)->resolve(context: ['runAs' => 'ghost']);
	}

	public function testADisabledAccountSendsNothing(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('"bob" (runAs) is a disabled account');
		$this->actingUser(user: $this->user(enabled: false))->resolve(context: ['runAs' => 'bob']);
	}
}
