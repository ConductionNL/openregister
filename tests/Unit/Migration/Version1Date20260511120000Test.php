<?php

/**
 * Unit tests for Version1Date20260511120000: the notification dispatch log.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260511120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The dispatch log is created once, with one row per notification and idempotency key.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260511120000
 */
class Version1Date20260511120000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_notif_dispatch_log';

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

		$this->assertSame($schema, (new Version1Date20260511120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));

		$this->assertSame(['id', 'notification_slug', 'idempotency_key', 'dispatched_at'], array_keys($columns));
		$this->assertTrue($columns['id']['autoincrement']);
		$this->assertSame(512, $columns['idempotency_key']['length']);
		$this->assertTrue($columns['dispatched_at']['notnull']);
		$this->assertSame(
			[
				'idx_or_ndl_slug_key' => ['notification_slug', 'idempotency_key'],
			],
			$unique
		);
		$this->assertSame(
			[
				'idx_or_ndl_dispatched_at' => ['dispatched_at'],
			],
			$index
		);
	}

	public function testAPresentTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new Version1Date20260511120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
