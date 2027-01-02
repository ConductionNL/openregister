<?php

/**
 * ShareObjectPermission: the update right and the revoke rule for an object's shares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Sharing\ObjectShareLookup;
use OCA\OpenRegister\Service\Sharing\ShareObjectPermission;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;

#[CoversClass(ShareObjectPermission::class)]
#[UsesClass(ObjectShareLookup::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
class ShareObjectPermissionTest extends TestCase {

	/**
	 * The permission under test with a session user and a handler answering $granted.
	 *
	 * @param bool|null $granted    The handler's answer; null for no handler
	 * @param bool      $withSchema Whether the schema mapper is reachable
	 * @param array     $asks       Receives every PermissionAsk the handler got
	 *
	 * @return ShareObjectPermission
	 */
	private function permission(?bool $granted, bool $withSchema=true, array &$asks=[]): ShareObjectPermission {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$services = ['OCP\\IUserSession' => $session];
		if ($granted !== null) {
			$services['OCA\\OpenRegister\\Service\\Object\\PermissionHandlerInterface'] = new class($granted, $asks) {
				public function __construct(private bool $granted, private array &$asks) {
				}

				public function hasPermission(PermissionAsk $ask): bool {
					$this->asks[] = $ask;
					return $this->granted;
				}
			};
		}

		if ($withSchema === true) {
			$services['OCA\\OpenRegister\\Db\\SchemaMapper'] = new class {
				public function find(int $id): Schema {
					return new Schema();
				}
			};
		}

		$container = new class($services) implements ContainerInterface {
			public function __construct(private array $services) {
			}

			public function get(string $id): mixed {
				if (isset($this->services[$id]) === true) {
					return $this->services[$id];
				}

				throw new class extends RuntimeException implements NotFoundExceptionInterface {
				};
			}

			public function has(string $id): bool {
				return isset($this->services[$id]);
			}
		};

		return new ShareObjectPermission(shares: new ObjectShareLookup(container: $container));
	}//end permission()

	/**
	 * A share made by the given user.
	 *
	 * @param string $sharedBy The sharer
	 * @param string $owner    The share owner
	 *
	 * @return IShare
	 */
	private function share(string $sharedBy, string $owner='nobody'): IShare {
		$share = $this->createMock(IShare::class);
		$share->method('getSharedBy')->willReturn($sharedBy);
		$share->method('getShareOwner')->willReturn($owner);
		return $share;
	}//end share()

	/**
	 * The handler is asked for `update` on the object, and its answer is returned.
	 *
	 * @return void
	 */
	public function testMayUpdateObjectAsksForUpdate(): void {
		$asks = [];
		$this->assertTrue($this->permission(granted: true, asks: $asks)->mayUpdateObject(entity: new ObjectEntity()));
		$this->assertCount(1, $asks);
		$this->assertSame('update', $asks[0]->action);

		$this->assertFalse($this->permission(granted: false)->mayUpdateObject(entity: new ObjectEntity()));
	}//end testMayUpdateObjectAsksForUpdate()

	/**
	 * No object entity, no handler or no schema mapper all mean no right.
	 *
	 * @return void
	 */
	public function testMayUpdateObjectDeniesWhenItCannotAsk(): void {
		$this->assertFalse($this->permission(granted: true)->mayUpdateObject(entity: null));
		$this->assertFalse($this->permission(granted: true)->mayUpdateObject(entity: new \stdClass()));
		$this->assertFalse($this->permission(granted: null)->mayUpdateObject(entity: new ObjectEntity()));
		$this->assertFalse($this->permission(granted: true, withSchema: false)->mayUpdateObject(entity: new ObjectEntity()));
	}//end testMayUpdateObjectDeniesWhenItCannotAsk()

	/**
	 * The caller may revoke a share they made or own, without the update right.
	 *
	 * @return void
	 */
	public function testCallerMayRevokeOwnShare(): void {
		$permission = $this->permission(granted: false);

		$this->assertTrue($permission->mayRevoke(share: $this->share(sharedBy: 'alice'), entity: null, systemUserId: 'or-system'));
		$this->assertTrue($permission->mayRevoke(share: $this->share(sharedBy: 'bob', owner: 'alice'), entity: null, systemUserId: 'or-system'));
		$this->assertFalse($permission->mayRevoke(share: $this->share(sharedBy: 'bob'), entity: null, systemUserId: 'or-system'));
	}//end testCallerMayRevokeOwnShare()

	/**
	 * A share made by the app's account may be revoked only with the update right.
	 *
	 * @return void
	 */
	public function testAppAccountShareNeedsUpdateRight(): void {
		$share = $this->share(sharedBy: 'or-system');

		$this->assertTrue($this->permission(granted: true)->mayRevoke(share: $share, entity: new ObjectEntity(), systemUserId: 'or-system'));
		$this->assertFalse($this->permission(granted: false)->mayRevoke(share: $share, entity: new ObjectEntity(), systemUserId: 'or-system'));
		$this->assertFalse($this->permission(granted: true)->mayRevoke(share: $share, entity: new ObjectEntity(), systemUserId: 'someone-else'));
	}//end testAppAccountShareNeedsUpdateRight()
}//end class
