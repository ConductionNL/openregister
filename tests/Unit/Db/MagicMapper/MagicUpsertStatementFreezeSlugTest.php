<?php

/**
 * Direct tests of MagicUpsertStatement::sql reading the managed-slug flag from the chunk run.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkUpsertSql;
use OCA\OpenRegister\Db\MagicMapper\MagicUpsertChunkRun;
use OCA\OpenRegister\Db\MagicMapper\MagicUpsertStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A managed slug, flagged on the run, is kept on conflict; an unmanaged one is overwritten.
 */
#[CoversClass(MagicUpsertStatement::class)]
#[UsesClass(MagicUpsertChunkRun::class)]
#[UsesClass(MagicBulkUpsertSql::class)]
class MagicUpsertStatementFreezeSlugTest extends TestCase {

	/**
	 * The statement of a one-row chunk with a slug and a title.
	 *
	 * @param bool $postgres   Whether the database is PostgreSQL.
	 * @param bool $freezeSlug Whether the table's slug is managed.
	 *
	 * @return string The statement.
	 */
	private function statement(bool $postgres, bool $freezeSlug): string {
		$run = new MagicUpsertChunkRun(tableName: 'openregister_table_1_2', chunkNumber: 1);
		$run->fullTableName = 'oc_openregister_table_1_2';
		$run->isPostgres = $postgres;
		$run->freezeSlug = $freezeSlug;
		$run->columns = ['_uuid', '_slug', 'title'];

		return (new MagicUpsertStatement())->sql(run: $run, valuesClause: '(?, ?, ?)');
	}

	/**
	 * @return array<string, array{0: bool}> The two dialects.
	 */
	public static function dialects(): array {
		return ['mysql' => [false], 'postgres' => [true]];
	}

	/**
	 * A run that is not flagged leaves the slug free to be rewritten.
	 *
	 * @param bool $postgres Whether the database is PostgreSQL.
	 *
	 * @return void
	 */
	#[DataProvider('dialects')]
	public function testRunDefaultsToAnUnmanagedSlug(bool $postgres): void {
		$run = new MagicUpsertChunkRun(tableName: 'openregister_table_1_2', chunkNumber: 1);
		$run->fullTableName = 'oc_openregister_table_1_2';
		$run->isPostgres = $postgres;
		$run->columns = ['_uuid', '_slug', 'title'];

		$this->assertFalse($run->freezeSlug);
		$this->assertStringContainsString(
			MagicBulkUpsertSql::updateClause(column: '_slug', isPostgres: $postgres),
			(new MagicUpsertStatement())->sql(run: $run, valuesClause: '(?, ?, ?)')
		);
	}

	/**
	 * A managed slug keeps its stored value on conflict, in both dialects.
	 *
	 * @param bool $postgres Whether the database is PostgreSQL.
	 *
	 * @return void
	 */
	#[DataProvider('dialects')]
	public function testManagedSlugIsFrozen(bool $postgres): void {
		$sql = $this->statement(postgres: $postgres, freezeSlug: true);

		$this->assertStringContainsString(
			MagicBulkUpsertSql::frozenSlugClause(isPostgres: $postgres, fullTableName: 'oc_openregister_table_1_2'),
			$sql
		);
		$this->assertStringNotContainsString(MagicBulkUpsertSql::updateClause(column: '_slug', isPostgres: $postgres), $sql);
	}

	/**
	 * An unmanaged slug is overwritten like any other column.
	 *
	 * @param bool $postgres Whether the database is PostgreSQL.
	 *
	 * @return void
	 */
	#[DataProvider('dialects')]
	public function testUnmanagedSlugIsUpdated(bool $postgres): void {
		$sql = $this->statement(postgres: $postgres, freezeSlug: false);

		$this->assertStringContainsString(MagicBulkUpsertSql::updateClause(column: '_slug', isPostgres: $postgres), $sql);
		$this->assertStringNotContainsString('COALESCE(NULLIF(', $sql);
		$this->assertStringContainsString(MagicBulkUpsertSql::updateClause(column: 'title', isPostgres: $postgres), $sql);
	}
}
