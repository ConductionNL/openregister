<?php

/**
 * OdtPackageTest: the parts of an ODT zipped with the uncompressed mimetype entry first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export\Odt
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertions and ZipArchive take positional arguments.

use OCA\OpenRegister\Service\Export\Odt\OdtPackage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * OdtPackage::bytes() for a set of parts.
 */
#[CoversClass(OdtPackage::class)]
final class OdtPackageTest extends TestCase {

	/**
	 * The temporary files the opened packages were written to.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * Remove the temporary package files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			unlink($file);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * The package opens as a zip whose first entry is the stored mimetype, followed by every part in order.
	 *
	 * @return void
	 */
	public function testThePackageStartsWithTheStoredMimetypeAndHoldsEveryPart(): void {
		$parts = [
			'content.xml' => '<office:document-content/>',
			'META-INF/manifest.xml' => '<manifest:manifest/>',
			'Pictures/logo.png' => "\x89PNG bytes",
		];

		$bytes = (new OdtPackage())->bytes(parts: $parts);

		// The first local file header names `mimetype` and holds its value uncompressed, as ODF requires.
		$this->assertSame('PK', substr($bytes, 0, 2));
		$this->assertSame('mimetype' . OdtPackage::MEDIA_TYPE, substr($bytes, 30, 8 + strlen(OdtPackage::MEDIA_TYPE)));

		$zip = $this->opened(bytes: $bytes);
		$this->assertSame(4, $zip->numFiles);
		$this->assertSame('mimetype', $zip->getNameIndex(0));
		$this->assertSame(ZipArchive::CM_STORE, $zip->statIndex(0)['comp_method']);
		$this->assertSame(OdtPackage::MEDIA_TYPE, $zip->getFromName('mimetype'));
		$this->assertSame(
			['content.xml', 'META-INF/manifest.xml', 'Pictures/logo.png'],
			[$zip->getNameIndex(1), $zip->getNameIndex(2), $zip->getNameIndex(3)]
		);
		foreach ($parts as $name => $content) {
			$this->assertSame($content, $zip->getFromName($name));
		}

		$zip->close();
	}//end testThePackageStartsWithTheStoredMimetypeAndHoldsEveryPart()

	/**
	 * With no parts the package still holds the mimetype entry, and nothing else.
	 *
	 * @return void
	 */
	public function testAPackageWithoutPartsHoldsOnlyTheMimetype(): void {
		$zip = $this->opened(bytes: (new OdtPackage())->bytes(parts: []));

		$this->assertSame(1, $zip->numFiles);
		$this->assertSame(OdtPackage::MEDIA_TYPE, $zip->getFromName('mimetype'));
		$zip->close();
	}//end testAPackageWithoutPartsHoldsOnlyTheMimetype()

	/**
	 * Open package bytes as a zip archive.
	 *
	 * @param string $bytes The package bytes.
	 *
	 * @return ZipArchive The opened archive.
	 */
	private function opened(string $bytes): ZipArchive {
		$path = (string) tempnam(sys_get_temp_dir(), 'odt_package_test_');
		file_put_contents($path, $bytes);
		$zip = new ZipArchive();
		$this->files[] = $path;
		$this->assertTrue($zip->open($path));

		return $zip;
	}//end opened()
}//end class
