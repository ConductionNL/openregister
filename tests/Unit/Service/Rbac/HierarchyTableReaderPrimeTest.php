<?php

/**
 * HierarchyTableReaderPrimeTest
 *
 * A primed catalogue read answers every table for the primed columns in one
 * query; a column that was not primed, or a prime that failed, falls back to
 * reading the one table (#19943).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\HierarchyTableReader;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\Rbac\HierarchyTableReader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\Rbac\HierarchyColumnCatalogue::class)]
final class HierarchyTableReaderPrimeTest extends TestCase {

	/**
	 * Every catalogue query: [sql, params].
	 *
	 * @var array<int, array{0: string, 1: array<int, mixed>}>
	 */
	private array $queries = [];

	/**
	 * A connection whose catalogue answers with the given rows, or fails the first $failures reads.
	 *
	 * @param array<int, array<string, string>> $rows     The catalogue rows every read returns.
	 * @param int                               $failures How many reads fail first.
	 *
	 * @return IDBConnection
	 */
	private function db(array $rows, int $failures = 0): IDBConnection {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($rows, &$failures): IPreparedStatement {
				$statement = $this->createMock(originalClassName: IPreparedStatement::class);
				$statement->method('execute')->willReturnCallback(
					function (array $params) use ($sql, $rows, &$failures): IResult {
						$this->queries[] = [$sql, $params];
						if ($failures > 0) {
							$failures--;
							throw new RuntimeException('catalogue unreachable');
						}

						$result = $this->createMock(originalClassName: IResult::class);
						$result->method('fetchAll')->willReturn($rows);
						return $result;
					}
				);
				return $statement;
			}
		);

		return $db;
	}//end db()

	/**
	 * Primed tables are answered without another query, an absent table included.
	 *
	 * @return void
	 */
	public function testPrimedColumnsAnswerEveryTableFromOneRead(): void {
		$reader = new HierarchyTableReader(
			db: $this->db(
				rows: [
					['table_name' => 'oc_openregister_table_1_10', 'column_name' => 'parent'],
					['TABLE_NAME' => 'oc_openregister_table_2_10', 'COLUMN_NAME' => 'PARENT'],
					['table_name' => 'oc_openregister_table_2_10', 'column_name' => 'unasked'],
				]
			),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$reader->primeColumns(columns: ['Parent', 'parent', '']);

		$this->assertTrue(condition: $reader->tableHasColumn(table: 'openregister_table_1_10', column: 'parent'));
		$this->assertTrue(condition: $reader->tableHasColumn(table: 'openregister_table_2_10', column: 'PARENT'));
		$this->assertFalse(
			condition: $reader->tableHasColumn(table: 'openregister_table_3_10', column: 'parent'),
			message: 'a table the read did not return lacks the column'
		);
		$this->assertCount(expectedCount: 1, haystack: $this->queries);
		$this->assertSame(expected: ['%openregister_table_%', 'parent'], actual: $this->queries[0][1]);

		// Priming the same column again reads nothing more.
		$reader->primeColumns(columns: ['parent']);
		$this->assertCount(expectedCount: 1, haystack: $this->queries);
	}//end testPrimedColumnsAnswerEveryTableFromOneRead()

	/**
	 * A column that was not primed is read from its own table.
	 *
	 * @return void
	 */
	public function testAnUnprimedColumnReadsItsOwnTable(): void {
		$reader = new HierarchyTableReader(
			db: $this->db(rows: [['table_name' => 'oc_openregister_table_1_10', 'column_name' => 'up']]),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$reader->primeColumns(columns: ['parent']);

		$this->assertTrue(condition: $reader->tableHasColumn(table: 'openregister_table_1_10', column: 'up'));
		$this->assertCount(expectedCount: 2, haystack: $this->queries);
		$this->assertSame(expected: ['%openregister_table_1_10'], actual: $this->queries[1][1]);
	}//end testAnUnprimedColumnReadsItsOwnTable()

	/**
	 * A failed prime leaves the per-table read in charge; it answers once the catalogue does.
	 *
	 * @return void
	 */
	public function testAFailedPrimeFallsBackToTheTableRead(): void {
		$reader = new HierarchyTableReader(
			db: $this->db(rows: [['table_name' => 'oc_openregister_table_1_10', 'column_name' => 'parent']], failures: 1),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$reader->primeColumns(columns: ['parent']);

		$this->assertTrue(condition: $reader->tableHasColumn(table: 'openregister_table_1_10', column: 'parent'));
		$this->assertCount(expectedCount: 2, haystack: $this->queries);
		$this->assertSame(expected: ['%openregister_table_1_10'], actual: $this->queries[1][1]);
	}//end testAFailedPrimeFallsBackToTheTableRead()

	/**
	 * Forgetting drops the primed answers too, so the next request reads afresh.
	 *
	 * @return void
	 */
	public function testForgetDropsThePrimedAnswers(): void {
		$reader = new HierarchyTableReader(
			db: $this->db(rows: [['table_name' => 'oc_openregister_table_1_10', 'column_name' => 'parent']]),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$reader->primeColumns(columns: ['parent']);
		$reader->forgetColumns();
		$reader->primeColumns(columns: ['parent']);

		$this->assertCount(expectedCount: 2, haystack: $this->queries);
	}//end testForgetDropsThePrimedAnswers()
}//end class
