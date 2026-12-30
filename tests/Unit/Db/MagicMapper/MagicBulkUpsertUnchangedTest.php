<?php

/**
 * An identical row in a bulk upsert is not stamped, so it reads back as unchanged.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkUpsertSql;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkUpsertSql::class)]
class MagicBulkUpsertUnchangedTest extends TestCase {

	/**
	 * PostgreSQL compares every overwritten column as text (json has no equality operator).
	 *
	 * @return void
	 */
	public function testPostgresPredicateComparesEveryColumnAsText(): void {
		$sql = MagicBulkUpsertSql::changedPredicate(columns: ['_name', '_data'], isPostgres: true, fullTableName: 'oc_t', freezeSlug: false);

		self::assertSame(
			expected: '(("oc_t"."_name")::text IS DISTINCT FROM (EXCLUDED."_name")::text OR ("oc_t"."_data")::text IS DISTINCT FROM (EXCLUDED."_data")::text)',
			actual: $sql
		);
	}

	/**
	 * MySQL compares with the null-safe <=> operator.
	 *
	 * @return void
	 */
	public function testMysqlPredicateIsNullSafe(): void {
		$sql = MagicBulkUpsertSql::changedPredicate(columns: ['_name'], isPostgres: false, fullTableName: 'oc_t', freezeSlug: false);

		self::assertSame(expected: '(NOT (`_name` <=> VALUES(`_name`)))', actual: $sql);
	}

	/**
	 * A frozen slug is compared with the value the update would write.
	 *
	 * @return void
	 */
	public function testFrozenSlugComparesTheValueTheUpdateWouldWrite(): void {
		$pg = MagicBulkUpsertSql::changedPredicate(columns: ['_slug'], isPostgres: true, fullTableName: 'oc_t', freezeSlug: true);
		$my = MagicBulkUpsertSql::changedPredicate(columns: ['_slug'], isPostgres: false, fullTableName: 'oc_t', freezeSlug: true);

		self::assertStringContainsString(needle: 'COALESCE(NULLIF("oc_t"."_slug", \'\'), EXCLUDED."_slug")', haystack: $pg);
		self::assertSame(expected: "(NOT (`_slug` <=> COALESCE(NULLIF(`_slug`, ''), VALUES(`_slug`))))", actual: $my);
	}

	/**
	 * Without columns to compare there is no predicate.
	 *
	 * @return void
	 */
	public function testNoColumnsMeansNoPredicate(): void {
		$sql = MagicBulkUpsertSql::changedPredicate(columns: [], isPostgres: true, fullTableName: 'oc_t', freezeSlug: false);

		self::assertSame(expected: '', actual: $sql);
	}

	/**
	 * The MySQL stamp keeps the stored `_updated` when nothing changed.
	 *
	 * @return void
	 */
	public function testMysqlTouchKeepsTheStoredStampWhenNothingChanged(): void {
		$guarded = MagicBulkUpsertSql::conditionalTouchClause(changed: '(X)');

		self::assertSame(expected: '`_updated` = IF((X), NOW(), `_updated`)', actual: $guarded);
		self::assertSame(expected: '`_updated` = NOW()', actual: MagicBulkUpsertSql::conditionalTouchClause(changed: ''));
	}
}//end class
