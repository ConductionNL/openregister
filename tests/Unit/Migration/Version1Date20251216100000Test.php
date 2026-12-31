<?php

/**
 * Unit tests for Version1Date20251216100000: the webhook logs table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251216100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The webhook log table is created once, with its retry indexes and a cascade to its webhook.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20251216100000
 */
class Version1Date20251216100000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_webhook_logs';

	/**
	 * Columns added, name => options with the type under `type`.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $columns = [];

	/**
	 * Plain indexes added, name => columns.
	 *
	 * @var array<string, list<string>>
	 */
	private array $indexes = [];

	/**
	 * The info lines written.
	 *
	 * @var list<string>
	 */
	private array $lines = [];

	/**
	 * Run the step on a schema with or without the table.
	 *
	 * @param bool   $exists Whether the table exists.
	 * @param object $table  The table the schema creates.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null}
	 */
	private function migrate(bool $exists, object $table): array {
		$creates = $this->once();
		if ($exists === true) {
			$creates = $this->never();
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with(self::TABLE)->willReturn($exists);
		$schema->expects($creates)->method('createTable')->with(self::TABLE)->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $line): void {
			$this->lines[] = $line;
		});

		return [$schema, (new Version1Date20251216100000())->changeSchema($output, static fn () => $schema, [])];
	}

	private function recordingTable(): object {
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options = []) {
			$this->columns[$name] = ['type' => $type] + $options;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $index) use ($table) {
			$this->indexes[$index] = $cols;
			return $table;
		});
		$table->expects($this->never())->method('addUniqueIndex');

		return $table;
	}

	public function testTheLogTableIsCreatedWithItsRetryIndexesAndCascade(): void {
		$table = $this->recordingTable();
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
		$table->expects($this->once())->method('addForeignKeyConstraint')
			->with('openregister_webhooks', ['webhook_id'], ['id'], ['onDelete' => 'CASCADE']);

		[$schema, $result] = $this->migrate(exists: false, table: $table);

		$this->assertSame($schema, $result);
		$this->assertCount(14, $this->columns);
		$this->assertSame('POST', $this->columns['method']['default']);
		$this->assertFalse($this->columns['success']['default']);
		$this->assertSame(1, $this->columns['attempt']['default']);
		$this->assertSame(1024, $this->columns['url']['length']);
		$this->assertFalse($this->columns['next_retry_at']['notnull']);
		$this->assertSame(
			[
				'openregister_webhook_logs_webhook_id' => ['webhook_id'],
				'openregister_webhook_logs_success'    => ['success'],
				'openregister_webhook_logs_next_retry' => ['next_retry_at'],
				'openregister_webhook_logs_created'    => ['created'],
			],
			$this->indexes
		);
	}

	public function testAPresentTableIsLeftAlone(): void {
		[$schema, $result] = $this->migrate(exists: true, table: $this->createTableMock());

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->columns);
	}
}
