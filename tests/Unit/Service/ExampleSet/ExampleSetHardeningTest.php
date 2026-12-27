<?php

/**
 * Tests for ExampleSetHardening: only the platform administrators stay in group admin.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-hardening-keeps-only-the-platform-administrators
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetHardening;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ExampleSetHardeningTest extends TestCase {
	/** @var array<string, string> In-memory app config. */
	private array $config = [];

	/** @var array<int, string> Members of group admin. */
	private array $admins = [];

	/** @var array<string, IUser> Accounts by uid. */
	private array $accounts = [];

	private ExampleSetHardening $hardening;

	protected function setUp(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default=''): string => ($this->config[$key] ?? $default));
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturnCallback(fn (): array => array_map(fn (string $uid): IUser => $this->account(uid: $uid), $this->admins));
		$group->method('removeUser')->willReturnCallback(function (IUser $user): void {
			$this->admins = array_values(array_diff($this->admins, [$user->getUID()]));
		});
		$group->method('addUser')->willReturnCallback(function (IUser $user): void {
			$this->admins[] = $user->getUID();
		});
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(static fn (string $gid): ?IGroup => ($gid === 'admin' ? $group : null));

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => ($uid === 'deleted' ? null : $this->account(uid: $uid)));

		$this->hardening = new ExampleSetHardening(appConfig: $appConfig, groups: $groups, users: $users, logger: $this->createMock(LoggerInterface::class));
	}

	private function account(string $uid): IUser {
		if (isset($this->accounts[$uid]) === false) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$this->accounts[$uid] = $user;
		}

		return $this->accounts[$uid];
	}

	public function testThePlatformAdministratorsAreRecordedOnce(): void {
		$this->admins = ['platform'];
		$this->assertSame(['platform'], $this->hardening->recordPlatformAdmins());

		$this->admins = ['platform', 'beheer'];
		$this->assertSame(['platform'], $this->hardening->recordPlatformAdmins());
	}

	public function testAnExtraAdminIsRemovedAndComesBackWhenTheSetIsRemoved(): void {
		$this->admins = ['platform'];
		$this->hardening->recordPlatformAdmins();
		$this->admins = ['platform', 'beheer'];

		$this->assertSame(['beheer'], $this->hardening->harden(set: 'zuiddrecht'));
		$this->assertSame(['platform'], $this->admins);

		$this->assertSame(['beheer'], $this->hardening->restore(set: 'zuiddrecht'));
		$this->assertSame(['platform', 'beheer'], $this->admins);
		$this->assertSame([], $this->hardening->restore(set: 'zuiddrecht'));
	}

	public function testWithoutARecordNobodyIsRemoved(): void {
		$this->admins = ['platform', 'beheer'];

		$this->assertSame([], $this->hardening->harden(set: 'zuiddrecht'));
		$this->assertSame(['platform', 'beheer'], $this->admins);
	}

	public function testADeletedAccountIsNotPutBack(): void {
		$this->admins = ['platform'];
		$this->hardening->recordPlatformAdmins();
		$this->admins = ['platform', 'deleted', 'beheer'];
		$this->hardening->harden(set: 'zuiddrecht');

		$this->assertSame(['beheer'], $this->hardening->restore(set: 'zuiddrecht'));
	}
}
