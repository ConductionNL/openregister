<?php

/**
 * Unit tests for Version1Date20260914210000: the bulk job and bulk job member tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260914210000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Both tables are created with their keys and indexes when absent, and left alone when present.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260914210000
 * @uses   \OCA\OpenRegister\Migration\TargetedMigrationStep
 */
class Version1Date20260914210000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_bulk_jobs',
		'openregister_bulk_job_members',
	];

	/**
	 * Per created table: its columns, primary key, unique and plain indexes.
	 *
	 * @var array<string, array{columns: list<string>, primary: list<string>, unique: array<string, list<string>>, index: array<string, list<string>>}>
	 */
	private array $created = [];

	/**
	 * Run the step on a schema that holds the given tables.
	 *
	 * @param list<string> $present The tables already there.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null, 2: list<string>} The schema, what the step returned and the info lines.
	 */
	private function migrate(array $present): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $present, true));
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable(name: $name));

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $line) use (&$lines): void {
			$lines[] = $line;
		});

		$result = (new Version1Date20260914210000())->changeSchema($output, static fn () => $schema, []);

		return [$schema, $result, $lines];
	}

	private function recordingTable(string $name): object {
		$this->created[$name] = ['columns' => [], 'primary' => [], 'unique' => [], 'index' => []];
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column) use ($name) {
			$this->created[$name]['columns'][] = $column;
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($name, $table) {
			$this->created[$name]['primary'] = $columns;
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->created[$name]['unique'][$index] = $columns;
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->created[$name]['index'][$index] = $columns;
			return $table;
		});

		return $table;
	}

	public function testAnEmptyDatabaseGetsBothTables(): void {
		[$schema, $result, $lines] = $this->migrate(present: []);

		$this->assertSame($schema, $result);
		$this->assertSame(self::TABLES, array_keys($this->created));
		$this->assertSame(['Created openregister_bulk_jobs table', 'Created openregister_bulk_job_members table'], $lines);
	}

	public function testAJobIsFoundByUuidActorAndState(): void {
		$this->migrate(present: []);
		$jobs = $this->created['openregister_bulk_jobs'];

		$this->assertCount(21, $jobs['columns']);
		$this->assertSame(['id'], $jobs['primary']);
		$this->assertSame(['idx_or_bulkjob_uuid' => ['uuid']], $jobs['unique']);
		$this->assertSame(
			['idx_or_bulkjob_actor' => ['started_by', 'state'], 'idx_or_bulkjob_state' => ['state']],
			$jobs['index']
		);
	}

	public function testAnObjectIsAMemberOfAJobOnce(): void {
		$this->migrate(present: []);
		$members = $this->created['openregister_bulk_job_members'];

		$this->assertCount(10, $members['columns']);
		$this->assertSame(['id'], $members['primary']);
		$this->assertSame(['idx_or_bulkmem_unique' => ['job_id', 'object_uuid']], $members['unique']);
		$this->assertSame(
			[
				'idx_or_bulkmem_job'     => ['job_id'],
				'idx_or_bulkmem_outcome' => ['job_id', 'outcome'],
				'idx_or_bulkmem_applied' => ['job_id', 'applied_at'],
			],
			$members['index']
		);
	}

	public function testOnlyTheMissingTableIsCreated(): void {
		[, , $lines] = $this->migrate(present: ['openregister_bulk_jobs']);

		$this->assertSame(['openregister_bulk_job_members'], array_keys($this->created));
		$this->assertSame(['Created openregister_bulk_job_members table'], $lines);
	}

	public function testAFullDatabaseIsLeftAlone(): void {
		[$schema, $result, $lines] = $this->migrate(present: self::TABLES);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->created);
		$this->assertSame([], $lines);
	}
}
