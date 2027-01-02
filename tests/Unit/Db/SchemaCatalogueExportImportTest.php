<?php

/**
 * Schema Catalogue Export Import Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-catalogue-metadata/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;

/**
 * A schema's classification and catalogue block survive an export file and an import on another instance.
 */
class SchemaCatalogueExportImportTest extends TestCase {
	public function testAnImportedSchemaHasTheSameClassificationAndCatalogue(): void {
		$catalogue = ['maintainer' => 'Team Burgerzaken', 'contact' => 'burgerzaken@example.org', 'sourceSystem' => 'BRP'];
		$source = new Schema();
		$source->setId(12);
		$source->setUuid('3f1c0b9e-6a1d-4f7e-9d61-0c1b2a3d4e5f');
		$source->setTitle('Inwoner');
		$source->setSlug('inwoner');
		$source->setProperties(['name' => ['type' => 'string']]);
		$source->setClassification('internal');
		$source->setCatalogue($catalogue);

		// What ExportHandler::exportSchema() writes: the serialised schema without its local identity.
		$exported = $source->jsonSerialize();
		unset($exported['id'], $exported['uuid'], $exported['organisation']);
		$file = json_decode((string) json_encode($exported), true);

		// What SchemaMapper::createFromArray() does with it on the other instance.
		$imported = (new Schema())->hydrate(object: $file);

		$this->assertSame('internal', $imported->getClassification());
		$this->assertSame($catalogue, $imported->getCatalogue());
		$this->assertNull($imported->getUuid());
	}
}
