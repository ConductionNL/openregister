<?php

/**
 * The stored and incoming value of a column in one bulk upsert statement.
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

use OCA\OpenRegister\Db\MagicMapper\UpsertColumnTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\UpsertColumnTarget::class)]
class UpsertColumnTargetTest extends TestCase {

	/**
	 * On PostgreSQL the stored value is qualified by the table and the incoming one is EXCLUDED.
	 *
	 * @return void
	 */
	public function testPostgresQualifiesTheStoredValueAndReadsExcluded(): void {
		$target = new UpsertColumnTarget(postgresTable: 'oc_t', freezeSlug: false);

		self::assertSame(expected: '"oc_t"."_name"', actual: $target->stored(column: '_name'));
		self::assertSame(expected: 'EXCLUDED."_name"', actual: $target->fresh(column: '_name'));
		self::assertTrue(condition: $target->isPostgres());
	}

	/**
	 * On MySQL/MariaDB the stored value is the bare column and the incoming one is VALUES().
	 *
	 * @return void
	 */
	public function testMysqlUsesTheBareColumnAndValues(): void {
		$target = new UpsertColumnTarget(postgresTable: null, freezeSlug: false);

		self::assertSame(expected: '`_name`', actual: $target->stored(column: '_name'));
		self::assertSame(expected: 'VALUES(`_name`)', actual: $target->fresh(column: '_name'));
		self::assertFalse(condition: $target->isPostgres());
	}

	/**
	 * A frozen slug keeps a stored, non-empty slug on both platforms.
	 *
	 * @return void
	 */
	public function testFrozenSlugKeepsTheStoredSlug(): void {
		$pg = new UpsertColumnTarget(postgresTable: 'oc_t', freezeSlug: true);
		$my = new UpsertColumnTarget(postgresTable: null, freezeSlug: true);

		self::assertSame(expected: 'COALESCE(NULLIF("oc_t"."_slug", \'\'), EXCLUDED."_slug")', actual: $pg->fresh(column: '_slug'));
		self::assertSame(expected: "COALESCE(NULLIF(`_slug`, ''), VALUES(`_slug`))", actual: $my->fresh(column: '_slug'));
	}

	/**
	 * Freezing touches only `_slug`, and an unfrozen slug is written as it comes.
	 *
	 * @return void
	 */
	public function testFreezingTouchesOnlyTheSlug(): void {
		$frozen   = new UpsertColumnTarget(postgresTable: null, freezeSlug: true);
		$unfrozen = new UpsertColumnTarget(postgresTable: null, freezeSlug: false);

		self::assertSame(expected: 'VALUES(`_name`)', actual: $frozen->fresh(column: '_name'));
		self::assertSame(expected: 'VALUES(`_slug`)', actual: $unfrozen->fresh(column: '_slug'));
	}
}//end class
