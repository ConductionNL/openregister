<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Migration\Version1Date20260903100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The publication window columns and the depublished index on files.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260903100000::class)]
class Version1Date20260903100000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheWholeWindowIsAddedAndReported(): void {
		$calls  = [];
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('File publication window added: published, depublished, index:depublished');

		$this->runChange(table: $this->table(columns: [], indexes: [], calls: $calls), output: $output);

		$this->assertSame(
			[
				'column published When this file becomes public. Null means it has never been published.',
				'column depublished When this file stops being public. Null means no end date.',
				'index openregister_file_depub_idx on depublished',
			],
			$calls
		);
	}

	public function testOnlyWhatIsMissingIsAddedAndReported(): void {
		$calls  = [];
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('File publication window added: depublished');

		$this->runChange(
			table: $this->table(columns: ['published'], indexes: ['openregister_file_depub_idx'], calls: $calls),
			output: $output
		);

		$this->assertSame(['column depublished When this file stops being public. Null means no end date.'], $calls);
	}

	public function testNothingMissingReportsNothing(): void {
		$calls  = [];
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->runChange(
			table: $this->table(columns: ['published', 'depublished'], indexes: ['openregister_file_depub_idx'], calls: $calls),
			output: $output
		);

		$this->assertSame([], $calls);
	}

	public function testAMissingTableIsWarnedAbout(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('openregister_files is absent; skipping the publication window');
		$output->expects($this->never())->method('info');

		$this->runChange(table: null, output: $output);
	}

	/**
	 * A table double with these columns and indexes that records what is added to it.
	 *
	 * @param list<string> $columns The columns it has.
	 * @param list<string> $indexes The indexes it has.
	 * @param list<string> $calls   Receives one line per addition.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns, array $indexes, array &$calls): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$calls) {
			$this->assertSame(Types::DATETIME_MUTABLE, $type);
			$this->assertFalse($options['notnull']);
			$calls[] = 'column ' . $name . ' ' . $options['comment'];
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$calls, $table) {
			$calls[] = 'index ' . $name . ' on ' . implode(',', $cols);
			return $table;
		});
		return $table;
	}

	/**
	 * Run the schema change on a schema holding this files table, or none.
	 *
	 * @param mixed   $table  The files table double, or null.
	 * @param IOutput $output The output double.
	 *
	 * @return void
	 */
	private function runChange(mixed $table, IOutput $output): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn($table !== null);
		$schema->method('getTable')->willReturnCallback(static fn (): mixed => $table);

		$this->assertSame($schema, (new Version1Date20260903100000())->changeSchema($output, static fn () => $schema, []));
	}
}
