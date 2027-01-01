<?php

/**
 * The JSON documents of a base product export, read from a zip or from one JSON file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\BaseExportDocuments;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Unit tests for BaseExportDocuments.
 */
class BaseExportDocumentsTest extends TestCase {

	/**
	 * The temporary files of a test.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	/**
	 * The reader under test.
	 *
	 * @var BaseExportDocuments
	 */
	private BaseExportDocuments $documents;

	/**
	 * A fresh reader per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->documents = new BaseExportDocuments();
	}//end setUp()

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

		parent::tearDown();
	}//end tearDown()

	/**
	 * A zip's JSON entries are read in order; other entries and undecodable JSON are skipped.
	 *
	 * @return void
	 */
	public function testAZipsJsonEntriesAreRead(): void {
		$path = $this->file();
		$zip  = new ZipArchive();
		$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		$zip->addFromString('zaken.json', '{"zaken": [1, 2]}');
		$zip->addFromString('readme.txt', '{"niet": "gelezen"}');
		$zip->addFromString('map/BESLUITEN.JSON', '[{"id": "b1"}]');
		$zip->addFromString('kapot.json', '{kapot');
		$zip->addFromString('scalar.json', '"tekst"');
		$zip->close();

		$this->assertSame(
			[['zaken' => [1, 2]], [['id' => 'b1']]],
			$this->documents->read(filePath: $path, product: 'Zaaksysteem')
		);
	}//end testAZipsJsonEntriesAreRead()

	/**
	 * A file that is not a zip is read as one JSON document.
	 *
	 * @return void
	 */
	public function testAPlainFileIsOneDocument(): void {
		$path = $this->file(contents: '{"zaaktypen": ["bezwaar"]}');

		$this->assertSame([['zaaktypen' => ['bezwaar']]], $this->documents->read(filePath: $path, product: 'Zaaksysteem'));
	}//end testAPlainFileIsOneDocument()

	/**
	 * A plain file that is not JSON gives no documents.
	 *
	 * @return void
	 */
	public function testAPlainFileThatIsNotJsonGivesNothing(): void {
		$this->assertSame([], $this->documents->read(filePath: $this->file(contents: 'geen json'), product: 'Zaaksysteem'));
	}//end testAPlainFileThatIsNotJsonGivesNothing()

	/**
	 * A missing file is refused, naming the product and the file.
	 *
	 * @return void
	 */
	public function testAMissingFileIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The Zaaksysteem export "bestaat-niet.zip" cannot be read.');

		$this->documents->read(filePath: sys_get_temp_dir().'/bestaat-niet.zip', product: 'Zaaksysteem');
	}//end testAMissingFileIsRefused()

	/**
	 * A temporary file with the given contents, removed after the test.
	 *
	 * @param string $contents The contents.
	 *
	 * @return string The path.
	 */
	private function file(string $contents=''): string {
		$path = (string)tempnam(sys_get_temp_dir(), 'or-base-export-');
		file_put_contents($path, $contents);
		$this->files[] = $path;

		return $path;
	}//end file()
}//end class
