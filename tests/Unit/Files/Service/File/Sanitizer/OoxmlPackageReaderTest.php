<?php

/**
 * OoxmlPackageReader unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackageReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * The reader turns a package on disk into an in-memory package, or refuses it with a reason.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackageReader::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SanitizationException::class)]
final class OoxmlPackageReaderTest extends TestCase {

	/**
	 * Temporary files to remove after each test.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	/**
	 * Remove the temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			if (is_file($file) === true) {
				unlink($file);
			}
		}

		$this->files = [];
	}//end tearDown()

	/**
	 * Every part is read, in order, with its bytes.
	 *
	 * @return void
	 */
	public function testReadsEveryPart(): void {
		$path = $this->zip(parts: ['[Content_Types].xml' => '<Types/>', 'xl/workbook.xml' => '<workbook/>']);

		$package = (new OoxmlPackageReader())->read(path: $path);

		$this->assertSame(expected: ['[Content_Types].xml', 'xl/workbook.xml'], actual: $package->names());
		$this->assertSame(expected: '<workbook/>', actual: $package->get(name: 'xl/workbook.xml'));
	}//end testReadsEveryPart()

	/**
	 * A file that is not a zip is refused as a corrupt package.
	 *
	 * @return void
	 */
	public function testRefusesAFileThatIsNotAZip(): void {
		$path = $this->tempFile();
		file_put_contents($path, 'not a zip');

		$this->assertRefused(path: $path, reason: SanitizationException::REASON_CORRUPT_ZIP);
	}//end testRefusesAFileThatIsNotAZip()

	/**
	 * A zip without a content types part is refused as encrypted or not OOXML.
	 *
	 * @return void
	 */
	public function testRefusesAZipWithoutContentTypes(): void {
		$path = $this->zip(parts: ['xl/workbook.xml' => '<workbook/>']);

		$this->assertRefused(path: $path, reason: SanitizationException::REASON_ENCRYPTED);
	}//end testRefusesAZipWithoutContentTypes()

	/**
	 * Assert that reading a path is refused with a reason.
	 *
	 * @param string $path   The file.
	 * @param string $reason The expected reason.
	 *
	 * @return void
	 */
	private function assertRefused(string $path, string $reason): void {
		try {
			@(new OoxmlPackageReader())->read(path: $path);
			$this->fail(message: 'Reading must be refused.');
		} catch (SanitizationException $exception) {
			$this->assertSame(expected: $reason, actual: $exception->getReason());
		}
	}//end assertRefused()

	/**
	 * A zip holding the given parts.
	 *
	 * @param array<string, string> $parts The parts, by name.
	 *
	 * @return string The path.
	 */
	private function zip(array $parts): string {
		$path    = $this->tempFile();
		$archive = new ZipArchive();
		$archive->open($path, (ZipArchive::CREATE | ZipArchive::OVERWRITE));
		foreach ($parts as $name => $bytes) {
			$archive->addFromString($name, $bytes);
		}

		$archive->close();

		return $path;
	}//end zip()

	/**
	 * A temporary file path, removed after the test.
	 *
	 * @return string The path.
	 */
	private function tempFile(): string {
		$path          = (string) tempnam(sys_get_temp_dir(), 'ooxml');
		$this->files[] = $path;
		return $path;
	}//end tempFile()
}//end class
