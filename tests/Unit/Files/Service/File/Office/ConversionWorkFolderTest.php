<?php

/**
 * The office conversion work folder: an existing folder is used, a missing one
 * is created, and a file in its place is refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Office
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Office;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Files\Service\File\FileOwnershipHandlerInterface;
use OCA\OpenRegister\Files\Service\File\Office\ConversionWorkFolder;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * ConversionWorkFolder.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Office\ConversionWorkFolder::class)]
class ConversionWorkFolderTest extends TestCase {

	/** @var Folder&MockObject */
	private Folder $home;

	private ConversionWorkFolder $workFolder;

	protected function setUp(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('openregister');
		$ownership = $this->createMock(FileOwnershipHandlerInterface::class);
		$ownership->method('getUser')->willReturn($user);

		$this->home = $this->createMock(Folder::class);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('openregister')->willReturn($this->home);

		$this->workFolder = new ConversionWorkFolder(rootFolder: $root, ownership: $ownership);
	}//end setUp()

	public function testAnExistingFolderIsUsed(): void {
		$folder = $this->createMock(Folder::class);
		$this->home->method('get')->with(ConversionWorkFolder::NAME)->willReturn($folder);
		$this->home->expects($this->never())->method('newFolder');

		$this->assertSame($folder, $this->workFolder->get());
	}//end testAnExistingFolderIsUsed()

	public function testAMissingFolderIsCreated(): void {
		$folder = $this->createMock(Folder::class);
		$this->home->method('get')->willThrowException(new NotFoundException());
		$this->home->expects($this->once())->method('newFolder')->with(ConversionWorkFolder::NAME)->willReturn($folder);

		$this->assertSame($folder, $this->workFolder->get());
	}//end testAMissingFolderIsCreated()

	public function testAFileWhereTheFolderShouldBeIsRefused(): void {
		$this->home->method('get')->willReturn($this->createMock(File::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The conversion work folder is not a folder');

		$this->workFolder->get();
	}//end testAFileWhereTheFolderShouldBeIsRefused()
}//end class
