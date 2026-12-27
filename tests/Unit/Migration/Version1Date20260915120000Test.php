<?php

/**
 * Unit tests for Version1Date20260915120000: the timeline, reference-pattern and text-block tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260915120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Each of the five tables is created with its key and indexes when absent, and left alone when present.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915120000
 * @uses   \OCA\OpenRegister\Migration\TargetedMigrationStep
 */
class Version1Date20260915120000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_timeline_entries',
		'openregister_timeline_kinds',
		'openregister_reference_patterns',
		'openregister_entry_references',
		'openregister_text_blocks',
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

		$result = (new Version1Date20260915120000())->changeSchema($output, static fn () => $schema, []);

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

	public function testAnEmptyDatabaseGetsAllFiveTables(): void {
		[$schema, $result, $lines] = $this->migrate(present: []);

		$this->assertSame($schema, $result);
		$this->assertSame(self::TABLES, array_keys($this->created));
		$this->assertCount(5, $lines);
		foreach ($this->created as $table) {
			$this->assertSame(['id'], $table['primary']);
		}
	}

	public function testTheTimelineEntriesCarryTheirReadIndexes(): void {
		$this->migrate(present: []);
		$entries = $this->created['openregister_timeline_entries'];

		$this->assertCount(23, $entries['columns']);
		$this->assertContains('comment_id', $entries['columns']);
		$this->assertContains('siblings', $entries['columns']);
		$this->assertSame(['idx_or_tlentry_uuid' => ['uuid'], 'idx_or_tlentry_comment' => ['comment_id']], $entries['unique']);
		$this->assertSame(
			[
				'idx_or_tlentry_object'   => ['object_uuid', 'pinned', 'created'],
				'idx_or_tlentry_vis'      => ['visibility', 'created'],
				'idx_or_tlentry_followup' => ['kind', 'follow_up'],
				'idx_or_tlentry_author'   => ['author'],
			],
			$entries['index']
		);
	}

	public function testKindsPatternsReferencesAndBlocksCarryTheirKeys(): void {
		$this->migrate(present: []);

		$this->assertSame(['idx_or_tlkind_slug' => ['slug']], $this->created['openregister_timeline_kinds']['unique']);
		$this->assertSame(['idx_or_tlkind_scope' => ['register', 'schema']], $this->created['openregister_timeline_kinds']['index']);
		$this->assertSame(['idx_or_refpat_slug' => ['slug']], $this->created['openregister_reference_patterns']['unique']);
		$this->assertSame(['idx_or_refpat_enabled' => ['enabled']], $this->created['openregister_reference_patterns']['index']);
		$this->assertSame([], $this->created['openregister_entry_references']['unique']);
		$this->assertSame(
			[
				'idx_or_entryref_entry'  => ['entry_uuid'],
				'idx_or_entryref_source' => ['source_uuid'],
				'idx_or_entryref_target' => ['target_uuid'],
			],
			$this->created['openregister_entry_references']['index']
		);
		$this->assertSame(['idx_or_textblock_slug' => ['slug']], $this->created['openregister_text_blocks']['unique']);
		$this->assertSame(
			['idx_or_textblock_scope' => ['register', 'schema'], 'idx_or_textblock_group' => ['group_id']],
			$this->created['openregister_text_blocks']['index']
		);
	}

	public function testOnlyTheMissingTablesAreCreated(): void {
		$present     = ['openregister_timeline_entries', 'openregister_reference_patterns', 'openregister_text_blocks'];
		[, , $lines] = $this->migrate(present: $present);

		$this->assertSame(['openregister_timeline_kinds', 'openregister_entry_references'], array_keys($this->created));
		$this->assertSame(['Created openregister_timeline_kinds table', 'Created openregister_entry_references table'], $lines);
	}

	public function testThePatternsTableIsCreatedEvenWhenTheReferencesExist(): void {
		$this->migrate(present: array_values(array_diff(self::TABLES, ['openregister_reference_patterns'])));

		$this->assertSame(['openregister_reference_patterns'], array_keys($this->created));
	}

	public function testAFullDatabaseIsLeftAlone(): void {
		[$schema, $result, $lines] = $this->migrate(present: self::TABLES);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->created);
		$this->assertSame([], $lines);
	}
}
