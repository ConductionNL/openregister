<?php

/**
 * DeletedScanTable: the table name and access flags one trash scan reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\DeletedScanTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeletedScanTable::class)]
class DeletedScanTableTest extends TestCase {

	public function testTheBareNameIsTheMagicTableOfTheRegisterAndSchema(): void {
		$scan = new DeletedScanTable(table: ['registerId' => 3, 'schemaId' => 7], access: ['rbac' => true, 'multitenancy' => false]);

		$this->assertSame('openregister_table_3_7', $scan->bareName());
		$this->assertSame(['registerId' => 3, 'schemaId' => 7], $scan->table);
	}

	public function testTheAccessFlagsAreReadBack(): void {
		$scan = new DeletedScanTable(table: ['registerId' => 1, 'schemaId' => 2], access: ['rbac' => false, 'multitenancy' => true]);

		$this->assertFalse($scan->rbac());
		$this->assertTrue($scan->multitenancy());
	}
}
