<?php

/**
 * Characterisation of the check that a file in the way is a copy of the file being moved.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude characterisation of an existing service; no requirement owns the moved-copy check
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\ObjectFileMovedCopy;
use OCA\OpenRegister\Files\Service\File\ObjectFileShareReowner;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A file is a moved copy only when the same name in the target holds the same bytes and nobody has it shared.
 */
final class ObjectFileMovedCopyTest extends TestCase {

	/**
	 * A file with a name, size and content hash.
	 *
	 * @param int         $size The size.
	 * @param string|bool $hash The sha256 it answers.
	 *
	 * @return File The file.
	 */
	private function file(int $size, string|bool $hash): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getName')->willReturn('report.pdf');
		$file->method('getSize')->willReturn($size);
		$file->method('hash')->willReturn($hash);
		$file->method('getId')->willReturn(42);
		$file->method('getPath')->willReturn('/alice/files/report.pdf');
		return $file;
	}//end file()

	/**
	 * A target folder that holds the given node under the file's name, or nothing.
	 *
	 * @param mixed $existing The node held, or null for none.
	 *
	 * @return Folder The folder.
	 */
	private function target(mixed $existing): Folder {
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('nodeExists')->willReturn($existing !== null);
		$folder->method('get')->willReturn($existing);
		return $folder;
	}//end target()

	/**
	 * The check, over a share lookup that answers the given value.
	 *
	 * @param bool                 $shared Whether the share lookup says the file is shared.
	 * @param LoggerInterface|null $logger The log.
	 *
	 * @return ObjectFileMovedCopy The check.
	 */
	private function check(bool $shared=false, ?LoggerInterface $logger=null): ObjectFileMovedCopy {
		$reowner = $this->createMock(originalClassName: ObjectFileShareReowner::class);
		$reowner->method('hasShares')->willReturn($shared);

		return new ObjectFileMovedCopy(
			shareReowner: $reowner,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end check()

	/**
	 * Same name, size and hash and no shares: it is a moved copy.
	 *
	 * @return void
	 */
	public function testAnIdenticalUnsharedFileIsAMovedCopy(): void {
		$moved  = $this->file(size: 10, hash: 'abc');
		$target = $this->target(existing: $this->file(size: 10, hash: 'abc'));

		$this->assertTrue(condition: $this->check()->isMovedCopy(file: $moved, target: $target));
	}//end testAnIdenticalUnsharedFileIsAMovedCopy()

	/**
	 * Nothing of that name in the target: not a copy.
	 *
	 * @return void
	 */
	public function testNothingInTheTargetIsNotACopy(): void {
		$moved = $this->file(size: 10, hash: 'abc');

		$this->assertFalse(condition: $this->check()->isMovedCopy(file: $moved, target: $this->target(existing: null)));
	}//end testNothingInTheTargetIsNotACopy()

	/**
	 * A different size or a different hash is not a copy.
	 *
	 * @return void
	 */
	public function testADifferentSizeOrHashIsNotACopy(): void {
		$moved = $this->file(size: 10, hash: 'abc');

		$bigger = $this->target(existing: $this->file(size: 11, hash: 'abc'));
		$this->assertFalse(condition: $this->check()->isMovedCopy(file: $moved, target: $bigger));

		$other = $this->target(existing: $this->file(size: 10, hash: 'xyz'));
		$this->assertFalse(condition: $this->check()->isMovedCopy(file: $moved, target: $other));
	}//end testADifferentSizeOrHashIsNotACopy()

	/**
	 * A file that cannot be hashed is never taken for a copy, whatever the other one answers.
	 *
	 * @return void
	 */
	public function testAnUnhashableFileIsNotACopy(): void {
		$moved  = $this->file(size: 10, hash: false);
		$target = $this->target(existing: $this->file(size: 10, hash: false));

		$this->assertFalse(condition: $this->check()->isMovedCopy(file: $moved, target: $target));

		$empty = $this->file(size: 10, hash: '');
		$this->assertFalse(
			condition: $this->check()->isMovedCopy(file: $empty, target: $this->target(existing: $this->file(size: 10, hash: '')))
		);
	}//end testAnUnhashableFileIsNotACopy()

	/**
	 * An identical file that someone has shared is not a copy, so the share is not lost.
	 *
	 * @return void
	 */
	public function testASharedFileIsNotACopy(): void {
		$moved  = $this->file(size: 10, hash: 'abc');
		$target = $this->target(existing: $this->file(size: 10, hash: 'abc'));

		$this->assertFalse(condition: $this->check(shared: true)->isMovedCopy(file: $moved, target: $target));
	}//end testASharedFileIsNotACopy()

	/**
	 * A comparison that fails is logged and answers no, so the file moves under a free name.
	 *
	 * @return void
	 */
	public function testAFailingComparisonAnswersNoAndIsLogged(): void {
		$moved = $this->createMock(originalClassName: File::class);
		$moved->method('getName')->willReturn('report.pdf');
		$moved->method('getSize')->willThrowException(new RuntimeException('storage gone'));
		$moved->method('getPath')->willReturn('/alice/files/report.pdf');

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info');

		$target = $this->target(existing: $this->file(size: 10, hash: 'abc'));

		$this->assertFalse(condition: $this->check(logger: $logger)->isMovedCopy(file: $moved, target: $target));
	}//end testAFailingComparisonAnswersNoAndIsLogged()
}//end class
