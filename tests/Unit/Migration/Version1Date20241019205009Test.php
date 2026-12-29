<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20241019205009;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The uuid and version columns on sources, schemas, registers and objects.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20241019205009::class)]
class Version1Date20241019205009Test extends TestCase {
	use SchemaTableMockTrait;

	public function testEveryMissingColumnIsAddedInOrder(): void {
		$calls  = [];
		$tables = [
			'openregister_sources'   => $this->table(existing: [], calls: $calls, label: 'sources'),
			'openregister_schemas'   => $this->table(existing: [], calls: $calls, label: 'schemas'),
			'openregister_registers' => $this->table(existing: [], calls: $calls, label: 'registers'),
			'openregister_objects'   => $this->table(existing: [], calls: $calls, label: 'objects'),
		];

		$this->runChange(tables: $tables);

		$this->assertSame(
			[
				'sources column uuid notnull=1 length=255',
				'sources index openregister_sources_uuid_index on uuid',
				'sources column version notnull=1 length=255 default=0.0.1',
				'schemas column uuid notnull=1 length=255',
				'schemas index openregister_schemas_uuid_index on uuid',
				'registers column uuid notnull=1 length=255',
				'registers index openregister_registers_uuid_index on uuid',
				'registers column version notnull=1 length=255 default=0.0.1',
				'objects column version notnull=1 length=255 default=0.0.1',
			],
			$calls
		);
	}

	public function testExistingColumnsAreLeftAlone(): void {
		$calls  = [];
		$tables = [
			'openregister_sources'   => $this->table(existing: ['uuid'], calls: $calls, label: 'sources'),
			'openregister_schemas'   => $this->table(existing: ['uuid'], calls: $calls, label: 'schemas'),
			'openregister_registers' => $this->table(existing: ['version'], calls: $calls, label: 'registers'),
			'openregister_objects'   => $this->table(existing: ['version'], calls: $calls, label: 'objects'),
		];

		$this->runChange(tables: $tables);

		$this->assertSame(
			[
				'sources column version notnull=1 length=255 default=0.0.1',
				'registers column uuid notnull=1 length=255',
				'registers index openregister_registers_uuid_index on uuid',
			],
			$calls
		);
	}

	public function testNothingIsAddedWhenEveryColumnExists(): void {
		$calls  = [];
		$all    = ['uuid', 'version'];
		$tables = [
			'openregister_sources'   => $this->table(existing: $all, calls: $calls, label: 'sources'),
			'openregister_schemas'   => $this->table(existing: $all, calls: $calls, label: 'schemas'),
			'openregister_registers' => $this->table(existing: $all, calls: $calls, label: 'registers'),
			'openregister_objects'   => $this->table(existing: $all, calls: $calls, label: 'objects'),
		];

		$this->runChange(tables: $tables);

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
		$table->method('addColumn')->willReturnCallback(function (string $name, string $typeName, array $options = []) use (&$calls, $label) {
			$parts = [];
			foreach ($options as $key => $value) {
				$parts[] = $key . '=' . (string) $value;
			}

			$calls[] = $label . ' column ' . $name . ' ' . implode(' ', $parts);
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$calls, $label, $table) {
			$calls[] = $label . ' index ' . $name . ' on ' . implode(',', $cols);
			return $table;
		});
		return $table;
	}

	/**
	 * Run the schema change on a schema holding these tables.
	 *
	 * @param array<string, mixed> $tables The table doubles by name.
	 *
	 * @return void
	 */
	private function runChange(array $tables): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('getTable')->willReturnCallback(static fn (string $name): mixed => $tables[$name]);

		$result = (new Version1Date20241019205009())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
		$this->assertSame($schema, $result);
	}
}
