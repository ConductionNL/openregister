<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260907100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The semver and semver_source columns on flows and flow versions.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260907100000::class)]
class Version1Date20260907100000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testBothTablesGetTheMissingColumns(): void {
		$added    = [];
		$versions = $this->table(existing: [], added: $added, label: 'versions');
		$flows    = $this->table(existing: ['semver'], added: $added, label: 'flows');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('Added semantic version columns to flows and flow versions; the ordinal is unchanged.');
		$this->runChange(schema: $this->schema(versions: $versions, flows: $flows), output: $output);

		$this->assertSame(['versions.semver' => 32, 'versions.semver_source' => 16, 'flows.semver_source' => 16], $added);
	}

	public function testOneTableAloneIsEnough(): void {
		$added = [];
		$flows = $this->table(existing: [], added: $added, label: 'flows');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info');
		$this->runChange(schema: $this->schema(versions: null, flows: $flows), output: $output);

		$this->assertSame(['flows.semver' => 32, 'flows.semver_source' => 16], $added);
	}

	public function testNothingMissingReportsNothing(): void {
		$added    = [];
		$versions = $this->table(existing: ['semver', 'semver_source'], added: $added, label: 'versions');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$this->runChange(schema: $this->schema(versions: $versions, flows: null), output: $output);

		$this->assertSame([], $added);
	}

	/**
	 * A table double that has these columns and records what is added to it.
	 *
	 * @param list<string>       $existing The columns it has.
	 * @param array<string, int> $added    Receives "label.column" => length.
	 * @param string             $label    The prefix in $added.
	 *
	 * @return mixed The double.
	 */
	private function table(array $existing, array &$added, string $label): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$added, $label) {
			$this->assertSame(false, $spec['notnull']);
			$added[$label . '.' . $name] = $spec['length'];
			return $this->createColumnMock();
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
		$method = new ReflectionMethod(Version1Date20260907100000::class, 'changeTargetedSchema');
		$this->assertSame($schema, $method->invoke(new Version1Date20260907100000(), $output, static fn () => $schema, []));
	}

	/**
	 * A schema holding the flow versions and flows tables, each a double or absent.
	 *
	 * @param mixed $versions The flow versions table, or null.
	 * @param mixed $flows    The flows table, or null.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(mixed $versions, mixed $flows): ISchemaWrapper {
		$tables = ['openregister_flow_versions' => $versions, 'openregister_flows' => $flows];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => ($tables[$name] ?? null) !== null);
		$schema->method('getTable')->willReturnCallback(static fn (string $name): mixed => $tables[$name]);
		return $schema;
	}
}
