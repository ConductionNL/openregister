<?php

/**
 * The `tmlo.` filter conditions: exact matches in query order, then the archiefactiedatum range.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\TmloFilterSql;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\TmloFilterSql::class)]
class TmloFilterSqlTest extends TestCase {

	/**
	 * A connection whose quote() wraps the value in single quotes.
	 *
	 * @return IDBConnection The connection double.
	 */
	private function connection(): IDBConnection {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn (mixed $value): string => "'" . $value . "'");

		return $connection;
	}//end connection()

	public function testOnPostgresTheExactMatchesComeFirstAndTheRangeLowerBoundFirst(): void {
		$sql = new TmloFilterSql(connection: $this->connection(), isPostgres: true);

		$this->assertSame(
			[
				"_tmlo::jsonb ->> 'archiefstatus' = 'overgebracht'",
				"_tmlo::jsonb ->> 'archiefactiedatum' >= '2026-01-01'",
				"_tmlo::jsonb ->> 'archiefactiedatum' <= '2026-12-31'",
			],
			$sql->conditions(query: ['tmlo.archiefactiedatum[to]' => '2026-12-31', 'title' => 'x', 'tmlo.archiefstatus' => 'overgebracht', 'tmlo.archiefactiedatum[from]' => '2026-01-01'])
		);
	}//end testOnPostgresTheExactMatchesComeFirstAndTheRangeLowerBoundFirst()

	public function testOnMariaDbTheSubFieldIsReadWithJsonExtract(): void {
		$sql = new TmloFilterSql(connection: $this->connection(), isPostgres: false);

		$this->assertSame(
			["JSON_UNQUOTE(JSON_EXTRACT(_tmlo, '$.\"archiefnominatie\"')) = 'vernietigen'"],
			$sql->conditions(query: ['tmlo.archiefnominatie' => 'vernietigen'])
		);
	}//end testOnMariaDbTheSubFieldIsReadWithJsonExtract()

	public function testAQueryWithoutTmloFiltersHasNoConditions(): void {
		$sql = new TmloFilterSql(connection: $this->connection(), isPostgres: true);

		$this->assertSame([], $sql->conditions(query: ['title' => 'x', 'tmlo.archiefactiedatum[from]' => null]));
	}//end testAQueryWithoutTmloFiltersHasNoConditions()
}//end class
