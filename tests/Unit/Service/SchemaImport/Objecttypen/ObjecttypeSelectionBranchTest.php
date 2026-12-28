<?php

/**
 * Unit tests for ObjecttypeSelection: each part of the import record lands on its own field.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypeReference;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypeSelection;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The selection keeps the provider, the objecttype, the chosen version and the reference apart.
 */
#[CoversClass(ObjecttypeSelection::class)]
#[UsesClass(ObjecttypeReference::class)]
#[UsesClass(SchemaProvider::class)]
final class ObjecttypeSelectionBranchTest extends TestCase {

	/**
	 * Every part of the record lands on its own field, unchanged.
	 *
	 * @return void
	 */
	public function testEachPartOfTheRecordLandsOnItsOwnField(): void {
		$provider   = new SchemaProvider(
			[
				'id' => 'objecttypen',
				'preset' => null,
				'kind' => 'objecttypen',
				'dialect' => 'objecttypen',
				'title' => 'Objecttypen',
				'enabled' => true,
				'config' => [],
				'license' => [],
			]
		);
		$objecttype = ['uuid' => 'a1b2', 'name' => 'Boom'];
		$version    = ['version' => 3, 'jsonSchema' => ['type' => 'object']];
		$reference  = new ObjecttypeReference(uuid: 'a1b2', version: 3);

		$selection = new ObjecttypeSelection(
			record: ['provider' => $provider, 'objecttype' => $objecttype, 'version' => $version, 'reference' => $reference]
		);

		self::assertSame($provider, $selection->provider);
		self::assertSame($objecttype, $selection->objecttype);
		self::assertSame($version, $selection->version);
		self::assertSame($reference, $selection->reference);
	}//end testEachPartOfTheRecordLandsOnItsOwnField()
}//end class
