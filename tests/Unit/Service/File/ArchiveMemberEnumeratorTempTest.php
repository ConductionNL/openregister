<?php

/**
 * ArchiveMemberEnumerator: no temporary file, an unreadable upload, and a
 * nested member named .zip that is no archive.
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

use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Service\File\ArchiveBounds;
use OCA\OpenRegister\Service\File\ArchiveMemberEnumerator;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\Files\File;
use OCP\Files\IMimeTypeDetector;
use OCP\ITempManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ZipArchive;

#[CoversClass(\OCA\OpenRegister\Service\File\ArchiveMemberEnumerator::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveBounds::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveWalk::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveLevel::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ArchiveMemberEnumeratorTempTest extends TestCase {

	/**
	 * Files to remove afterwards.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	private ITempManager&MockObject $temp;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->temp = $this->createMock(ITempManager::class);
	}//end setUp()

	/**
	 * Remove the files the test made.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach ($this->files as $file) {
			if (is_file($file) === true) {
				unlink($file);
			}
		}
	}//end tearDown()

	/**
	 * A fresh temporary file.
	 *
	 * @return string The path.
	 */
	private function tempFile(): string {
		$file          = (string) tempnam(sys_get_temp_dir(), 'or-zip-');
		$this->files[] = $file;
		return $file;
	}//end tempFile()

	/**
	 * The enumerator under test.
	 *
	 * @return ArchiveMemberEnumerator The enumerator.
	 */
	private function enumerator(): ArchiveMemberEnumerator {
		$mimes = $this->createMock(IMimeTypeDetector::class);
		$mimes->method('detectPath')->willReturnCallback(
			static fn (string $path): string => str_ends_with($path, '.zip') ? 'application/zip' : 'text/plain'
		);

		return new ArchiveMemberEnumerator($mimes, $this->temp, $this->createMock(FileSettingsReaderInterface::class), $this->createMock(LoggerInterface::class));
	}//end enumerator()

	/**
	 * A zip holding the given members.
	 *
	 * @param array<string, string> $members Name to contents.
	 *
	 * @return string The path.
	 */
	private function zip(array $members): string {
		$path = $this->tempFile();
		$zip  = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		foreach ($members as $name => $contents) {
			$zip->addFromString($name, $contents);
		}

		$zip->close();
		return $path;
	}//end zip()

	/**
	 * Without a temporary file the upload is not read and nothing is listed.
	 *
	 * @return void
	 */
	public function testNoTemporaryFileListsNothing(): void {
		$this->temp->method('getTemporaryFile')->willReturn(false);
		$file = $this->createMock(File::class);
		$file->expects($this->never())->method('fopen');

		$this->assertSame([], $this->enumerator()->enumerate($file)->members());
	}//end testNoTemporaryFileListsNothing()

	/**
	 * An upload that cannot be opened lists nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableUploadListsNothing(): void {
		$this->temp->method('getTemporaryFile')->willReturnCallback(fn (): string => $this->tempFile());
		$file = $this->createMock(File::class);
		$file->expects($this->once())->method('fopen')->with('r')->willReturn(false);

		$this->assertSame([], $this->enumerator()->enumerate($file)->members());
	}//end testAnUnreadableUploadListsNothing()

	/**
	 * A nested .zip that is no archive is listed as itself and the walk goes on.
	 *
	 * @return void
	 */
	public function testANestedZipThatIsNoArchiveIsListedAndTheWalkGoesOn(): void {
		$this->temp->method('getTemporaryFile')->willReturnCallback(fn (): string => $this->tempFile());

		$listing = $this->enumerator()->enumeratePath($this->zip(['fake.zip' => 'not an archive', 'b.txt' => 'tekst']), new ArchiveBounds());

		$this->assertTrue($listing->isComplete());
		$this->assertSame(['fake.zip', 'b.txt'], array_column($listing->members(), 'path'));
	}//end testANestedZipThatIsNoArchiveIsListedAndTheWalkGoesOn()

	/**
	 * Without a temporary file for a nested archive its members are not walked.
	 *
	 * @return void
	 */
	public function testANestedZipWithoutTemporaryFileIsNotWalked(): void {
		$inner = (string) file_get_contents($this->zip(['inside.txt' => 'binnen']));
		$outer = $this->zip(['inner.zip' => $inner, 'b.txt' => 'tekst']);
		$this->temp->expects($this->once())->method('getTemporaryFile')->willReturn(false);

		$listing = $this->enumerator()->enumeratePath($outer, new ArchiveBounds());

		$this->assertTrue($listing->isComplete());
		$this->assertSame(['inner.zip', 'b.txt'], array_column($listing->members(), 'path'));
	}//end testANestedZipWithoutTemporaryFileIsNotWalked()

	/**
	 * A nested archive whose temporary copy cannot be written is not walked.
	 *
	 * @return void
	 */
	public function testANestedZipWhoseCopyCannotBeWrittenIsNotWalked(): void {
		$inner = (string) file_get_contents($this->zip(['inside.txt' => 'binnen']));
		$outer = $this->zip(['inner.zip' => $inner, 'b.txt' => 'tekst']);
		$copy  = $this->tempFile();
		$this->temp->expects($this->once())->method('getTemporaryFile')->willReturn($copy);
		FunctionShadow::override(
			'fopen',
			static fn (array $args, callable $real): mixed => $args[0] === $copy ? false : $real(...$args)
		);

		$listing = $this->enumerator()->enumeratePath($outer, new ArchiveBounds());

		$this->assertTrue($listing->isComplete());
		$this->assertSame(['inner.zip', 'b.txt'], array_column($listing->members(), 'path'));
		$this->assertSame(0, filesize($copy), 'nothing was copied');
	}//end testANestedZipWhoseCopyCannotBeWrittenIsNotWalked()
}//end class
