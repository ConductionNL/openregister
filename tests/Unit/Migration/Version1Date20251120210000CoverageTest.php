<?php

/**
 * Unit tests for Version1Date20251120210000: the webhooks and webhook logs tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251120210000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Both tables are created with their keys and indexes when absent; a present one is reported and left alone.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20251120210000
 */
class Version1Date20251120210000CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_webhooks',
		'openregister_webhook_logs',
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

		$result = (new Version1Date20251120210000())->changeSchema($output, static fn () => $schema, []);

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
		$this->assertSame(['✅ Created webhooks table', '📝 Creating webhook_logs table...', '✅ Created webhook_logs table'], $lines);
	}

	public function testAWebhookIsFoundByUuidOrganisationAndEnabled(): void {
		$this->migrate(present: []);
		$webhooks = $this->created['openregister_webhooks'];

		$this->assertCount(23, $webhooks['columns']);
		$this->assertSame(['id'], $webhooks['primary']);
		$this->assertSame(['openregister_webhooks_uuid' => ['uuid']], $webhooks['unique']);
		$this->assertSame(
			['openregister_webhooks_org' => ['organisation'], 'openregister_webhooks_enabled' => ['enabled']],
			$webhooks['index']
		);
	}

	public function testALogIsFoundByWebhookRetryAndAge(): void {
		$this->migrate(present: []);
		$logs = $this->created['openregister_webhook_logs'];

		$this->assertCount(14, $logs['columns']);
		$this->assertSame(['id'], $logs['primary']);
		$this->assertSame([], $logs['unique']);
		$this->assertSame(
			[
				'webhook_logs_webhook_idx'       => ['webhook'],
				'webhook_logs_next_retry_at_idx' => ['next_retry_at'],
				'webhook_logs_created_idx'       => ['created'],
			],
			$logs['index']
		);
	}

	public function testAPresentTableIsReportedAndLeftAlone(): void {
		[, , $lines] = $this->migrate(present: ['openregister_webhooks']);

		$this->assertSame(['openregister_webhook_logs'], array_keys($this->created));
		$this->assertSame('ℹ️  Webhooks table already exists', $lines[0]);
		$this->assertNotContains('ℹ️  Webhook_logs table already exists', $lines);
	}

	public function testAFullDatabaseIsLeftAlone(): void {
		[$schema, $result, $lines] = $this->migrate(present: self::TABLES);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->created);
		$this->assertSame(['ℹ️  Webhooks table already exists', 'ℹ️  Webhook_logs table already exists'], $lines);
	}
}
