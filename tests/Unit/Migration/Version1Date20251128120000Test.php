<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251128120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The endpoints and endpoint logs tables.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251128120000::class)]
class Version1Date20251128120000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testBothTablesAreCreatedWithTheirShapeAndReported(): void {
		$shapes = [];
		$lines  = $this->runChange(existing: [], shapes: $shapes);

		$this->assertSame(
			[
				'🔗 Creating endpoints table...',
				'✅ Created endpoints table',
				'ℹ️  Endpoints table already exists',
				'📝 Creating endpoint_logs table...',
				'✅ Created endpoint_logs table',
				'ℹ️  Endpoint_logs table already exists',
			],
			$lines
		);
		$this->assertSame(
			[
				'id', 'uuid', 'endpoints_uuid_index', 'name', 'description', 'reference', 'version', 'endpoint', 'endpoint_array',
				'endpoint_regex', 'method', 'target_type', 'endpoints_target_type_index', 'target_id', 'endpoints_target_id_index',
				'conditions', 'input_mapping', 'output_mapping', 'rules', 'configurations', 'slug', 'endpoints_slug_index', 'groups',
				'organisation', 'endpoints_organisation_index', 'created', 'updated',
			],
			$shapes['openregister_endpoints']
		);
		$this->assertSame(
			[
				'id', 'uuid', 'endpoint_logs_uuid_index', 'status_code', 'status_message', 'request', 'response', 'endpoint_id',
				'endpoint_logs_endpoint_id_index', 'user_id', 'session_id', 'expires', 'endpoint_logs_expires_index', 'created',
				'endpoint_logs_created_index', 'size',
			],
			$shapes['openregister_endpoint_logs']
		);
	}

	public function testOnlyTheAbsentTableIsCreated(): void {
		$shapes = [];
		$lines  = $this->runChange(existing: ['openregister_endpoints'], shapes: $shapes);

		$this->assertSame(['openregister_endpoint_logs'], array_keys($shapes));
		$this->assertSame(
			[
				'ℹ️  Endpoints table already exists',
				'📝 Creating endpoint_logs table...',
				'✅ Created endpoint_logs table',
				'ℹ️  Endpoint_logs table already exists',
			],
			$lines
		);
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

		$this->assertSame($schema, (new Version1Date20251128120000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
