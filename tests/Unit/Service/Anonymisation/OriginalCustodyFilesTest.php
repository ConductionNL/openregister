<?php

/**
 * Unit tests for the files side of original custody.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyFiles;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Finds a file by id, treats a failing lookup as no file, and logs a missing original with the copy's id.
 */
#[CoversClass(OriginalCustodyFiles::class)]
final class OriginalCustodyFilesTest extends TestCase {

	/**
	 * The first node the root folder holds for an id is the file; none is null.
	 *
	 * @return void
	 */
	public function testAFileIsFoundByItsId(): void {
		$file = $this->createMock(File::class);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getById')->willReturnMap([[7, [$file]], [8, []]]);

		$files = new OriginalCustodyFiles(rootFolder: $root, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame($file, $files->byId(fileId: 7));
		$this->assertNull($files->byId(fileId: 8));
	}//end testAFileIsFoundByItsId()

	/**
	 * A lookup that throws is no file.
	 *
	 * @return void
	 */
	public function testALookupThatThrowsIsNoFile(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getById')->willThrowException(new RuntimeException('storage gone'));

		$files = new OriginalCustodyFiles(rootFolder: $root, logger: $this->createMock(LoggerInterface::class));

		$this->assertNull($files->byId(fileId: 7));
	}//end testALookupThatThrowsIsNoFile()

	/**
	 * A missing original is logged as a warning naming the copy's file id.
	 *
	 * @return void
	 */
	public function testAMissingOriginalIsLoggedWithTheCopysId(): void {
		$copy = $this->createMock(File::class);
		$copy->method('getId')->willReturn(12);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('original of a published redacted copy was not found'), ['copyFileId' => 12]);

		$files = new OriginalCustodyFiles(rootFolder: $this->createMock(IRootFolder::class), logger: $logger);
		$files->reportMissingOriginal(copy: $copy);
	}//end testAMissingOriginalIsLoggedWithTheCopysId()
}//end class
