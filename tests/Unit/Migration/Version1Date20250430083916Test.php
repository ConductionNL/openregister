<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20241022135300;
use OCA\OpenRegister\Migration\Version1Date20250430083916;
use OCA\OpenRegister\Migration\Version1Date20250902130000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Three early steps that alter or drop: schema icon/object size columns with the deprecated
 * tables dropped, the misspelt audit `regsiter` column replaced, and the skipped name index.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250430083916::class)]
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20241022135300::class)]
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250902130000::class)]
class Version1Date20250430083916Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Columns added, as "table.column" => type.
	 *
	 * @var array<string, string>
	 */
	private array $added = [];

	/**
	 * Tables and columns dropped.
	 *
	 * @var array<int, string>
	 */
	private array $dropped = [];

	public function testMissingColumnsAreAddedAndDeprecatedTablesDropped(): void {
		$schema = $this->schema(columns: [], tables: ['openregister_files', 'openregister_object_audit_logs']);

		(new Version1Date20250430083916())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame(
			[
				'openregister_schemas.icon'           => Types::STRING,
				'openregister_objects.size'           => Types::INTEGER,
				'openregister_objects.published'      => Types::DATETIME,
				'openregister_objects.depublished'    => Types::DATETIME,
				'openregister_audit_trails.size'      => Types::INTEGER,
			],
			$this->added
		);
		$this->assertSame(['table openregister_files', 'table openregister_object_audit_logs'], $this->dropped);
	}

	public function testAMigratedSchemaIsLeftAsItIs(): void {
		$schema = $this->schema(columns: ['icon', 'size', 'published', 'depublished'], tables: []);

		$this->assertSame($schema, (new Version1Date20250430083916())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
		$this->assertSame([], $this->added);
		$this->assertSame([], $this->dropped);
	}

	public function testTheMisspeltAuditColumnIsReplaced(): void {
		$schema = $this->schema(columns: ['regsiter'], tables: []);

		(new Version1Date20241022135300())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame(['openregister_audit_trails.register' => Types::INTEGER], $this->added);
		$this->assertSame(['column openregister_audit_trails.regsiter'], $this->dropped);
	}

	public function testACorrectAuditColumnIsLeft(): void {
		$schema = $this->schema(columns: ['register'], tables: []);

		(new Version1Date20241022135300())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame([], $this->added);
		$this->assertSame([], $this->dropped);
	}

	public function testTheNameIndexStepOnlyReportsTheSkip(): void {
		$lines = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnOnConsecutiveCalls(true, true, false, false);
		$schema->expects($this->never())->method('getTable');

		$step = new Version1Date20250902130000();
		$this->assertSame($schema, $step->changeSchema($output, static fn () => $schema, []));
		$step->postSchemaChange($output, static fn () => $schema, []);
		$this->assertSame($schema, $step->changeSchema($output, static fn () => $schema, []));
		$step->postSchemaChange($output, static fn () => $schema, []);

		$this->assertSame(
			[
				'Skipping name index creation to avoid MySQL key length issues',
				'Skipping complex index creation to avoid MySQL key length issues',
			],
			$lines
		);
	}

	/**
	 * A schema whose tables all hold the given columns.
	 *
	 * @param array<int, string> $columns Columns every table has.
	 * @param array<int, string> $tables  Tables reported present by hasTable.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(array $columns, array $tables): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $tables, true));
		$schema->method('getTable')->willReturnCallback(fn (string $name) => $this->table($name, $columns));
		$schema->method('dropTable')->willReturnCallback(function (string $name) use ($schema) {
			$this->dropped[] = 'table ' . $name;
			return $schema;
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
			$this->added[$name . '.' . $column] = $type;
			return $this->createColumnMock();
		});
		$table->method('dropColumn')->willReturnCallback(function (string $column) use ($name, $table) {
			$this->dropped[] = 'column ' . $name . '.' . $column;
			return $table;
		});
		return $table;
	}
}
