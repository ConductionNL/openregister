<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\FileOwnershipHandlerInterface;
use OCA\OpenRegister\Files\Service\File\ObjectFileMoveAccountPreparer;
use OCA\OpenRegister\Files\Service\File\ObjectFileMovePlanner;
use OCP\Encryption\IManager as IEncryptionManager;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\Storage\IStorage;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The dry run and the account preparation that were split out of ObjectFileMigration.
 */
class ObjectFileMoveHelpersTest extends TestCase {

	public function testThePlannerCountsFoldersFilesAndStorageOfEachHome(): void {
		$file = $this->createMock(Node::class);
		$sub = $this->createMock(Folder::class);
		$sub->method('getDirectoryListing')->willReturn([$file]);
		$tree = $this->createMock(Folder::class);
		$tree->method('getDirectoryListing')->willReturn([$sub, $file]);
		$storage = $this->createMock(IStorage::class);
		$storage->method('instanceOfStorage')->willReturn(false);
		$storage->method('isLocal')->willReturn(true);
		$tree->method('getStorage')->willReturn($storage);

		$home = $this->createMock(Folder::class);
		$home->method('nodeExists')->willReturn(true);
		$home->method('get')->willReturn($tree);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($home);

		$system = $this->createMock(IUser::class);
		$system->method('getUID')->willReturn('openregister');
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$users = $this->createMock(IUserManager::class);
		$users->method('callForSeenUsers')->willReturnCallback(
			static function (\Closure $callback) use ($system, $alice): void {
				$callback($system);
				$callback($alice);
			}
		);
		$ownership = $this->createMock(FileOwnershipHandlerInterface::class);
		$ownership->method('getUser')->willReturn($system);
		$encryption = $this->createMock(IEncryptionManager::class);
		$encryption->method('isEnabled')->willReturn(true);

		$plan = (new ObjectFileMovePlanner($root, $users, $ownership, $encryption))->plan();

		$this->assertSame(
			['homes' => 1, 'folders' => 1, 'files' => 2, 'storages' => ['local' => 1], 'encrypted' => true, 'unreadable' => 0],
			$plan
		);
	}//end testThePlannerCountsFoldersFilesAndStorageOfEachHome()

	public function testAHomeWithoutAManagedTreeHasNone(): void {
		$home = $this->createMock(Folder::class);
		$home->method('nodeExists')->willReturn(false);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($home);
		$planner = new ObjectFileMovePlanner(
			$root,
			$this->createMock(IUserManager::class),
			$this->createMock(FileOwnershipHandlerInterface::class),
			$this->createMock(IEncryptionManager::class)
		);

		$this->assertNull($planner->managedTreeOf('bob'));
	}//end testAHomeWithoutAManagedTreeHasNone()

	public function testAnUnreadableStorageHasNoKind(): void {
		$node = $this->createMock(Node::class);
		$node->method('getStorage')->willThrowException(new \RuntimeException('gone'));
		$planner = new ObjectFileMovePlanner(
			$this->createMock(IRootFolder::class),
			$this->createMock(IUserManager::class),
			$this->createMock(FileOwnershipHandlerInterface::class),
			$this->createMock(IEncryptionManager::class)
		);

		$this->assertNull($planner->storageKind($node));
	}//end testAnUnreadableStorageHasNoKind()

	public function testThePreparerLiftsTheQuotaOnlyWhenNoAdminSetOne(): void {
		$encryption = $this->createMock(IEncryptionManager::class);
		$logger = $this->createMock(LoggerInterface::class);

		$unset = $this->createMock(IUser::class);
		$unset->method('getUID')->willReturn('openregister');
		$unset->expects($this->once())->method('setQuota')->with('none');
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('default');
		(new ObjectFileMoveAccountPreparer($config, $encryption, $logger))->prepare($unset);

		$set = $this->createMock(IUser::class);
		$set->method('getUID')->willReturn('openregister');
		$set->expects($this->never())->method('setQuota');
		$config2 = $this->createMock(IConfig::class);
		$config2->method('getUserValue')->willReturn('5 GB');
		(new ObjectFileMoveAccountPreparer($config2, $encryption, $logger))->prepare($set);
	}//end testThePreparerLiftsTheQuotaOnlyWhenNoAdminSetOne()

	public function testThePreparerLogsWhenEncryptionIsOn(): void {
		$encryption = $this->createMock(IEncryptionManager::class);
		$encryption->method('isEnabled')->willReturn(true);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');
		$account = $this->createMock(IUser::class);
		$account->method('getUID')->willReturn('openregister');
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('1 GB');

		(new ObjectFileMoveAccountPreparer($config, $encryption, $logger))->prepare($account);
	}//end testThePreparerLogsWhenEncryptionIsOn()
}//end class
