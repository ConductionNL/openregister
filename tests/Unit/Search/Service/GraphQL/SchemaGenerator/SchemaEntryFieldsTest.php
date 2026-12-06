<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL\SchemaGenerator;

use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\NonNull;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntry;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntryFields;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\TypeMapperHandler;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolver;
use PHPUnit\Framework\TestCase;

/**
 * The query and mutation root fields one schema contributes, and the resolver each calls.
 *
 * @spec openspec/specs/graphql-api/spec.md
 */
class SchemaEntryFieldsTest extends TestCase {

	private ObjectType $objectType;
	private ObjectType $connection;
	private InputObjectType $createInput;
	private InputObjectType $updateInput;

	protected function setUp(): void {
		$this->objectType = new ObjectType(['name' => 'Case', 'fields' => ['id' => Type::id()]]);
		$this->connection = new ObjectType(['name' => 'CaseConnection', 'fields' => ['total' => Type::int()]]);
		$this->createInput = new InputObjectType(['name' => 'CreateCaseInput', 'fields' => ['title' => Type::string()]]);
		$this->updateInput = new InputObjectType(['name' => 'UpdateCaseInput', 'fields' => ['title' => Type::string()]]);
	}//end setUp()

	private function schema(?string $title): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setTitle($title);
		return $schema;
	}//end schema()

	private function fields(?GraphQLResolver $resolver, Schema $schema): SchemaEntryFields {
		$mapper = $this->createMock(TypeMapperHandler::class);
		$mapper->method('getConnectionType')->with($schema, $this->objectType)->willReturn($this->connection);
		$mapper->method('getListArgs')->with($schema)->willReturn(['limit' => ['type' => Type::int()]]);
		$mapper->method('getCreateInputType')->with($schema)->willReturn($this->createInput);
		$mapper->method('getUpdateInputType')->with($schema)->willReturn($this->updateInput);
		$fields = new SchemaEntryFields($mapper, $resolver);
		$fields->add(new SchemaEntry($schema, 'case', 'cases', $this->objectType));
		return $fields;
	}//end fields()

	public function testNothingAddedIsNoFields(): void {
		$fields = new SchemaEntryFields($this->createMock(TypeMapperHandler::class), null);
		$this->assertSame([], $fields->queryFields());
		$this->assertSame([], $fields->mutationFields());
	}//end testNothingAddedIsNoFields()

	public function testASchemaAddsASingleAndAListQuery(): void {
		$query = $this->fields(null, $this->schema('Zaak'))->queryFields();
		$this->assertSame(['case', 'cases'], array_keys($query));

		$this->assertSame($this->objectType, $query['case']['type']);
		$this->assertInstanceOf(NonNull::class, $query['case']['args']['id']);
		$this->assertSame(Type::id(), $query['case']['args']['id']->getWrappedType());
		$this->assertSame('Fetch a single Zaak', $query['case']['description']);

		$this->assertSame($this->connection, $query['cases']['type']);
		$this->assertSame(['limit' => ['type' => Type::int()]], $query['cases']['args']);
		$this->assertSame('List Zaak with pagination and filtering', $query['cases']['description']);
	}//end testASchemaAddsASingleAndAListQuery()

	public function testASchemaAddsCreateUpdateAndDeleteMutations(): void {
		$mutations = $this->fields(null, $this->schema('Zaak'))->mutationFields();
		$this->assertSame(['createCase', 'updateCase', 'deleteCase'], array_keys($mutations));

		$this->assertSame($this->createInput, $mutations['createCase']['args']['input']->getWrappedType());
		$this->assertSame('Create a new Zaak', $mutations['createCase']['description']);
		$this->assertSame(['id', 'input'], array_keys($mutations['updateCase']['args']));
		$this->assertSame($this->updateInput, $mutations['updateCase']['args']['input']->getWrappedType());
		$this->assertSame('Update an existing Zaak', $mutations['updateCase']['description']);
		$this->assertSame(Type::boolean(), $mutations['deleteCase']['type']);
		$this->assertSame('Delete a Zaak', $mutations['deleteCase']['description']);
	}//end testASchemaAddsCreateUpdateAndDeleteMutations()

	public function testWithoutATitleTheNamesStandIn(): void {
		$fields = $this->fields(null, $this->schema(null));
		$this->assertSame('Fetch a single case', $fields->queryFields()['case']['description']);
		$this->assertSame('List cases with pagination and filtering', $fields->queryFields()['cases']['description']);
		$this->assertSame('Delete a case', $fields->mutationFields()['deleteCase']['description']);
	}//end testWithoutATitleTheNamesStandIn()

	public function testEachFieldResolvesThroughTheResolverForItsSchema(): void {
		$schema = $this->schema('Zaak');
		$resolver = $this->createMock(GraphQLResolver::class);
		$resolver->expects($this->once())->method('resolveSingle')->with($schema, ['id' => 'a'])->willReturn(['id' => 'a']);
		$resolver->expects($this->exactly(2))->method('resolveList')->willReturnCallback(static function (Schema $s, array $args, ?array $context) use ($schema): array {
			return ['same' => $s === $schema, 'args' => $args, 'context' => $context];
		});
		$resolver->expects($this->once())->method('resolveCreate')->with($schema, ['input' => ['t' => 1]])->willReturn(['id' => 'n']);
		$resolver->expects($this->once())->method('resolveUpdate')->with($schema, ['id' => 'a', 'input' => []])->willReturn(['id' => 'a']);
		$resolver->expects($this->once())->method('resolveDelete')->with($schema, ['id' => 'a'])->willReturn(true);
		$fields = $this->fields($resolver, $schema);
		$query = $fields->queryFields();
		$mutations = $fields->mutationFields();

		$this->assertSame(['id' => 'a'], $query['case']['resolve'](null, ['id' => 'a']));
		$this->assertSame(['same' => true, 'args' => ['limit' => 5], 'context' => ['depth' => 1]], $query['cases']['resolve'](null, ['limit' => 5], ['depth' => 1]));
		$this->assertSame([], $query['cases']['resolve'](null, [], 'not an array context')['context'], 'a context that is no array becomes empty');
		$this->assertSame(['id' => 'n'], $mutations['createCase']['resolve'](null, ['input' => ['t' => 1]]));
		$this->assertSame(['id' => 'a'], $mutations['updateCase']['resolve'](null, ['id' => 'a', 'input' => []]));
		$this->assertTrue($mutations['deleteCase']['resolve'](null, ['id' => 'a']));
	}//end testEachFieldResolvesThroughTheResolverForItsSchema()

	public function testWithoutAResolverEveryFieldResolvesToNull(): void {
		$fields = $this->fields(null, $this->schema('Zaak'));
		$this->assertNull($fields->queryFields()['case']['resolve'](null, ['id' => 'a']));
		$this->assertNull($fields->queryFields()['cases']['resolve'](null, []));
		$this->assertNull($fields->mutationFields()['deleteCase']['resolve'](null, ['id' => 'a']));
	}//end testWithoutAResolverEveryFieldResolvesToNull()
}//end class
