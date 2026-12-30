<?php

/**
 * Unit tests for SearchIndexObjectTables: the object tables the search index sync reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex;

use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexObjectTables;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The tables are listed under the configured prefix by `<register>_<schema>`, and their rows are read in chunks.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
#[CoversClass(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexObjectTables::class)]
class SearchIndexObjectTablesTest extends TestCase {

	/**
	 * Tables under the prefix are keyed by register and schema in natural order; other names are left out.
	 *
	 * @return void
	 */
	public function testTablesAreKeyedByRegisterAndSchemaInNaturalOrder(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('executeQuery')->with($this->stringContains('information_schema.tables'), ['nc_openregister_table_%'])
			->willReturn($this->answer(all: ['nc_openregister_table_10_2', 'nc_openregister_table_2_7', 'nc_openregister_table_x']));

		$tables = $this->tables(db: $db, prefix: 'nc_')->all();

		$this->assertSame(
			['2_7' => [2, 7, 'nc_openregister_table_2_7'], '10_2' => [10, 2, 'nc_openregister_table_10_2']],
			$tables
		);
	}//end testTablesAreKeyedByRegisterAndSchemaInNaturalOrder()

	/**
	 * A row count is the table's count as a number.
	 *
	 * @return void
	 */
	public function testARowCountIsTheTablesCount(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->with('SELECT COUNT(*) FROM "oc_openregister_table_1_2"')->willReturn($this->answer(one: '12'));

		$this->assertSame(12, $this->tables(db: $db)->rowCount(table: 'oc_openregister_table_1_2'));
	}//end testARowCountIsTheTablesCount()

	/**
	 * The stale-row probe asks for rows updated since the sync started and passes the answer on.
	 *
	 * @return void
	 */
	public function testTheStaleRowProbeAsksSinceTheSyncStarted(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->with($this->stringContains('t._updated >= to_timestamp(?)'), ['1700000000'])->willReturn($this->answer(one: 1));

		$this->assertSame(1, $this->tables(db: $db)->staleRow(table: 'oc_openregister_table_1_2', since: 1700000000));
	}//end testTheStaleRowProbeAsksSinceTheSyncStarted()

	/**
	 * A chunk is the rows after the given id, up to the limit.
	 *
	 * @return void
	 */
	public function testAChunkIsTheRowsAfterTheGivenId(): void {
		$rows = [['_id' => 6], ['_id' => 7]];
		$db   = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->with('SELECT * FROM "t" WHERE _id > ? ORDER BY _id LIMIT 2', ['5'])->willReturn($this->answer(all: $rows));

		$this->assertSame($rows, $this->tables(db: $db)->chunkAfter(table: 't', afterId: 5, limit: 2));
	}//end testAChunkIsTheRowsAfterTheGivenId()

	/**
	 * A table that cannot be read gives no chunk and a warning naming it.
	 *
	 * @return void
	 */
	public function testAnUnreadableTableGivesNoChunkAndAWarning(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willThrowException(new RuntimeException('relation does not exist'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Could not read'),
			['table' => 't', 'error' => 'relation does not exist']
		);

		$tables = new SearchIndexObjectTables(db: $db, config: $this->config(prefix: 'oc_'), logger: $logger);

		$this->assertNull($tables->chunkAfter(table: 't', afterId: 0, limit: 500));
	}//end testAnUnreadableTableGivesNoChunkAndAWarning()

	/**
	 * The tables over a database.
	 *
	 * @param IDBConnection $db     The database.
	 * @param string        $prefix The table prefix.
	 *
	 * @return SearchIndexObjectTables
	 */
	private function tables(IDBConnection $db, string $prefix='oc_'): SearchIndexObjectTables {
		return new SearchIndexObjectTables(db: $db, config: $this->config(prefix: $prefix), logger: $this->createMock(LoggerInterface::class));
	}//end tables()

	/**
	 * The system config with a table prefix.
	 *
	 * @param string $prefix The table prefix.
	 *
	 * @return IConfig
	 */
	private function config(string $prefix): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('dbtableprefix', 'oc_')->willReturn($prefix);
		return $config;
	}//end config()

	/**
	 * A query result.
	 *
	 * @param mixed $all What fetchAll returns.
	 * @param mixed $one What fetchOne returns.
	 *
	 * @return IResult
	 */
	private function answer(mixed $all=[], mixed $one=false): IResult {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($all);
		$result->method('fetchOne')->willReturn($one);
		return $result;
	}//end answer()
}//end class
