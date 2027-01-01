<?php

/**
 * Unit tests for SharerViewMount.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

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
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A sharer view just opened is mounted for its holder within the request.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\SharerViewMount::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MountRefresh::class)]
class SharerViewMountTest extends TestCase {

	/**
	 * Resolves the holder.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * The mount providers.
	 *
	 * @var IMountProviderCollection&MockObject
	 */
	private IMountProviderCollection&MockObject $providers;

	/**
	 * The mount cache.
	 *
	 * @var IUserMountCache&MockObject
	 */
	private IUserMountCache&MockObject $cache;

	/**
	 * The request's mount manager.
	 *
	 * @var IMountManager&MockObject
	 */
	private IMountManager&MockObject $manager;

	protected function setUp(): void {
		$this->users     = $this->createMock(IUserManager::class);
		$this->providers = $this->createMock(IMountProviderCollection::class);
		$this->cache     = $this->createMock(IUserMountCache::class);
		$this->manager   = $this->createMock(IMountManager::class);
	}

	/**
	 * The service under test.
	 *
	 * @return SharerViewMount The mount.
	 */
	private function mount(): SharerViewMount {
		return new SharerViewMount(
			userManager: $this->users,
			mounts: new MountRefresh(providers: $this->providers, cache: $this->cache, manager: $this->manager)
		);
	}

	/**
	 * A mount point on a storage root at a path.
	 *
	 * @param integer $rootId The storage root id.
	 * @param string  $path   The mount point.
	 *
	 * @return IMountPoint The mount point.
	 */
	private function mountPoint(int $rootId, string $path): IMountPoint {
		$mount = $this->createMock(IMountPoint::class);
		$mount->method('getStorageRootId')->willReturn($rootId);
		$mount->method('getMountPoint')->willReturn($path);

		return $mount;
	}

	/**
	 * A folder with an id.
	 *
	 * @param integer $id The folder id.
	 *
	 * @return Folder The folder.
	 */
	private function folder(int $id): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn($id);

		return $folder;
	}

	public function testAnUnknownHolderIsLeftAlone(): void {
		$this->users->method('get')->with('ghost')->willReturn(null);
		$this->providers->expects($this->never())->method('getMountsForUser');
		$this->cache->expects($this->never())->method('registerMounts');
		$this->manager->expects($this->never())->method('addMount');

		$this->mount()->mountFor(uid: 'ghost', folder: $this->folder(7));
	}

	public function testTheViewOnTheFolderIsMountedAndTheHoldersMountsAreCached(): void {
		$user = $this->createMock(IUser::class);
		$this->users->method('get')->with('bob')->willReturn($user);

		$onFolder = $this->mountPoint(7, '/bob/files/Shared/case/');
		$other    = $this->mountPoint(9, '/bob/files/Other/');
		$this->providers->method('getMountsForUser')->with($user)->willReturn([$onFolder, $other]);

		$this->cache->expects($this->once())->method('registerMounts')->with($user, [$onFolder, $other]);
		$this->manager->method('find')->willReturn(null);
		$this->manager->expects($this->once())->method('addMount')->with($onFolder);

		$this->mount()->mountFor(uid: 'bob', folder: $this->folder(7));
	}

	public function testAViewAlreadyMountedAtItsPointIsNotMountedTwice(): void {
		$user = $this->createMock(IUser::class);
		$this->users->method('get')->willReturn($user);

		$onFolder = $this->mountPoint(7, '/bob/files/Shared/case/');
		$this->providers->method('getMountsForUser')->willReturn([$onFolder]);
		$this->manager->method('find')->with('/bob/files/Shared/case/')->willReturn($this->mountPoint(7, '/bob/files/Shared/case/'));
		$this->manager->expects($this->never())->method('addMount');

		$this->mount()->mountFor(uid: 'bob', folder: $this->folder(7));
	}

	public function testAViewWhosePathResolvesToAnEnclosingMountIsStillMounted(): void {
		$user = $this->createMock(IUser::class);
		$this->users->method('get')->willReturn($user);

		$onFolder = $this->mountPoint(7, '/bob/files/Shared/case/');
		$this->providers->method('getMountsForUser')->willReturn([$onFolder]);
		$this->manager->method('find')->willReturn($this->mountPoint(1, '/bob/'));
		$this->manager->expects($this->once())->method('addMount')->with($onFolder);

		$this->mount()->mountFor(uid: 'bob', folder: $this->folder(7));
	}
}//end class
