<?php

/**
 * OccAdministrators finds only an administrator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command\Support;

use OCA\OpenRegister\Command\Support\OccAdministrators;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * An empty uid, an unknown uid and a non-administrator all find nobody.
 */
class OccAdministratorsTest extends TestCase {
	/**
	 * Administrators over a user manager knowing `admin` and `alice`, where only `admin` is an administrator.
	 *
	 * @return array{0: OccAdministrators, 1: IUser, 2: IUser}
	 */
	private function fixture(): array {
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnMap([['admin', $admin], ['alice', $alice], ['ghost', null]]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => ($uid === 'admin'));

		return [new OccAdministrators(users: $users, groups: $groups), $admin, $alice];
	}//end fixture()

	public function testAnAdministratorIsFound(): void {
		[$administrators, $admin] = $this->fixture();
		self::assertSame($admin, $administrators->named(uid: 'admin'));
	}

	public function testANonAdministratorIsNotFound(): void {
		[$administrators] = $this->fixture();
		self::assertNull($administrators->named(uid: 'alice'));
	}

	public function testAnUnknownUidIsNotFound(): void {
		[$administrators] = $this->fixture();
		self::assertNull($administrators->named(uid: 'ghost'));
	}

	public function testAnEmptyUidAsksNobody(): void {
		$users = $this->createMock(IUserManager::class);
		$users->expects(self::never())->method('get');
		$administrators = new OccAdministrators(users: $users, groups: $this->createMock(IGroupManager::class));

		self::assertNull($administrators->named(uid: ''));
	}
}//end class
