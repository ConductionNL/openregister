<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of magic-table naming (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicTableNames;
use PHPUnit\Framework\TestCase;

/**
 * Listing the magic tables per platform, and reading a register and schema id
 * back out of a table name.
 */
class MagicTableNamesTest extends TestCase {

	/**
	 * SQLite lists from sqlite_master, escaping the underscore before the schema id.
	 *
	 * @return void
	 */
	public function testSqliteListsFromItsMasterTable(): void {
		$sql = MagicTableNames::listSql(platform: 'SqlitePlatform', schemaId: 7);

		$this->assertStringContainsString(needle: 'FROM sqlite_master', haystack: $sql);
		$this->assertStringContainsString(needle: "LIKE '*PREFIX*openregister_table_%\\_7' ESCAPE '\\'", haystack: $sql);
	}//end testSqliteListsFromItsMasterTable()

	/**
	 * PostgreSQL lists from the catalogue of its current schema.
	 *
	 * @return void
	 */
	public function testPostgresListsFromTheCurrentSchema(): void {
		$sql = MagicTableNames::listSql(platform: 'PostgreSQLPlatform', schemaId: null);

		$this->assertStringContainsString(needle: 'table_schema = current_schema()', haystack: $sql);
		$this->assertStringContainsString(needle: "LIKE '*PREFIX*openregister_table_%'", haystack: $sql);
		$this->assertStringNotContainsString(needle: 'ESCAPE', haystack: $sql);
	}//end testPostgresListsFromTheCurrentSchema()

	/**
	 * MySQL and MariaDB list from the catalogue of the current database.
	 *
	 * @return void
	 */
	public function testMysqlListsFromTheCurrentDatabase(): void {
		$sql = MagicTableNames::listSql(platform: 'MySQL80Platform', schemaId: 3);

		$this->assertStringContainsString(needle: 'table_schema = DATABASE()', haystack: $sql);
		$this->assertStringContainsString(needle: "LIKE '*PREFIX*openregister_table_%\\_3'", haystack: $sql);
	}//end testMysqlListsFromTheCurrentDatabase()

	/**
	 * A magic table name reads back as its register and schema id; any other name as null.
	 *
	 * @return void
	 */
	public function testPairOfReadsOnlyAMagicTableName(): void {
		$this->assertSame(expected: ['registerId' => 12, 'schemaId' => 4], actual: MagicTableNames::pairOf(tableName: 'openregister_table_12_4'));
		$this->assertNull(actual: MagicTableNames::pairOf(tableName: 'oc_openregister_table_12_4'));
		$this->assertNull(actual: MagicTableNames::pairOf(tableName: 'openregister_table_12'));
		$this->assertNull(actual: MagicTableNames::pairOf(tableName: 'openregister_table_12_4_old'));
	}//end testPairOfReadsOnlyAMagicTableName()

	/**
	 * The index keeps every name, and groups the magic ones by register.
	 *
	 * @return void
	 */
	public function testIndexGroupsTheMagicTablesByRegister(): void {
		$tables = ['openregister_table_1_2', 'openregister_objects', 'openregister_table_1_3', 'openregister_table_5_2'];

		$index = MagicTableNames::indexOf(tables: $tables);

		$this->assertSame(expected: $tables, actual: $index['tables']);
		$this->assertCount(expectedCount: 3, haystack: $index['pairs']);
		$this->assertSame(expected: [1, 5], actual: array_keys($index['byRegister']));
		$this->assertSame(expected: [2, 3], actual: array_column($index['byRegister'][1], 'schemaId'));
	}//end testIndexGroupsTheMagicTablesByRegister()
}//end class
