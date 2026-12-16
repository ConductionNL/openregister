<?php

/**
 * A flow's object write casts text values to the types the schema declares, and leaves the rest alone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ObjectWriteTypes.
 */
class ObjectWriteTypesTest extends TestCase {

	/**
	 * One text value cast by its declared type.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param mixed                $value      The written value.
	 * @param mixed                $expected   The cast value.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testAValueIsCastByItsType(array $definition, mixed $value, mixed $expected): void {
		$cast = ObjectWriteTypes::cast(payload: ['veld' => $value], properties: ['veld' => $definition]);

		$this->assertSame(['veld' => $expected], $cast);
	}//end testAValueIsCastByItsType()

	/**
	 * The values.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: mixed, 2: mixed}>
	 */
	public static function values(): array {
		$integer = ['type' => 'integer'];
		$number  = ['type' => 'number'];
		$boolean = ['type' => 'boolean'];

		return [
			'integer' => [$integer, ' 42 ', 42],
			'negative integer' => [$integer, '-7', -7],
			'integer with leading zeros' => [$integer, '008', 8],
			'integer too large stays text' => [$integer, '99999999999999999999', '99999999999999999999'],
			'integer with decimals stays text' => [$integer, '4.2', '4.2'],
			'integer word stays text' => [$integer, 'veel', 'veel'],
			'number with decimals' => [$number, '4.25', 4.25],
			'number without decimals' => [$number, '12', 12],
			'number with comma stays text' => [$number, '4,25', '4,25'],
			'boolean true any case' => [$boolean, ' TRUE ', true],
			'boolean false' => [$boolean, 'false', false],
			'boolean other word stays text' => [$boolean, 'ja', 'ja'],
			'nullable integer' => [['type' => ['integer', 'null']], '5', 5],
			'union type is left alone' => [['type' => ['integer', 'string']], '5', '5'],
			'string is left alone' => [['type' => 'string'], '5', '5'],
			'no type is left alone' => [[], '5', '5'],
			'non-string value is left alone' => [$integer, 5.5, 5.5],
			'list value is left alone' => [$integer, ['1'], ['1']],
		];
	}//end values()

	/**
	 * A nested object is cast by its own properties; an undeclared key is left alone.
	 *
	 * @return void
	 */
	public function testANestedObjectIsCastByItsProperties(): void {
		$properties = [
			'adres' => ['type' => 'object', 'properties' => ['huisnummer' => ['type' => 'integer']]],
			'los' => ['type' => 'object'],
		];
		$payload = ['adres' => ['huisnummer' => '12', 'straat' => 'Markt'], 'los' => ['huisnummer' => '12'], 'extra' => '3'];

		$this->assertSame(
			['adres' => ['huisnummer' => 12, 'straat' => 'Markt'], 'los' => ['huisnummer' => '12'], 'extra' => '3'],
			ObjectWriteTypes::cast(payload: $payload, properties: $properties)
		);
	}//end testANestedObjectIsCastByItsProperties()

	/**
	 * A definition whose type is neither a string nor a list leaves the value as written.
	 *
	 * @return void
	 */
	public function testANonStringTypeLeavesTheValueUncast(): void {
		$this->assertSame(
			['nummer' => '12', 'vlag' => 'true'],
			ObjectWriteTypes::cast(payload: ['nummer' => '12', 'vlag' => 'true'], properties: ['nummer' => ['type' => 7], 'vlag' => ['type' => true]])
		);
	}//end testANonStringTypeLeavesTheValueUncast()
}//end class
