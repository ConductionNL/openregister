<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250115230511;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The lock, owner, authorization and folder columns on objects and the folder column on registers.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250115230511::class)]
class Version1Date20250115230511Test extends TestCase {
	use SchemaTableMockTrait;

	public function testEveryMissingColumnIsAddedInOrderWithItsOptions(): void {
		$calls = [];
		$this->runChange(
			objects: $this->table(existing: [], calls: $calls, label: 'objects'),
			registers: $this->table(existing: [], calls: $calls, label: 'registers')
		);

		$this->assertSame(
			[
				['objects', 'locked', Types::JSON, ['notnull' => false, 'default' => null]],
				['objects', 'owner', Types::STRING, ['notnull' => false, 'length' => 64, 'default' => '']],
				['objects', 'authorization', Types::TEXT, ['notnull' => false, 'default' => null]],
				['objects', 'folder', Types::STRING, ['notnull' => false, 'length' => 4000, 'default' => '']],
				['registers', 'folder', Types::STRING, ['notnull' => false, 'length' => 4000, 'default' => '']],
			],
			$calls
		);
	}

	public function testExistingColumnsAreLeftAlone(): void {
		$calls = [];
		$this->runChange(
			objects: $this->table(existing: ['locked', 'authorization', 'folder'], calls: $calls, label: 'objects'),
			registers: $this->table(existing: ['folder'], calls: $calls, label: 'registers')
		);

		$this->assertSame([['objects', 'owner', Types::STRING, ['notnull' => false, 'length' => 64, 'default' => '']]], $calls);
	}

	/**
	 * A table double that has these columns and records each added column.
	 *
	 * @param list<string> $existing The columns it has.
	 * @param list<array>  $calls    Receives [label, name, type, options] per addColumn.
	 * @param string       $label    Which table.
	 *
	 * @return mixed The double.
	 */
	private function table(array $existing, array &$calls, string $label): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$calls, $label) {
			$calls[] = [$label, $name, $type, $options];
			return $this->createColumnMock();
		});
		return $table;
	}

	/**
	 * Run the schema change on a schema holding these two tables.
	 *
	 * @param mixed $objects   The objects table double.
	 * @param mixed $registers The registers table double.
	 *
	 * @return void
	 */
	private function runChange(mixed $objects, mixed $registers): void {
		$tables = ['openregister_objects' => $objects, 'openregister_registers' => $registers];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('getTable')->willReturnCallback(static fn (string $name): mixed => $tables[$name]);

		$this->assertSame($schema, (new Version1Date20250115230511())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
