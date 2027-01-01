<?php

/**
 * OpenRegister SQLite upsert statement: the exact SQL text of the insert, the conflict update and the guard
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSqliteUpsertStatement;
use OCA\OpenRegister\Db\MagicMapper\MagicUpsertChunkRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSqliteUpsertStatement::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUpsertChunkRun::class)]
class MagicSqliteUpsertStatementSqlTest extends TestCase {

	/**
	 * A chunk run over a table and its columns.
	 *
	 * @param list<string> $columns The columns of the insert.
	 *
	 * @return MagicUpsertChunkRun
	 */
	private static function chunk(array $columns): MagicUpsertChunkRun {
		$run = new MagicUpsertChunkRun(tableName: 'or_cases', chunkNumber: 1);
		$run->fullTableName = 'oc_or_cases';
		$run->columns = $columns;

		return $run;
	}//end chunk()

	public function testTheStatementInsertsAndUpdatesOnAUuidConflict(): void {
		$sql = (new MagicSqliteUpsertStatement(run: self::chunk(['_uuid', '_created', 'title']), freezeSlug: false))->sql(valuesClause: '(?, ?, ?)');

		$this->assertSame(
			'INSERT INTO "oc_or_cases" ("_uuid", "_created", "title") VALUES (?, ?, ?)'
			. ' ON CONFLICT (_uuid) DO UPDATE SET "title" = excluded."title"'
			. ' WHERE ("oc_or_cases"."title" IS NOT excluded."title")',
			$sql
		);
	}//end testTheStatementInsertsAndUpdatesOnAUuidConflict()

	public function testTheKeptColumnsAreNeverOverwrittenOnUpdate(): void {
		$columns = ['_uuid', '_created', '_version', '_owner', '_organisation', 'title'];
		$sql     = (new MagicSqliteUpsertStatement(run: self::chunk($columns), freezeSlug: false))->sql(valuesClause: '(?)');
		$update  = substr($sql, (strpos($sql, 'DO UPDATE SET ') + strlen('DO UPDATE SET ')));

		$this->assertSame('"title" = excluded."title" WHERE ("oc_or_cases"."title" IS NOT excluded."title")', $update);
	}//end testTheKeptColumnsAreNeverOverwrittenOnUpdate()

	public function testTheUpdatedColumnIsStampedButNeverCountsAsAChange(): void {
		$sql = (new MagicSqliteUpsertStatement(run: self::chunk(['_uuid', '_updated', 'title']), freezeSlug: false))->sql(valuesClause: '(?)');

		$this->assertStringContainsString('"_updated" = CURRENT_TIMESTAMP, "title" = excluded."title"', $sql);
		$this->assertStringNotContainsString('"_updated" IS NOT', $sql);
	}//end testTheUpdatedColumnIsStampedButNeverCountsAsAChange()

	public function testTheChangedGuardListsEveryUpdatedColumnWithOr(): void {
		$sql = (new MagicSqliteUpsertStatement(run: self::chunk(['_uuid', 'title', 'status']), freezeSlug: false))->sql(valuesClause: '(?)');

		$this->assertStringEndsWith(
			' WHERE ("oc_or_cases"."title" IS NOT excluded."title" OR "oc_or_cases"."status" IS NOT excluded."status")',
			$sql
		);
	}//end testTheChangedGuardListsEveryUpdatedColumnWithOr()

	public function testARunWithNothingToChangeHasNoGuard(): void {
		$sql = (new MagicSqliteUpsertStatement(run: self::chunk(['_uuid', '_created', '_updated']), freezeSlug: false))->sql(valuesClause: '(?)');

		$this->assertStringNotContainsString(' WHERE ', $sql);
		$this->assertStringEndsWith('DO UPDATE SET "_updated" = CURRENT_TIMESTAMP', $sql);
	}//end testARunWithNothingToChangeHasNoGuard()

	public function testAFrozenSlugKeepsTheStoredSlugWhenItIsNotEmpty(): void {
		$sql = (new MagicSqliteUpsertStatement(run: self::chunk(['_uuid', '_slug']), freezeSlug: true))->sql(valuesClause: '(?)');

		$kept = 'COALESCE(NULLIF("oc_or_cases"."_slug", \'\'), excluded."_slug")';
		$this->assertStringContainsString('"_slug" = ' . $kept, $sql);
		$this->assertStringContainsString('"oc_or_cases"."_slug" IS NOT ' . $kept, $sql);
	}//end testAFrozenSlugKeepsTheStoredSlugWhenItIsNotEmpty()

	public function testAnUnfrozenSlugTakesTheIncomingValue(): void {
		$sql = (new MagicSqliteUpsertStatement(run: self::chunk(['_uuid', '_slug']), freezeSlug: false))->sql(valuesClause: '(?)');

		$this->assertStringContainsString('"_slug" = excluded."_slug"', $sql);
		$this->assertStringNotContainsString('COALESCE', $sql);
	}//end testAnUnfrozenSlugTakesTheIncomingValue()

	public function testFreezingTheSlugLeavesOtherColumnsAlone(): void {
		$sql = (new MagicSqliteUpsertStatement(run: self::chunk(['_uuid', 'title']), freezeSlug: true))->sql(valuesClause: '(?)');

		$this->assertStringContainsString('"title" = excluded."title"', $sql);
		$this->assertStringNotContainsString('COALESCE', $sql);
	}//end testFreezingTheSlugLeavesOtherColumnsAlone()
}//end class
