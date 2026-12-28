<?php

/**
 * Unit tests for Version1Date20260731080000: the flow state table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260731080000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The flow state table is created once, with one row per flow.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260731080000
 */
class Version1Date20260731080000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_flow_state';

	public function testTheTableIsCreatedWithItsKeys(): void {
		$columns = [];
		$unique  = [];
		$index   = [];
		$table   = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options = []) use (&$columns) {
			$columns[$name] = ['type' => $type] + $options;
			return $this->createColumnMock();
		});
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
		$table->method('addUniqueIndex')->willReturnCallback(function (array $cols, string $name) use (&$unique, $table) {
			$unique[$name] = $cols;
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $name) use (&$index, $table) {
			$index[$name] = $cols;
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with(self::TABLE)->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with(self::TABLE)->willReturn($table);

		$this->assertSame($schema, (new Version1Date20260731080000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));

		$this->assertSame(['id', 'flow_id', 'state', 'updated'], array_keys($columns));
		$this->assertTrue($columns['id']['autoincrement']);
		$this->assertSame(64, $columns['flow_id']['length']);
		$this->assertFalse($columns['state']['notnull']);
		$this->assertSame(
			[
				'or_flowstate_flow_uq' => ['flow_id'],
			],
			$unique
		);
		$this->assertSame(
			[],
			$index
		);
	}

	public function testAPresentTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new Version1Date20260731080000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
