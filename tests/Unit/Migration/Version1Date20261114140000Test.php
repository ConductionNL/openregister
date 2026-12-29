<?php

/**
 * Version1Date20261114140000: the harvest-for-apps columns and indexes on sources and sync records.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Migration\Version1Date20261114140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

final class Version1Date20261114140000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testBareTablesGetEveryColumnInOrderAndBothIndexes(): void {
		$added  = [];
		$tables = [];
		foreach (['openregister_sources', 'openregister_sync_records'] as $name) {
			$table = $this->createTableMock();
			$table->method('hasColumn')->willReturn(false);
			$table->method('hasIndex')->willReturn(false);
			$table->method('addColumn')->willReturnCallback(function (string $column) use (&$added, $name) {
				$added[] = $name . '.' . $column;
				return $this->createColumnMock();
			});
			$table->method('addIndex')->willReturnCallback(function (array $over, string $index) use (&$added, $name, $table) {
				$added[] = $name . ' index ' . $index;
				return $table;
			});
			$tables[$name] = $table;
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturnCallback(fn (string $name) => $tables[$name]);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->exactly(2))->method('info');

		$this->assertSame($schema, (new Version1Date20261114140000())->changeSchema($output, static fn () => $schema, []));

		$this->assertSame(
			[
				'openregister_sources.application',
				'openregister_sources.config',
				'openregister_sources.run_as',
				'openregister_sources.schedule',
				'openregister_sources.flow_id',
				'openregister_sources.identity_property',
				'openregister_sources.protected_fields',
				'openregister_sources.provenance',
				'openregister_sources.conflict_rules',
				'openregister_sources.max_items_per_run',
				'openregister_sync_records.conflict_reason',
				'openregister_sync_records.tombstoned',
				'openregister_sync_records.tombstoned_at',
				'openregister_sync_records.last_applied_at',
				'openregister_sync_records.resolutions',
				'openregister_sources index sources_flow_id_idx',
				'openregister_sync_records index sync_rec_tombstoned_idx',
			],
			$added
		);
	}

	public function testAMigratedInstallGetsNothing(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->method('hasIndex')->willReturn(true);
		$table->expects($this->never())->method('addColumn');
		$table->expects($this->never())->method('addIndex');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20261114140000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testWithoutTheTablesNothingIsRead(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->assertSame($schema, (new Version1Date20261114140000())->changeSchema($output, static fn () => $schema, []));
	}
}
