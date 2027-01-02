<?php

/**
 * UserFolderFile tells whether the acting user's folder holds a file, writable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\UserFolderFile;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\TestCase;

/**
 * The user-folder half of the file-bound relation write check.
 */
final class UserFolderFileTest extends TestCase {

	/**
	 * A root whose user folder for alice returns the given nodes for file 12.
	 *
	 * @param array<int, mixed> $nodes The nodes.
	 *
	 * @return UserFolderFile
	 */
	private function files(array $nodes): UserFolderFile {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(12)->willReturn($nodes);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($folder);

		return new UserFolderFile(rootFolder: $root);
	}

	public function testAFileTheFolderDoesNotHoldHasNoVerdict(): void {
		$this->assertNull($this->files(nodes: [])->writable(fileId: 12, userId: 'alice'));
	}

	public function testAWritableFileIsWritable(): void {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(true);

		$this->assertTrue($this->files(nodes: [$file])->writable(fileId: 12, userId: 'alice'));
	}

	public function testAReadOnlyFileIsNotWritable(): void {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(false);

		$this->assertFalse($this->files(nodes: [$file])->writable(fileId: 12, userId: 'alice'));
	}

	public function testAFolderIsNotWritableAsASubject(): void {
		$this->assertFalse($this->files(nodes: [$this->createMock(Folder::class)])->writable(fileId: 12, userId: 'alice'));
	}
}
