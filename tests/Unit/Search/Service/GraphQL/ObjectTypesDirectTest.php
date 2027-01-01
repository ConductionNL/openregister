<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\ObjectTypes;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaCaller;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * ObjectTypes' public methods, called directly: the object type of a schema (built once, named
 * and described from the schema), its root-field names, and the shared type mapper and JSON scalar.
 *
 * @spec openspec/specs/graphql-api/spec.md
 */
final class ObjectTypesDirectTest extends TestCase {

	private static function schema(int $id, ?string $slug, ?string $description = null, ?string $summary = null): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setDescription($description);
		$schema->setSummary($summary);
		$schema->setProperties([]);
		return $schema;
	}//end schema()

	private function types(array $schemas = []): ObjectTypes {
		return new ObjectTypes($schemas, new SchemaCaller($this->createMock(IUserSession::class), $this->createMock(PropertyRbacHandlerInterface::class)));
	}//end types()

	public function testASchemasObjectTypeIsBuiltOncePerSchemaId(): void {
		$types = $this->types();
		$type = $types->forSchema(self::schema(7, 'zaak-types'));
		$this->assertSame($type, $types->forSchema(self::schema(7, 'renamed')));
		$this->assertNotSame($type, $types->forSchema(self::schema(8, 'besluiten')));
		$this->assertSame('ZaakTypes', $type->name);
	}//end testASchemasObjectTypeIsBuiltOncePerSchemaId()

	public function testASchemaWithoutSlugIsNamedByItsId(): void {
		$this->assertSame('Schema9', $this->types()->forSchema(self::schema(9, null))->name);
		$this->assertSame('Schema10', $this->types()->forSchema(self::schema(10, ''))->name);
	}//end testASchemaWithoutSlugIsNamedByItsId()

	public function testTheDescriptionIsTheSchemasDescriptionElseItsSummary(): void {
		$types = $this->types();
		$this->assertSame('Een zaak', $types->forSchema(self::schema(1, 'a', 'Een zaak', 'Kort'))->description);
		$this->assertSame('Kort', $types->forSchema(self::schema(2, 'b', '', 'Kort'))->description);
		$this->assertSame('Kort', $types->forSchema(self::schema(3, 'c', null, 'Kort'))->description);
	}//end testTheDescriptionIsTheSchemasDescriptionElseItsSummary()

	public function testTheFieldsCarryTheUsedByLink(): void {
		$fields = $this->types()->forSchema(self::schema(1, 'zaken'))->getFields();
		$this->assertArrayHasKey('_usedBy', $fields);
	}//end testTheFieldsCarryTheUsedByLink()

	public function testAnEntryNamesTheSingularAndPluralRootFields(): void {
		$types = $this->types();
		$schema = self::schema(4, 'zaak-items');
		$entry = $types->entryFor($schema);

		$this->assertSame($schema, $entry->schema);
		$this->assertSame('zaakItem', $entry->singular);
		$this->assertSame('zaakItems', $entry->plural);
		$this->assertSame($types->forSchema($schema), $entry->objectType);
	}//end testAnEntryNamesTheSingularAndPluralRootFields()

	public function testAnEntryWithoutSlugIsNamedByTheSchemaId(): void {
		$entry = $this->types()->entryFor(self::schema(5, null));
		$this->assertSame('schema5', $entry->plural);
		$this->assertSame('schema5', $entry->singular);
	}//end testAnEntryWithoutSlugIsNamedByTheSchemaId()

	public function testTheTypeMapperAndJsonScalarAreShared(): void {
		$types = $this->types();
		$this->assertSame($types->typeMapper(), $types->typeMapper());
		$this->assertSame('JSON', $types->jsonScalar()->name);
		$this->assertSame($types->jsonScalar(), $types->jsonScalar());
		$this->assertSame($types->jsonScalar(), $types->typeMapper()->getAuditTrailType()->getField('changed')->getType());
	}//end testTheTypeMapperAndJsonScalarAreShared()

	public function testAReferenceResolvesBySlugOrIdAndAnUnknownOneIsJson(): void {
		$types = $this->types([self::schema(7, 'zaak'), self::schema(8, 'besluit')]);
		$mapper = $types->typeMapper();

		$this->assertSame('Zaak', $mapper->mapPropertyToGraphQLType(['type' => 'object', '$ref' => 'zaak'])->name);
		$this->assertSame('Besluit', $mapper->mapPropertyToGraphQLType(['type' => 'object', '$ref' => '8'])->name);
		$this->assertSame('JSON', $mapper->mapPropertyToGraphQLType(['type' => 'object', '$ref' => 'onbekend'])->name);
		$this->assertSame('JSON', $mapper->mapPropertyToGraphQLType(['type' => 'object', '$ref' => '99'])->name);
	}//end testAReferenceResolvesBySlugOrIdAndAnUnknownOneIsJson()
}//end class
