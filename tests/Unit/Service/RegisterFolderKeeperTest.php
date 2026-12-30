<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\EntityFolderInterface;
use OCA\OpenRegister\Service\RegisterFolderKeeper;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * RegisterFolderKeeper creates a register's folder when it has none and removes it after a delete,
 * and never lets a folder failure fail the register write.
 */
#[CoversClass(RegisterFolderKeeper::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
final class RegisterFolderKeeperTest extends TestCase {

	private EntityFolderInterface&MockObject $files;

	private RegisterMapperInterface&MockObject $mapper;

	private LoggerInterface&MockObject $logger;

	private RegisterFolderKeeper $keeper;

	protected function setUp(): void {
		$this->files  = $this->createMock(originalClassName: EntityFolderInterface::class);
		$this->mapper = $this->createMock(originalClassName: RegisterMapperInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->keeper = new RegisterFolderKeeper(fileService: $this->files, registerMapper: $this->mapper, logger: $this->logger);
	}//end setUp()

	/**
	 * A register without a folder gets one, and the folder's id is saved on it.
	 *
	 * @return void
	 */
	public function testARegisterWithoutAFolderGetsOneAndItsIdIsSaved(): void {
		$register = new Register();
		$folder   = $this->createMock(originalClassName: Folder::class);
		$folder->method('getId')->willReturn(501);
		$this->files->expects($this->once())->method('createEntityFolder')->with($register)->willReturn($folder);
		$this->mapper->expects($this->once())->method('update')->with($register)->willReturn($register);
		$this->logger->expects($this->once())->method('info')
			->with($this->stringContains(string: 'Created folder with ID 501'));

		$this->keeper->ensure(entity: $register);

		$this->assertSame(expected: '501', actual: $register->getFolder());
	}//end testARegisterWithoutAFolderGetsOneAndItsIdIsSaved()

	/**
	 * No folder coming back is logged as a warning and nothing is saved.
	 *
	 * @return void
	 */
	public function testNoFolderBackIsLoggedAndNothingIsSaved(): void {
		$this->files->method('createEntityFolder')->willReturn(null);
		$this->mapper->expects($this->never())->method('update');
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains(string: 'Failed to create folder for register'));

		$this->keeper->ensure(entity: new Register());
	}//end testNoFolderBackIsLoggedAndNothingIsSaved()

	/**
	 * A failing folder creation is logged as an error, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingCreationIsLoggedNotThrown(): void {
		$this->files->method('createEntityFolder')->willThrowException(new RuntimeException('disk full'));
		$this->mapper->expects($this->never())->method('update');
		$this->logger->expects($this->once())->method('error')->with($this->stringContains(string: 'disk full'));

		$this->keeper->ensure(entity: new Register());
	}//end testAFailingCreationIsLoggedNotThrown()

	/**
	 * A failing folder removal is logged as a warning, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingRemovalIsLoggedNotThrown(): void {
		$register = new Register();
		$this->files->expects($this->once())->method('deleteRegisterFolder')->with($register)
			->willThrowException(new RuntimeException('locked'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains(string: 'was deleted but its folder was not removed: locked'));

		$this->keeper->remove(register: $register);
	}//end testAFailingRemovalIsLoggedNotThrown()
}//end class
