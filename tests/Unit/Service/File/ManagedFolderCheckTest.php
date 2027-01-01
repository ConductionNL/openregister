<?php

/**
 * Unit tests for ManagedFolderCheck, which says whether a folder id is mounted under the managed document root.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\DocumentStore;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderTree;
use OCA\OpenRegister\Service\File\ManagedFolderCheck;
use OCA\OpenRegister\Service\File\ManagedFolderPaths;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\ICachedMountFileInfo;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A folder counts as managed when one of its mounts lies under the managed root; a non-numeric id or a failed lookup does not.
 */
#[CoversClass(\OCA\OpenRegister\Service\File\ManagedFolderCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderManagementHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderRecordMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderTree::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ManagedFolderPaths::class)]
final class ManagedFolderCheckTest extends TestCase {

	/**
	 * A folder with a mount under the managed root is managed; one with only other mounts is not.
	 *
	 * @return void
	 */
	public function testAFolderUnderTheManagedRootIsManaged(): void {
		$root    = DocumentStore::DEFAULT_ROOT;
		$managed = $this->check(mounts: ['/alice/files/Documents', '/openregister/files/'.$root.'/Register/Schema']);
		$other   = $this->check(mounts: ['/alice/files/Documents', '/alice/files/'.$root.'-old']);

		$this->assertTrue(condition: $managed->isManagedFolder(folderId: '42'));
		$this->assertFalse(condition: $other->isManagedFolder(folderId: '42'));
	}//end testAFolderUnderTheManagedRootIsManaged()

	/**
	 * A folder id that is not a whole number is never looked up.
	 *
	 * @return void
	 */
	public function testANonNumericIdIsNotLookedUp(): void {
		$cache = $this->createMock(type: IUserMountCache::class);
		$cache->expects($this->never())->method('getMountsForFileId');

		$this->assertFalse(condition: $this->checkOver(cache: $cache)->isManagedFolder(folderId: '4a'));
	}//end testANonNumericIdIsNotLookedUp()

	/**
	 * A lookup that fails counts as not managed.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsNotManaged(): void {
		$cache = $this->createMock(type: IUserMountCache::class);
		$cache->method('getMountsForFileId')->willThrowException(new Exception('cache down'));

		$this->assertFalse(condition: $this->checkOver(cache: $cache)->isManagedFolder(folderId: '42'));
	}//end testAFailedLookupIsNotManaged()

	/**
	 * A check over a mount cache that holds mounts at the given paths for file 42.
	 *
	 * @param list<string> $mounts The mount paths.
	 *
	 * @return ManagedFolderCheck
	 */
	private function check(array $mounts): ManagedFolderCheck {
		$infos = [];
		foreach ($mounts as $path) {
			$info = $this->createMock(type: ICachedMountFileInfo::class);
			$info->method('getPath')->willReturn($path);
			$infos[] = $info;
		}

		$cache = $this->createMock(type: IUserMountCache::class);
		$cache->method('getMountsForFileId')->with(42)->willReturn($infos);

		return $this->checkOver(cache: $cache);
	}//end check()

	/**
	 * A check over the given mount cache with the default document root.
	 *
	 * @param IUserMountCache $cache The mount cache.
	 *
	 * @return ManagedFolderCheck
	 */
	private function checkOver(IUserMountCache $cache): ManagedFolderCheck {
		$services = new FolderManagementHandlerServices(
			tree: new FolderTree(
				rootFolder: $this->createMock(type: IRootFolder::class),
				mountCache: $cache
			),
			records: new FolderRecordMappers(
				objectEntityMapper: $this->createMock(type: MagicMapperInterface::class),
				registerMapper: $this->createMock(type: RegisterMapperInterface::class),
				folderRecorder: $this->createMock(type: RegisterFolderRecordsInterface::class)
			),
			caller: new FolderCaller(
				userSession: $this->createMock(type: IUserSession::class),
				groupManager: $this->createMock(type: IGroupManager::class)
			),
			signals: new FolderSignals(
				logger: $this->createMock(type: LoggerInterface::class),
				eventDispatcher: $this->createMock(type: IEventDispatcher::class)
			)
		);

		return new ManagedFolderCheck(services: $services, paths: new ManagedFolderPaths());
	}//end checkOver()
}//end class
