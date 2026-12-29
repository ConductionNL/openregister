<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\RegisterFolders;
use OCA\OpenRegister\Service\RegisterServiceHelpers;
use OCA\OpenRegister\Service\RegisterServiceStorage;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\Files\Folder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * RegisterFolders creates a register's folder when it has none and removes it after delete,
 * logging every folder failure instead of raising it.
 */
class RegisterFoldersTest extends TestCase {

	private RegisterMapper&MockObject $registerMapper;

	private FileService&MockObject $fileService;

	private LoggerInterface&MockObject $logger;

	private RegisterFolders $folders;

	protected function setUp(): void {
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$schemaMapper         = $this->createMock(SchemaMapper::class);
		$this->fileService    = $this->createMock(FileService::class);
		$this->logger         = $this->createMock(LoggerInterface::class);

		$this->folders = new RegisterFolders(
			storage: new RegisterServiceStorage(
				db: $this->createMock(IDBConnection::class),
				catalog: new SchemaCatalog(registers: $this->registerMapper, schemas: $schemaMapper, tables: $this->createMock(MagicMapperInterface::class))
			),
			helpers: new RegisterServiceHelpers($this->fileService, new RegisterSerializer($schemaMapper, $this->logger)),
			logger: $this->logger
		);
	}//end setUp()

	public function testARegisterWithoutAFolderGetsOneAndItsIdIsSaved(): void {
		$register = new Register();
		$register->setId(7);
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn(501);
		$this->fileService->expects($this->once())->method('createEntityFolder')->with($register)->willReturn($folder);
		$this->registerMapper->expects($this->once())->method('update')->with($register)->willReturn($register);

		$this->folders->ensure(entity: $register);

		$this->assertSame('501', $register->getFolder());
	}//end testARegisterWithoutAFolderGetsOneAndItsIdIsSaved()

	public function testNoFolderComingBackIsWarnedAndNothingIsSaved(): void {
		$register = new Register();
		$register->setId(7);
		$this->fileService->method('createEntityFolder')->willReturn(null);
		$this->registerMapper->expects($this->never())->method('update');
		$this->logger->expects($this->once())->method('warning');

		$this->folders->ensure(entity: $register);
	}//end testNoFolderComingBackIsWarnedAndNothingIsSaved()

	public function testAFolderFailureIsLoggedNotRaised(): void {
		$register = new Register();
		$register->setId(7);
		$this->fileService->method('createEntityFolder')->willThrowException(new Exception('disk full'));
		$this->registerMapper->expects($this->never())->method('update');
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('disk full'));

		$this->folders->ensure(entity: $register);
	}//end testAFolderFailureIsLoggedNotRaised()

	public function testRemoveAsksTheFileServiceToDeleteTheFolder(): void {
		$register = new Register();
		$register->setId(7);
		$this->fileService->expects($this->once())->method('deleteRegisterFolder')->with($register)->willReturn(true);
		$this->logger->expects($this->never())->method('warning');

		$this->folders->remove(register: $register);
	}//end testRemoveAsksTheFileServiceToDeleteTheFolder()

	public function testAFolderThatCannotBeRemovedIsWarnedNotRaised(): void {
		$register = new Register();
		$register->setId(7);
		$this->fileService->method('deleteRegisterFolder')->willThrowException(new Exception('locked'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('locked'));

		$this->folders->remove(register: $register);
	}//end testAFolderThatCannotBeRemovedIsWarnedNotRaised()
}//end class
