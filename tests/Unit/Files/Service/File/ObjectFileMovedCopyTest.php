<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Files\Service\File\ObjectFileMovedCopy}.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\ObjectFileMovedCopy;
use OCA\OpenRegister\Files\Service\File\ObjectFileShareReowner;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A source file is a moved copy only when the target holds the same name, size
 * and content hash, and the source has no shares.
 */
#[CoversClass(ObjectFileMovedCopy::class)]
class ObjectFileMovedCopyTest extends TestCase {

	private ObjectFileShareReowner&MockObject $shares;

	private LoggerInterface&MockObject $logger;

	private ObjectFileMovedCopy $movedCopy;

	/**
	 * Builds the checker over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->shares    = $this->createMock(originalClassName: ObjectFileShareReowner::class);
		$this->logger    = $this->createMock(originalClassName: LoggerInterface::class);
		$this->movedCopy = new ObjectFileMovedCopy(shareReowner: $this->shares, logger: $this->logger);
	}//end setUp()

	/**
	 * A file mock with a name, size, hash and id.
	 *
	 * @param int          $size The size in bytes.
	 * @param string|false $hash The SHA-256 hash the storage reports.
	 * @param int          $id   The file id.
	 *
	 * @return File&MockObject
	 */
	private function file(int $size, string|false $hash, int $id=7): File&MockObject {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getName')->willReturn('report.pdf');
		$file->method('getPath')->willReturn('/alice/files/report.pdf');
		$file->method('getSize')->willReturn($size);
		$file->method('hash')->with('sha256')->willReturn($hash);
		$file->method('getId')->willReturn($id);
		return $file;
	}//end file()

	/**
	 * A target folder that holds the given node under the source's name, or nothing.
	 *
	 * @param mixed $existing The node of the same name, or null for none.
	 *
	 * @return Folder&MockObject
	 */
	private function target(mixed $existing): Folder&MockObject {
		$target = $this->createMock(originalClassName: Folder::class);
		$target->method('nodeExists')->with('report.pdf')->willReturn($existing !== null);
		if ($existing !== null) {
			$target->method('get')->with('report.pdf')->willReturn($existing);
		}

		return $target;
	}//end target()

	/**
	 * The same name, size and hash without shares is a moved copy, checked against the source's id.
	 *
	 * @return void
	 */
	public function testIdenticalUnsharedFileIsAMovedCopy(): void {
		$this->shares->expects($this->once())->method('hasShares')->with(42)->willReturn(false);

		$source = $this->file(size: 10, hash: 'abc', id: 42);
		$this->assertTrue(condition: $this->movedCopy->isMovedCopy($source, $this->target(existing: $this->file(size: 10, hash: 'abc'))));
	}//end testIdenticalUnsharedFileIsAMovedCopy()

	/**
	 * A shared source is never a moved copy, because removing it would lose its shares.
	 *
	 * @return void
	 */
	public function testSharedSourceIsNotAMovedCopy(): void {
		$this->shares->method('hasShares')->willReturn(true);

		$source = $this->file(size: 10, hash: 'abc');
		$this->assertFalse(condition: $this->movedCopy->isMovedCopy($source, $this->target(existing: $this->file(size: 10, hash: 'abc'))));
	}//end testSharedSourceIsNotAMovedCopy()

	/**
	 * A folder is not a file, so it is never a moved copy, and the target is not read.
	 *
	 * @return void
	 */
	public function testFolderSourceIsNotAMovedCopy(): void {
		$source = $this->createMock(originalClassName: Folder::class);
		$source->method('getName')->willReturn('report.pdf');
		$target = $this->createMock(originalClassName: Folder::class);
		$target->expects($this->never())->method('get');
		$this->shares->expects($this->never())->method('hasShares');

		$this->assertFalse(condition: $this->movedCopy->isMovedCopy($source, $target));
	}//end testFolderSourceIsNotAMovedCopy()

	/**
	 * Nothing of that name in the target: not a moved copy.
	 *
	 * @return void
	 */
	public function testMissingTargetFileIsNotAMovedCopy(): void {
		$this->shares->expects($this->never())->method('hasShares');

		$this->assertFalse(condition: $this->movedCopy->isMovedCopy($this->file(size: 10, hash: 'abc'), $this->target(existing: null)));
	}//end testMissingTargetFileIsNotAMovedCopy()

	/**
	 * A folder of that name in the target: not a moved copy.
	 *
	 * @return void
	 */
	public function testFolderOfThatNameIsNotAMovedCopy(): void {
		$this->shares->expects($this->never())->method('hasShares');

		$existing = $this->createMock(originalClassName: Folder::class);
		$this->assertFalse(condition: $this->movedCopy->isMovedCopy($this->file(size: 10, hash: 'abc'), $this->target(existing: $existing)));
	}//end testFolderOfThatNameIsNotAMovedCopy()

	/**
	 * A different size, a different hash or no usable source hash: not a moved copy.
	 *
	 * @return void
	 */
	public function testDifferentContentIsNotAMovedCopy(): void {
		$this->shares->expects($this->never())->method('hasShares');

		$cases = [
			'size' => [$this->file(size: 10, hash: 'abc'), $this->file(size: 11, hash: 'abc')],
			'hash' => [$this->file(size: 10, hash: 'abc'), $this->file(size: 10, hash: 'abd')],
			'empty hash' => [$this->file(size: 10, hash: ''), $this->file(size: 10, hash: '')],
			'no hash' => [$this->file(size: 10, hash: false), $this->file(size: 10, hash: false)],
		];
		foreach ($cases as $label => [$source, $existing]) {
			$this->assertFalse(condition: $this->movedCopy->isMovedCopy($source, $this->target(existing: $existing)), message: $label);
		}
	}//end testDifferentContentIsNotAMovedCopy()

	/**
	 * A comparison that throws counts as different and is logged with the source path.
	 *
	 * @return void
	 */
	public function testFailedComparisonIsLoggedAndNotAMovedCopy(): void {
		$target = $this->createMock(originalClassName: Folder::class);
		$target->method('nodeExists')->willReturn(true);
		$target->method('get')->willThrowException(new NotFoundException('gone'));
		$this->shares->expects($this->never())->method('hasShares');
		$this->logger->expects($this->once())->method('info')->with(
			$this->stringContains(string: 'could not compare'),
			$this->callback(callback: static fn (array $context): bool => $context['path'] === '/alice/files/report.pdf'
				&& $context['exception'] instanceof NotFoundException)
		);

		$this->assertFalse(condition: $this->movedCopy->isMovedCopy($this->file(size: 10, hash: 'abc'), $target));
	}//end testFailedComparisonIsLoggedAndNotAMovedCopy()
}//end class
