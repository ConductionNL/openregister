<?php

/**
 * Reading a relation declaration and a reference off a schema property, called directly.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Service\Relation\RelationAnnotationValidator;
use OCA\OpenRegister\Service\Relation\RelationPropertyShape;
use PHPUnit\Framework\TestCase;

/**
 * A property declares its relation on itself or on its items, as an array or a decoded JSON object.
 */
class RelationPropertyShapeDirectTest extends TestCase {

	/**
	 * The declaration on the property itself wins over one on its items.
	 *
	 * @return void
	 */
	public function testDeclarationOnThePropertyWinsOverItsItems(): void {
		$key = RelationAnnotationValidator::PROPERTY_ANNOTATION;

		$this->assertSame(
			['type' => 'betreft'],
			RelationPropertyShape::declarationOf(property: [$key => ['type' => 'betreft'], 'items' => [$key => ['type' => 'partij']]])
		);
	}//end testDeclarationOnThePropertyWinsOverItsItems()

	/**
	 * An array property declares its relation on its items; decoded JSON objects read the same as arrays.
	 *
	 * @return void
	 */
	public function testDeclarationOnItemsAndOnDecodedObjects(): void {
		$key = RelationAnnotationValidator::PROPERTY_ANNOTATION;
		$json = json_decode(json_encode(['type' => 'array', 'items' => [$key => ['type' => 'partij']]]));

		$this->assertSame(['type' => 'partij'], RelationPropertyShape::declarationOf(property: ['items' => [$key => ['type' => 'partij']]]));
		$this->assertSame(['type' => 'partij'], RelationPropertyShape::declarationOf(property: $json));
	}//end testDeclarationOnItemsAndOnDecodedObjects()

	/**
	 * No declaration, a scalar property or items that are no object: null.
	 *
	 * @return void
	 */
	public function testNoDeclarationIsNull(): void {
		$this->assertNull(RelationPropertyShape::declarationOf(property: ['type' => 'string']));
		$this->assertNull(RelationPropertyShape::declarationOf(property: ['type' => 'array', 'items' => 'string']));
		$this->assertNull(RelationPropertyShape::declarationOf(property: 'string'));
		$this->assertNull(RelationPropertyShape::declarationOf(property: null));
	}//end testNoDeclarationIsNull()

	/**
	 * A $ref or an inversedBy on the property or on its items makes it a reference, in arrays and objects alike.
	 *
	 * @return void
	 */
	public function testReferenceOnThePropertyOrItsItems(): void {
		$this->assertTrue(RelationPropertyShape::isReferenceProperty(property: ['$ref' => '#/components/schemas/zaak']));
		$this->assertTrue(RelationPropertyShape::isReferenceProperty(property: ['inversedBy' => 'zaak']));
		$this->assertTrue(RelationPropertyShape::isReferenceProperty(property: ['type' => 'array', 'items' => ['$ref' => 'zaak']]));
		$this->assertTrue(RelationPropertyShape::isReferenceProperty(property: json_decode('{"type":"array","items":{"inversedBy":"zaak"}}')));
	}//end testReferenceOnThePropertyOrItsItems()

	/**
	 * Without a $ref or inversedBy anywhere, or for a property that is no object, it is no reference.
	 *
	 * @return void
	 */
	public function testNoReference(): void {
		$this->assertFalse(RelationPropertyShape::isReferenceProperty(property: ['type' => 'string', 'format' => 'uuid']));
		$this->assertFalse(RelationPropertyShape::isReferenceProperty(property: ['type' => 'array', 'items' => 'string']));
		$this->assertFalse(RelationPropertyShape::isReferenceProperty(property: ['type' => 'array']));
		$this->assertFalse(RelationPropertyShape::isReferenceProperty(property: 'zaak'));
	}//end testNoReference()
}//end class
