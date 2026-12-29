<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20241030131427;
use OCA\OpenRegister\Migration\Version1Date20251102170000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The schema validation/archive/source columns with the object audit-log table, and the retired
 * extend-column step that only reports.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20241030131427::class)]
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251102170000::class)]
class Version1Date20241030131427Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Changes made, in order.
	 *
	 * @var array<int, string>
	 */
	private array $changes = [];

	/**
	 * The audit-log table as created: columns (name, type, options), key and indexes, in order.
	 *
	 * @var array<int, string>
	 */
	private array $created = [];

	public function testAnOldSchemaGetsTheColumnsDefaultsAndAuditTable(): void {
		$schema = $this->schema(columns: ['source', 'table_prefix'], schemaColumns: [], hasAudit: false);

		$this->assertSame($schema, (new Version1Date20241030131427())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));

		$this->assertSame(
			[
				'add openregister_schemas.hard_validation ' . Types::BOOLEAN,
				'default false',
				'add openregister_schemas.archive ' . Types::JSON,
				'add openregister_schemas.source ' . Types::STRING,
				"default ''",
				'notnull false',
				"default ''",
				'notnull false',
				"default ''",
				'create openregister_object_audit_logs',
			],
			$this->changes
		);
		$this->assertSame(
			[
				'id bigint {"autoincrement":true,"notnull":true}',
				'uuid string {"notnull":true,"length":255}',
				'schema_id string {"notnull":true,"length":255}',
				'object_id string {"notnull":true,"length":255}',
				'user_id string {"notnull":false,"length":255}',
				'session_id string {"notnull":false,"length":255}',
				'changes json {"notnull":false}',
				'expires datetime {"notnull":false}',
				'created datetime {"notnull":true,"default":"CURRENT_TIMESTAMP"}',
				'key id',
				'index object_audit_log_uuid uuid',
				'index object_audit_log_schema_id schema_id',
				'index object_audit_log_object_id object_id',
				'index object_audit_log_user_id user_id',
			],
			$this->created
		);
	}

	public function testAMigratedSchemaWithoutRegisterSourceIsLeft(): void {
		$schema = $this->schema(columns: [], schemaColumns: ['hard_validation', 'archive', 'source'], hasAudit: true);

		(new Version1Date20241030131427())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame([], $this->changes);
	}

	public function testTheRetiredExtendStepOnlyReports(): void {
		$lines = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20251102170000())->changeSchema($output, static fn () => $schema, []));
		$this->assertCount(2, $lines);
		$this->assertStringContainsString('deprecated', $lines[0]);
	}

	/**
	 * A schema with the schemas and registers tables.
	 *
	 * @param array<int, string> $columns       Columns the registers table has.
	 * @param array<int, string> $schemaColumns Columns the schemas table has.
	 * @param boolean            $hasAudit      Whether the audit-log table exists.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(array $columns, array $schemaColumns, bool $hasAudit): ISchemaWrapper {
		$tables = [
			'openregister_schemas'   => $this->table('openregister_schemas', $schemaColumns),
			'openregister_registers' => $this->table('openregister_registers', $columns),
		];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('getTable')->willReturnCallback(static fn (string $name) => $tables[$name]);
		$schema->method('hasTable')->with('openregister_object_audit_logs')->willReturn($hasAudit);
		$schema->method('createTable')->willReturnCallback(function (string $name) {
			$this->changes[] = 'create ' . $name;
			$table           = $this->createTableMock();
			$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) {
				$this->created[] = $column . ' ' . $type . ' ' . json_encode($options);
				return $this->createColumnMock();
			});
			$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($table) {
				$this->created[] = 'key ' . implode(',', $columns);
				return $table;
			});
			$table->method('addIndex')->willReturnCallback(function (array $columns, string $index) use ($table) {
				$this->created[] = 'index ' . $index . ' ' . implode(',', $columns);
				return $table;
			});
			return $table;
		});
		return $schema;
	}

	/**
	 * A table double holding the given columns and recording changes.
	 *
	 * @param string             $name    The table name.
	 * @param array<int, string> $columns Columns present.
	 *
	 * @return mixed The double.
	 */
	private function table(string $name, array $columns): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => in_array($column, $columns, true));
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type) use ($name) {
			$this->changes[] = 'add ' . $name . '.' . $column . ' ' . $type;
			return $this->recordingColumn();
		});
		$table->method('getColumn')->willReturnCallback(fn () => $this->recordingColumn());
		return $table;
	}

	/**
	 * A column double recording its default and nullability.
	 *
	 * @return mixed The double.
	 */
	private function recordingColumn(): mixed {
		$column = $this->createColumnMock();
		$column->method('setDefault')->willReturnCallback(function ($value) use ($column) {
			$this->changes[] = 'default ' . var_export($value, true);
			return $column;
		});
		$column->method('setNotnull')->willReturnCallback(function (bool $value) use ($column) {
			$this->changes[] = 'notnull ' . var_export($value, true);
			return $column;
		});
		return $column;
	}
}
