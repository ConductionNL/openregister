<?php

/**
 * A related-row target reads its storage shape and text columns from its storage layout.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Service\Query\RelatedRowExistsClause;
use OCA\OpenRegister\Service\Query\RelatedRowSqlTarget;
use OCA\OpenRegister\Service\Query\RelatedRowStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelatedRowStorage::class)]
#[CoversClass(RelatedRowSqlTarget::class)]
final class RelatedRowStorageTest extends TestCase {

	public function testWithoutALayoutATargetIsJsonWithNoTextColumns(): void {
		$target = new RelatedRowSqlTarget(engine: 'pgsql', table: 'oc_t', outerAlias: 'o');

		$this->assertSame(RelatedRowExistsClause::STORAGE_JSON, $target->storage);
		$this->assertSame([], $target->textColumns);
		$this->assertFalse($target->ordersAsTyped(field: 'age'));
	}

	public function testAColumnLayoutOrdersNonTextColumnsByTheirOwnType(): void {
		$target = new RelatedRowSqlTarget(
			engine: 'pgsql',
			table: 'oc_t',
			outerAlias: 'o',
			layout: new RelatedRowStorage(shape: RelatedRowExistsClause::STORAGE_COLUMNS, textColumns: ['code'])
		);

		$this->assertSame(RelatedRowExistsClause::STORAGE_COLUMNS, $target->storage);
		$this->assertSame(['code'], $target->textColumns);
		$this->assertTrue($target->ordersAsTyped(field: 'age'));
		$this->assertFalse($target->ordersAsTyped(field: 'code'));
	}
}
