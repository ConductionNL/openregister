<?php

/**
 * Unit tests for Version1Date20260430160000: the processing activities (verwerkingsactiviteiten) table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260430160000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Created once with the register's columns and lookup indexes; left alone when present.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260430160000
 */
class Version1Date20260430160000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_verwerkingsactiviteiten';

	public function testTheTableIsCreatedWithItsColumnsAndIndexes(): void {
		$columns = [];
		$indexes = [];
		$table   = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options = []) use (&$columns) {
			$columns[$name] = ['type' => $type] + $options;
			return $this->createColumnMock();
		});
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
		$table->method('addUniqueIndex')->willReturnCallback(function (array $cols, string $index) use (&$indexes, $table) {
			$indexes[$index] = [true, $cols];
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $index) use (&$indexes, $table) {
			$indexes[$index] = [false, $cols];
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with(self::TABLE)->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with(self::TABLE)->willReturn($table);

		$this->assertSame($schema, (new Version1Date20260430160000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));

		$this->assertCount(20, $columns);
		$this->assertSame('concept', $columns['status']['default']);
		$this->assertTrue($columns['doelbinding']['notnull']);
		$this->assertTrue($columns['rechtsgrond']['notnull']);
		$this->assertFalse($columns['beschrijving']['notnull']);
		$this->assertArrayHasKey('doorgifte_buiten_eu', $columns);
		$this->assertArrayHasKey('contactgegevens_fg', $columns);
		$this->assertSame(
			[
				'idx_vrw_uuid'         => [true, ['uuid']],
				'idx_vrw_code'         => [false, ['code']],
				'idx_vrw_organisation' => [false, ['organisation_id']],
				'idx_vrw_status'       => [false, ['status']],
			],
			$indexes
		);
	}

	public function testAPresentTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new Version1Date20260430160000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
