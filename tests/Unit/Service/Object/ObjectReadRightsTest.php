<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The read check for a named user asks the permission handler for `read` with the owner and RBAC on.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#scenario-a-watcher-who-lost-access-is-not-told
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ObjectReadRights;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ObjectReadRights::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(Schema::class)]
class ObjectReadRightsTest extends TestCase {

	public function testAsksReadAsTheUserWithTheOwnerAndRbac(): void {
		$object = new ObjectEntity();
		$object->setOwner('owner');
		$schema = new Schema();

		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->expects($this->once())->method('hasPermission')
			->with(
				$this->callback(
					fn (PermissionAsk $ask): bool => $ask->schema === $schema
						&& $ask->action === 'read'
						&& $ask->userId === 'alice'
						&& $ask->objectOwner === 'owner'
						&& $ask->object === $object
				),
				true
			)
			->willReturn(true);

		$this->assertTrue((new ObjectReadRights($permissions))->mayRead('alice', $object, $schema));
	}

	public function testARefusalIsFalse(): void {
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('hasPermission')->willReturn(false);

		$this->assertFalse((new ObjectReadRights($permissions))->mayRead('bob', new ObjectEntity(), new Schema()));
	}

	public function testAnObjectCoreDoesNotStoreIsNotReadable(): void {
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->expects($this->never())->method('hasPermission');

		$foreign = $this->createMock(ObjectEntityInterface::class);

		$this->assertFalse((new ObjectReadRights($permissions))->mayRead('alice', $foreign, new Schema()));
	}

	/**
	 * A conditional rule reads the session's active user, so the asked user
	 * is active while the check runs and the previous one is back after it.
	 *
	 * @return void
	 */
	public function testTheAskedUserIsActiveWhileTheCheckRunsAndThePreviousOneAfter(): void {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');

		$active = $admin;
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(static function () use (&$active) {
			return $active;
		});
		$session->method('setVolatileActiveUser')->willReturnCallback(static function (?IUser $user) use (&$active): void {
			$active = $user;
		});
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('alice')->willReturn($alice);

		$seen = null;
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(static function () use (&$active, &$seen): bool {
			$seen = $active?->getUID();
			return true;
		});

		$this->assertTrue((new ObjectReadRights($permissions, $session, $users))->mayRead('alice', new ObjectEntity(), new Schema()));
		$this->assertSame('alice', $seen);
		$this->assertSame('admin', $active?->getUID());
	}

	/**
	 * In a background job there is no session user; the asked user is made
	 * active and none is restored afterwards. When the asked user is already
	 * active nothing is swapped.
	 *
	 * @return void
	 */
	public function testABackgroundJobChecksAsTheAskedUserAndTheActiveUserIsNotSwapped(): void {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$active = null;
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(static function () use (&$active) {
			return $active;
		});
		$session->method('setVolatileActiveUser')->willReturnCallback(static function (?IUser $user) use (&$active): void {
			$active = $user;
		});
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($alice);
		$seen = [];
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(static function () use (&$active, &$seen): bool {
			$seen[] = $active?->getUID();
			return true;
		});
		$rights = new ObjectReadRights($permissions, $session, $users);

		$this->assertTrue($rights->mayRead('alice', new ObjectEntity(), new Schema()));
		$this->assertNull($active, 'no session user before, none after');

		$active = $alice;
		$session->expects($this->never())->method('setVolatileActiveUser');
		$this->assertTrue($rights->mayRead('alice', new ObjectEntity(), new Schema()));
		$this->assertSame(['alice', 'alice'], $seen);
	}

	/**
	 * A user that does not exist reads nothing; the check is never answered
	 * for whoever holds the session.
	 *
	 * @return void
	 */
	public function testAUserThatDoesNotExistReadsNothing(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn(null);
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->expects($this->never())->method('hasPermission');

		$this->assertFalse((new ObjectReadRights($permissions, $session, $users))->mayRead('ghost', new ObjectEntity(), new Schema()));
	}
}
