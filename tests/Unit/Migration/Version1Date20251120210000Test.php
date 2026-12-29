<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251120210000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The webhooks and webhook logs tables.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251120210000::class)]
class Version1Date20251120210000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testBothTablesAreCreatedWithTheirShapeAndReported(): void {
		$shapes = [];
		$lines  = $this->runChange(existing: [], shapes: $shapes);

		$this->assertSame(
			[
				'✅ Created webhooks table',
				'ℹ️  Webhooks table already exists',
				'📝 Creating webhook_logs table...',
				'✅ Created webhook_logs table',
				'ℹ️  Webhook_logs table already exists',
			],
			$lines
		);
		$this->assertSame(
			[
				'id', 'uuid', 'name', 'url', 'method', 'events', 'headers', 'secret', 'enabled', 'organisation', 'filters',
				'retry_policy', 'max_retries', 'timeout', 'last_triggered_at', 'last_success_at', 'last_failure_at',
				'total_deliveries', 'successful_deliveries', 'failed_deliveries', 'created', 'updated', 'configuration',
				'openregister_webhooks_uuid', 'openregister_webhooks_org', 'openregister_webhooks_enabled',
			],
			$shapes['openregister_webhooks']
		);
		$this->assertSame(
			[
				'id', 'webhook', 'webhook_logs_webhook_idx', 'event_class', 'payload', 'url', 'method', 'success', 'status_code',
				'request_body', 'response_body', 'error_message', 'attempt', 'next_retry_at', 'webhook_logs_next_retry_at_idx',
				'created', 'webhook_logs_created_idx',
			],
			$shapes['openregister_webhook_logs']
		);
	}

	public function testExistingTablesAreOnlyReported(): void {
		$shapes = [];
		$lines  = $this->runChange(existing: ['openregister_webhooks', 'openregister_webhook_logs'], shapes: $shapes);

		$this->assertSame([], $shapes);
		$this->assertSame(['ℹ️  Webhooks table already exists', 'ℹ️  Webhook_logs table already exists'], $lines);
	}

	/**
	 * Run the change on a schema holding these tables; a created table exists from then on.
	 *
	 * @param list<string>                $existing The tables that exist beforehand.
	 * @param array<string, list<string>> $shapes   Receives, per created table, its columns and indexes in call order.
	 *
	 * @return list<string> The info lines written.
	 */
	private function runChange(array $existing, array &$shapes): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static function (string $name) use (&$existing): bool {
			return in_array($name, $existing, true);
		});
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$existing, &$shapes) {
			$existing[]    = $name;
			$shapes[$name] = [];
			$table         = $this->createTableMock();
			$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
			$table->method('addColumn')->willReturnCallback(function (string $column) use (&$shapes, $name) {
				$shapes[$name][] = $column;
				return $this->createColumnMock();
			});
			$record = static function (array $columns, string $index) use (&$shapes, $name, $table) {
				$shapes[$name][] = $index;
				return $table;
			};
			$table->method('addIndex')->willReturnCallback($record);
			$table->method('addUniqueIndex')->willReturnCallback($record);
			return $table;
		});

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20251120210000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
