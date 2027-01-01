<?php

/**
 * Tests of the property shape: a schema property definition read for the RDF mapping.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql;

use OCA\OpenRegister\Service\Sparql\PropertyShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A property shape answers what kind of property a definition declares.
 */
#[CoversClass(PropertyShape::class)]
final class PropertyShapeTest extends TestCase {

	/**
	 * A key of the definition is read, and an absent key is null.
	 *
	 * @return void
	 */
	public function testGetReadsAKeyOfTheDefinition(): void {
		$shape = new PropertyShape(definition: ['type' => 'string', 'format' => 'date']);

		$this->assertSame(expected: 'date', actual: $shape->get(key: 'format'));
		$this->assertNull(actual: $shape->get(key: 'maxLength'));
	}//end testGetReadsAKeyOfTheDefinition()

	/**
	 * The shape of an array's items is the `items` definition, or an empty one when it is missing or not an array.
	 *
	 * @param array<string, mixed> $definition The array property definition.
	 * @param array<string, mixed> $expected   The definition of the items shape.
	 *
	 * @return void
	 */
	#[DataProvider('itemDefinitions')]
	public function testItemsShapeFollowsTheItemsDefinition(array $definition, array $expected): void {
		$items = (new PropertyShape(definition: $definition))->items();

		$this->assertSame(expected: $expected, actual: $items->definition);
	}//end testItemsShapeFollowsTheItemsDefinition()

	/**
	 * Array definitions and the definition their items shape holds.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function itemDefinitions(): array {
		return [
			'items are declared'    => [['type' => 'array', 'items' => ['type' => 'integer']], ['type' => 'integer']],
			'items are missing'     => [['type' => 'array'], []],
			'items are not an array' => [['type' => 'array', 'items' => 'string'], []],
		];
	}//end itemDefinitions()

	/**
	 * A reference or an object configuration makes the property a relation.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param bool                 $expected   Whether it is a relation.
	 *
	 * @return void
	 */
	#[DataProvider('relationDefinitions')]
	public function testARelationIsDeclaredByRefOrObjectConfiguration(array $definition, bool $expected): void {
		$this->assertSame(expected: $expected, actual: (new PropertyShape(definition: $definition))->isRelation());
	}//end testARelationIsDeclaredByRefOrObjectConfiguration()

	/**
	 * Definitions and whether they declare a relation.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function relationDefinitions(): array {
		return [
			'a $ref'                  => [['$ref' => '#/components/schemas/Person'], true],
			'an objectConfiguration'  => [['type' => 'object', 'objectConfiguration' => ['handling' => 'related-object']], true],
			'a plain string property' => [['type' => 'string'], false],
		];
	}//end relationDefinitions()

	/**
	 * Only a literal `true` makes the property translatable.
	 *
	 * @return void
	 */
	public function testOnlyTrueMakesAPropertyTranslatable(): void {
		$this->assertTrue(condition: (new PropertyShape(definition: ['translatable' => true]))->isTranslatable());
		$this->assertFalse(condition: (new PropertyShape(definition: ['translatable' => false]))->isTranslatable());
		$this->assertFalse(condition: (new PropertyShape(definition: ['translatable' => 'true']))->isTranslatable());
		$this->assertFalse(condition: (new PropertyShape(definition: []))->isTranslatable());
	}//end testOnlyTrueMakesAPropertyTranslatable()
}//end class
