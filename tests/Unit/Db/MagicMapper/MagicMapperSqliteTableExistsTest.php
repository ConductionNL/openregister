<?php

/**
 * MagicMapper answers whether a table exists from SQLite's own catalogue, and leaves other databases to the caller.
 *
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */
class MagicMapperSqliteTableExistsTest extends TestCase {

	/**
	 * A MagicMapper without its constructor, holding only the given connection.
	 *
	 * @param IDBConnection $db The connection.
	 *
	 * @return MagicMapper The mapper.
	 */
	private static function mapperOn(IDBConnection $db): MagicMapper {
		$mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		\Closure::bind(static function (MagicMapper $mapper) use ($db): void {
			$mapper->db = $db;
		}, null, MagicMapper::class)($mapper);

		return $mapper;
	}

	/**
	 * A SQLite connection whose sqlite_master lookup answers the given rows for the given table.
	 *
	 * @param string            $table The table the lookup must ask about.
	 * @param list<array<mixed>> $rows The rows it answers.
	 *
	 * @return IDBConnection The connection.
	 */
	private function sqliteAnswering(string $table, array $rows): IDBConnection {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$stmt = $this->createMock(IPreparedStatement::class);
		$stmt->expects($this->once())->method('execute')->with([$table])->willReturn($result);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new SqlitePlatform());
		$db->expects($this->once())->method('prepare')
			->with($this->stringContains('sqlite_master'))
			->willReturn($stmt);

		return $db;
	}

	public function testOnSqliteAnExistingTableIsFound(): void {
		$mapper = self::mapperOn($this->sqliteAnswering('oc_openregister_table_1_5', [['found' => 1]]));

		$this->assertTrue($mapper->sqliteTableExists('oc_openregister_table_1_5'));
	}

	public function testOnSqliteAMissingTableIsNotFound(): void {
		$mapper = self::mapperOn($this->sqliteAnswering('oc_openregister_table_9_9', []));

		$this->assertFalse($mapper->sqliteTableExists('oc_openregister_table_9_9'));
	}

	public function testOnAnotherDatabaseTheCallerIsLeftToAskItself(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$db->expects($this->never())->method('prepare');

		$this->assertNull(self::mapperOn($db)->sqliteTableExists('oc_openregister_table_1_5'));
	}
}
