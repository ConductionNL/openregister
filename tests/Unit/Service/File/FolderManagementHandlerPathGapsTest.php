<?php

/**
 * FolderManagementHandler: a non-integer numeric folder id, an object folder
 * with nothing to place it under, and the first root folder creating the group.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\DocumentStore;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderTree;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Folder paths the other tests leave out.
 */
#[CoversClass(\OCA\OpenRegister\Service\File\FolderManagementHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderManagementHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderRecordMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderTree::class)]
class FolderManagementHandlerPathGapsTest extends TestCase {

	private IRootFolder&MockObject $rootFolder;

	private RegisterMapperInterface&MockObject $registers;

	private IGroupManager&MockObject $groups;

	private LoggerInterface&MockObject $logger;

	private Folder&MockObject $userFolder;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->registers  = $this->createMock(RegisterMapperInterface::class);
		$this->groups     = $this->createMock(IGroupManager::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->userFolder = $this->createMock(Folder::class);
		$this->rootFolder->method('getUserFolder')->with('openregister')->willReturn($this->userFolder);
	}//end setUp()

	/**
	 * The handler under test, with the openregister account available.
	 *
	 * @return FolderManagementHandler The handler.
	 */
	private function handler(): FolderManagementHandler {
		$account = $this->createMock(IUser::class);
		$account->method('getUID')->willReturn('openregister');
		$files = $this->createMock(FileAccountInterface::class);
		$files->method('getUser')->willReturn($account);

		return new FolderManagementHandler(
			services: new FolderManagementHandlerServices(
				tree: new FolderTree($this->rootFolder, $this->createMock(IUserMountCache::class)),
				records: new FolderRecordMappers(
					$this->createMock(MagicMapperInterface::class),
					$this->registers,
					$this->createMock(RegisterFolderRecordsInterface::class)
				),
				caller: new FolderCaller($this->createMock(IUserSession::class), $this->groups),
				signals: new FolderSignals($this->logger, $this->createMock(IEventDispatcher::class))
			),
			fileService: $files
		);
	}//end handler()

	/**
	 * A folder id that is numeric but not all digits is looked up as an id and returned as it stands.
	 *
	 * @return void
	 */
	public function testANumericNonDigitFolderIdReturnsTheExistingFolder(): void {
		$existing = $this->createMock(Folder::class);
		$this->userFolder->expects($this->once())->method('getById')->with(12)->willReturn([$existing]);
		$this->registers->expects($this->never())->method('find');
		$this->logger->expects($this->once())->method('debug')
			->with('[FolderManagementHandler] Object folder already exists with ID: 12.0', $this->anything());

		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setFolder('12.0');

		$this->assertSame($existing, $this->handler()->createObjectFolderById($object));
	}//end testANumericNonDigitFolderIdReturnsTheExistingFolder()

	/**
	 * A bare object name with no register id has nothing to place its folder under.
	 *
	 * @return void
	 */
	public function testABareNameWithoutRegisterIdIsRefused(): void {
		$this->registers->expects($this->never())->method('find');
		$this->userFolder->expects($this->never())->method('newFolder');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Failed to create file because no objectEntity or registerId given');

		$this->handler()->createObjectFolderById('u-1');
	}//end testABareNameWithoutRegisterIdIsRefused()

	/**
	 * Creating the document root for the first time creates the openregister group when it is missing.
	 *
	 * @return void
	 */
	public function testTheFirstRootFolderCreatesTheMissingAppGroup(): void {
		$made = $this->createMock(Folder::class);
		$this->userFolder->method('get')->willThrowException(new NotFoundException('none yet'));
		$this->userFolder->method('newFolder')->willReturnCallback(
			static fn (string $path): Folder => $made
		);
		$this->groups->expects($this->once())->method('groupExists')->with('openregister')->willReturn(false);
		$this->groups->expects($this->once())->method('createGroup')->with('openregister');

		$this->assertSame($made, $this->handler()->createFolderPath('/'.DocumentStore::DEFAULT_ROOT.'/Cases/'));
	}//end testTheFirstRootFolderCreatesTheMissingAppGroup()
}//end class
