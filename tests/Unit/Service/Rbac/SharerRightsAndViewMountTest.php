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

	private function rights(ObjectFileRightsInterface $files, IUserManager $users): SharerRights {
		return new SharerRights(
			fileAccess: $files,
			grantManage: $this->createMock(GrantManageGuard::class),
			userManager: $users,
			groupManager: $this->createMock(IGroupManager::class)
		);
	}//end rights()
}//end class
