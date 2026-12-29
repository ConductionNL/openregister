<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260326100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The linked entity type columns on registers, schemas and organisations.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260326100000::class)]
class Version1Date20260326100000Test extends TestCase {
	use SchemaTableMockTrait;

	private const LINKED = ['_mail', '_contacts', '_notes', '_todos', '_calendar', '_talk', '_deck'];

	public function testEveryEntityTableGetsEveryLinkedColumnInOrder(): void {
		$calls  = [];
		$lines  = [];
		$tables = [
			'openregister_registers'     => $this->table(columns: [], indexes: [], calls: $calls, label: 'registers'),
			'openregister_schemas'       => $this->table(columns: [], indexes: [], calls: $calls, label: 'schemas'),
			'openregister_organisations' => $this->table(columns: [], indexes: [], calls: $calls, label: 'organisations'),
		];
		$this->runChange(tables: $tables, lines: $lines);

		$expected = [];
		$report   = [];
		foreach (['registers', 'schemas', 'organisations'] as $label) {
			foreach (self::LINKED as $column) {
				$expected[] = [$label, $column, Types::JSON, ['notnull' => false, 'default' => null]];
				$report[]   = 'Added column ' . $column . ' to openregister_' . $label;
			}
		}

		$this->assertSame($expected, $calls);
		$this->assertSame($report, $lines);
	}

	public function testExistingColumnsAndAbsentTablesAreLeftAlone(): void {
		$calls  = [];
		$lines  = [];
		$tables = [
			'openregister_schemas' => $this->table(
				columns: ['_mail', '_contacts', '_notes', '_todos', '_talk', '_deck'],
				indexes: [],
				calls: $calls,
				label: 'schemas'
			),
		];
		$this->runChange(tables: $tables, lines: $lines);

		$this->assertSame([['schemas', '_calendar', Types::JSON, ['notnull' => false, 'default' => null]]], $calls);
		$this->assertSame(['Added column _calendar to openregister_schemas'], $lines);
	}

	/**
	 * A table double with these columns and indexes that records what is added to it.
	 *
	 * @param list<string> $columns The columns it has.
	 * @param list<string> $indexes The indexes it has.
	 * @param list<array>  $calls   Receives one entry per addition.
	 * @param string       $label   Which table.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns, array $indexes, array &$calls, string $label = 't'): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $typeName, array $options = []) use (&$calls, $label) {
			$calls[] = [$label, $name, $typeName, $options];
			return $this->createColumnMock();
		});
		$table->method('addUniqueIndex')->willReturnCallback(static function (array $columnNames, string $indexName) use (&$calls, $label, $table) {
			$calls[] = [$label, 'unique ' . $indexName, $columnNames];
			return $table;
		});
		return $table;
	}

	/**
	 * An output double that collects its info lines.
	 *
	 * @param list<string> $lines Receives each info line.
	 *
	 * @return IOutput The double.
	 */
	private function collectingOutput(array &$lines): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});
		return $output;
	}


	/**
	 * Run the change on a schema holding these tables.
	 *
	 * @param array<string, mixed> $tables The table doubles by name; any other is absent.
	 * @param list<string>         $lines  Receives the info lines.
	 *
	 * @return void
	 */
	private function runChange(array $tables, array &$lines): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($tables[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name): mixed => $tables[$name]);

		$this->assertSame($schema, (new Version1Date20260326100000())->changeSchema($this->collectingOutput(lines: $lines), static fn () => $schema, []));
	}
}
