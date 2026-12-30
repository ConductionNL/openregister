<?php

/**
 * OccActor finds the administrator and acts as them in the session.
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

use OCA\OpenRegister\Command\Support\OccActor;
use OCA\OpenRegister\Command\Support\OccAdministrators;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The actor asks the administrators and sets and clears the session user.
 */
class OccActorTest extends TestCase {
	public function testItFindsTheAdministratorThroughTheAdministrators(): void {
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnMap([['admin', $admin]]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$actor = new OccActor(
			administrators: new OccAdministrators(users: $users, groups: $groups),
			session: $this->createMock(IUserSession::class)
		);

		self::assertSame($admin, $actor->administrator(uid: 'admin'));
		self::assertNull($actor->administrator(uid: ''));
	}

	public function testItSetsAndClearsTheSessionUser(): void {
		$admin = $this->createMock(IUser::class);
		$seen = [];
		$session = $this->createMock(IUserSession::class);
		$session->expects(self::exactly(2))->method('setUser')->willReturnCallback(
			static function (?IUser $user) use (&$seen): void {
				$seen[] = $user;
			}
		);
		$actor = new OccActor(
			administrators: new OccAdministrators(
				users: $this->createMock(IUserManager::class),
				groups: $this->createMock(IGroupManager::class)
			),
			session: $session
		);

		$actor->actAs(user: $admin);
		$actor->actAs(user: null);

		self::assertSame([$admin, null], $seen);
	}
}//end class
