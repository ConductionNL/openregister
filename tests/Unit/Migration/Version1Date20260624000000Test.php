<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260624000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The removal of the SOLR tracking column and the publication columns.
 *
 * The file_texts table loses `file_texts_solr_idx` and `indexed_in_solr`; registers and schemas lose
 * `published` and `depublished`. Each drop happens only when the index or column exists.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260624000000::class)]
class Version1Date20260624000000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testEverythingPresentIsDroppedAndReported(): void {
		$dropped  = [];
		$messages = [];
		$schema   = $this->schema(
			[
				'openregister_file_texts' => [['indexed_in_solr'], ['file_texts_solr_idx']],
				'openregister_registers'  => [['published', 'depublished'], []],
				'openregister_schemas'    => [['published', 'depublished'], []],
			],
			$dropped
		);

		$this->assertSame($schema, (new Version1Date20260624000000())->changeSchema($this->collectingOutput($messages), static fn () => $schema, []));
		$this->assertSame(
			[
				'openregister_file_texts index file_texts_solr_idx',
				'openregister_file_texts column indexed_in_solr',
				'openregister_registers column published',
				'openregister_registers column depublished',
				'openregister_schemas column published',
				'openregister_schemas column depublished',
			],
			$dropped
		);
		$this->assertSame(
			[
				'   ✓ Dropped file_texts_solr_idx index',
				'   ✓ Dropped indexed_in_solr column from file_texts table',
				'   ✓ Dropped published column from openregister_registers table',
				'   ✓ Dropped depublished column from openregister_registers table',
				'   ✓ Dropped published column from openregister_schemas table',
				'   ✓ Dropped depublished column from openregister_schemas table',
			],
			$messages
		);
	}

	public function testOnlyWhatExistsIsDropped(): void {
		$dropped  = [];
		$messages = [];
		$schema   = $this->schema(
			[
				'openregister_file_texts' => [['indexed_in_solr'], []],
				'openregister_schemas'    => [['depublished'], []],
			],
			$dropped
		);

		(new Version1Date20260624000000())->changeSchema($this->collectingOutput($messages), static fn () => $schema, []);
		$this->assertSame(['openregister_file_texts column indexed_in_solr', 'openregister_schemas column depublished'], $dropped);
		$this->assertCount(2, $messages);
	}

	public function testAnIndexWithoutItsColumnIsStillDropped(): void {
		$dropped  = [];
		$messages = [];
		$schema   = $this->schema(['openregister_file_texts' => [[], ['file_texts_solr_idx']]], $dropped);

		(new Version1Date20260624000000())->changeSchema($this->collectingOutput($messages), static fn () => $schema, []);
		$this->assertSame(['openregister_file_texts index file_texts_solr_idx'], $dropped);
	}

	public function testACleanSchemaIsLeftQuietly(): void {
		$dropped  = [];
		$messages = [];
		$schema   = $this->schema(['openregister_registers' => [['title'], []], 'openregister_schemas' => [[], []]], $dropped);

		$this->assertSame($schema, (new Version1Date20260624000000())->changeSchema($this->collectingOutput($messages), static fn () => $schema, []));
		$this->assertSame([], $dropped);
		$this->assertSame([], $messages);
	}

	/**
	 * A schema double with tables holding the given columns and indexes, recording drops.
	 *
	 * @param array<string, array{0: array<int, string>, 1: array<int, string>}> $tables  Columns and indexes per table.
	 * @param array<int, string>                                                 $dropped Drops, collected.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schema(array $tables, array &$dropped): ISchemaWrapper {
		$doubles = [];
		foreach ($tables as $name => [$columns, $indexes]) {
			$table = $this->createTableMock();
			$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => in_array($column, $columns, true));
			$table->method('hasIndex')->willReturnCallback(static fn (string $index): bool => in_array($index, $indexes, true));
			$table->method('dropColumn')->willReturnCallback(static function (string $column) use (&$dropped, $name, $table) {
				$dropped[] = "$name column $column";
				return $table;
			});
			$table->method('dropIndex')->willReturnCallback(static function (string $index) use (&$dropped, $name, $table) {
				$dropped[] = "$name index $index";
				return $table;
			});
			$doubles[$name] = $table;
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($doubles[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name) => $doubles[$name]);
		return $schema;
	}

	/**
	 * An output double collecting info messages.
	 *
	 * @param array<int, string> $messages Collected messages.
	 *
	 * @return IOutput The output double.
	 */
	private function collectingOutput(array &$messages): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});
		return $output;
	}
}
