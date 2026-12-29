<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260524100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Tier-2 columns and the unique index on contact links.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260524100000::class)]
class Version1Date20260524100000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testEveryMissingColumnAndTheIndexAreAddedAndReported(): void {
		$calls = [];
		$lines = [];
		$this->runChange(table: $this->table(columns: [], indexes: [], calls: $calls), lines: $lines);

		$this->assertSame(
			[
				['t', 'schema_id', Types::BIGINT, ['notnull' => false, 'default' => null, 'unsigned' => true]],
				['t', 'phone', Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
				['t', 'org', Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				['t', 'avatar_url', Types::STRING, ['notnull' => false, 'length' => 512, 'default' => null]],
				['t', 'metadata', Types::TEXT, ['notnull' => false, 'default' => null]],
				['t', 'unique idx_contact_object_uid_uniq', ['object_uuid', 'contact_uid']],
			],
			$calls
		);
		$this->assertSame(
			[
				'Added schema_id column to openregister_contact_links',
				'Added phone column to openregister_contact_links',
				'Added org column to openregister_contact_links',
				'Added avatar_url column to openregister_contact_links',
				'Added metadata column to openregister_contact_links',
				'Added unique (object_uuid, contact_uid) index to openregister_contact_links',
			],
			$lines
		);
	}

	public function testExistingColumnsAndIndexAreLeftAlone(): void {
		$calls = [];
		$lines = [];
		$this->runChange(
			table: $this->table(columns: ['schema_id', 'org', 'metadata'], indexes: ['idx_contact_object_uid_uniq'], calls: $calls),
			lines: $lines
		);

		$this->assertSame(['phone', 'avatar_url'], array_column($calls, 1));
		$this->assertSame(
			['Added phone column to openregister_contact_links', 'Added avatar_url column to openregister_contact_links'],
			$lines
		);
	}

	public function testAMissingTableIsRecreated(): void {
		$calls   = [];
		$lines   = [];
		$created = $this->table(columns: [], indexes: [], calls: $calls);
		$schema  = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with('openregister_contact_links')->willReturn($created);

		$this->assertSame($schema, (new Version1Date20260524100000())->changeSchema($this->collectingOutput(lines: $lines), static fn () => $schema, []));
		$this->assertContains('metadata', array_column($calls, 1));
		$this->assertSame(['Recreated openregister_contact_links with Tier-2 columns'], $lines);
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
	 * Run the change on a schema holding this contact links table.
	 *
	 * @param mixed        $table The table double.
	 * @param list<string> $lines Receives the info lines.
	 *
	 * @return void
	 */
	private function runChange(mixed $table, array &$lines): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20260524100000())->changeSchema($this->collectingOutput(lines: $lines), static fn () => $schema, []));
	}
}
