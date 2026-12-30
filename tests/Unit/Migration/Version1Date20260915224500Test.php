<?php

/**
 * Unit tests for Version1Date20260915224500: the configuration set, draft, deployment and value tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260915224500;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Each of the four configuration tables is created with its keys and indexes when absent, and left alone when present.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915224500
 * @uses   \OCA\OpenRegister\Migration\TargetedMigrationStep
 */
class Version1Date20260915224500Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_config_sets',
		'openregister_config_drafts',
		'openregister_config_deployments',
		'openregister_config_values',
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

		$result = (new Version1Date20260915224500())->changeSchema($output, static fn () => $schema, []);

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

	public function testAnEmptyDatabaseGetsAllFourTables(): void {
		[$schema, $result, $lines] = $this->migrate(present: []);

		$this->assertSame($schema, $result);
		$this->assertSame(self::TABLES, array_keys($this->created));
		$this->assertSame(array_map(static fn (string $table): string => 'Created ' . $table . ' table', self::TABLES), $lines);
		foreach ($this->created as $name => $table) {
			$this->assertSame(['id'], $table['primary'], $name);
			$this->assertSame(['uuid'], array_values($table['unique'])[0], $name);
			$this->assertCount(1, $table['unique'], $name);
		}
	}

	public function testEachTableCarriesItsReadIndexes(): void {
		$this->migrate(present: []);

		$this->assertSame(
			['idx_or_cfgset_state' => ['state'], 'idx_or_cfgset_author' => ['created_by', 'state']],
			$this->created['openregister_config_sets']['index']
		);
		$this->assertSame(
			['idx_or_cfgdraft_set' => ['set_uuid'], 'idx_or_cfgdraft_addr' => ['layer', 'config_key']],
			$this->created['openregister_config_drafts']['index']
		);
		$this->assertSame(
			[
				'idx_or_cfgdep_set'      => ['set_uuid'],
				'idx_or_cfgdep_restores' => ['restores_uuid'],
				'idx_or_cfgdep_when'     => ['deployed_at'],
			],
			$this->created['openregister_config_deployments']['index']
		);
		$this->assertSame(
			[
				'idx_or_cfgval_addr' => ['layer', 'layer_ref', 'config_key'],
				'idx_or_cfgval_key'  => ['config_key'],
				'idx_or_cfgval_dep'  => ['deployment_uuid'],
			],
			$this->created['openregister_config_values']['index']
		);
	}

	public function testOnlyTheMissingTablesAreCreated(): void {
		[, , $lines] = $this->migrate(present: ['openregister_config_sets', 'openregister_config_deployments']);

		$this->assertSame(['openregister_config_drafts', 'openregister_config_values'], array_keys($this->created));
		$this->assertCount(2, $lines);
	}

	public function testAFullDatabaseIsLeftAlone(): void {
		[$schema, $result, $lines] = $this->migrate(present: self::TABLES);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->created);
		$this->assertSame([], $lines);
	}
}
