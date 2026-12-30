<?php

/**
 * Unit tests for Version1Date20261114170013: the calendar flow trigger moments table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\TargetedMigrationStep;
use OCA\OpenRegister\Migration\Version1Date20261114170013;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Created once with its unique trigger index; a present table is left alone.
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261114170013::class)]
#[UsesClass(\OCA\OpenRegister\Migration\TargetedMigrationStep::class)]
class Version1Date20261114170013Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheStepIsTargeted(): void {
		$this->assertInstanceOf(TargetedMigrationStep::class, new Version1Date20261114170013());
	}

	public function testTheTableIsCreatedWithItsIndexes(): void {
		$table = $this->createTableMock();
		$table->expects($this->exactly(9))->method('addColumn');
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
		$table->expects($this->once())->method('addUniqueIndex')->with(['flow_uuid', 'node_id', 'object_uuid'], 'or_flowmoment_trigger_obj_uq');
		$table->expects($this->exactly(2))->method('addIndex');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flow_moments')->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with('openregister_flow_moments')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20261114170013())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testEveryColumnAndIndexIsCreatedExactlyAsBefore(): void {
		$columns = [];
		$indexes = [];
		$table   = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$columns) {
				$columns[] = [$name, $type, $options];
				return $this->createColumnMock();
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $fields, string $name) use (&$indexes, $table) {
				$indexes[] = [$fields, $name];
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->method('createTable')->willReturn($table);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Created openregister_flow_moments for calendar flow triggers.');

		(new Version1Date20261114170013())->changeSchema($output, static fn () => $schema, []);

		$this->assertSame(
			[
				['id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				['flow_uuid', Types::STRING, ['notnull' => true, 'length' => 64]],
				['node_id', Types::STRING, ['notnull' => true, 'length' => 64]],
				['object_uuid', Types::STRING, ['notnull' => true, 'length' => 64]],
				['date_value', Types::STRING, ['notnull' => true, 'length' => 64]],
				['due_at', Types::DATETIME, ['notnull' => true]],
				['fired_at', Types::DATETIME, ['notnull' => false]],
				['run_uuid', Types::STRING, ['notnull' => false, 'length' => 64]],
				['skipped', Types::BOOLEAN, ['notnull' => false, 'default' => false]],
			],
			$columns
		);
		$this->assertSame([[['fired_at', 'due_at'], 'or_flowmoment_due_idx'], [['object_uuid'], 'or_flowmoment_object_idx']], $indexes);
	}

	public function testAPresentTableIsLeftAloneAndTheSchemaHandedBack(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flow_moments')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new Version1Date20261114170013())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
