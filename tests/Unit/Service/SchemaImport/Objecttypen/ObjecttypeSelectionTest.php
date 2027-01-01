<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypeReference;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypeSelection;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins how one Objecttypen selection is read from the record the mapping
 * builds: provider, objecttype, version and reference, each kept as given.
 */
final class ObjecttypeSelectionTest extends TestCase {

	public function testItKeepsEachPartOfTheRecord(): void {
		$provider  = new SchemaProvider(record: ['id' => 'ot', 'preset' => null, 'kind' => 'objecttypen', 'dialect' => 'objecttypen', 'title' => 'Objecttypen', 'enabled' => true, 'config' => [], 'license' => []]);
		$reference = new ObjecttypeReference(uuid: '3f1c', version: 2);
		$selection = new ObjecttypeSelection(record: [
			'provider' => $provider,
			'objecttype' => ['uuid' => '3f1c', 'name' => 'Boom'],
			'version' => ['version' => 2, 'jsonSchema' => ['type' => 'object']],
			'reference' => $reference,
		]);

		$this->assertSame($provider, $selection->provider);
		$this->assertSame(['uuid' => '3f1c', 'name' => 'Boom'], $selection->objecttype);
		$this->assertSame(['version' => 2, 'jsonSchema' => ['type' => 'object']], $selection->version);
		$this->assertSame($reference, $selection->reference);
	}

	public function testThePartsCannotBeReplacedAfterwards(): void {
		$provider  = new SchemaProvider(record: ['id' => 'ot', 'preset' => null, 'kind' => 'objecttypen', 'dialect' => 'objecttypen', 'title' => 'Objecttypen', 'enabled' => true, 'config' => [], 'license' => []]);
		$selection = new ObjecttypeSelection(record: [
			'provider' => $provider,
			'objecttype' => [],
			'version' => [],
			'reference' => new ObjecttypeReference(uuid: '3f1c', version: null),
		]);

		$this->expectException(\Error::class);
		// @phpstan-ignore-next-line assigning a readonly property is the case under test.
		$selection->version = ['version' => 9];
	}
}
