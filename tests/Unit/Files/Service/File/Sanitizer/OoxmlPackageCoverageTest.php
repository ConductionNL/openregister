<?php

/**
 * OoxmlPackageCoverageTest
 *
 * Failure paths of {@see \OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage}
 * and {@see \OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackageReader}:
 * a package that cannot be written, a part removed from a package without
 * `[Content_Types].xml`, and a zip whose part cannot be read (an encrypted
 * entry built in-test with ZipArchive).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackageReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * A package that cannot be written or read is refused with a reason.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackageReader::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SanitizationException::class)]
final class OoxmlPackageCoverageTest extends TestCase {

	/**
	 * Files and directories to remove after the test.
	 *
	 * @var array<int, string>
	 */
	private array $paths = [];

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		foreach (array_reverse($this->paths) as $path) {
			if (is_dir($path) === true) {
				@rmdir($path);
			} else {
				@unlink($path);
			}
		}
	}//end tearDown()

	public function testWritingOntoADirectoryIsRefused(): void {
		$directory = sys_get_temp_dir() . '/ooxml_dir_' . uniqid();
		mkdir($directory);
		$this->paths[] = $directory;

		try {
			(new OoxmlPackage(parts: ['a.xml' => '<a/>']))->write(path: $directory);
			$this->fail('writing onto a directory did not throw');
		} catch (SanitizationException $exception) {
			$this->assertSame(SanitizationException::REASON_INTERNAL, $exception->getReason());
			$this->assertSame('The sanitised package could not be written', $exception->getMessage());
		}

		$this->assertDirectoryExists($directory);
	}

	public function testWritingIntoAMissingDirectoryIsRefusedWhenClosing(): void {
		$path     = sys_get_temp_dir() . '/ooxml_missing_' . uniqid() . '/out.xlsx';
		$warnings = [];
		// ZipArchive::close() warns before returning false; capture it so the run stays clean.
		set_error_handler(static function (int $errno, string $errstr) use (&$warnings): bool {
			$warnings[] = $errstr;
			return true;
		}, E_WARNING);

		try {
			(new OoxmlPackage(parts: ['a.xml' => '<a/>']))->write(path: $path);
			$this->fail('writing into a missing directory did not throw');
		} catch (SanitizationException $exception) {
			$this->assertSame(SanitizationException::REASON_INTERNAL, $exception->getReason());
			$this->assertSame('The sanitised package could not be written', $exception->getMessage());
		} finally {
			restore_error_handler();
		}

		$this->assertCount(1, $warnings, 'the close failure did not come from ZipArchive::close()');
		$this->assertFileDoesNotExist($path);
	}

	public function testRemovingAPartWithoutContentTypesLeavesTheRestAlone(): void {
		$package = new OoxmlPackage(parts: [
			'word/document.xml' => '<w/>',
			'word/_rels/document.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>',
			'word/styles.xml' => '<s/>',
		]);

		$removed = $package->removeTree(name: 'word/document.xml');

		$this->assertSame(['word/document.xml'], $removed);
		$this->assertSame(['word/styles.xml'], $package->names());
		$this->assertFalse($package->has(name: '[Content_Types].xml'), 'a content-types part was invented');
	}

	public function testAnUnreadablePartIsRefusedAsCorrupt(): void {
		$path = tempnam(sys_get_temp_dir(), 'ooxml_enc_');
		$this->paths[] = $path;
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString('[Content_Types].xml', '<Types/>');
		if (method_exists($zip, 'setEncryptionName') === false || $zip->setEncryptionName('[Content_Types].xml', ZipArchive::EM_AES_256, 'geheim') !== true) {
			$zip->close();
			$this->markTestSkipped('libzip without encryption support');
		}

		$zip->close();

		try {
			(new OoxmlPackageReader())->read(path: $path);
			$this->fail('an encrypted part was read');
		} catch (SanitizationException $exception) {
			$this->assertSame(SanitizationException::REASON_CORRUPT_ZIP, $exception->getReason());
			$this->assertSame('Document package has an unreadable part', $exception->getMessage());
		}
	}
}//end class
