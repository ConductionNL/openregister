<?php

/**
 * ReferenceShape Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\ReferenceShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A property is a reference when it has a `$ref` or is a uuid string.
 */
#[CoversClass(ReferenceShape::class)]
class ReferenceShapeTest extends TestCase {

	/**
	 * A `$ref` property and a uuid string are references.
	 *
	 * @return void
	 */
	public function testRefAndUuidStringAreReferences(): void {
		$shape = new ReferenceShape();

		$this->assertTrue($shape->isReference(property: ['$ref' => '#/components/schemas/klant']));
		$this->assertTrue($shape->isReference(property: ['type' => 'string', 'format' => 'uuid']));
	}//end testRefAndUuidStringAreReferences()

	/**
	 * Plain strings, arrays and non-arrays are not references.
	 *
	 * @return void
	 */
	public function testPlainPropertiesAreNotReferences(): void {
		$shape = new ReferenceShape();

		$this->assertFalse($shape->isReference(property: ['type' => 'string']));
		$this->assertFalse($shape->isReference(property: ['type' => 'array']));
		$this->assertFalse($shape->isReference(property: []));
		$this->assertFalse($shape->isReference(property: null));
	}//end testPlainPropertiesAreNotReferences()

	/**
	 * Only array properties of references are named, in schema order.
	 *
	 * @return void
	 */
	public function testOnlyArraysOfReferencesAreNamed(): void {
		$properties = [
			'regels' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid']],
			'leeg'   => ['type' => 'array', 'items' => ['$ref' => '#/x']],
			'tags'   => ['type' => 'array', 'items' => ['type' => 'string']],
			'klant'  => ['type' => 'string', 'format' => 'uuid'],
			'kapot'  => 'no definition',
		];

		$this->assertSame(['regels', 'leeg'], (new ReferenceShape())->referenceListNames(properties: $properties));
		$this->assertFalse((new ReferenceShape())->isReferenceList(property: ['type' => 'array']));
	}//end testOnlyArraysOfReferencesAreNamed()

	/**
	 * Unreadable items drop out, order is kept, and a missing or non-array value is an empty list.
	 *
	 * @return void
	 */
	public function testAResolvedListLeavesOutUnreadableItems(): void {
		$lookup = static function (mixed $value): array {
			if ($value === 'weg') {
				return [];
			}

			return ['id' => $value];
		};

		$this->assertSame([['id' => 'a'], ['id' => 'b']], (new ReferenceShape())->resolvedList(values: ['a', 'weg', 'b'], lookup: $lookup));
		$this->assertSame([], (new ReferenceShape())->resolvedList(values: null, lookup: $lookup));
		$this->assertSame([], (new ReferenceShape())->resolvedList(values: 'a', lookup: $lookup));
	}//end testAResolvedListLeavesOutUnreadableItems()

	/**
	 * The lists of an object come from the lookup given at construction, one per array of references.
	 *
	 * @return void
	 */
	public function testReferenceListsReadEachArrayThroughTheLookup(): void {
		$properties = [
			'regels' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid']],
			'tags'   => ['type' => 'array', 'items' => ['type' => 'string']],
		];
		$seen       = [];
		$lookup     = static function (int|string $name, mixed $value) use (&$seen): array {
			$seen[] = $name.':'.$value;
			return ['id' => $value];
		};

		$lists = (new ReferenceShape(lookup: $lookup))->referenceLists(data: ['regels' => ['a', 'b'], 'tags' => ['x']], properties: $properties);

		$this->assertSame(['regels' => [['id' => 'a'], ['id' => 'b']]], $lists);
		$this->assertSame(['regels:a', 'regels:b'], $seen);
		$this->assertSame(['regels' => []], (new ReferenceShape())->referenceLists(data: ['regels' => ['a']], properties: $properties));
	}//end testReferenceListsReadEachArrayThroughTheLookup()
}//end class
