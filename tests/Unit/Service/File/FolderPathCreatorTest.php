<?php

/**
 * Creating a managed folder path: the document root comes first (and the app group with it), an existing folder is reused, a lost race is tolerated, and a file in the way or a refusal is an error.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderTree;
use OCA\OpenRegister\Service\File\FolderPathCreator;
use OCA\OpenRegister\Service\File\ManagedFolderPaths;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/file-actions/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\File\FolderManagementHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ManagedFolderPaths::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\FolderPathCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderRecordMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderTree::class)]
final class FolderPathCreatorTest extends TestCase {

	private const ROOT = 'Open Registers';

	private const PATH = 'Open Registers/Register/Schema';

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The user's folder.
	 *
	 * @var Folder&MockObject
	 */
	private Folder&MockObject $userFolder;

	private FolderPathCreator $creator;

	/**
	 * Build the creator over the default document root.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->groups = $this->createMock(IGroupManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->userFolder = $this->createMock(Folder::class);

		$services = new FolderManagementHandlerServices(
 	tree: new FolderTree(rootFolder: $this->createMock(IRootFolder::class), mountCache: $this->createMock(IUserMountCache::class)),
 	records: new FolderRecordMappers(
 		objectEntityMapper: $this->createMock(MagicMapperInterface::class),
 		registerMapper: $this->createMock(RegisterMapperInterface::class),
 		folderRecorder: $this->createMock(RegisterFolderRecordsInterface::class)
 	),
 	caller: new FolderCaller(userSession: $this->createMock(IUserSession::class), groupManager: $this->groups),
 	signals: new FolderSignals(logger: $this->logger, eventDispatcher: $this->createMock(IEventDispatcher::class))
 );

		$this->creator = new FolderPathCreator(services: $services, paths: new ManagedFolderPaths());
	}//end setUp()

	/**
	 * Make `get()` find the given nodes by path and throw not-found for every other path.
	 *
	 * @param array<string, mixed> $nodes The nodes by path.
	 *
	 * @return void
	 */
	private function existing(array $nodes): void {
		$this->userFolder->method('get')->willReturnCallback(
			fn (string $path) => $nodes[$path] ?? throw new NotFoundException($path)
		);
	}//end existing()

	/**
	 * When both the root and the path exist, the existing folder is returned and nothing is created.
	 *
	 * @return void
	 */
	public function testExistingFolderIsReused(): void {
		$target = $this->createMock(Folder::class);
		$this->existing(nodes: [self::ROOT => $this->createMock(Folder::class), self::PATH => $target]);
		$this->userFolder->expects($this->never())->method('newFolder');
		$this->groups->expects($this->never())->method('groupExists');
		$this->logger->expects($this->once())->method('debug')
			->with('[FolderManagementHandler] This folder already exists: ' . self::PATH);

		$this->assertSame($target, $this->creator->create(userFolder: $this->userFolder, folderPath: self::PATH));
	}//end testExistingFolderIsReused()

	/**
	 * A new document root brings the app group when it is missing, and the new path is created.
	 *
	 * @return void
	 */
	public function testNewRootCreatesTheAppGroupAndThePath(): void {
		$target = $this->createMock(Folder::class);
		$created = [];
		$this->existing(nodes: []);
		$this->userFolder->method('newFolder')->willReturnCallback(
			function (string $path) use (&$created, $target): Folder {
				$created[] = $path;
				return $path === self::PATH ? $target : $this->createMock(Folder::class);
			}
		);
		$this->groups->method('groupExists')->with('openregister')->willReturn(false);
		$this->groups->expects($this->once())->method('createGroup')->with('openregister');
		$this->logger->expects($this->once())->method('debug')
			->with('[FolderManagementHandler] Created folder: ' . self::PATH);

		$this->assertSame($target, $this->creator->create(userFolder: $this->userFolder, folderPath: self::PATH));
		$this->assertSame([self::ROOT, self::PATH], $created);
	}//end testNewRootCreatesTheAppGroupAndThePath()

	/**
	 * A new root does not recreate an app group that exists already.
	 *
	 * @return void
	 */
	public function testNewRootKeepsAnExistingAppGroup(): void {
		$this->existing(nodes: [self::PATH => $this->createMock(Folder::class)]);
		$this->userFolder->method('newFolder')->willReturn($this->createMock(Folder::class));
		$this->groups->method('groupExists')->willReturn(true);
		$this->groups->expects($this->never())->method('createGroup');

		$this->creator->create(userFolder: $this->userFolder, folderPath: self::PATH);
	}//end testNewRootKeepsAnExistingAppGroup()

	/**
	 * When creating is refused because another request made the folder meanwhile, that folder is used.
	 *
	 * @return void
	 */
	public function testLostRaceUsesTheFolderTheOtherRequestMade(): void {
		$target = $this->createMock(Folder::class);
		$calls = 0;
		$this->userFolder->method('get')->willReturnCallback(
			function (string $path) use (&$calls, $target) {
				if ($path === self::ROOT) {
					return $this->createMock(Folder::class);
				}

				$calls++;
				return $calls === 1 ? throw new NotFoundException($path) : $target;
			}
		);
		$this->userFolder->method('newFolder')->willThrowException(new NotPermittedException('exists'));

		$this->assertSame($target, $this->creator->create(userFolder: $this->userFolder, folderPath: self::PATH));
		$this->assertSame(2, $calls);
	}//end testLostRaceUsesTheFolderTheOtherRequestMade()

	/**
	 * A refused create with no folder there afterwards is an error naming the path, and it is logged.
	 *
	 * @return void
	 */
	public function testRefusedCreateIsAnError(): void {
		$this->existing(nodes: [self::ROOT => $this->createMock(Folder::class)]);
		$this->userFolder->method('newFolder')->willThrowException(new NotPermittedException('quota'));
		$this->logger->expects($this->once())->method('error')
			->with("[FolderManagementHandler] Can't create folder " . self::PATH . ': quota');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage("Can't create folder " . self::PATH);

		$this->creator->create(userFolder: $this->userFolder, folderPath: self::PATH);
	}//end testRefusedCreateIsAnError()

	/**
	 * A file where the folder should be is an error.
	 *
	 * @return void
	 */
	public function testFileInTheWayIsAnError(): void {
		$this->existing(nodes: [self::ROOT => $this->createMock(Folder::class), self::PATH => $this->createMock(File::class)]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Folder ' . self::PATH . ' is a file, not a folder');

		$this->creator->create(userFolder: $this->userFolder, folderPath: self::PATH);
	}//end testFileInTheWayIsAnError()
}//end class
