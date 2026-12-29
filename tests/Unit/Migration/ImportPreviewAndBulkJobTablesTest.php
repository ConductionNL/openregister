<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260914210000;
use OCA\OpenRegister\Migration\Version1Date20260915050000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The import preview and bulk job migrations read their tables from a JSON file beside them. These tests run each
 * step on a recording schema and check the tables, columns, keys and indexes it creates, in order, and that a table
 * that already exists is left alone.
 *
 * @spec exclude Refactoring test without behaviour of its own (#16961).
 */
#[CoversClass(Version1Date20260915050000::class)]
#[CoversClass(Version1Date20260914210000::class)]
#[UsesClass(\OCA\OpenRegister\Migration\MigrationData::class)]
#[UsesClass(\OCA\OpenRegister\Migration\TableBlueprint::class)]
#[UsesClass(\OCA\OpenRegister\Migration\TargetedMigrationStep::class)]
class ImportPreviewAndBulkJobTablesTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Every call made on each created table, by table name, in order.
	 *
	 * @var array<string, list<array<int, mixed>>>
	 */
	private array $calls = [];

	/**
	 * The messages the step wrote.
	 *
	 * @var list<string>
	 */
	private array $messages = [];

	public function testTheImportPreviewStepCreatesBothTablesInOrder(): void {
		$this->runStep(step: new Version1Date20260915050000(), existing: []);

		$this->assertSame(['openregister_import_previews', 'openregister_import_preview_rows'], array_keys($this->calls));
		$this->assertSame(
			['Created openregister_import_previews table', 'Created openregister_import_preview_rows table'],
			$this->messages
		);
	}

	public function testThePreviewTableKeepsItsColumnsKeyAndIndexes(): void {
		$this->runStep(step: new Version1Date20260915050000(), existing: []);
		$calls = $this->calls['openregister_import_previews'];

		$this->assertSame(
			[
				'id', 'uuid', 'register_id', 'schema_id', 'pack_slug', 'policy', 'match_key', 'source_name',
				'source_format', 'source_hash', 'source_path', 'state', 'total', 'processed', 'to_create', 'to_update',
				'to_skip', 'to_refuse', 'applied', 'failed', 'report', 'created_by', 'created', 'updated',
			],
			self::columnNames(calls: $calls)
		);
		$this->assertContains(['column', 'id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]], $calls);
		$this->assertContains(['column', 'policy', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'upsert']], $calls);
		$this->assertContains(['column', 'source_hash', Types::STRING, ['notnull' => false, 'length' => 64]], $calls);
		$this->assertContains(['column', 'state', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'pending']], $calls);
		$this->assertContains(['column', 'to_refuse', Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true]], $calls);
		$this->assertSame(
			[
				['primary', ['id']],
				['unique', ['uuid'], 'idx_or_imprev_uuid'],
				['index', ['created_by', 'state'], 'idx_or_imprev_actor'],
				['index', ['state'], 'idx_or_imprev_state'],
			],
			self::keys(calls: $calls)
		);
	}

	public function testThePreviewRowTableKeepsItsColumnsKeyAndIndexes(): void {
		$this->runStep(step: new Version1Date20260915050000(), existing: []);
		$calls = $this->calls['openregister_import_preview_rows'];

		$this->assertSame(
			['id', 'preview_id', 'source_row', 'decision', 'reason', 'target_uuid', 'candidates', 'payload', 'applied_at', 'created'],
			self::columnNames(calls: $calls)
		);
		$this->assertContains(['column', 'source_row', Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true]], $calls);
		$this->assertContains(['column', 'decision', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'create']], $calls);
		$this->assertContains(['column', 'applied_at', Types::DATETIME, ['notnull' => false]], $calls);
		$this->assertSame(
			[
				['primary', ['id']],
				['index', ['preview_id'], 'idx_or_improw_preview'],
				['index', ['preview_id', 'decision'], 'idx_or_improw_decision'],
				['unique', ['preview_id', 'source_row'], 'idx_or_improw_unique'],
			],
			self::keys(calls: $calls)
		);
	}

	public function testTheBulkJobStepCreatesBothTablesInOrder(): void {
		$this->runStep(step: new Version1Date20260914210000(), existing: []);

		$this->assertSame(['openregister_bulk_jobs', 'openregister_bulk_job_members'], array_keys($this->calls));
		$this->assertSame(['Created openregister_bulk_jobs table', 'Created openregister_bulk_job_members table'], $this->messages);
	}

	public function testTheBulkJobTableKeepsItsColumnsKeyAndIndexes(): void {
		$this->runStep(step: new Version1Date20260914210000(), existing: []);
		$calls = $this->calls['openregister_bulk_jobs'];

		$this->assertSame(
			[
				'id', 'uuid', 'action', 'parameters', 'selection_type', 'selection', 'register_id', 'schema_id',
				'justification', 'state', 'total', 'processed', 'applied', 'skipped', 'refused', 'failed', 'cursor',
				'report', 'started_by', 'created', 'updated',
			],
			self::columnNames(calls: $calls)
		);
		$this->assertContains(['column', 'action', Types::STRING, ['notnull' => true, 'length' => 128]], $calls);
		$this->assertContains(['column', 'selection_type', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'ids']], $calls);
		$this->assertContains(['column', 'state', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'previewed']], $calls);
		$this->assertContains(['column', 'cursor', Types::BIGINT, ['notnull' => true, 'default' => 0, 'unsigned' => true]], $calls);
		$this->assertSame(
			[
				['primary', ['id']],
				['unique', ['uuid'], 'idx_or_bulkjob_uuid'],
				['index', ['started_by', 'state'], 'idx_or_bulkjob_actor'],
				['index', ['state'], 'idx_or_bulkjob_state'],
			],
			self::keys(calls: $calls)
		);
	}

	public function testTheBulkJobMemberTableKeepsItsColumnsKeyAndIndexes(): void {
		$this->runStep(step: new Version1Date20260914210000(), existing: []);
		$calls = $this->calls['openregister_bulk_job_members'];

		$this->assertSame(
			['id', 'job_id', 'object_uuid', 'outcome', 'reason', 'schema_version', 'added_at_commit', 'applied_at', 'created', 'updated'],
			self::columnNames(calls: $calls)
		);
		$this->assertContains(['column', 'added_at_commit', Types::BOOLEAN, ['notnull' => false, 'default' => false]], $calls);
		$this->assertContains(['column', 'schema_version', Types::STRING, ['notnull' => false, 'length' => 32]], $calls);
		$this->assertSame(
			[
				['primary', ['id']],
				['index', ['job_id'], 'idx_or_bulkmem_job'],
				['index', ['job_id', 'outcome'], 'idx_or_bulkmem_outcome'],
				['index', ['job_id', 'applied_at'], 'idx_or_bulkmem_applied'],
				['unique', ['job_id', 'object_uuid'], 'idx_or_bulkmem_unique'],
			],
			self::keys(calls: $calls)
		);
	}

	public function testATableThatExistsIsLeftAlone(): void {
		$this->runStep(step: new Version1Date20260915050000(), existing: ['openregister_import_previews']);
		$this->assertSame(['openregister_import_preview_rows'], array_keys($this->calls));

		$this->calls = [];
		$this->messages = [];
		$this->runStep(step: new Version1Date20260914210000(), existing: ['openregister_bulk_jobs', 'openregister_bulk_job_members']);
		$this->assertSame([], $this->calls);
		$this->assertSame([], $this->messages);
	}

	/**
	 * Run one step on a schema that holds the given tables, recording every table call.
	 *
	 * @param SimpleMigrationStep $step     The migration step.
	 * @param list<string>        $existing The tables the schema already holds.
	 *
	 * @return void
	 */
	private function runStep(SimpleMigrationStep $step, array $existing): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable(name: $name));
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = $message;
		});

		$this->assertSame($schema, $step->changeSchema($output, static fn () => $schema, []));
	}

	private function recordingTable(string $name): object {
		$this->calls[$name] = [];
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options = []) use ($name) {
			$this->calls[$name][] = ['column', $column, $type, $options];
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($name, $table) {
			$this->calls[$name][] = ['primary', $columns];
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $index = null) use ($name, $table) {
			$this->calls[$name][] = ['index', $columns, $index];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, ?string $index = null) use ($name, $table) {
			$this->calls[$name][] = ['unique', $columns, $index];
			return $table;
		});

		return $table;
	}

	/**
	 * @param list<array<int, mixed>> $calls One table's calls.
	 *
	 * @return list<string> The column names, in the order they were added.
	 */
	private static function columnNames(array $calls): array {
		$columns = array_filter($calls, static fn (array $call): bool => $call[0] === 'column');

		return array_values(array_map(static fn (array $call): string => $call[1], $columns));
	}

	/**
	 * @param list<array<int, mixed>> $calls One table's calls.
	 *
	 * @return list<array<int, mixed>> The primary key and index calls, in order.
	 */
	private static function keys(array $calls): array {
		return array_values(array_filter($calls, static fn (array $call): bool => $call[0] !== 'column'));
	}
}
