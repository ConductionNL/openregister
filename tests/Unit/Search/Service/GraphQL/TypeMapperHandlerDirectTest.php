<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use GraphQL\Type\Definition\CustomScalarType;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLNames;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\TypeMapperHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\TestCase;

/**
 * TypeMapperHandler's public methods no test called: setScalars, getUpdateInputType,
 * getAuditTrailType, getListArgs and getPropertyAuthDescriptions.
 *
 * @spec openspec/specs/graphql-api/spec.md
 */
final class TypeMapperHandlerDirectTest extends TestCase {

	private static function scalars(string $suffix = ''): array {
		$scalars = [];
		foreach (['DateTime', 'UUID', 'Email', 'URI', 'JSON'] as $name) {
			$scalars[$name] = new CustomScalarType(['name' => $name . $suffix, 'serialize' => static fn ($v) => $v]);
		}

		return $scalars;
	}//end scalars()

	private function handler(bool $admin = false, array $scalars = []): TypeMapperHandler {
		$names = $this->createMock(GraphQLNames::class);
		$names->method('toFieldName')->willReturnArgument(0);
		$names->method('toTypeName')->willReturnArgument(0);
		$rbac = \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class));
		$rbac->method('isAdmin')->willReturn($admin);
		$rbac->method('propertyAuthorizations')->willReturnCallback(
			static fn (Schema $schema): array => (new PropertyAuthorization())->all(properties: $schema->getProperties())
		);
		return new TypeMapperHandler($scalars ?: self::scalars(), static fn () => null, $names, $rbac);
	}//end handler()

	private static function schema(int $id, ?string $slug, array $properties = ['title' => ['type' => 'string']]): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	public function testTheAuditTrailTypeIsBuiltOnceOverTheSharedScalars(): void {
		$scalars = self::scalars();
		$handler = $this->handler(false, $scalars);
		$type = $handler->getAuditTrailType();

		$this->assertSame($type, $handler->getAuditTrailType());
		$this->assertSame('AuditTrailEntry', $type->name);
		$this->assertSame(
			['action', 'user', 'userName', 'changed', 'created', 'ipAddress', 'processingActivityId', 'confidentiality', 'retentionPeriod'],
			array_keys($type->getFields())
		);
		$this->assertSame($scalars['JSON'], $type->getField('changed')->getType());
		$this->assertSame($scalars['DateTime'], $type->getField('created')->getType());
	}//end testTheAuditTrailTypeIsBuiltOnceOverTheSharedScalars()

	public function testNewScalarsReachTheAuditTrailAndTheAggregationTypes(): void {
		$handler = $this->handler();
		$later = self::scalars('Later');
		$handler->setScalars($later);

		$this->assertSame($later['JSON'], $handler->getAuditTrailType()->getField('changed')->getType());
		$groupBy = $handler->getListArgs(self::schema(1, 'case'))['groupBy']['type'];
		$metricInput = $groupBy->getField('metrics')->getType()->getWrappedType()->getWrappedType();
		$this->assertSame($later['JSON'], $metricInput->getField('condition')->getType());
	}//end testNewScalarsReachTheAuditTrailAndTheAggregationTypes()

	public function testTheUpdateInputIsNamedForTheSchemaAndBuiltOncePerSchema(): void {
		$handler = $this->handler();
		$case = self::schema(1, 'case');
		$input = $handler->getUpdateInputType($case);

		$this->assertSame('UpdatecaseInput', $input->name);
		$this->assertSame($input, $handler->getUpdateInputType(self::schema(1, 'renamed')), 'cached by schema id');
		$this->assertSame('UpdateSchema2Input', $handler->getUpdateInputType(self::schema(2, null))->name);
		$this->assertArrayHasKey('title', $input->getFields());
		$this->assertNotSame($input, $handler->getCreateInputType($case));
		$this->assertSame($handler->getCreateInputType($case), $handler->getCreateInputType($case));
	}//end testTheUpdateInputIsNamedForTheSchemaAndBuiltOncePerSchema()

	public function testListArgsAreFilterSortSearchFacetsAndPaging(): void {
		$handler = $this->handler();
		$schema = self::schema(1, 'case');
		$args = $handler->getListArgs($schema);

		$this->assertSame(
			['filter', 'sort', 'selfFilter', 'search', 'fuzzy', 'facets', 'first', 'offset', 'after', 'groupBy', 'aggregation'],
			array_keys($args)
		);
		$this->assertSame($handler->getFilterInputType($schema), $args['filter']['type']);
		$this->assertFalse($args['fuzzy']['defaultValue']);
		$this->assertSame(20, $args['first']['defaultValue']);
		$this->assertSame(Type::string(), $args['search']['type']);
	}//end testListArgsAreFilterSortSearchFacetsAndPaging()

	public function testOnlyAnAdminSeesWhichGroupsAPropertyRequires(): void {
		$schema = self::schema(1, 'case', [
			'bsn' => ['type' => 'string', 'authorization' => ['read' => ['privacy', ['group' => 'audit']], 'update' => ['privacy', 'board', ['no-group' => 'x'], 5]]],
			'title' => ['type' => 'string'],
		]);

		$this->assertSame([], $this->handler(false)->getPropertyAuthDescriptions($schema));
		$this->assertSame(['bsn' => 'Requires group: privacy, audit, board'], $this->handler(true)->getPropertyAuthDescriptions($schema));
	}//end testOnlyAnAdminSeesWhichGroupsAPropertyRequires()

	public function testAPropertyWhoseRulesNameNoGroupIsNotDescribed(): void {
		$schema = self::schema(1, 'case', [
			'note' => ['type' => 'string', 'authorization' => ['create' => ['editors'], 'read' => [['match' => ['owner' => '$userId']]]]],
		]);
		$this->assertSame([], $this->handler(true)->getPropertyAuthDescriptions($schema));
	}//end testAPropertyWhoseRulesNameNoGroupIsNotDescribed()

	public function testTheDescriptionsReadTheBlocksCoreHandsOver(): void {
		$names = $this->createMock(GraphQLNames::class);
		$rbac = \OCA\OpenRegister\Tests\Support\PropertyRbacMocks::answeringVisibility($this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class));
		$rbac->method('isAdmin')->willReturn(true);
		$schema = self::schema(1, 'case', ['bsn' => ['type' => 'string']]);
		$rbac->expects($this->once())->method('propertyAuthorizations')->with($schema)->willReturn(['bsn' => ['read' => ['privacy']]]);
		$handler = new TypeMapperHandler(self::scalars(), static fn () => null, $names, $rbac);

		$this->assertSame(['bsn' => 'Requires group: privacy'], $handler->getPropertyAuthDescriptions($schema));
	}//end testTheDescriptionsReadTheBlocksCoreHandsOver()
}//end class
