<?php

/**
 * The two round-2 RBAC features, asserted from the code that consumes them.
 *
 * Both were fully built, both had green unit suites, and neither did anything
 * on a live instance. Neither failure was in the service that owns the
 * feature: each was one layer up, in the code that hands the service its
 * input, which is why every existing test passed.
 *
 * - `HierarchyDescender::hierarchicalTables()` gated on the REGISTER's
 *   `schemas` list. A register created over the API and written to directly
 *   keeps that list empty while its magic table fills with objects, so the
 *   gate answered "no register holds this schema" and the descent had nothing
 *   to walk.
 * - `PermissionHandler::stripMcpScope()` read the `matrix` control key as an
 *   action rule list and REINDEXED it, so `compileDepartmentMatrix()` was
 *   handed a list with every key gone and compiled nothing at all.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use Doctrine\DBAL\Schema\Schema as DbalSchema;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixCompiler;
use OCA\OpenRegister\Service\Rbac\HierarchyDescender;
use OCA\OpenRegister\Service\Rbac\HierarchyGrantExpander;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The layer above each feature hands it what it needs.
 */
class HierarchyAndMatrixReachTheirCallersTest extends TestCase {

	/**
	 * A hierarchical schema whose objects live in register 34.
	 *
	 * @return Schema
	 */
	private function hierarchicalSchema(): Schema {
		$schema = new Schema();
		$schema->setId(987);
		$schema->setSlug('zaak');
		$schema->setProperties(['parentObject' => ['type' => 'string', '$ref' => 'zaak']]);
		$schema->setConfiguration(
			[
				HierarchyGrantExpander::ANNOTATION => [
					'parent' => 'parentObject',
					'maxDepth' => 5,
					'inheritedVerbs' => ['read'],
				],
			]
		);

		return $schema;
	}//end hierarchicalSchema()

	/**
	 * A descender over one register whose `schemas` list is empty.
	 *
	 * @param array<int, mixed>|null $registerSchemas What the register claims to hold.
	 *
	 * @return HierarchyDescender
	 */
	private function descenderFor(?array $registerSchemas): HierarchyDescender {
		$register = new Register();
		$register->setId(34);
		$register->setSchemas($registerSchemas);

		$dbal = new DbalSchema();
		$table = $dbal->createTable('oc_openregister_table_34_987');
		$table->addColumn('_uuid', 'string', ['length' => 40]);
		$table->addColumn('parent_object', 'string', ['length' => 40, 'notnull' => false]);

		$db = $this->createMock(IDBConnection::class);
		$this->catalogue(db: $db, dbal: $dbal);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findAll')->willReturn([$this->hierarchicalSchema()]);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findAll')->willReturn([$register]);

		return new HierarchyDescender(
			db: $db,
			schemaMapper: $schemas,
			registerMapper: $registers,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end descenderFor()

	/**
	 * The table is what says a register holds a hierarchy, not the bookkeeping.
	 *
	 * @return void
	 */
	public function testARegisterWithAnEmptySchemasListStillDescends(): void {
		$resolved = $this->descenderFor(registerSchemas: [])->hierarchicalTables();

		$this->assertSame(
			[
				[
					'table' => 'openregister_table_34_987',
					'parentColumn' => 'parent_object',
					'maxDepth' => 5,
					'verbs' => ['read'],
					'schemaId' => 987,
				],
			],
			$resolved,
			'a register that never listed its schema descends nothing, so no grant is inherited'
		);
	}//end testARegisterWithAnEmptySchemasListStillDescends()

	/**
	 * A register that DOES list the schema still descends.
	 *
	 * The control: the fix must not have swapped one gate for its opposite.
	 *
	 * @return void
	 */
	public function testARegisterThatListsTheSchemaStillDescends(): void {
		$this->assertCount(
			1,
			$this->descenderFor(registerSchemas: [987])->hierarchicalTables()
		);
	}//end testARegisterThatListsTheSchemaStillDescends()

	/**
	 * A register with no such table descends nothing.
	 *
	 * The second control, and the one that proves the table is being consulted
	 * at all: without it the test above would pass on a descender that
	 * returned every register unconditionally.
	 *
	 * @return void
	 */
	public function testARegisterWithNoSuchTableDescendsNothing(): void {
		$register = new Register();
		$register->setId(99);
		$register->setSchemas([987]);

		$db = $this->createMock(IDBConnection::class);
		$this->catalogue(db: $db, dbal: new DbalSchema());

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findAll')->willReturn([$this->hierarchicalSchema()]);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findAll')->willReturn([$register]);

		$descender = new HierarchyDescender(
			db: $db,
			schemaMapper: $schemas,
			registerMapper: $registers,
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame([], $descender->hierarchicalTables());
	}//end testARegisterWithNoSuchTableDescendsNothing()

	/**
	 * The matrix declaration reaches the compiler with its keys intact.
	 *
	 * Asserted through BOTH components, in the order the request takes them,
	 * because the bug lived between them: the compiler was correct on the
	 * input its own tests gave it, and the strip was correct about mcp scopes.
	 * Only the handover was wrong, and only a test that crosses it can see
	 * that.
	 *
	 * @return void
	 */
	public function testAMatrixSurvivesTheMcpStripAndStillCompiles(): void {
		$authorization = [
			'create' => ['authenticated'],
			'update' => ['group:behandelaars'],
			DepartmentMatrixCompiler::KEY => [
				'field' => 'department',
				'userSource' => ['groupPrefix' => 'dept:'],
				'rows' => [
					['value' => '$self', 'group' => 'behandelaars', 'actions' => ['read']],
				],
			],
		];

		$stripped = PermissionHandler::stripMcpScope(authorization: $authorization);

		$this->assertSame(
			$authorization[DepartmentMatrixCompiler::KEY],
			($stripped[DepartmentMatrixCompiler::KEY] ?? null),
			'the matrix was read as a rule list and reindexed, so its keys are gone'
		);

		$compiler = new DepartmentMatrixCompiler();
		$compiled = $compiler->compile(
			matrix: $stripped[DepartmentMatrixCompiler::KEY],
			ownValues: $compiler->valuesFromGroups(
				source: $stripped[DepartmentMatrixCompiler::KEY]['userSource'],
				userGroups: ['behandelaars', 'dept:VTH']
			)
		);

		$this->assertSame(
			[
				'read' => [
					[
						'group' => 'behandelaars',
						'match' => ['department' => ['$in' => ['VTH']]],
					],
				],
			],
			$compiled,
			'the matrix compiled to no rule at all, so the schema grants read to nobody'
		);
	}//end testAMatrixSurvivesTheMcpStripAndStillCompiles()

	/**
	 * A role assignment survives the strip with its role names.
	 *
	 * The same shape, on the other control key that is a map: read as a rule
	 * list, `roles` came out as a list of group arrays with every role name
	 * discarded.
	 *
	 * @return void
	 */
	public function testARoleAssignmentSurvivesTheMcpStrip(): void {
		$roles = ['behandelaar' => ['afdeling-a'], 'lezer' => ['iedereen']];

		$stripped = PermissionHandler::stripMcpScope(
			authorization: ['read' => ['authenticated'], 'roles' => $roles]
		);

		$this->assertSame($roles, ($stripped['roles'] ?? null));
	}//end testARoleAssignmentSurvivesTheMcpStrip()

	/**
	 * The mcp scope is still stripped from an ordinary action list.
	 *
	 * The control for both strip tests: carrying control keys through must not
	 * turn the strip into a no-op.
	 *
	 * @return void
	 */
	public function testTheMcpScopeIsStillStrippedFromAnActionList(): void {
		$stripped = PermissionHandler::stripMcpScope(
			authorization: ['read' => ['authenticated', 'mcp']]
		);

		$this->assertSame(['read' => ['authenticated']], $stripped);
	}//end testTheMcpScopeIsStillStrippedFromAnActionList()

	/**
	 * The descender reads, in one catalogue query of this database, which magic tables
	 * carry the parent columns it asks about: only those columns, not every column of
	 * every magic table, and not with a schema introspection of every table.
	 *
	 * @return void
	 */
	public function testTheColumnsComeFromOneScopedCatalogueQuery(): void {
		$register = new Register();
		$register->setId(34);
		$register->setSchemas([]);

		$queries = [];
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('createSchema');
		$db->expects($this->once())->method('prepare')->willReturnCallback(
			function (string $sql) use (&$queries): \OCP\DB\IPreparedStatement {
				$result = $this->createMock(\OCP\DB\IResult::class);
				$result->method('fetchAll')->willReturn(
					[
						['TABLE_NAME' => 'oc_openregister_table_34_987', 'COLUMN_NAME' => 'PARENT_OBJECT'],
						['table_name' => 'oc_openregister_table_34_987', 'column_name' => '_uuid'],
					]
				);
				$statement = $this->createMock(\OCP\DB\IPreparedStatement::class);
				$statement->method('execute')->willReturnCallback(
					function (array $params) use ($sql, &$queries, $result): \OCP\DB\IResult {
						$queries[] = [$sql, $params];
						return $result;
					}
				);
				return $statement;
			}
		);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findAll')->willReturn([$this->hierarchicalSchema()]);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findAll')->willReturn([$register]);

		$descender = new HierarchyDescender(
			db: $db,
			schemaMapper: $schemas,
			registerMapper: $registers,
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame('openregister_table_34_987', $descender->hierarchicalTables()[0]['table'] ?? null);
		$descender->hierarchicalTables();
		$this->assertCount(1, $queries);
		$this->assertStringContainsString('information_schema.columns', $queries[0][0]);
		$this->assertStringContainsString('table_schema = DATABASE()', $queries[0][0]);
		$this->assertStringContainsString(needle: 'LOWER(column_name) IN (?)', haystack: $queries[0][0]);
		$this->assertSame(expected: ['%openregister_table_%', 'parent_object'], actual: $queries[0][1], message: 'only the parent column is read');
	}//end testTheColumnsComeFromOneScopedCatalogueQuery()

	/**
	 * Many registers still cost one catalogue query, not one per (register, schema) pair (#19943).
	 *
	 * @return void
	 */
	public function testManyRegistersCostOneCatalogueQuery(): void {
		$registers = [];
		foreach (range(start: 1, end: 60) as $id) {
			$register = new Register();
			$register->setId($id);
			$register->setSchemas(schemas: [987]);
			$registers[] = $register;
		}

		$queries = 0;
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('prepare')->willReturnCallback(
			function () use (&$queries): \OCP\DB\IPreparedStatement {
				$queries++;
				$result = $this->createMock(originalClassName: \OCP\DB\IResult::class);
				$result->method('fetchAll')->willReturn(
					[
						['table_name' => 'oc_openregister_table_7_987', 'column_name' => 'parent_object'],
						['TABLE_NAME' => 'oc_openregister_table_42_987', 'COLUMN_NAME' => 'PARENT_OBJECT'],
						['table_name' => 'oc_openregister_table_43_987', 'column_name' => '_uuid'],
					]
				);
				$statement = $this->createMock(originalClassName: \OCP\DB\IPreparedStatement::class);
				$statement->method('execute')->willReturn($result);
				return $statement;
			}
		);

		$schemas = $this->createMock(originalClassName: SchemaMapper::class);
		$schemas->method('findAll')->willReturn([$this->hierarchicalSchema()]);
		$registerMapper = $this->createMock(originalClassName: RegisterMapper::class);
		$registerMapper->method('findAll')->willReturn($registers);

		$descender = new HierarchyDescender(
			db: $db,
			schemaMapper: $schemas,
			registerMapper: $registerMapper,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertSame(
			expected: ['openregister_table_7_987', 'openregister_table_42_987'],
			actual: array_column(array: $descender->hierarchicalTables(), column_key: 'table'),
			message: 'only the tables that carry the parent column, whatever the casing'
		);
		$this->assertSame(expected: 1, actual: $queries);
	}//end testManyRegistersCostOneCatalogueQuery()

	/**
	 * Answer the descender's catalogue query from a DBAL schema, or fail it when there is none.
	 *
	 * @param IDBConnection&\PHPUnit\Framework\MockObject\MockObject $db   The database double.
	 * @param DbalSchema|null                                        $dbal The tables and columns.
	 *
	 * @return void
	 */
	private function catalogue(IDBConnection $db, ?DbalSchema $dbal): void {
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($dbal): \OCP\DB\IPreparedStatement {
				if ($dbal === null) {
					throw new RuntimeException('no schema');
				}

				$rows = [];
				foreach ($dbal->getTables() as $table) {
					foreach ($table->getColumns() as $column) {
						$rows[] = ['table_name' => $table->getName(), 'column_name' => $column->getName()];
					}
				}

				$result = $this->createMock(\OCP\DB\IResult::class);
				$result->method('fetchAll')->willReturn($rows);
				$statement = $this->createMock(\OCP\DB\IPreparedStatement::class);
				$statement->method('execute')->willReturn($result);
				return $statement;
			}
		);
	}//end catalogue()
}//end class
