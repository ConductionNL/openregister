<?php

/**
 * MagicSqliteUpsertStatement: the SQLite upsert of one magic-table chunk.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSqliteUpsertStatement;
use OCA\OpenRegister\Db\MagicMapper\MagicUpsertChunkRun;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The statement's text, and what it does when SQLite runs it.
 */
#[CoversClass(MagicSqliteUpsertStatement::class)]
#[UsesClass(MagicUpsertChunkRun::class)]
class MagicSqliteUpsertStatementTest extends TestCase {

	private const TABLE = 'oc_openregister_table_1_2';

	/**
	 * A run over the test table with the given columns.
	 *
	 * @param list<string> $columns The columns written.
	 *
	 * @return MagicUpsertChunkRun
	 */
	private static function chunkRun(array $columns): MagicUpsertChunkRun {
		$run = new MagicUpsertChunkRun('openregister_table_1_2', 1);
		$run->fullTableName = self::TABLE;
		$run->isSqlite      = true;
		$run->columns       = $columns;

		return $run;
	}//end chunkRun()

	/**
	 * The kept columns are never updated, _updated is stamped, and only a changed row is updated.
	 *
	 * @return void
	 */
	public function testTheStatementUpdatesOnlyChangedRowsAndKeepsTheKeptColumns(): void {
		$sql = (new MagicSqliteUpsertStatement(run: self::chunkRun(['_uuid', '_created', '_owner', '_updated', 'title']), freezeSlug: false))
			->sql(valuesClause: '(?, ?, ?, ?, ?)');

		$this->assertSame(
			'INSERT INTO "oc_openregister_table_1_2" ("_uuid", "_created", "_owner", "_updated", "title") VALUES (?, ?, ?, ?, ?)'
			. ' ON CONFLICT (_uuid) DO UPDATE SET "_updated" = CURRENT_TIMESTAMP, "title" = excluded."title"'
			. ' WHERE ("oc_openregister_table_1_2"."title" IS NOT excluded."title")',
			$sql
		);
	}//end testTheStatementUpdatesOnlyChangedRowsAndKeepsTheKeptColumns()

	/**
	 * With only kept columns and _updated there is nothing to compare, so no WHERE is added.
	 *
	 * @return void
	 */
	public function testWithoutComparableColumnsThereIsNoWhere(): void {
		$sql = (new MagicSqliteUpsertStatement(run: self::chunkRun(['_uuid', '_updated']), freezeSlug: false))->sql(valuesClause: '(?, ?)');

		$this->assertStringEndsWith('DO UPDATE SET "_updated" = CURRENT_TIMESTAMP', $sql);
		$this->assertStringNotContainsString(' WHERE ', $sql);
	}//end testWithoutComparableColumnsThereIsNoWhere()

	/**
	 * A frozen slug keeps a stored, non-empty slug in the update and in the comparison.
	 *
	 * @return void
	 */
	public function testAFrozenSlugKeepsTheStoredSlug(): void {
		$frozen = (new MagicSqliteUpsertStatement(run: self::chunkRun(['_uuid', '_slug']), freezeSlug: true))->sql(valuesClause: '(?, ?)');
		$keep   = 'COALESCE(NULLIF("oc_openregister_table_1_2"."_slug", \'\'), excluded."_slug")';

		$this->assertStringContainsString('"_slug" = ' . $keep, $frozen);
		$this->assertStringContainsString('"oc_openregister_table_1_2"."_slug" IS NOT ' . $keep, $frozen);

		$free = (new MagicSqliteUpsertStatement(run: self::chunkRun(['_uuid', '_slug']), freezeSlug: false))->sql(valuesClause: '(?, ?)');
		$this->assertStringContainsString('"_slug" = excluded."_slug"', $free);
		$this->assertStringNotContainsString('COALESCE', $free);
	}//end testAFrozenSlugKeepsTheStoredSlug()

	/**
	 * Run on SQLite: an unchanged row keeps its _updated, a changed one is updated, _created and a frozen slug stay.
	 *
	 * @return void
	 */
	public function testSqliteRunsTheStatementAsDescribed(): void {
		if (extension_loaded('pdo_sqlite') === false) {
			$this->markTestSkipped('pdo_sqlite is not loaded');
		}

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE ' . self::TABLE . ' (_uuid VARCHAR(36) PRIMARY KEY, _created TEXT, _updated TEXT, _slug TEXT, title TEXT)');
		$pdo->exec("INSERT INTO " . self::TABLE . " VALUES ('u-1', 'c-old', 'old', 'kept-slug', 'Same'), ('u-2', 'c-old', 'old', '', 'Before')");

		$sql = (new MagicSqliteUpsertStatement(run: self::chunkRun(['_uuid', '_created', '_updated', '_slug', 'title']), freezeSlug: true))
			->sql(valuesClause: '(?, ?, ?, ?, ?), (?, ?, ?, ?, ?)');
		$pdo->prepare($sql)->execute(['u-1', 'c-new', 'x', 'kept-slug', 'Same', 'u-2', 'c-new', 'x', 'new-slug', 'After']);

		$rows = $pdo->query('SELECT _uuid, _created, _updated, _slug, title FROM ' . self::TABLE . ' ORDER BY _uuid')->fetchAll(PDO::FETCH_ASSOC);

		$this->assertSame(['_uuid' => 'u-1', '_created' => 'c-old', '_updated' => 'old', '_slug' => 'kept-slug', 'title' => 'Same'], $rows[0]);
		$this->assertSame('c-old', $rows[1]['_created']);
		$this->assertNotSame('old', $rows[1]['_updated']);
		$this->assertSame('new-slug', $rows[1]['_slug']);
		$this->assertSame('After', $rows[1]['title']);
	}//end testSqliteRunsTheStatementAsDescribed()
}//end class
