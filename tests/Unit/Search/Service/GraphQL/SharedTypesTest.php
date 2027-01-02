<?php

/**
 * Unit tests for the GraphQL types every schema shares.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use GraphQL\Type\Definition\CustomScalarType;
use GraphQL\Type\Definition\ObjectType;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\AggregationTypes;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SharedTypes;
use PHPUnit\Framework\TestCase;

/**
 * Each shared type is built once and is shaped as the list fields expect.
 */
final class SharedTypesTest extends TestCase {

	/**
	 * Custom scalars named after themselves plus a suffix.
	 *
	 * @param string $suffix Appended to each scalar name.
	 *
	 * @return array<string, CustomScalarType>
	 */
	private static function scalars(string $suffix = ''): array {
		$scalars = [];
		foreach (['DateTime', 'UUID', 'Email', 'URI', 'JSON'] as $name) {
			$scalars[$name] = new CustomScalarType(['name' => $name . $suffix, 'serialize' => static fn ($v) => $v]);
		}

		return $scalars;
	}//end scalars()

	/**
	 * Shared types over the given scalars.
	 *
	 * @param array<string, CustomScalarType> $scalars The scalars.
	 *
	 * @return SharedTypes
	 */
	private function shared(array $scalars): SharedTypes {
		$aggregation = new AggregationTypes();
		$aggregation->setScalars(scalars: $scalars);

		return new SharedTypes($scalars, $aggregation);
	}//end shared()

	/**
	 * A schema with an id.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema
	 */
	private static function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}//end schema()

	/**
	 * A connection is built once per schema and carries page, edge and aggregation fields.
	 *
	 * @return void
	 */
	public function testAConnectionIsBuiltOncePerSchemaWithItsFields(): void {
		$shared = $this->shared(self::scalars());
		$object = new ObjectType(['name' => 'Case', 'fields' => ['id' => \GraphQL\Type\Definition\Type::string()]]);

		$connection = $shared->connectionType(self::schema(1), $object);

		$this->assertSame($connection, $shared->connectionType(self::schema(1), $object));
		$this->assertNotSame($connection, $shared->connectionType(self::schema(2), $object));
		$this->assertSame('CaseConnection', $connection->name);
		$this->assertSame(
			['edges', 'pageInfo', 'totalCount', 'facets', 'facetable', 'groups', 'aggregation'],
			array_keys($connection->getFields())
		);
		$edge = \GraphQL\Type\Definition\Type::getNamedType($connection->getField('edges')->getType());
		$this->assertSame('CaseEdge', $edge->name);
		$this->assertSame(['cursor', 'node', '_relevance'], array_keys($edge->getFields()));
		$this->assertSame('PageInfo', \GraphQL\Type\Definition\Type::getNamedType($connection->getField('pageInfo')->getType())->name);
	}//end testAConnectionIsBuiltOncePerSchemaWithItsFields()

	/**
	 * The sort and self-filter inputs are shared instances with the documented fields.
	 *
	 * @return void
	 */
	public function testSortAndSelfFilterAreSharedInstances(): void {
		$scalars = self::scalars();
		$shared  = $this->shared($scalars);

		$this->assertSame($shared->sortInputType(), $shared->sortInputType());
		$this->assertSame(['field', 'order'], array_keys($shared->sortInputType()->getFields()));
		$this->assertSame('ASC', $shared->sortInputType()->getField('order')->defaultValue);
		$this->assertSame($shared->selfFilterType(), $shared->selfFilterType());
		$this->assertSame(['owner', 'organisation', 'register', 'schema', 'uuid'], array_keys($shared->selfFilterType()->getFields()));
		$this->assertSame($scalars['UUID'], $shared->selfFilterType()->getField('uuid')->getType());
	}//end testSortAndSelfFilterAreSharedInstances()

	/**
	 * The audit trail type is built once over the scalars it was given.
	 *
	 * @return void
	 */
	public function testTheAuditTrailTypeUsesTheGivenScalars(): void {
		$scalars = self::scalars();
		$shared  = $this->shared($scalars);

		$type = $shared->auditTrailType();

		$this->assertSame($type, $shared->auditTrailType());
		$this->assertSame('AuditTrailEntry', $type->name);
		$this->assertSame($scalars['JSON'], $type->getField('changed')->getType());
		$this->assertSame($scalars['DateTime'], $type->getField('created')->getType());
	}//end testTheAuditTrailTypeUsesTheGivenScalars()

	/**
	 * Types built after setScalars use the new scalars.
	 *
	 * @return void
	 */
	public function testSetScalarsReachesTypesBuiltAfterwards(): void {
		$shared = $this->shared(self::scalars());
		$later  = self::scalars('Later');

		$shared->setScalars($later);

		$this->assertSame($later['JSON'], $shared->auditTrailType()->getField('changed')->getType());
		$this->assertSame($later['UUID'], $shared->selfFilterType()->getField('uuid')->getType());
	}//end testSetScalarsReachesTypesBuiltAfterwards()
}//end class
