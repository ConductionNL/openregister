<?php

/**
 * Unit tests for RegisterSchemaObjectCounter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\RegisterSchemaObjectCounter;
use OCP\DB\IPreparedStatement;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The per-schema counts RegisterService::getSchemaObjectCounts() hands out.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
class RegisterSchemaObjectCounterTest extends TestCase {

	/**
	 * The connection mock.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The SQL of every prepared statement, in order.
	 *
	 * @var array<int, string>
	 */
	private array $prepared = [];

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->db     = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('getTableName')->willReturnCallback(static fn (string $name): string => '*PREFIX*' . $name);
		$this->db->method('getQueryBuilder')->willReturn($qb);
	}//end setUp()

	/**
	 * No schemas: no query runs and the result is empty.
	 *
	 * @return void
	 */
	public function testNoSchemasRunsNoQuery(): void {
		$this->db->expects($this->never())->method('prepare');

		$this->assertSame([], $this->counter()->count(registerId: 1, schemas: []));
	}//end testNoSchemasRunsNoQuery()

	/**
	 * A schema with a magic table is counted from the UNION query; one without gets zeros.
	 *
	 * @return void
	 */
	public function testCountsExistingTablesAndZeroesMissingOnes(): void {
		$schema = new Schema();
		$schema->setId(10);

		$this->answer(
			tables: ['oc_openregister_table_3_10'],
			rows: [['schema_id' => '10', 'total' => '5', 'deleted' => '2', 'invalid' => '0', 'locked' => '0', 'size' => '0']]
		);

		$result = $this->counter()->count(registerId: 3, schemas: [$schema, ['id' => 20]]);

		$this->assertSame(
			[
				20 => ['total' => 0, 'deleted' => 0, 'invalid' => 0, 'locked' => 0, 'size' => 0],
				10 => ['total' => 5, 'deleted' => 2, 'invalid' => 0, 'locked' => 0, 'size' => 0],
			],
			$result
		);
		$this->assertCount(2, $this->prepared);
		$this->assertStringContainsString('FROM *PREFIX*openregister_table_3_10', $this->prepared[1]);
		$this->assertStringNotContainsString('openregister_table_3_20', $this->prepared[1]);
	}//end testCountsExistingTablesAndZeroesMissingOnes()

	/**
	 * Numeric schema ids are counted; a schema without an id is skipped with a warning.
	 *
	 * @return void
	 */
	public function testSkipsSchemaWithoutIdAndAcceptsNumericIds(): void {
		$this->answer(
			tables: ['oc_openregister_table_1_7'],
			rows: [['schema_id' => '7', 'total' => '1', 'deleted' => '0', 'invalid' => '0', 'locked' => '0', 'size' => '0']]
		);
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('Schema without ID found, skipping'));

		$result = $this->counter()->count(registerId: 1, schemas: ['7', ['name' => 'no id']]);

		$this->assertSame([7 => ['total' => 1, 'deleted' => 0, 'invalid' => 0, 'locked' => 0, 'size' => 0]], $result);
	}//end testSkipsSchemaWithoutIdAndAcceptsNumericIds()

	/**
	 * When the table catalogue cannot be listed, existence falls back to tableExists().
	 *
	 * @return void
	 */
	public function testFallsBackToTableExistsWhenCatalogueFails(): void {
		$this->db->method('prepare')->willReturnCallback(
			function (string $sql): IPreparedStatement {
				$this->prepared[] = $sql;
				if (str_contains($sql, 'information_schema') === true) {
					throw new RuntimeException('no catalogue');
				}

				return $this->statement(rows: []);
			}
		);
		$this->db->expects($this->once())->method('tableExists')
			->with('openregister_table_1_5')->willReturn(false);

		$result = $this->counter()->count(registerId: 1, schemas: [['id' => 5]]);

		$this->assertSame([5 => ['total' => 0, 'deleted' => 0, 'invalid' => 0, 'locked' => 0, 'size' => 0]], $result);
	}//end testFallsBackToTableExistsWhenCatalogueFails()

	/**
	 * A failing count query is logged and the counts gathered so far are returned.
	 *
	 * @return void
	 */
	public function testFailingCountQueryReturnsCountsSoFar(): void {
		$this->db->method('prepare')->willReturnCallback(
			function (string $sql): IPreparedStatement {
				if (str_contains($sql, 'information_schema') === true) {
					return $this->statement(rows: [['table_name' => 'oc_openregister_table_1_5']]);
				}

				throw new \Exception('count failed');
			}
		);
		$this->logger->expects($this->exactly(2))->method('error');

		$result = $this->counter()->count(registerId: 1, schemas: [['id' => 5], ['id' => 6]]);

		$this->assertSame([6 => ['total' => 0, 'deleted' => 0, 'invalid' => 0, 'locked' => 0, 'size' => 0]], $result);
	}//end testFailingCountQueryReturnsCountsSoFar()

	/**
	 * The counter under test.
	 *
	 * @return RegisterSchemaObjectCounter
	 */
	private function counter(): RegisterSchemaObjectCounter {
		return new RegisterSchemaObjectCounter(db: $this->db, logger: $this->logger);
	}//end counter()

	/**
	 * Answer the catalogue listing with the given tables and the count query with the given rows.
	 *
	 * @param array<int, string>                $tables Prefixed magic table names that exist.
	 * @param array<int, array<string, string>> $rows   The rows the count query returns.
	 *
	 * @return void
	 */
	private function answer(array $tables, array $rows): void {
		$catalogue = array_map(static fn (string $name): array => ['table_name' => $name], $tables);
		$this->db->method('prepare')->willReturnCallback(
			function (string $sql) use ($catalogue, $rows): IPreparedStatement {
				$this->prepared[] = $sql;
				if (str_contains($sql, 'information_schema') === true) {
					return $this->statement(rows: $catalogue);
				}

				return $this->statement(rows: $rows);
			}
		);
	}//end answer()

	/**
	 * A prepared statement that fetches the given rows, then false.
	 *
	 * @param array<int, array<string, string>> $rows The rows to fetch.
	 *
	 * @return IPreparedStatement
	 */
	private function statement(array $rows): IPreparedStatement {
		$stmt = $this->createMock(IPreparedStatement::class);
		$stmt->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);

		return $stmt;
	}//end statement()
}//end class
