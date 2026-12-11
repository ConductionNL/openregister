<?php

/**
 * RenameDutchColumns keeps its catalogue queries in PostgreSQL's current schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\RenameDutchColumns;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A platform whose class name says PostgreSQL, as Doctrine's does.
 */
class RenameDutchColumnsPostgreSQLPlatformDouble {

	/**
	 * @param string $identifier The identifier.
	 *
	 * @return string The quoted identifier.
	 */
	public function quoteSingleIdentifier(string $identifier): string {
		return '"' . $identifier . '"';
	}
}

/**
 * The PostgreSQL branch of the catalogue queries no other test ran.
 */
class RenameDutchColumnsPostgreSqlTest extends TestCase {

	public function testOnPostgreSqlBothCatalogueQueriesReadTheCurrentSchema(): void {
		$db = $this->createMock(IDBConnection::class);
		$registers = $this->createMock(IResult::class);
		$registers->method('fetchAll')->willReturn([5]);
		$db->method('executeQuery')->willReturn($registers);
		$db->method('getDatabasePlatform')->willReturn(new RenameDutchColumnsPostgreSQLPlatformDouble());
		$prepared = [];
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use (&$prepared): IPreparedStatement {
				$prepared[] = $sql;
				$rows = str_contains($sql, 'information_schema.tables') === true
					? [['table_name' => 'oc_openregister_table_5_7'], false]
					: [['column_name' => 'title'], false];
				$statement = $this->createMock(IPreparedStatement::class);
				$statement->method('fetch')->willReturnOnConsecutiveCalls(...$rows);
				return $statement;
			}
		);
		$db->expects($this->never())->method('executeStatement');

		(new RenameDutchColumns($db, $this->createMock(LoggerInterface::class)))->run($this->createMock(IOutput::class));

		$catalogue = array_values(array_filter($prepared, static fn (string $sql): bool => str_contains($sql, 'information_schema')));
		$this->assertCount(2, $catalogue, 'one table listing, one column listing of the one shard');
		foreach ($catalogue as $sql) {
			$this->assertStringEndsWith('table_schema = current_schema()', $sql);
		}
	}
}
