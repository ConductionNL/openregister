<?php

/**
 * A copy slot writes into the copy so far, or creates the file on the first write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentCopySlot;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DocumentCopySlotTest extends TestCase {

	public function testAnExistingCopyGetsTheBytes(): void {
		$parent = $this->createMock(Folder::class);
		$parent->expects($this->never())->method('newFile');
		$copy = $this->createMock(File::class);
		$copy->expects($this->once())->method('putContent')->with('bytes');

		$this->assertSame($copy, (new DocumentCopySlot(parent: $parent, name: 'a.txt'))->write(copy: $copy, stream: 'bytes'));
	}

	public function testTheFirstWriteCreatesTheFileUnderItsName(): void {
		$created = $this->createMock(File::class);
		$parent  = $this->createMock(Folder::class);
		$parent->expects($this->once())->method('newFile')->with('a.txt', 'bytes')->willReturn($created);

		$this->assertSame($created, (new DocumentCopySlot(parent: $parent, name: 'a.txt'))->write(copy: null, stream: 'bytes'));
	}

	public function testACreatedNodeThatIsNoFileIsRefused(): void {
		$parent = $this->createMock(Folder::class);
		$parent->method('newFile')->willReturn($this->createMock(Folder::class));

		$this->expectException(RuntimeException::class);
		(new DocumentCopySlot(parent: $parent, name: 'a.txt'))->write(copy: null, stream: 'bytes');
	}

	public function testLeftOverIsTheNodeOfThatNameOrNull(): void {
		$left   = $this->createMock(File::class);
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturnMap([['a.txt', true], ['b.txt', false]]);
		$parent->method('get')->with('a.txt')->willReturn($left);

		$this->assertSame($left, (new DocumentCopySlot(parent: $parent, name: 'a.txt'))->leftOver());
		$this->assertNull((new DocumentCopySlot(parent: $parent, name: 'b.txt'))->leftOver());
	}
}
