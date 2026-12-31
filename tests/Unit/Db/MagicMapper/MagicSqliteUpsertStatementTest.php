<?php

/**
 * MagicSqliteUpsertStatementTest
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and PDO use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSqliteUpsertStatement;
use OCA\OpenRegister\Db\MagicMapper\MagicUpsertChunkRun;
use OCA\OpenRegister\Db\MagicMapper\MagicUpsertStatement;
use PDO;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * The bulk upsert statement on SQLite, built through MagicUpsertStatement and
 * run against an in-memory SQLite database.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
 */
#[RequiresPhpExtension('pdo_sqlite')]
final class MagicSqliteUpsertStatementTest extends TestCase {

	private const TABLE = 'oc_openregister_table_1_2';

	private const COLUMNS = ['_uuid', '_created', '_updated', '_version', '_owner', '_organisation', '_slug', 'title'];

	/**
	 * The in-memory database.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * Create the table with a unique `_uuid`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->pdo->exec(
			'CREATE TABLE "'.self::TABLE.'" (id INTEGER PRIMARY KEY, "_uuid" TEXT NOT NULL UNIQUE, "_created" TEXT, "_updated" TEXT,'
			.' "_version" TEXT, "_owner" TEXT, "_organisation" TEXT, "_slug" TEXT, "title" TEXT)'
		);
	}//end setUp()

	/**
	 * The statement is SQLite's ON CONFLICT form, without MySQL's or PostgreSQL's dialect.
	 *
	 * @return void
	 */
	public function testTheStatementIsSqlitesOnConflictForm(): void {
		$sql = $this->statement(freezeSlug: false);

		$this->assertStringContainsString('ON CONFLICT (_uuid) DO UPDATE SET', $sql);
		$this->assertStringContainsString('"_updated" = CURRENT_TIMESTAMP', $sql);
		$this->assertStringContainsString('"title" = excluded."title"', $sql);
		$this->assertStringContainsString('"'.self::TABLE.'"."title" IS NOT excluded."title"', $sql);
		$this->assertStringNotContainsString('DUPLICATE', $sql);
		$this->assertStringNotContainsString('NOW()', $sql);
		$this->assertStringNotContainsString('::text', $sql);
		foreach (MagicUpsertStatement::COLUMNS_KEPT_ON_UPDATE as $kept) {
			$this->assertStringNotContainsString('"'.$kept.'" = ', $sql);
		}
	}//end testTheStatementIsSqlitesOnConflictForm()

	/**
	 * New rows are stored.
	 *
	 * @return void
	 */
	public function testNewRowsAreStored(): void {
		$this->upsert(row: $this->row(uuid: 'a', title: 'First'));
		$this->upsert(row: $this->row(uuid: 'b', title: 'Second'));

		$titles = $this->pdo->query('SELECT "_uuid", "title" FROM "'.self::TABLE.'" ORDER BY "_uuid"')->fetchAll(PDO::FETCH_KEY_PAIR);
		$this->assertSame(['a' => 'First', 'b' => 'Second'], $titles);
	}//end testNewRowsAreStored()

	/**
	 * A changed row takes the new value, keeps its kept columns and is touched.
	 *
	 * @return void
	 */
	public function testAChangedRowIsUpdatedAndKeepsItsKeptColumns(): void {
		$this->upsert(row: $this->row(uuid: 'a', title: 'First'));
		$this->pdo->exec('UPDATE "'.self::TABLE.'" SET "_updated" = \'2000-01-01 00:00:00\'');

		$changed = ['_created' => '2026-12-27 10:00:00', '_version' => '9.9.9', '_owner' => 'bob', '_organisation' => 'org-2', 'title' => 'Renamed'];
		$this->upsert(row: array_merge($this->row(uuid: 'a', title: 'First'), $changed));

		$stored = $this->stored(uuid: 'a');
		$this->assertSame('Renamed', $stored['title']);
		$this->assertSame('2026-01-01 00:00:00', $stored['_created']);
		$this->assertSame('1.0.0', $stored['_version']);
		$this->assertSame('alice', $stored['_owner']);
		$this->assertSame('org-1', $stored['_organisation']);
		$this->assertNotSame('2000-01-01 00:00:00', $stored['_updated']);
	}//end testAChangedRowIsUpdatedAndKeepsItsKeptColumns()

	/**
	 * An unchanged row is not rewritten, so its `_updated` stays.
	 *
	 * @return void
	 */
	public function testAnUnchangedRowKeepsItsUpdated(): void {
		$this->upsert(row: $this->row(uuid: 'a', title: 'First'));
		$this->pdo->exec('UPDATE "'.self::TABLE.'" SET "_updated" = \'2000-01-01 00:00:00\'');

		$this->upsert(row: $this->row(uuid: 'a', title: 'First'));

		$this->assertSame('2000-01-01 00:00:00', $this->stored(uuid: 'a')['_updated']);
	}//end testAnUnchangedRowKeepsItsUpdated()

	/**
	 * A frozen slug keeps a stored slug, and fills an empty one.
	 *
	 * @return void
	 */
	public function testAFrozenSlugKeepsTheStoredSlug(): void {
		$this->upsert(row: $this->row(uuid: 'a', title: 'First'));
		$this->upsert(row: array_merge($this->row(uuid: 'a', title: 'First'), ['_slug' => 'other']), freezeSlug: true);
		$this->assertSame('first', $this->stored(uuid: 'a')['_slug']);

		$this->pdo->exec('UPDATE "'.self::TABLE.'" SET "_slug" = \'\'');
		$this->upsert(row: array_merge($this->row(uuid: 'a', title: 'First'), ['_slug' => 'filled']), freezeSlug: true);
		$this->assertSame('filled', $this->stored(uuid: 'a')['_slug']);
	}//end testAFrozenSlugKeepsTheStoredSlug()

	/**
	 * The statement for one row.
	 *
	 * @param bool $freezeSlug Whether a stored slug is kept.
	 *
	 * @return string
	 */
	private function statement(bool $freezeSlug): string {
		$run = new MagicUpsertChunkRun(tableName: 'openregister_table_1_2', chunkNumber: 0);
		$run->isSqlite      = true;
		$run->fullTableName = self::TABLE;
		$run->columns       = self::COLUMNS;
		$run->freezeSlug    = $freezeSlug;

		$placeholders = '('.implode(', ', array_fill(0, count(self::COLUMNS), '?')).')';

		return (new MagicUpsertStatement())->sql(run: $run, valuesClause: $placeholders);
	}//end statement()

	/**
	 * Run the upsert for one row.
	 *
	 * @param array<string, string> $row        The row, by column.
	 * @param bool                  $freezeSlug Whether a stored slug is kept.
	 *
	 * @return void
	 */
	private function upsert(array $row, bool $freezeSlug=false): void {
		$values = [];
		foreach (self::COLUMNS as $column) {
			$values[] = $row[$column];
		}

		$this->pdo->prepare($this->statement(freezeSlug: $freezeSlug))->execute($values);
	}//end upsert()

	/**
	 * A row as a bulk save writes it.
	 *
	 * @param string $uuid  The uuid.
	 * @param string $title The title.
	 *
	 * @return array<string, string>
	 */
	private function row(string $uuid, string $title): array {
		return [
			'_uuid' => $uuid, '_created' => '2026-01-01 00:00:00', '_updated' => '2026-01-01 00:00:00', '_version' => '1.0.0',
			'_owner' => 'alice', '_organisation' => 'org-1', '_slug' => strtolower($title), 'title' => $title,
		];
	}//end row()

	/**
	 * The stored row.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return array<string, mixed>
	 */
	private function stored(string $uuid): array {
		$query = $this->pdo->prepare('SELECT * FROM "'.self::TABLE.'" WHERE "_uuid" = ?');
		$query->execute([$uuid]);

		return $query->fetch(PDO::FETCH_ASSOC);
	}//end stored()

	/**
	 * A run over the test table with the given columns.
	 *
	 * @param list<string> $columns The columns written.
	 *
	 * @return MagicUpsertChunkRun
	 */
	private static function chunkRun(array $columns): MagicUpsertChunkRun {
		$run = new MagicUpsertChunkRun(tableName: 'openregister_table_1_2', chunkNumber: 1);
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
	public function testAFrozenSlugIsKeptInTheUpdateAndTheComparison(): void {
		$frozen = (new MagicSqliteUpsertStatement(run: self::chunkRun(['_uuid', '_slug']), freezeSlug: true))->sql(valuesClause: '(?, ?)');
		$keep   = 'COALESCE(NULLIF("oc_openregister_table_1_2"."_slug", \'\'), excluded."_slug")';

		$this->assertStringContainsString('"_slug" = ' . $keep, $frozen);
		$this->assertStringContainsString('"oc_openregister_table_1_2"."_slug" IS NOT ' . $keep, $frozen);

		$free = (new MagicSqliteUpsertStatement(run: self::chunkRun(['_uuid', '_slug']), freezeSlug: false))->sql(valuesClause: '(?, ?)');
		$this->assertStringContainsString('"_slug" = excluded."_slug"', $free);
		$this->assertStringNotContainsString('COALESCE', $free);
	}//end testAFrozenSlugIsKeptInTheUpdateAndTheComparison()

	/**
	 * Run on SQLite: an unchanged row keeps its _updated, a changed one is updated, _created and a frozen slug stay.
	 *
	 * @return void
	 */
	public function testSqliteRunsTheStatementAsDescribed(): void {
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
