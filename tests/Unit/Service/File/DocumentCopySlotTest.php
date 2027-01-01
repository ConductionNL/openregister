<?php

/**
 * DocumentCopySlot: the node an earlier run left, and creating the copy.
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
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentCopySlot;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\File\DocumentCopySlot::class)]
class DocumentCopySlotTest extends TestCase {

	/**
	 * A folder without a node of that name has nothing an earlier run left.
	 *
	 * @return void
	 */
	public function testExistingIsNullWhenTheNameIsFree(): void {
		$parent = $this->createMock(Folder::class);
		$parent->expects($this->once())->method('nodeExists')->with('report.pdf')->willReturn(false);
		$parent->expects($this->never())->method('get');

		$this->assertNull((new DocumentCopySlot(parent: $parent, name: 'report.pdf'))->existing());
	}//end testExistingIsNullWhenTheNameIsFree()

	/**
	 * A node of that name is handed back, whatever kind it is.
	 *
	 * @return void
	 */
	public function testExistingReturnsTheNodeOfThatName(): void {
		$left   = $this->createMock(Folder::class);
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->with('report.pdf')->willReturn(true);
		$parent->expects($this->once())->method('get')->with('report.pdf')->willReturn($left);

		$this->assertSame($left, (new DocumentCopySlot(parent: $parent, name: 'report.pdf'))->existing());
	}//end testExistingReturnsTheNodeOfThatName()

	/**
	 * Creating writes the first bytes under the slot's name and returns the new file.
	 *
	 * @return void
	 */
	public function testCreateMakesTheFileWithItsFirstBytes(): void {
		$stream  = fopen('php://memory', 'r');
		$created = $this->createMock(File::class);
		$parent  = $this->createMock(Folder::class);
		$parent->expects($this->once())->method('newFile')->with('report.pdf', $stream)->willReturn($created);

		$this->assertSame($created, (new DocumentCopySlot(parent: $parent, name: 'report.pdf'))->create(stream: $stream));
	}//end testCreateMakesTheFileWithItsFirstBytes()

	/**
	 * A folder that gives back something other than a file stops the copy.
	 *
	 * @return void
	 */
	public function testCreateRefusesANodeThatIsNoFile(): void {
		$parent = $this->createMock(Folder::class);
		$parent->method('newFile')->willReturn($this->createMock(Folder::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('the copy could not be created');
		(new DocumentCopySlot(parent: $parent, name: 'report.pdf'))->create(stream: fopen('php://memory', 'r'));
	}//end testCreateRefusesANodeThatIsNoFile()
}//end class
