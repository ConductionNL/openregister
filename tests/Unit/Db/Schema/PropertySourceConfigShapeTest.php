<?php

/**
 * An empty property-source config is answered as a JSON object, not a list.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\Schema
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\PropertySourceConfigShape;
use OCA\OpenRegister\Service\Schemas\PropertySourceDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\Schemas\PropertySourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class PropertySourceConfigShapeTest extends TestCase {

	/**
	 * The property-source annotation.
	 */
	private const KEY = 'x-openregister-property-source';

	/**
	 * Encode a schema's properties the way a JSON response does.
	 *
	 * @param array<mixed> $properties The properties as stored.
	 *
	 * @return string
	 */
	private static function encoded(array $properties): string {
		return (string)json_encode(value: (new PropertySourceConfigShape())->forOutput(properties: $properties));
	}//end encoded()

	/**
	 * `config: {}` stored as an empty array is answered as `{}` (the b-buildiq REQ-BQRF-001 red).
	 *
	 * @return void
	 */
	public function testAnEmptyConfigIsAnsweredAsAnObject(): void {
		$properties = ['kvkNumber' => ['type' => 'string', self::KEY => ['provider' => 'kvk', 'mode' => 'live', 'config' => []]]];

		$this->assertSame(
			expected: '{"kvkNumber":{"type":"string","x-openregister-property-source":{"provider":"kvk","mode":"live","config":{}}}}',
			actual: self::encoded(properties: $properties)
		);
	}//end testAnEmptyConfigIsAnsweredAsAnObject()

	/**
	 * Nested object properties and array items are reached too.
	 *
	 * @return void
	 */
	public function testNestedPropertiesAndItemsAreReached(): void {
		$source     = [self::KEY => ['provider' => 'kvk', 'config' => []]];
		$properties = [
			'company' => ['type' => 'object', 'properties' => ['kvk' => $source]],
			'branches' => ['type' => 'array', 'items' => $source],
		];

		$decoded = json_decode(json: self::encoded(properties: $properties));

		$this->assertEquals(expected: new \stdClass(), actual: $decoded->company->properties->kvk->{self::KEY}->config);
		$this->assertEquals(expected: new \stdClass(), actual: $decoded->branches->items->{self::KEY}->config);
	}//end testNestedPropertiesAndItemsAreReached()

	/**
	 * A filled config, a missing config and a property without the key are left as they are.
	 *
	 * @return void
	 */
	public function testEverythingElseIsLeftAlone(): void {
		$properties = [
			'filled' => [self::KEY => ['provider' => 'kvk', 'config' => ['field' => 'naam']]],
			'none' => [self::KEY => ['provider' => 'kvk']],
			'plain' => ['type' => 'string', 'enum' => []],
			'scalar' => 'not a property',
		];

		$this->assertSame(expected: $properties, actual: (new PropertySourceConfigShape())->forOutput(properties: $properties));
	}//end testEverythingElseIsLeftAlone()

	/**
	 * The schema's serialised properties carry the object, and the declaration still reads them back.
	 *
	 * @return void
	 */
	public function testTheSerialisedSchemaRoundTripsThroughTheDeclaration(): void {
		$schema = new Schema();
		$schema->setProperties(['kvkNumber' => ['type' => 'string', self::KEY => ['provider' => 'kvk', 'mode' => 'live', 'config' => []]]]);

		$serialised = $schema->jsonSerialize()['properties'];

		$this->assertSame(expected: '{}', actual: json_encode(value: $serialised['kvkNumber'][self::KEY]['config']));

		$declaration = PropertySourceDeclaration::fromProperty(property: $serialised['kvkNumber'], path: 'kvkNumber');
		$this->assertNotNull(actual: $declaration);
		$this->assertSame(expected: [], actual: $declaration->config);
		$this->assertSame(expected: 'kvk', actual: $declaration->provider);
	}//end testTheSerialisedSchemaRoundTripsThroughTheDeclaration()
}//end class
