<?php

/**
 * The relation-field condition of MagicSearchHandler on every platform.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class MagicSearchHandlerRelationMatchTest extends TestCase {

	/**
	 * The in-memory SQLite database the condition runs on.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * Create the table of relation columns every test reads.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
			$this->markTestSkipped('pdo_sqlite is not available.');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE t (id INTEGER, _relations TEXT)');
		$rows = [
			[1, '{"meeting":"m1","other":"x"}'],
			[2, '{"meeting.0":"m1"}'],
			[3, '["m1","z"]'],
			[4, '{"meeting":"m2"}'],
			[5, null],
			[6, 'not json'],
			[7, '{"other":"m1"}'],
		];
		foreach ($rows as $row) {
			$this->pdo->prepare('INSERT INTO t VALUES (?, ?)')->execute($row);
		}
	}

	/**
	 * The condition for `meeting = m1`, quoted inline as the UNION path does.
	 *
	 * @param bool $isPostgres Whether the platform is Postgres.
	 * @param bool $isSqlite   Whether the platform is SQLite.
	 *
	 * @return string The condition.
	 */
	private function condition(bool $isPostgres, bool $isSqlite): string {
		$operands = [
			'column' => '_relations',
			'value' => $this->pdo->quote('m1'),
			'exact' => $this->pdo->quote('meeting'),
			'prefix' => $this->pdo->quote('meeting.%'),
		];

		return (string)(new ReflectionMethod(MagicSearchHandler::class, 'relationMatchSql'))->invoke(null, $operands, $isPostgres, $isSqlite);
	}

	public function testSqliteMatchesAnObjectKeyAnIndexedKeyAndALegacyArray(): void {
		$sql = $this->condition(isPostgres: false, isSqlite: true);

		$ids = $this->pdo->query("SELECT id FROM t WHERE {$sql} ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);

		$this->assertSame(['1', '2', '3'], array_map('strval', $ids));
	}

	public function testSqliteNeverUsesAFunctionSqliteLacks(): void {
		$sql = $this->condition(isPostgres: false, isSqlite: true);

		$this->assertStringNotContainsString('JSON_UNQUOTE', $sql);
		$this->assertStringNotContainsString('JSON_SEARCH', $sql);
		$this->assertStringNotContainsString('JSON_CONTAINS', $sql);
	}

	public function testPostgresAndMysqlKeepTheirCondition(): void {
		$this->assertStringContainsString('jsonb_each_text', $this->condition(isPostgres: true, isSqlite: false));
		$this->assertStringContainsString('JSON_UNQUOTE', $this->condition(isPostgres: false, isSqlite: false));
	}
}
