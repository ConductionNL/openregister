<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251115000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The configurations table gains its sync columns, each only when missing; every column
 * that exists is reported, and a missing table is reported too.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251115000000::class)]
class Version1Date20251115000000Test extends TestCase {
	use SchemaTableMockTrait;

	private const ALL_COLUMNS = ['is_local', 'sync_enabled', 'sync_interval', 'last_sync_date', 'sync_status', 'openregister'];

	private const CLOSING = [
		'✅ Configuration management columns added successfully',
		'🎯 Features enabled:',
		'   • Local vs External configuration tracking',
		'   • Automatic synchronization from external sources',
		'   • Synchronization status and history tracking',
		'   • Configurable sync intervals per configuration',
	];

	/**
	 * Columns added, by name, with their type and options.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private array $columns = [];

	public function testABareTableGetsEveryColumn(): void {
		$messages = [];
		$schema   = $this->schema(true, []);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame(self::ALL_COLUMNS, array_keys($this->columns));
		$this->assertSame(
			[
				Types::BOOLEAN,
				[
					'notnull' => true,
					'default' => true,
					'comment' => 'Whether this configuration is maintained locally (true) or imported from external source (false)',
				],
			],
			$this->columns['is_local']
		);
		$this->assertSame(
			[
				Types::BOOLEAN,
				[
					'notnull' => true,
					'default' => false,
					'comment' => 'Whether automatic synchronization is enabled for this configuration',
				],
			],
			$this->columns['sync_enabled']
		);
		$this->assertSame(
			[Types::INTEGER, ['notnull' => true, 'default' => 24, 'comment' => 'Synchronization interval in hours']],
			$this->columns['sync_interval']
		);
		$this->assertSame(
			[Types::DATETIME, ['notnull' => false, 'default' => null, 'comment' => 'Last time the configuration was synchronized with its source']],
			$this->columns['last_sync_date']
		);
		$this->assertSame(
			[
				Types::STRING,
				[
					'notnull' => true,
					'length' => 20,
					'default' => 'never',
					'comment' => 'Status of the last synchronization attempt: success, failed, pending, never',
				],
			],
			$this->columns['sync_status']
		);
		$this->assertSame(
			[
				Types::STRING,
				[
					'notnull' => false,
					'length' => 100,
					'default' => null,
					'comment' => 'Required OpenRegister version using Composer notation (e.g., ^v8.14.0, ~1.2.0, >=1.0.0 <2.0.0)',
				],
			],
			$this->columns['openregister']
		);

		$added = array_map(static fn (string $col): string => '   ✓ Added '.$col.' column to configurations table', self::ALL_COLUMNS);
		$this->assertSame(array_merge(['🔧 Adding configuration management columns...'], $added, self::CLOSING), $messages);
	}

	public function testExistingColumnsAreReportedNotAdded(): void {
		$messages = [];
		$schema   = $this->schema(true, ['sync_interval', 'openregister']);

		$this->runStep($schema, $messages);

		$this->assertSame(['is_local', 'sync_enabled', 'last_sync_date', 'sync_status'], array_keys($this->columns));
		$this->assertSame(
			[
				'🔧 Adding configuration management columns...',
				'   ✓ Added is_local column to configurations table',
				'   ✓ Added sync_enabled column to configurations table',
				'   ⚠️  sync_interval column already exists',
				'   ✓ Added last_sync_date column to configurations table',
				'   ✓ Added sync_status column to configurations table',
				'   ⚠️  openregister column already exists',
			],
			array_slice($messages, 0, 7)
		);
	}

	public function testWithoutTheTableItSaysSo(): void {
		$messages = [];
		$schema   = $this->schema(false, []);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame([], $this->columns);
		$this->assertSame(['🔧 Adding configuration management columns...', '⚠️  Configurations table does not exist!'], $messages);
	}

	/**
	 * A schema double, with or without a configurations table holding the given columns.
	 *
	 * @param bool               $hasTable Whether the configurations table exists.
	 * @param array<int, string> $columns  Columns the table already has.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schema(bool $hasTable, array $columns): ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $col): bool => in_array($col, $columns, true));
		$added = $this->createColumnMock();
		$table->method('addColumn')->willReturnCallback(function (string $col, string $type, array $options) use ($added) {
			$this->columns[$col] = [$type, $options];
			return $added;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_configurations')->willReturn($hasTable);
		$schema->method('getTable')->with('openregister_configurations')->willReturn($table);
		return $schema;
	}

	/**
	 * Run changeSchema, collecting info messages.
	 *
	 * @param ISchemaWrapper     $schema   The schema double.
	 * @param array<int, string> $messages Collected messages.
	 *
	 * @return ISchemaWrapper|null The schema handed back.
	 */
	private function runStep(ISchemaWrapper $schema, array &$messages): ?ISchemaWrapper {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		return (new Version1Date20251115000000())->changeSchema($output, static fn () => $schema, []);
	}
}
