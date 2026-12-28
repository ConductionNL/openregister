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

use OCA\OpenRegister\Service\RegisterSchemaObjectCounter;
use OCP\DB\IPreparedStatement;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The per-schema counts: a schema whose magic table exists gets its counted row, and a
 * failing count query is logged and answers what was gathered so far.
 */
class RegisterSchemaObjectCounterTest extends TestCase {

	/**
	 * A schema whose magic table exists gets the counts its row reports.
	 *
	 * @return void
	 */
	public function testAnExistingTableGivesItsCounts(): void {
		$catalog = $this->statement(rows: [['table_name' => 'oc_openregister_table_1_10']]);
		$count   = $this->statement(rows: [['schema_id' => '10', 'total' => '4', 'deleted' => '1', 'invalid' => '0', 'locked' => '0', 'size' => '64']]);
		$db      = $this->db(prepare: fn (string $sql) => (str_contains($sql, 'information_schema') === true) ? $catalog : $count);

		$result = (new RegisterSchemaObjectCounter(db: $db, logger: $this->createMock(LoggerInterface::class)))
			->counts(registerId: 1, schemas: [['id' => 10]]);

		self::assertSame(4, (int)$result[10]['total']);
		self::assertSame(1, (int)$result[10]['deleted']);
	}//end testAnExistingTableGivesItsCounts()

	/**
	 * A failing count query is logged as an error and does not escape.
	 *
	 * @return void
	 */
	public function testAFailingQueryIsLoggedAndSwallowed(): void {
		$catalog = $this->statement(rows: [['table_name' => 'oc_openregister_table_1_10']]);
		$db      = $this->db(
			prepare: function (string $sql) use ($catalog) {
				if (str_contains($sql, 'information_schema') === true) {
					return $catalog;
				}

				throw new RuntimeException('connection lost');
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->atLeastOnce())->method('error');

		$result = (new RegisterSchemaObjectCounter(db: $db, logger: $logger))->counts(registerId: 1, schemas: [['id' => 10]]);

		self::assertIsArray($result);
		self::assertArrayNotHasKey(99, $result);
	}//end testAFailingQueryIsLoggedAndSwallowed()

	/**
	 * A connection whose prepare() answers through the callback.
	 *
	 * @param callable $prepare SQL => statement.
	 *
	 * @return IDBConnection
	 */
	private function db(callable $prepare): IDBConnection {
		$queryBuilder = $this->createMock(IQueryBuilder::class);
		$queryBuilder->method('getTableName')->willReturnCallback(fn (string $name): string => '*PREFIX*' . $name);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($queryBuilder);
		$db->method('prepare')->willReturnCallback($prepare);
		return $db;
	}//end db()

	/**
	 * A prepared statement that fetches these rows, then false.
	 *
	 * @param array $rows The rows.
	 *
	 * @return IPreparedStatement
	 */
	private function statement(array $rows): IPreparedStatement {
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));
		return $statement;
	}//end statement()
}//end class
