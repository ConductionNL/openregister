<?php

/**
 * Tail tests for the UNION order: tied rows and an unknown underscored key.
 *
 * Rows equal on every order key keep the order they arrived in; and a key
 * that starts with `_` but names no metadata column cannot be named in a
 * single table's `_order`, so it is left out there as the UNION leaves it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSequentialOrder;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(MagicUnionOrder::class)]
#[CoversClass(MagicSequentialOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrderParameter::class)]
final class MagicUnionOrderTiesTailTest extends TestCase {

	public function testRowsTiedOnEveryKeyKeepTheirArrivalOrder(): void {
		$keys = [['row' => 'title', 'sql' => '`title`', 'dir' => 'ASC']];
		$rows = [['id' => 1, 'title' => 'Gelijk'], ['id' => 2, 'title' => 'Gelijk'], ['id' => 3, 'title' => 'Gelijk']];

		$sorted = (new MagicUnionOrder(isPostgres: false))->sorted(rows: $rows, orderKeys: $keys);

		$this->assertSame([1, 2, 3], array_column($sorted, 'id'));
	}

	public function testAnUnderscoredKeyNamingNoMetadataColumnIsLeftOutOfTheTableOrder(): void {
		$order = (new MagicSequentialOrder(['_order' => ['_onbekend' => 'desc']]))->tableOrder();

		$this->assertSame(['@self.uuid' => 'ASC'], $order);
	}
}
