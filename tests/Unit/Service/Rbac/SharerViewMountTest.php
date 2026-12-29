<?php

/**
 * The sharer's view is mounted for a known user, and only the mounts of the shared folder that are missing are added.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\MountRefresh;
use OCA\OpenRegister\Service\Rbac\SharerViewMount;
use OCP\Files\Config\IMountProviderCollection;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\Mount\IMountManager;
use OCP\Files\Mount\IMountPoint;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SharerViewMount::class)]
class SharerViewMountTest extends TestCase {

	private function mount(int $rootId, string $point): IMountPoint {
		$mount = $this->createMock(IMountPoint::class);
		$mount->method('getStorageRootId')->willReturn($rootId);
		$mount->method('getMountPoint')->willReturn($point);
		return $mount;
	}

	private function folder(int $id): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn($id);
		return $folder;
	}

	public function testAnUnknownUserMountsNothing(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('ghost')->willReturn(null);
		$providers = $this->createMock(IMountProviderCollection::class);
		$providers->expects($this->never())->method('getMountsForUser');
		$cache = $this->createMock(IUserMountCache::class);
		$cache->expects($this->never())->method('registerMounts');
		$manager = $this->createMock(IMountManager::class);
		$manager->expects($this->never())->method('addMount');

		(new SharerViewMount(userManager: $users, mounts: new MountRefresh(providers: $providers, cache: $cache, manager: $manager)))
			->mountFor(uid: 'ghost', folder: $this->folder(id: 7));
	}

	public function testOnlyTheMissingMountOfTheSharedFolderIsAdded(): void {
		$user  = $this->createMock(IUser::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('sharer')->willReturn($user);

		$missing   = $this->mount(rootId: 7, point: '/sharer/files/Shared/');
		$present   = $this->mount(rootId: 7, point: '/sharer/files/Present/');
		$elsewhere = $this->mount(rootId: 9, point: '/sharer/files/Other/');
		$mounts    = [$missing, $present, $elsewhere];

		$providers = $this->createMock(IMountProviderCollection::class);
		$providers->method('getMountsForUser')->with($user)->willReturn($mounts);
		$cache = $this->createMock(IUserMountCache::class);
		$cache->expects($this->once())->method('registerMounts')->with($user, $mounts);

		$found   = $this->mount(rootId: 7, point: '/sharer/files/Present/');
		$manager = $this->createMock(IMountManager::class);
		$manager->method('find')->willReturnMap(
			[
				['/sharer/files/Shared/', null],
				['/sharer/files/Present/', $found],
			]
		);
		$manager->expects($this->once())->method('addMount')->with($this->identicalTo($missing));

		(new SharerViewMount(userManager: $users, mounts: new MountRefresh(providers: $providers, cache: $cache, manager: $manager)))
			->mountFor(uid: 'sharer', folder: $this->folder(id: 7));
	}

	public function testAMountFoundAtAnotherPointIsAdded(): void {
		$user  = $this->createMock(IUser::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);

		$mount     = $this->mount(rootId: 7, point: '/sharer/files/Shared/');
		$providers = $this->createMock(IMountProviderCollection::class);
		$providers->method('getMountsForUser')->willReturn([$mount]);

		$manager = $this->createMock(IMountManager::class);
		$manager->method('find')->willReturn($this->mount(rootId: 1, point: '/sharer/'));
		$manager->expects($this->once())->method('addMount')->with($this->identicalTo($mount));

		$refresh = new MountRefresh(providers: $providers, cache: $this->createMock(IUserMountCache::class), manager: $manager);
		(new SharerViewMount(userManager: $users, mounts: $refresh))->mountFor(uid: 'sharer', folder: $this->folder(id: 7));
	}
}
