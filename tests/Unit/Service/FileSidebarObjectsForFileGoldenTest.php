<?php

/**
 * FileSidebarObjectsForFileGoldenTest
 *
 * Characterisation test for {@see FileSidebarService::getObjectsForFile()}:
 * which registers, schemas and magic tables are searched, which columns the
 * file-id query compares, the shape and fallbacks of each result, and the
 * log line of a failing table search.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Service\FileSidebarEntityStore;
use OCA\OpenRegister\Files\Service\FileSidebarSchemaLookup;
use OCA\OpenRegister\Files\Service\FileSidebarService;
use OCA\OpenRegister\Files\Service\RiskLevelService;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins getObjectsForFile() and its magic-table search.
 */
class FileSidebarObjectsForFileGoldenTest extends TestCase {

	/**
	 * Every call the fakes saw, in order.
	 *
	 * @var list<string>
	 */
	private array $calls = [];

	/**
	 * Debug lines logged.
	 *
	 * @var list<string>
	 */
	private array $debug = [];

	/**
	 * The register mapper.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper&MockObject $registerMapper;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * The service under test.
	 *
	 * @var FileSidebarService
	 */
	private FileSidebarService $service;

	/**
	 * Build the service over fakes that record their calls.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			function (string $message): void {
				$this->debug[] = $message;
			}
		);

		$this->service = new FileSidebarService(
			new FileSidebarSchemaLookup($this->registerMapper, $this->schemaMapper),
			new FileSidebarEntityStore(
				$this->database(),
				$this->createMock(ChunkMapper::class),
				$this->createMock(EntityRelationMapper::class),
				$this->createMock(GdprEntityMapper::class)
			),
			$this->createMock(RiskLevelService::class),
			$logger
		);
	}//end setUp()

	/**
	 * Registers without schemas, missing schemas, schemas without a file property and
	 * missing tables are skipped; only file-property columns are searched;
	 * system columns are not searched; rows map with their title fallbacks; a
	 * table without searchable columns is not queried; a failing table is logged.
	 *
	 * @return void
	 */
	public function testObjectsForFile(): void {
		$this->registerMapper->method('findAll')->willReturn(
			[
				$this->register(id: 1, title: null, schemas: []),
				$this->register(id: 2, title: 'Zaken', schemas: [10, '11', 12, 13, 14, 15]),
			]
		);
		$this->schemaMapper->method('preloadFiltered')->willReturnCallback(
			function (array $ids): void {
				$this->calls[] = 'preloadFiltered ' . implode(',', $ids);
			}
		);
		$this->schemaMapper->method('findMultiple')->willReturnCallback(
			function (array $ids): array {
				$this->calls[] = 'findMultiple ' . implode(',', $ids);
				$found = [];
				foreach ($ids as $id) {
					if ($id !== 11) {
						$found[] = $this->schema(id: $id, title: ($id === 10) ? 'Dossier' : null, fileProperty: ($id !== 15));
					}
				}

				return $found;
			}
		);

		$result = $this->service->getObjectsForFile(77);

		$this->assertSame(
			[
				[
					'uuid' => 'u-1',
					'title' => 'Brief',
					'register' => ['id' => 2, 'title' => 'Zaken'],
					'schema' => ['id' => 10, 'title' => 'Dossier'],
				],
				[
					'uuid' => 5,
					'title' => 'Object 5',
					'register' => ['id' => 2, 'title' => 'Zaken'],
					'schema' => ['id' => 10, 'title' => 'Dossier'],
				],
				[
					'uuid' => '',
					'title' => 'Object unknown',
					'register' => ['id' => 2, 'title' => 'Zaken'],
					'schema' => ['id' => 12, 'title' => 'Schema 12'],
				],
			],
			$result
		);
		$this->assertSame(
			[
				'preloadFiltered 10,11,12,13,14,15',
				'findMultiple 10,11,12,13,14,15',
				'exists openregister_table_2_10',
				'select *',
				'from openregister_table_2_10',
				'limit 1',
				'execute',
				'close',
				'select *',
				'from openregister_table_2_10',
				'eq bijlage :p77',
				'or(bijlage=:p77)',
				'where',
				'execute',
				'close',
				'exists openregister_table_2_12',
				'select *',
				'from openregister_table_2_12',
				'limit 1',
				'execute',
				'close',
				'select *',
				'from openregister_table_2_12',
				'eq bijlage :p77',
				'or(bijlage=:p77)',
				'where',
				'execute',
				'close',
				'exists openregister_table_2_13',
				'select *',
				'from openregister_table_2_13',
				'limit 1',
				'execute',
				'close',
				'exists openregister_table_2_14',
				'select *',
				'from openregister_table_2_14',
				'limit 1',
				'execute',
			],
			$this->calls
		);
		$this->assertSame(['[FileSidebarService] Error searching table openregister_table_2_14: no such table'], $this->debug);
	}//end testObjectsForFile()

	/**
	 * A missing table is not read, an empty table is not searched, and a row
	 * without a title is named by its uuid.
	 *
	 * @return void
	 */
	public function testMissingAndEmptyTablesAndTheUuidTitle(): void {
		$this->registerMapper->method('findAll')->willReturn([$this->register(id: 3, title: 'Post', schemas: [20, 21, 22])]);
		$this->schemaMapper->method('findMultiple')->willReturnCallback(fn (array $ids): array => array_map(fn (int $id): Schema => $this->schema(id: $id, title: 'S' . $id), $ids));

		$result = $this->service->getObjectsForFile(77);

		$this->assertSame(
			[
				[
					'uuid' => 'u-22',
					'title' => 'u-22',
					'register' => ['id' => 3, 'title' => 'Post'],
					'schema' => ['id' => 22, 'title' => 'S22'],
				],
			],
			$result
		);
		$this->assertSame(
			[
				'exists openregister_table_3_20',
				'exists openregister_table_3_21',
				'select *',
				'from openregister_table_3_21',
				'limit 1',
				'execute',
				'close',
				'exists openregister_table_3_22',
				'select *',
				'from openregister_table_3_22',
				'limit 1',
				'execute',
				'close',
				'select *',
				'from openregister_table_3_22',
				'eq bijlage :p77',
				'or(bijlage=:p77)',
				'where',
				'execute',
				'close',
			],
			$this->calls
		);
		$this->assertSame([], $this->debug);
	}//end testMissingAndEmptyTablesAndTheUuidTitle()

	/**
	 * The schemas of every register are preloaded in one call before the walk: ids
	 * merged across registers, each once, non-numeric ids left to their own lookup.
	 *
	 * @spec openspec/specs/files-sidebar-tabs/spec.md
	 *
	 * @return void
	 */
	public function testSchemasOfEveryRegisterArePreloadedOnce(): void {
		$this->registerMapper->method('findAll')->willReturn(
			[
				$this->register(id: 4, title: 'A', schemas: [30]),
				$this->register(id: 5, title: 'B', schemas: ['31', 30, 'kaart']),
				$this->register(id: 6, title: 'C', schemas: []),
			]
		);
		$this->schemaMapper->expects($this->once())->method('preloadFiltered')->willReturnCallback(
			function (array $ids): void {
				$this->calls[] = 'preloadFiltered ' . implode(',', $ids);
			}
		);
		$this->schemaMapper->method('findMultiple')->willReturnCallback(
			function (array $ids): array {
				$this->calls[] = 'findMultiple ' . implode(',', $ids);
				return [];
			}
		);

		$this->assertSame([], $this->service->getObjectsForFile(77));
		$this->assertSame(['preloadFiltered 30,31', 'findMultiple 30', 'findMultiple 31,30,0'], $this->calls);
	}//end testSchemasOfEveryRegisterArePreloadedOnce()

	/**
	 * A failing preload is logged and the registers read their schemas as before.
	 *
	 * @spec openspec/specs/files-sidebar-tabs/spec.md
	 *
	 * @return void
	 */
	public function testAFailingPreloadFallsBackToTheWalk(): void {
		$this->registerMapper->method('findAll')->willReturn([$this->register(id: 3, title: 'Post', schemas: [21, 22])]);
		$this->schemaMapper->method('preloadFiltered')->willThrowException(new \RuntimeException('db down'));
		$this->schemaMapper->method('findMultiple')->willReturnCallback(fn (array $ids): array => array_map(fn (int $id): Schema => $this->schema(id: $id, title: 'S' . $id), $ids));

		$result = $this->service->getObjectsForFile(77);

		$this->assertSame(['u-22'], array_column($result, 'uuid'));
		$this->assertSame(['[FileSidebarService] Schema preload failed; registers read their schemas one by one'], $this->debug);
	}//end testAFailingPreloadFallsBackToTheWalk()

	/**
	 * A database fake: tables 2_10, 2_12, 2_13 and 2_14 exist; 2_13 holds only
	 * system columns; reading 2_14 fails.
	 *
	 * @return IDBConnection
	 */
	private function database(): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturnCallback(
			function (string $table): bool {
				$this->calls[] = 'exists ' . $table;
				return in_array($table, ['openregister_table_2_10', 'openregister_table_2_12', 'openregister_table_2_13', 'openregister_table_2_14', 'openregister_table_3_21', 'openregister_table_3_22'], true);
			}
		);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());
		return $db;
	}//end database()

	/**
	 * A query builder fake that records the query and returns rows per table.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$table = '';
		$probe = false;
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('setMaxResults')->willReturnCallback(
			function (?int $limit) use ($qb, &$probe): IQueryBuilder {
				$this->calls[] = 'limit ' . $limit;
				$probe = true;
				return $qb;
			}
		);
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			function (string $column, string $param): string {
				$this->calls[] = 'eq ' . $column . ' ' . $param;
				return $column . '=' . $param;
			}
		);
		$expr->method('orX')->willReturnCallback(
			function (string ...$parts): ICompositeExpression {
				$this->calls[] = 'or(' . implode('|', $parts) . ')';
				return $this->createMock(ICompositeExpression::class);
			}
		);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn (string $value): string => ':p' . $value);
		$qb->method('select')->willReturnCallback(
			function (string $what) use ($qb): IQueryBuilder {
				$this->calls[] = 'select ' . $what;
				return $qb;
			}
		);
		$qb->method('from')->willReturnCallback(
			function (string $from) use ($qb, &$table): IQueryBuilder {
				$this->calls[] = 'from ' . $from;
				$table = $from;
				return $qb;
			}
		);
		$qb->method('where')->willReturnCallback(
			function (ICompositeExpression $where) use ($qb): IQueryBuilder {
				$this->calls[] = 'where';
				return $qb;
			}
		);
		$qb->method('executeQuery')->willReturnCallback(
			function () use (&$table, &$probe): IResult {
				$this->calls[] = 'execute';
				if ($probe === true) {
					return $this->columnProbe(table: $table);
				}

				$rows = [['id' => 9]];
				if ($table === 'openregister_table_2_10') {
					$rows = [['uuid' => 'u-1', 'title' => '', 'name' => 'Brief'], ['id' => 5, 'title' => 7]];
				}

				if ($table === 'openregister_table_3_22') {
					$rows = [['id' => 3, 'uuid' => 'u-22', 'title' => '', 'bijlage' => '77']];
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($rows === [['id' => 9]] ? [['uuid' => '']] : $rows);
				$result->method('closeCursor')->willReturnCallback(
					function (): bool {
						$this->calls[] = 'close';
						return true;
					}
				);
				return $result;
			}
		);
		return $qb;
	}//end queryBuilder()

	/**
	 * The one-row read the service takes the column names from.
	 *
	 * @param string $table The table read.
	 *
	 * @return IResult
	 */
	private function columnProbe(string $table): IResult {
		if ($table === 'openregister_table_2_14') {
			throw new Exception('no such table');
		}

		$names = ['id', 'uuid', 'register', 'schema', 'object', 'created', 'updated', 'owner', 'organisation', 'authorization', 'version', 'status', 'folder', 'textContent'];
		if ($table !== 'openregister_table_2_13') {
			$names = array_merge(['bijlage'], $names, ['extra']);
		}

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(($table === 'openregister_table_3_21') ? false : array_fill_keys($names, 'x'));
		$result->method('closeCursor')->willReturnCallback(
			function (): bool {
				$this->calls[] = 'close';
				return true;
			}
		);
		return $result;
	}//end columnProbe()

	/**
	 * A register fake.
	 *
	 * @param int         $id      The id.
	 * @param string|null $title   The title.
	 * @param array       $schemas The schema ids.
	 *
	 * @return Register
	 */
	private function register(int $id, ?string $title, array $schemas): Register {
		$register = new Register();
		$register->setId($id);
		$register->setTitle($title);
		$register->setSchemas($schemas);
		return $register;
	}//end register()

	/**
	 * A schema fake.
	 *
	 * @param int         $id           The id.
	 * @param string|null $title        The title.
	 * @param bool        $fileProperty Whether it declares the file property `bijlage` (and the text `extra`).
	 *
	 * @return Schema
	 */
	private function schema(int $id, ?string $title, bool $fileProperty=true): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setTitle($title);
		$properties = ['extra' => ['type' => 'string']];
		if ($fileProperty === true) {
			$properties['bijlage'] = ['type' => 'file'];
		}

		$schema->setProperties($properties);
		return $schema;
	}//end schema()
}//end class
