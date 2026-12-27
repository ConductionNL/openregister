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
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The import preview lineage and prune mark, and the preview row source and outcome.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261114120000
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class Version1Date20261114120000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testBothTablesGetEveryMissingColumnAndTheLineageIndex(): void {
		$calls    = [];
		$previews = $this->table(existing: [], calls: $calls, label: 'previews');
		$rows     = $this->table(existing: ['source'], calls: $calls, label: 'rows');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('Added the import run lineage, prune mark, submitted row and row outcome columns');
		$this->runChange(schema: $this->schema(previews: $previews, rows: $rows), output: $output);

		$this->assertSame(
			[
				'previews column cause_run ' . Types::STRING,
				'previews index idx_or_imprev_cause on cause_run',
				'previews column rows_pruned_at ' . Types::DATETIME,
				'rows column outcome ' . Types::STRING,
			],
			$calls
		);
	}

	public function testNothingMissingReportsNothing(): void {
		$calls = [];
		$rows  = $this->table(existing: ['source', 'outcome'], calls: $calls, label: 'rows');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$this->runChange(schema: $this->schema(previews: null, rows: $rows), output: $output);

		$this->assertSame([], $calls);
	}

	/**
	 * A table double that has these columns and records what is added to it.
	 *
	 * @param list<string> $existing The columns it has.
	 * @param list<string> $calls    Receives one line per addColumn or addIndex.
	 * @param string       $label    The prefix of each line.
	 *
	 * @return mixed The double.
	 */
	private function table(array $existing, array &$calls, string $label): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type) use (&$calls, $label) {
			$calls[] = $label . ' column ' . $name . ' ' . $type;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$calls, $label, $table) {
			$calls[] = $label . ' index ' . $name . ' on ' . implode(',', $cols);
			return $table;
		});
		return $table;
	}

	/**
	 * Run the protected targeted change.
	 *
	 * @param ISchemaWrapper $schema The schema double.
	 * @param IOutput        $output The output double.
	 *
	 * @return void
	 */
	private function runChange(ISchemaWrapper $schema, IOutput $output): void {
		$method = new ReflectionMethod(Version1Date20261114120000::class, 'changeTargetedSchema');
		$this->assertSame($schema, $method->invoke(new Version1Date20261114120000(), $output, static fn () => $schema, []));
	}

	/**
	 * A schema holding the previews and rows tables, each a double or absent.
	 *
	 * @param mixed $previews The previews table, or null.
	 * @param mixed $rows     The rows table, or null.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(mixed $previews, mixed $rows): ISchemaWrapper {
		$tables = ['openregister_import_previews' => $previews, 'openregister_import_preview_rows' => $rows];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => ($tables[$name] ?? null) !== null);
		$schema->method('getTable')->willReturnCallback(static fn (string $name): mixed => $tables[$name]);
		return $schema;
	}
}
