<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use GraphQL\Type\Definition\CustomScalarType;
use GraphQL\Type\Definition\ListOfType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLNames;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\TypeMapperHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\TestCase;

/**
 * Characterises TypeMapperHandler's filter input naming and placeholder, the
 * shared sort, self-filter and page-info types, the declared aggregation
 * argument and the input mapping of plain arrays and objects.
 *
 * @spec openspec/specs/graphql-api/spec.md
 */
final class TypeMapperHandlerSharedTypesTest extends TestCase {

	/**
	 * The custom scalars, keyed by name.
	 *
	 * @return array<string, CustomScalarType>
	 */
	private static function scalars(): array {
		$scalars = [];
		foreach (['DateTime', 'UUID', 'Email', 'URI', 'JSON'] as $name) {
			$scalars[$name] = new CustomScalarType(['name' => $name, 'serialize' => static fn ($v) => $v]);
		}

		return $scalars;
	}//end scalars()

	/**
	 * A handler whose names are the slugs themselves.
	 *
	 * @param array<string, CustomScalarType> $scalars The scalars.
	 *
	 * @return TypeMapperHandler
	 */
	private function handler(array $scalars): TypeMapperHandler {
		$names = $this->createMock(GraphQLNames::class);
		$names->method('toFieldName')->willReturnArgument(0);
		$names->method('toTypeName')->willReturnArgument(0);
		$rbac = \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class));
		$rbac->method('propertyAuthorizations')->willReturn([]);
		return new TypeMapperHandler($scalars, static fn () => null, $names, $rbac);
	}//end handler()

	/**
	 * A schema.
	 *
	 * @param int                  $id         The id.
	 * @param string|null          $slug       The slug.
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, ?string $slug, array $properties): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	/**
	 * A schema without a slug is named after its id, and one without filterable
	 * properties gets the `_empty` placeholder field.
	 *
	 * @return void
	 */
	public function testASlugLessSchemaWithoutFieldsGetsAnIdNameAndAPlaceholder(): void {
		$handler = $this->handler(self::scalars());
		$type    = $handler->getFilterInputType(self::schema(7, '', []));

		$this->assertSame('Schema7Filter', $type->name);
		$this->assertSame(['_empty'], array_keys($type->getFields()));
		$this->assertSame(Type::boolean(), $type->getField('_empty')->getType());
		$this->assertSame($type, $handler->getFilterInputType(self::schema(7, null, [])));
	}//end testASlugLessSchemaWithoutFieldsGetsAnIdNameAndAPlaceholder()

	/**
	 * A schema with a slug is named after it.
	 *
	 * @return void
	 */
	public function testASluggedSchemaIsNamedAfterItsSlug(): void {
		$type = $this->handler(self::scalars())->getFilterInputType(self::schema(3, 'zaak', ['title' => ['type' => 'string']]));

		$this->assertSame('zaakFilter', $type->name);
		$this->assertArrayNotHasKey('_empty', $type->getFields());
	}//end testASluggedSchemaIsNamedAfterItsSlug()

	/**
	 * The sort and self-filter types are shared, with their fixed fields.
	 *
	 * @return void
	 */
	public function testTheSortAndSelfFilterTypesAreSharedWithTheirFields(): void {
		$scalars = self::scalars();
		$handler = $this->handler($scalars);
		$first   = $handler->getListArgs(self::schema(1, 'a', []));
		$second  = $handler->getListArgs(self::schema(2, 'b', []));

		$sort = $first['sort']['type'];
		$this->assertSame($sort, $second['sort']['type']);
		$this->assertSame('SortInput', $sort->name);
		$this->assertSame(['field', 'order'], array_keys($sort->getFields()));
		$this->assertSame('ASC', $sort->getField('order')->defaultValue);
		$this->assertSame('ASC or DESC', $sort->getField('order')->description);

		$self = $first['selfFilter']['type'];
		$this->assertSame($self, $second['selfFilter']['type']);
		$this->assertSame('SelfFilter', $self->name);
		$this->assertSame(['owner', 'organisation', 'register', 'schema', 'uuid'], array_keys($self->getFields()));
		$this->assertSame($scalars['UUID'], $self->getField('uuid')->getType());
		$this->assertSame(Type::int(), $self->getField('register')->getType());
	}//end testTheSortAndSelfFilterTypesAreSharedWithTheirFields()

	/**
	 * The declared aggregation argument is a string, described by name.
	 *
	 * @return void
	 */
	public function testTheDeclaredAggregationArgumentIsANamedString(): void {
		$arg = $this->handler(self::scalars())->getListArgs(self::schema(1, 'a', []))['aggregation'];

		$this->assertSame(Type::string(), $arg['type']);
		$this->assertSame(
			'Name of a declared aggregation on this schema (x-openregister-aggregations); emits an `aggregation` field on the connection.',
			$arg['description']
		);
	}//end testTheDeclaredAggregationArgumentIsANamedString()

	/**
	 * Every connection shares one PageInfo type and carries the page and aggregation fields.
	 *
	 * @return void
	 */
	public function testConnectionsShareOnePageInfoAndCarryTheirFieldsInOrder(): void {
		$handler = $this->handler(self::scalars());
		$node    = new ObjectType(['name' => 'Zaak', 'fields' => ['id' => Type::id()]]);
		$other   = new ObjectType(['name' => 'Besluit', 'fields' => ['id' => Type::id()]]);
		$first   = $handler->getConnectionType(self::schema(1, 'a', []), $node);
		$second  = $handler->getConnectionType(self::schema(2, 'b', []), $other);

		$this->assertSame('ZaakConnection', $first->name);
		$this->assertSame($first, $handler->getConnectionType(self::schema(1, 'a', []), $other));
		$this->assertSame(
			['edges', 'pageInfo', 'totalCount', 'facets', 'facetable', 'groups', 'aggregation'],
			array_keys($first->getFields())
		);
		$this->assertSame(
			Type::getNullableType($first->getField('pageInfo')->getType()),
			Type::getNullableType($second->getField('pageInfo')->getType())
		);
	}//end testConnectionsShareOnePageInfoAndCarryTheirFieldsInOrder()

	/**
	 * Input mapping: a plain array and a plain object both accept JSON.
	 *
	 * @return void
	 */
	public function testPlainArraysAndObjectsAcceptJsonAsInput(): void {
		$scalars = self::scalars();
		$handler = $this->handler($scalars);

		$this->assertSame($scalars['JSON'], $handler->mapPropertyToInputType(['type' => 'array', 'items' => ['type' => 'string']]));
		$this->assertSame($scalars['JSON'], $handler->mapPropertyToInputType(['type' => 'object']));
		$this->assertSame(Type::id(), $handler->mapPropertyToInputType(['type' => 'object', '$ref' => 'x']));
	}//end testPlainArraysAndObjectsAcceptJsonAsInput()

	/**
	 * Input mapping: an array of references accepts a list of IDs, and an object
	 * without a reference does not count as one.
	 *
	 * @return void
	 */
	public function testAnArrayOfReferencesAcceptsAListOfIds(): void {
		$scalars = self::scalars();
		$handler = $this->handler($scalars);

		$input = $handler->mapPropertyToInputType(['type' => 'array', 'items' => ['$ref' => 'x']]);
		$this->assertInstanceOf(ListOfType::class, $input);
		$this->assertSame(Type::id(), $input->getWrappedType());
		$this->assertSame($scalars['JSON'], $handler->mapPropertyToInputType(['type' => 'object', 'items' => ['$ref' => 'x']]));
	}//end testAnArrayOfReferencesAcceptsAListOfIds()
}//end class
