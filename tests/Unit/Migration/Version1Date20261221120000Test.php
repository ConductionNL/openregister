<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261221120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The slug and configuration columns and their indexes on flows.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261221120000::class)]
class Version1Date20261221120000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testEveryMissingColumnAndIndexIsAddedInOrder(): void {
		$calls = [];
		$table = $this->table(columns: [], indexes: [], calls: $calls);

		$this->runChange(schema: $this->schema(table: $table), output: $this->createMock(IOutput::class));

		$this->assertSame(
			[
				'column slug length=128',
				'column configuration length=255',
				'unique or_flows_org_app_slug on organisation,app,slug',
				'index or_flows_configuration on configuration',
			],
			$calls
		);
	}

	public function testExistingColumnsAndIndexesAreLeftAlone(): void {
		$calls = [];
		$table = $this->table(columns: ['slug'], indexes: ['or_flows_configuration'], calls: $calls);

		$this->runChange(schema: $this->schema(table: $table), output: $this->createMock(IOutput::class));

		$this->assertSame(
			['column configuration length=255', 'unique or_flows_org_app_slug on organisation,app,slug'],
			$calls
		);
	}

	public function testNothingIsAddedWhenEverythingExists(): void {
		$calls = [];
		$table = $this->table(
			columns: ['slug', 'configuration'],
			indexes: ['or_flows_org_app_slug', 'or_flows_configuration'],
			calls: $calls
		);

		$this->runChange(schema: $this->schema(table: $table), output: $this->createMock(IOutput::class));

		$this->assertSame([], $calls);
	}

	public function testAMissingTableIsReportedAndLeftAlone(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('openregister_flows does not exist yet; nothing to alter.');

		$this->runChange(schema: $this->schema(table: null), output: $output);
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
			$this->assertSame(['notnull' => false, 'length' => $options['length'], 'default' => null], $options);
			$calls[] = 'column ' . $name . ' length=' . $options['length'];
			return $this->createColumnMock();
		});
		$table->method('addUniqueIndex')->willReturnCallback(static function (array $cols, string $name) use (&$calls, $table) {
			$calls[] = 'unique ' . $name . ' on ' . implode(',', $cols);
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$calls, $table) {
			$calls[] = 'index ' . $name . ' on ' . implode(',', $cols);
			return $table;
		});
		return $table;
	}

	/**
	 * A schema holding the flows table, or not.
	 *
	 * @param mixed $table The flows table double, or null.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(mixed $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn($table !== null);
		$schema->method('getTable')->willReturnCallback(static fn (): mixed => $table);
		return $schema;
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
		$method = new ReflectionMethod(Version1Date20261221120000::class, 'changeTargetedSchema');
		$this->assertSame($schema, $method->invoke(new Version1Date20261221120000(), $output, static fn () => $schema, []));
	}
}
