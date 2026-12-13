<?php

/**
 * The two collaborators SharerFolderAccess asks: what a sharer may do, and mounting a new view.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRightsInterface;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\MountRefresh;
use OCA\OpenRegister\Service\Rbac\SharerRights;
use OCA\OpenRegister\Service\Rbac\SharerViewMount;
use OCP\Constants;
use OCP\Files\Config\IMountProviderCollection;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\Mount\IMountManager;
use OCP\Files\Mount\IMountPoint;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
class SharerRightsAndViewMountTest extends TestCase {

	/**
	 * A user who may not read the object's files holds nothing; one who may add files holds read, update and create.
	 *
	 * @return void
	 */
	public function testHeldRightsFollowTheFileRights(): void {
		$files = $this->createMock(ObjectFileRightsInterface::class);
		$files->method('mayRead')->willReturnOnConsecutiveCalls(false, true);
		$files->method('mayChangeFiles')->willReturnCallback(
			static fn (ObjectEntity $object, string $verb): bool => $verb === ObjectFileRightsInterface::ADD_FILES
		);
		$rights = $this->rights(files: $files, users: $this->createMock(IUserManager::class));

		$this->assertSame(0, $rights->heldByCaller(object: new ObjectEntity()));
		$this->assertSame(
			Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE | Constants::PERMISSION_CREATE,
			$rights->heldByCaller(object: new ObjectEntity())
		);
	}//end testHeldRightsFollowTheFileRights()

	/**
	 * A user that no longer exists may not share, and the grant guard is not asked.
	 *
	 * @return void
	 */
	public function testAnUnknownUserMayNotShare(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn(null);
		$guard = $this->createMock(GrantManageGuard::class);
		$guard->expects($this->never())->method('admittedAs');

		$rights = new SharerRights(
			fileAccess: $this->createMock(ObjectFileRightsInterface::class),
			grantManage: $guard,
			userManager: $users,
			groupManager: $this->createMock(IGroupManager::class)
		);

		$this->assertFalse($rights->mayShare(uid: 'gone', object: new ObjectEntity()));
	}//end testAnUnknownUserMayNotShare()

	/**
	 * A view whose holder cannot be resolved is not mounted; a known holder's mounts are registered.
	 *
	 * @return void
	 */
	public function testAViewIsMountedOnlyForAKnownHolder(): void {
		$user = $this->createMock(IUser::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === 'alice' ? $user : null);
		$providers = $this->createMock(IMountProviderCollection::class);
		$providers->expects($this->once())->method('getMountsForUser')->with($user)->willReturn([]);
		$cache = $this->createMock(IUserMountCache::class);
		$cache->expects($this->once())->method('registerMounts')->with($user, []);

		$mount = new SharerViewMount(
			userManager: $users,
			mounts: new MountRefresh(providers: $providers, cache: $cache, manager: $this->createMock(IMountManager::class))
		);
		$mount->mountFor(uid: 'gone', folder: $this->createMock(Folder::class));
		$mount->mountFor(uid: 'alice', folder: $this->createMock(Folder::class));
	}//end testAViewIsMountedOnlyForAKnownHolder()

	/**
	 * Only a mount of the object's folder that the request has not set up yet is added; a mount of
	 * another folder, and one already set up at its mount point, are left alone.
	 *
	 * @return void
	 */
	public function testOnlyTheFoldersMountThatIsNotSetUpYetIsAdded(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturn($user);

		$point = function (int $root, string $at): IMountPoint {
			$mount = $this->createMock(originalClassName: IMountPoint::class);
			$mount->method('getStorageRootId')->willReturn($root);
			$mount->method('getMountPoint')->willReturn($at);
			return $mount;
		};
		$new   = $point(42, '/alice/files/Shared/new/');
		$set   = $point(42, '/alice/files/Shared/set/');
		$other = $point(7, '/alice/files/Shared/other/');

		$providers = $this->createMock(originalClassName: IMountProviderCollection::class);
		$providers->method('getMountsForUser')->willReturn([$new, $set, $other]);
		$manager = $this->createMock(originalClassName: IMountManager::class);
		$manager->method('find')->willReturnCallback(
			static fn (string $path): ?IMountPoint => match ($path) {
				'/alice/files/Shared/set/' => $set,
				'/alice/files/Shared/new/' => $point(1, '/alice/files/'),
				default => null,
			}
		);
		$added = [];
		$manager->method('addMount')->willReturnCallback(
			static function (IMountPoint $mount) use (&$added): void {
				$added[] = $mount->getMountPoint();
			}
		);
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getId')->willReturn(42);

		(new SharerViewMount(
			userManager: $users,
			mounts: new MountRefresh(providers: $providers, cache: $this->createMock(originalClassName: IUserMountCache::class), manager: $manager)
		))->mountFor(uid: 'alice', folder: $folder);

		$this->assertSame(['/alice/files/Shared/new/'], $added);
	}//end testOnlyTheFoldersMountThatIsNotSetUpYetIsAdded()

	private function rights(ObjectFileRightsInterface $files, IUserManager $users): SharerRights {
		return new SharerRights(
			fileAccess: $files,
			grantManage: $this->createMock(originalClassName: GrantManageGuard::class),
			userManager: $users,
			groupManager: $this->createMock(IGroupManager::class)
		);
	}//end rights()
}//end class
