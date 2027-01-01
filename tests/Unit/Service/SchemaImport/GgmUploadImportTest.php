<?php

/**
 * GgmUploadImportTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\GgmUpload;
use OCA\OpenRegister\Service\SchemaImport\GgmUploadImport;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use PHPUnit\Framework\TestCase;

/**
 * Importing a GGM objecttype from an uploaded export: the schema comes from the
 * upload, and the provenance names the upload.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class GgmUploadImportTest extends TestCase {

	/**
	 * Read the bundled GGM release as the normalised intermediate an upload carries.
	 *
	 * @return array<string, mixed>
	 */
	private function normalised(): array {
		$file = dirname(__DIR__, 4) . '/lib/Resources/ggm/ggm-snapshot.json';
		return json_decode((string)file_get_contents($file), true);
	}//end normalised()

	/**
	 * An uploaded export imports the named objecttype, with the upload as its source.
	 *
	 * @return void
	 */
	public function testUploadedObjecttypeIsImportedWithUploadProvenance(): void {
		$upload = new GgmUpload(normalised: $this->normalised(), reference: 'ZAAK', sourceLabel: 'my-export');

		$result = (new GgmUploadImport())->import(upload: $upload, options: new ImportOptions([]));

		self::assertNotSame([], $result->properties);
		self::assertSame('ggm', $result->importSource['dialect']);
		self::assertSame('ZAAK', $result->importSource['reference']);
		self::assertSame('my-export', $result->importSource['source']);
	}//end testUploadedObjecttypeIsImportedWithUploadProvenance()

	/**
	 * An objecttype that the upload does not hold is a 404.
	 *
	 * @return void
	 */
	public function testUnknownObjecttypeInTheUploadIsNotFound(): void {
		$upload = new GgmUpload(normalised: $this->normalised(), reference: 'NIET_BESTAAND');

		try {
			(new GgmUploadImport())->import(upload: $upload, options: new ImportOptions([]));
			self::fail('An unknown objecttype must not import.');
		} catch (SchemaImportException $e) {
			self::assertSame(404, $e->getHttpStatus());
		}
	}//end testUnknownObjecttypeInTheUploadIsNotFound()
}//end class
