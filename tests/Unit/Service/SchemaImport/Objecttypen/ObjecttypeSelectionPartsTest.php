<?php

/**
 * Unit tests for ObjecttypeSelection: the four parts of one import choice are kept as given.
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
use PHPUnit\Framework\TestCase;

/**
 * The selection carries the provider, objecttype, version and reference it was built from.
 */
class ObjecttypeSelectionPartsTest extends TestCase {

	/**
	 * A provider record that the provider accepts as it is.
	 *
	 * @return SchemaProvider The provider.
	 */
	private function provider(): SchemaProvider {
		return new SchemaProvider(record: 
			[
				'id'      => 'objecttypen-nl',
				'preset'  => null,
				'kind'    => 'objecttypen-api',
				'dialect' => 'objecttypen',
				'title'   => 'Objecttypen',
				'enabled' => true,
				'config'  => [],
				'license' => ['spdx' => 'CC0-1.0'],
			]
		);
	}//end provider()

	/**
	 * Every part is readable again exactly as it went in.
	 *
	 * @return void
	 */
	public function testPartsAreKeptAsGiven(): void {
		$provider  = $this->provider();
		$reference = ObjecttypeReference::parse(reference: '0b2f6c1e-7a1d-4c3b-9e8f-1a2b3c4d5e6f@3');
		$selection = new ObjecttypeSelection(record: 
			[
				'provider'   => $provider,
				'objecttype' => ['uuid' => $reference->uuid, 'name' => 'Parkeerrecht'],
				'version'    => ['version' => 3, 'jsonSchema' => ['type' => 'object']],
				'reference'  => $reference,
			]
		);

		$this->assertSame(expected: $provider, actual: $selection->provider);
		$this->assertSame(expected: 'Parkeerrecht', actual: $selection->objecttype['name']);
		$this->assertSame(expected: 3, actual: $selection->version['version']);
		$this->assertSame(expected: ['type' => 'object'], actual: $selection->version['jsonSchema']);
		$this->assertSame(expected: $reference, actual: $selection->reference);
		$this->assertSame(expected: 3, actual: $selection->reference->version);
	}//end testPartsAreKeptAsGiven()

	/**
	 * The parts cannot be replaced after the selection is built.
	 *
	 * @return void
	 */
	public function testPartsAreReadOnly(): void {
		$selection = new ObjecttypeSelection(record: 
			[
				'provider'   => $this->provider(),
				'objecttype' => [],
				'version'    => [],
				'reference'  => ObjecttypeReference::parse(reference: '0b2f6c1e-7a1d-4c3b-9e8f-1a2b3c4d5e6f'),
			]
		);

		$this->expectException(exception: \Error::class);
		// @phpstan-ignore-next-line assigning a readonly property is the case under test.
		$selection->version = ['version' => 9];
	}//end testPartsAreReadOnly()
}//end class
