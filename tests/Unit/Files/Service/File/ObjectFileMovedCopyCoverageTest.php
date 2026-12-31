<?php

/**
 * Tests for deciding whether a source file is a moved copy of a file the target already holds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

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
 * Same name, same size, same SHA-256 and no shares on the source: a moved copy. Anything else,
 * or anything that cannot be compared, is not.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
#[CoversClass(ObjectFileMovedCopy::class)]
final class ObjectFileMovedCopyCoverageTest extends TestCase {

	/**
	 * The share lookup.
	 *
	 * @var ObjectFileShareReowner&MockObject
	 */
	private ObjectFileShareReowner&MockObject $shares;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->shares = $this->createMock(ObjectFileShareReowner::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The decision under test.
	 *
	 * @return ObjectFileMovedCopy The decision.
	 */
	private function movedCopy(): ObjectFileMovedCopy {
		return new ObjectFileMovedCopy(shareReowner: $this->shares, logger: $this->logger);
	}//end movedCopy()

	/**
	 * A file named report.pdf with a size and a hash.
	 *
	 * @param int         $size The size.
	 * @param string|null $hash The SHA-256, or null when it cannot be computed.
	 *
	 * @return File&MockObject The file.
	 */
	private function file(int $size=100, ?string $hash='abc'): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('report.pdf');
		$file->method('getId')->willReturn(42);
		$file->method('getPath')->willReturn('/alice/files/report.pdf');
		$file->method('getSize')->willReturn($size);
		$file->method('hash')->with('sha256')->willReturn($hash ?? false);

		return $file;
	}//end file()

	/**
	 * A target folder holding the given node under report.pdf, or nothing when null.
	 *
	 * @param mixed $existing The node it holds.
	 *
	 * @return Folder&MockObject The folder.
	 */
	private function target(mixed $existing): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->with('report.pdf')->willReturn($existing !== null);
		$folder->method('get')->with('report.pdf')->willReturn($existing);

		return $folder;
	}//end target()

	/**
	 * An identical, unshared file under the same name is a moved copy.
	 *
	 * @return void
	 */
	public function testAnIdenticalUnsharedFileIsAMovedCopy(): void {
		$this->shares->expects($this->once())->method('hasShares')->with(42)->willReturn(false);

		self::assertTrue($this->movedCopy()->isMovedCopy($this->file(), $this->target($this->file())));
	}//end testAnIdenticalUnsharedFileIsAMovedCopy()

	/**
	 * A shared source is never a moved copy, however identical.
	 *
	 * @return void
	 */
	public function testASharedSourceIsNeverAMovedCopy(): void {
		$this->shares->method('hasShares')->willReturn(true);

		self::assertFalse($this->movedCopy()->isMovedCopy($this->file(), $this->target($this->file())));
	}//end testASharedSourceIsNeverAMovedCopy()

	/**
	 * A source that is a folder, or a name the target does not hold, is not a moved copy.
	 *
	 * @return void
	 */
	public function testAFolderSourceOrAnAbsentNameIsNotAMovedCopy(): void {
		$this->shares->expects($this->never())->method('hasShares');
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn('report.pdf');

		self::assertFalse($this->movedCopy()->isMovedCopy($folder, $this->target($this->file())));
		self::assertFalse($this->movedCopy()->isMovedCopy($this->file(), $this->target(null)));
	}//end testAFolderSourceOrAnAbsentNameIsNotAMovedCopy()

	/**
	 * A folder under the name, another size, another hash, or an empty or uncomputable hash is not a moved copy.
	 *
	 * @return void
	 */
	public function testAnythingThatDiffersIsNotAMovedCopy(): void {
		$this->shares->expects($this->never())->method('hasShares');
		$decision = $this->movedCopy();

		self::assertFalse($decision->isMovedCopy($this->file(), $this->target($this->createMock(Folder::class))), 'folder under the name');
		self::assertFalse($decision->isMovedCopy($this->file(), $this->target($this->file(size: 101))), 'other size');
		self::assertFalse($decision->isMovedCopy($this->file(), $this->target($this->file(hash: 'abd'))), 'other hash');
		self::assertFalse($decision->isMovedCopy($this->file(hash: ''), $this->target($this->file(hash: ''))), 'empty hash');
		self::assertFalse($decision->isMovedCopy($this->file(hash: null), $this->target($this->file(hash: null))), 'no hash');
	}//end testAnythingThatDiffersIsNotAMovedCopy()

	/**
	 * A comparison that throws is logged with the source path and counts as different.
	 *
	 * @return void
	 */
	public function testAComparisonThatThrowsIsLoggedAndCountsAsDifferent(): void {
		$this->shares->expects($this->never())->method('hasShares');
		$target = $this->createMock(Folder::class);
		$target->method('nodeExists')->willReturn(true);
		$target->method('get')->willThrowException(new NotFoundException('gone'));
		$this->logger->expects($this->once())->method('info')
			->with(
				$this->stringContains('could not compare {path}'),
				$this->callback(static fn (array $context): bool => $context['path'] === '/alice/files/report.pdf')
			);

		self::assertFalse($this->movedCopy()->isMovedCopy($this->file(), $target));
	}//end testAComparisonThatThrowsIsLoggedAndCountsAsDifferent()
}//end class
