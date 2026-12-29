<?php

/**
 * Unit tests for JsonLdRelationProperties.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdRelationProperties;
use PHPUnit\Framework\TestCase;

/**
 * Which schema properties hold relations: a `$ref` or an `objectConfiguration`,
 * on the property itself or on its array items.
 *
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */
class JsonLdRelationPropertiesTest extends TestCase {

	/**
	 * A property with a reference, or array items with one, is a relation.
	 *
	 * @return void
	 */
	public function testReferencesOnThePropertyOrItsItemsAreRelations(): void {
		self::assertTrue(JsonLdRelationProperties::isRelation(['type' => 'string', '$ref' => 'adres']));
		self::assertTrue(JsonLdRelationProperties::isRelation(['type' => 'object', 'objectConfiguration' => ['handling' => 'related-object']]));
		self::assertTrue(JsonLdRelationProperties::isRelation(['type' => 'array', 'items' => ['$ref' => 'adres']]));
		self::assertTrue(JsonLdRelationProperties::isRelation(['type' => 'array', 'items' => ['objectConfiguration' => []]]));
	}//end testReferencesOnThePropertyOrItsItemsAreRelations()

	/**
	 * Plain values, arrays of plain values and malformed items are not.
	 *
	 * @return void
	 */
	public function testPlainPropertiesAreNotRelations(): void {
		self::assertFalse(JsonLdRelationProperties::isRelation(['type' => 'string', 'format' => 'uuid']));
		self::assertFalse(JsonLdRelationProperties::isRelation(['type' => 'array', 'items' => ['type' => 'string']]));
		self::assertFalse(JsonLdRelationProperties::isRelation(['type' => 'array', 'items' => 'adres']));
		self::assertFalse(JsonLdRelationProperties::isRelation([]));
	}//end testPlainPropertiesAreNotRelations()

	/**
	 * A definition that is not an array reads as an empty one.
	 *
	 * @return void
	 */
	public function testDefinitionOfANonArrayIsEmpty(): void {
		self::assertSame([], JsonLdRelationProperties::definition('adres'));
		self::assertSame([], JsonLdRelationProperties::definition(null));
		self::assertSame(['$ref' => 'adres'], JsonLdRelationProperties::definition(['$ref' => 'adres']));
	}//end testDefinitionOfANonArrayIsEmpty()

	/**
	 * The schema's relation properties, in schema order, skipping names that
	 * are not non-empty strings and definitions that are not arrays.
	 *
	 * @return void
	 */
	public function testOfListsTheSchemasRelationProperties(): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'naam' => ['type' => 'string'],
				'adres' => ['type' => 'string', '$ref' => 'adres'],
				'kinderen' => ['type' => 'array', 'items' => ['$ref' => 'persoon']],
				'notitie' => 'free text',
				'werkgever' => ['type' => 'object', 'objectConfiguration' => ['handling' => 'related-object']],
			]
		);

		self::assertSame(['adres', 'kinderen', 'werkgever'], JsonLdRelationProperties::of($schema));
		self::assertSame([], JsonLdRelationProperties::of(new Schema()));
	}//end testOfListsTheSchemasRelationProperties()
}//end class
