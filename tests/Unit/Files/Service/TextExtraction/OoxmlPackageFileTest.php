<?php

/**
 * OoxmlPackageFileTest: a stored file is opened as an OOXML zip package through a temporary copy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackageFile;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackageFile::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackage::class)]
class OoxmlPackageFileTest extends TestCase {

	/**
	 * A stored file with the given content.
	 *
	 * @param string $content The bytes.
	 *
	 * @return File
	 */
	private function file(string $content): File {
		$file = $this->createMock(File::class);
		$file->method('getContent')->willReturn($content);

		return $file;
	}//end file()

	/**
	 * The bytes of a minimal Word package.
	 *
	 * @return string
	 */
	private static function docx(): string {
		$path = tempnam(sys_get_temp_dir(), 'ooxml');
		$zip  = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString(
			'_rels/.rels',
			'<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			.'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
			.'</Relationships>'
		);
		$zip->addFromString('word/document.xml', '<?xml version="1.0"?><document><body>Hallo Gouda</body></document>');
		$zip->close();
		$bytes = (string)file_get_contents($path);
		unlink($path);

		return $bytes;
	}//end docx()

	/**
	 * A zip package opens and its parts read.
	 *
	 * @return void
	 */
	public function testOpensAZipPackage(): void {
		$packageFile = new OoxmlPackageFile(maxPartBytes: 1048576);

		$package = $packageFile->open($this->file(self::docx()));

		$this->assertSame('word/document.xml', $package->mainPartPath());
		$this->assertSame('Hallo Gouda', $package->readXml('word/document.xml')?->documentElement->textContent);
		$packageFile->close();
	}//end testOpensAZipPackage()

	/**
	 * The part size cap is handed to the package: a part above it is refused.
	 *
	 * @return void
	 */
	public function testPartCapIsHandedToThePackage(): void {
		$packageFile = new OoxmlPackageFile(maxPartBytes: 10);

		$package = $packageFile->open($this->file(self::docx()));

		$this->assertNull($package->readXml('word/document.xml'));
		$this->assertContains('word/document.xml', $package->refusedParts());
		$packageFile->close();
	}//end testPartCapIsHandedToThePackage()

	/**
	 * Content that is not a zip is refused.
	 *
	 * @return void
	 */
	public function testNonZipIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Not a zip package');

		(new OoxmlPackageFile(maxPartBytes: 1048576))->open($this->file('%PDF-1.7 not a zip'));
	}//end testNonZipIsRefused()

	/**
	 * Closing before opening, or twice, is harmless.
	 *
	 * @return void
	 */
	public function testCloseIsSafeBeforeOpenAndTwice(): void {
		$packageFile = new OoxmlPackageFile(maxPartBytes: 1048576);
		$packageFile->close();
		$packageFile->open($this->file(self::docx()));
		$packageFile->close();

		$this->expectNotToPerformAssertions();
	}//end testCloseIsSafeBeforeOpenAndTwice()
}//end class
