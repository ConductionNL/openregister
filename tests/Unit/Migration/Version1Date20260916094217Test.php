<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Migration\Version1Date20260916094217;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The shared_with column on registers and schemas.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260916094217::class)]
class Version1Date20260916094217Test extends TestCase {
	use SchemaTableMockTrait;

	private const OPTIONS = [
		'notnull' => false,
		'default' => null,
		'comment' => 'JSON list of organisation UUIDs that may read this row as shared master data',
	];

	public function testBothTablesGetTheColumnAndTheCountIsReported(): void {
		$registers = [];
		$schemas   = [];
		$output    = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('shared master data: added shared_with to 2 table(s)');
		$output->expects($this->never())->method('warning');

		$this->runChange(
			schema: $this->schema(tables: [
				'openregister_registers' => $this->table(columns: [], indexes: [], calls: $registers),
				'openregister_schemas'   => $this->table(columns: [], indexes: [], calls: $schemas),
			]),
			output: $output
		);

		$this->assertSame([['shared_with', Types::TEXT, self::OPTIONS]], $registers);
		$this->assertSame([['shared_with', Types::TEXT, self::OPTIONS]], $schemas);
	}

	public function testAnAbsentTableIsWarnedAboutAndAnExistingColumnLeftAlone(): void {
		$schemas = [];
		$output  = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('shared master data: table openregister_registers is absent, skipping');
		$output->expects($this->once())->method('info')->with('shared master data: the shared_with column is already present, nothing to do');

		$this->runChange(
			schema: $this->schema(tables: ['openregister_schemas' => $this->table(columns: ['shared_with'], indexes: [], calls: $schemas)]),
			output: $output
		);

		$this->assertSame([], $schemas);
	}

	public function testOneTableAddedCountsOne(): void {
		$registers = [];
		$schemas   = [];
		$output    = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('shared master data: added shared_with to 1 table(s)');

		$this->runChange(
			schema: $this->schema(tables: [
				'openregister_registers' => $this->table(columns: ['shared_with'], indexes: [], calls: $registers),
				'openregister_schemas'   => $this->table(columns: [], indexes: [], calls: $schemas),
			]),
			output: $output
		);

		$this->assertSame([], $registers);
		$this->assertSame(['shared_with'], array_column($schemas, 0));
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
		$method = new ReflectionMethod(Version1Date20260916094217::class, 'changeTargetedSchema');
		$this->assertSame($schema, $method->invoke(new Version1Date20260916094217(), $output, static fn () => $schema, []));
	}

	/**
	 * A table double with these columns and indexes that records what is added to it.
	 *
	 * @param list<string> $columns The columns it has.
	 * @param list<string> $indexes The indexes it has.
	 * @param list<array>  $calls   Receives one entry per addition.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns, array $indexes, array &$calls): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $typeName, array $options = []) use (&$calls) {
			$calls[] = [$name, $typeName, $options];
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $columns, string $indexName) use (&$calls, $table) {
			$calls[] = [$indexName, $columns];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(static function (array $columns, string $indexName) use (&$calls, $table) {
			$calls[] = ['unique ' . $indexName, $columns];
			return $table;
		});
		return $table;
	}

	/**
	 * A schema double holding these tables; any other is absent.
	 *
	 * @param array<string, mixed> $tables The table doubles by name.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(array $tables): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $tableName): bool => isset($tables[$tableName]));
		$schema->method('getTable')->willReturnCallback(static fn (string $tableName): mixed => $tables[$tableName]);
		return $schema;
	}

}
