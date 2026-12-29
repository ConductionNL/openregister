<?php

/**
 * Unit tests for Version1Date20251128120000: the endpoints and endpoint logs tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251128120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Both tables are created with their keys and indexes when absent; a present one is reported and left alone.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20251128120000
 */
class Version1Date20251128120000CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_endpoints',
		'openregister_endpoint_logs',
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

		$result = (new Version1Date20251128120000())->changeSchema($output, static fn () => $schema, []);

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
		$this->assertCount(22, $this->created['openregister_endpoints']['columns']);
		$this->assertCount(12, $this->created['openregister_endpoint_logs']['columns']);
		$this->assertSame(
			['🔗 Creating endpoints table...', '✅ Created endpoints table', '📝 Creating endpoint_logs table...', '✅ Created endpoint_logs table'],
			$lines
		);
	}

	public function testAnEndpointIsFoundByUuidTargetSlugAndOrganisation(): void {
		$this->migrate(present: []);
		$endpoints = $this->created['openregister_endpoints'];

		$this->assertSame(['id'], $endpoints['primary']);
		$this->assertSame(['endpoints_uuid_index' => ['uuid']], $endpoints['unique']);
		$this->assertSame(
			[
				'endpoints_target_type_index'  => ['target_type'],
				'endpoints_target_id_index'    => ['target_id'],
				'endpoints_slug_index'         => ['slug'],
				'endpoints_organisation_index' => ['organisation'],
			],
			$endpoints['index']
		);
	}

	public function testALogIsFoundByEndpointAndExpiry(): void {
		$this->migrate(present: []);
		$logs = $this->created['openregister_endpoint_logs'];

		$this->assertSame(['id'], $logs['primary']);
		$this->assertSame(['endpoint_logs_uuid_index' => ['uuid']], $logs['unique']);
		$this->assertSame(
			[
				'endpoint_logs_endpoint_id_index' => ['endpoint_id'],
				'endpoint_logs_expires_index'     => ['expires'],
				'endpoint_logs_created_index'     => ['created'],
			],
			$logs['index']
		);
	}

	public function testAPresentTableIsReportedAndLeftAlone(): void {
		[$schema, $result, $lines] = $this->migrate(present: ['openregister_endpoints']);

		$this->assertSame($schema, $result);
		$this->assertSame(['openregister_endpoint_logs'], array_keys($this->created));
		$this->assertSame('ℹ️  Endpoints table already exists', $lines[0]);
		$this->assertNotContains('ℹ️  Endpoint_logs table already exists', $lines);
	}

	public function testAFullDatabaseIsLeftAlone(): void {
		[, , $lines] = $this->migrate(present: self::TABLES);

		$this->assertSame([], $this->created);
		$this->assertSame(['ℹ️  Endpoints table already exists', 'ℹ️  Endpoint_logs table already exists'], $lines);
	}

	public function testThePostStepReportsCompletion(): void {
		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $line) use (&$lines): void {
			$lines[] = $line;
		});

		(new Version1Date20251128120000())->postSchemaChange($output, static fn () => null, []);

		$this->assertCount(2, $lines);
		$this->assertSame('✅ Endpoint management system migration complete', $lines[0]);
	}
}
