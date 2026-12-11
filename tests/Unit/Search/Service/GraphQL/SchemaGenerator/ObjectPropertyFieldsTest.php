<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL\SchemaGenerator;

use GraphQL\Type\Definition\NonNull;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLNames;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\ObjectPropertyFields;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\TypeMapperHandler;
use PHPUnit\Framework\TestCase;

/**
 * The fields of a schema's object type: one per property the caller may see, a count of the
 * ones withheld, and descriptions that carry the admin's group note.
 *
 * @spec openspec/specs/graphql-api/spec.md
 */
final class ObjectPropertyFieldsTest extends TestCase {

	private function fields(array $hidden = [], array $notes = []): ObjectPropertyFields {
		$mapper = $this->createMock(TypeMapperHandler::class);
		$mapper->method('getPropertyAuthDescriptions')->willReturn($notes);
		$mapper->method('mayCarryField')->willReturnCallback(static fn (Schema $schema, string $property): bool => in_array($property, $hidden, true) === false);
		$mapper->method('mapPropertyToGraphQLType')->willReturnCallback(static fn (array $property): Type => ($property['type'] ?? '') === 'integer' ? Type::int() : Type::string());
		$names = $this->createMock(GraphQLNames::class);
		$names->method('toFieldName')->willReturnCallback(static fn (string $slug): string => str_replace('-', '_', $slug));
		return new ObjectPropertyFields($mapper, $names);
	}//end fields()

	private static function schema(?array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	public function testEachVisiblePropertyBecomesANamedTypedField(): void {
		$fields = $this->fields()->forSchema(self::schema([
			'naam' => ['type' => 'string', 'description' => 'De naam'],
			'aantal-stuks' => ['type' => 'integer'],
			'raw' => 'not a definition',
		]));

		$this->assertSame(['naam', 'aantal_stuks'], array_keys($fields));
		$this->assertSame(['type' => Type::string(), 'description' => 'De naam'], $fields['naam']);
		$this->assertSame(['type' => Type::int(), 'description' => null], $fields['aantal_stuks']);
	}//end testEachVisiblePropertyBecomesANamedTypedField()

	public function testAnAdminsGroupNoteFollowsTheDescription(): void {
		$fields = $this->fields([], ['bsn' => 'Requires group: privacy', 'kort' => 'Requires group: x'])->forSchema(self::schema([
			'bsn' => ['type' => 'string', 'description' => 'Burgerservicenummer'],
			'kort' => ['type' => 'string', 'description' => ''],
		]));
		$this->assertSame('Burgerservicenummer. Requires group: privacy', $fields['bsn']['description']);
		$this->assertSame('Requires group: x', $fields['kort']['description']);
	}//end testAnAdminsGroupNoteFollowsTheDescription()

	public function testWithheldPropertiesAreCountedNotShown(): void {
		$fields = $this->fields(['bsn', 'salaris'])->forSchema(self::schema([
			'naam' => ['type' => 'string'],
			'bsn' => ['type' => 'string'],
			'salaris' => ['type' => 'integer'],
		]));

		$this->assertSame(['naam', ObjectPropertyFields::WITHHELD_FIELD], array_keys($fields));
		$withheld = $fields[ObjectPropertyFields::WITHHELD_FIELD];
		$this->assertInstanceOf(NonNull::class, $withheld['type']);
		$this->assertSame(Type::int(), $withheld['type']->getWrappedType());
		$this->assertSame(2, $withheld['resolve']());
	}//end testWithheldPropertiesAreCountedNotShown()

	public function testNothingWithheldAddsNoCountAndNoPropertiesAddNoFields(): void {
		$this->assertArrayNotHasKey(ObjectPropertyFields::WITHHELD_FIELD, $this->fields()->forSchema(self::schema(['naam' => ['type' => 'string']])));
		$this->assertSame([], $this->fields()->forSchema(self::schema(null)));
	}//end testNothingWithheldAddsNoCountAndNoPropertiesAddNoFields()
}//end class
