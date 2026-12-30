<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261114120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20261114120000 adds the run lineage and prune mark to the import previews table
 * and the submitted row and its outcome to the preview rows table, each only when missing.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20261114120000::class)]
class Version1Date20261114120000Test extends TestCase {
	use SchemaTableMockTrait;

	private const PREVIEWS = 'openregister_import_previews';

	private const ROWS = 'openregister_import_preview_rows';

	/**
	 * Columns added, per table, as name => [type, options].
	 *
	 * @var array<string, array<string, array{0: string, 1: array<string, mixed>}>>
	 */
	private array $columns = [];

	/**
	 * Indexes added, as table => [index names].
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $indexes = [];

	/**
	 * Output lines, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	/**
	 * A table double that records what is added to it.
	 *
	 * @param string             $name     The table name.
	 * @param array<int, string> $existing Columns it already has.
	 *
	 * @return MockObject The table double.
	 */
	private function table(string $name, array $existing): MockObject {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(
			fn (string $column): bool => in_array($column, $existing, true) || isset($this->columns[$name][$column])
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $column, string $type, array $options = []) use ($name) {
				$this->columns[$name][$column] = [$type, $options];
				return $this->createColumnMock();
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, ?string $index = null) use ($name, &$table) {
				$this->indexes[$name][] = (string) $index;
				return $table;
			}
		);

		return $table;
	}

	/**
	 * Run the step on a schema holding the given tables.
	 *
	 * @param array<string, MockObject> $tables Existing tables by name.
	 *
	 * @return ISchemaWrapper|null What the step returned.
	 */
	private function runStep(array $tables): ?ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($tables[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name) => $tables[$name]);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		return (new Version1Date20261114120000())->changeSchema($output, static fn () => $schema, []);
	}

	public function testBareTablesGetEveryColumnAndTheLineageIndex(): void {
		$this->runStep([self::PREVIEWS => $this->table(self::PREVIEWS, []), self::ROWS => $this->table(self::ROWS, [])]);

		$this->assertSame(
			[
				'cause_run'      => [Types::STRING, ['notnull' => false, 'length' => 36]],
				'rows_pruned_at' => [Types::DATETIME, ['notnull' => false]],
			],
			$this->columns[self::PREVIEWS]
		);
		$this->assertSame(
			[
				'source'  => [Types::TEXT, ['notnull' => false]],
				'outcome' => [Types::STRING, ['notnull' => false, 'length' => 16]],
			],
			$this->columns[self::ROWS]
		);
		$this->assertSame([self::PREVIEWS => ['idx_or_imprev_cause']], $this->indexes);
		$this->assertSame(['Added the import run lineage, prune mark, submitted row and row outcome columns'], $this->messages);
	}

	public function testAnUpToDateSchemaIsLeftQuietly(): void {
		$schema = $this->runStep(
			[
				self::PREVIEWS => $this->table(self::PREVIEWS, ['cause_run', 'rows_pruned_at']),
				self::ROWS     => $this->table(self::ROWS, ['source', 'outcome']),
			]
		);

		$this->assertInstanceOf(ISchemaWrapper::class, $schema);
		$this->assertSame([], $this->columns);
		$this->assertSame([], $this->indexes);
		$this->assertSame([], $this->messages);
	}

	public function testOnlyTheRowsTableMissingAColumnStillReports(): void {
		$this->runStep(
			[
				self::PREVIEWS => $this->table(self::PREVIEWS, ['cause_run', 'rows_pruned_at']),
				self::ROWS     => $this->table(self::ROWS, ['source']),
			]
		);

		$this->assertSame(['outcome'], array_keys($this->columns[self::ROWS]));
		$this->assertArrayNotHasKey(self::PREVIEWS, $this->columns);
		$this->assertCount(1, $this->messages);
	}

	public function testAnExistingLineageColumnKeepsItsIndexUntouched(): void {
		$this->runStep([self::PREVIEWS => $this->table(self::PREVIEWS, ['cause_run'])]);

		$this->assertSame(['rows_pruned_at'], array_keys($this->columns[self::PREVIEWS]));
		$this->assertSame([], $this->indexes);
		$this->assertCount(1, $this->messages);
	}

	public function testMissingTablesAreLeftAlone(): void {
		$this->runStep([]);

		$this->assertSame([], $this->columns);
		$this->assertSame([], $this->messages);
	}
}//end class
