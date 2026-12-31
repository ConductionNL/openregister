<?php

/**
 * Unit tests for Version1Date20260106000000: the mappings table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260106000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The mappings table is created with its columns and lookup indexes when absent, and left alone when present.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260106000000
 */
class Version1Date20260106000000CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	public function testTheMappingsTableIsCreatedWithItsLookupIndexes(): void {
		$columns = [];
		$indexes = [];
		$table   = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options = []) use (&$columns) {
			$columns[$name] = ['type' => $type] + $options;
			return $this->createColumnMock();
		});
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
		$table->expects($this->never())->method('addUniqueIndex');
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $index) use (&$indexes, $table) {
			$indexes[$index] = $cols;
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_mappings')->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with('openregister_mappings')->willReturn($table);

		$result = (new Version1Date20260106000000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame(
			[
				'id', 'uuid', 'reference', 'version', 'name', 'description', 'mapping', 'unset', 'cast',
				'pass_through', 'configurations', 'slug', 'organisation', 'created', 'updated',
			],
			array_keys($columns)
		);
		$this->assertSame('0.0.1', $columns['version']['default']);
		$this->assertFalse($columns['pass_through']['default']);
		$this->assertTrue($columns['pass_through']['notnull']);
		$this->assertTrue($columns['id']['autoincrement']);
		$this->assertSame(
			[
				'openreg_mappings_uuid_idx' => ['uuid'],
				'openreg_mappings_name_idx' => ['name'],
				'openreg_mappings_slug_idx' => ['slug'],
				'openreg_mappings_org_idx'  => ['organisation'],
			],
			$indexes
		);
	}

	public function testAPresentTableIsLeftAloneAndSaysSo(): void {
		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $line) use (&$lines): void {
			$lines[] = $line;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new Version1Date20260106000000())->changeSchema($output, static fn () => $schema, []));
		$this->assertCount(1, $lines);
		$this->assertStringContainsString('already exists, skipping', $lines[0]);
	}

	public function testThePostStepReportsTheTableReady(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('mappings table ready'));

		(new Version1Date20260106000000())->postSchemaChange($output, static fn () => null, []);
	}
}
