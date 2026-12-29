<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260903090000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Per-schema object tables gain the `_quality` JSON column.
 *
 * Only tables named `<prefix>openregister_table_*` that carry `_uuid` (a real object table)
 * and lack `_quality` are changed; the prefix is the instance's own.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260903090000::class)]
class Version1Date20260903090000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Tables that received the column, with what they received.
	 *
	 * @var array<string, array<mixed>>
	 */
	private array $added = [];

	public function testOnlyObjectTablesWithoutQualityGainIt(): void {
		$schema = $this->schemaWith(
			[
				'oc_openregister_table_1_cases'     => ['_uuid'],
				'oc_openregister_table_1_people'    => ['_uuid', '_quality'],
				'oc_openregister_table_2_notes'     => ['title'],
				'oc_openregister_schemas'           => ['_uuid'],
				'nc_openregister_table_3_elsewhere' => ['_uuid'],
				'oc_openregister_table_4_tasks'     => ['_uuid', 'title'],
			]
		);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('quality metadata: added _quality to 2 per-schema object table(s)');

		$this->assertSame($schema, $this->step('oc_')->changeSchema($output, static fn () => $schema, []));
		$this->assertSame(
			[
				'oc_openregister_table_1_cases' => ['_quality', Types::JSON, ['notnull' => false]],
				'oc_openregister_table_4_tasks' => ['_quality', Types::JSON, ['notnull' => false]],
			],
			$this->added
		);
	}

	public function testTheInstancesOwnPrefixIsUsed(): void {
		$schema = $this->schemaWith(
			['oc_openregister_table_1_cases' => ['_uuid'], 'nc_openregister_table_3_elsewhere' => ['_uuid']]
		);

		$this->step('nc_')->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
		$this->assertSame(['nc_openregister_table_3_elsewhere'], array_keys($this->added));
	}

	public function testThePrefixDefaultsToOc(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->once())->method('getSystemValueString')->with('dbtableprefix', 'oc_')->willReturn('oc_');
		$schema = $this->schemaWith([]);

		(new Version1Date20260903090000($config))->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	public function testNothingToDoIsSaid(): void {
		$schema = $this->schemaWith(['oc_openregister_table_1_people' => ['_uuid', '_quality'], 'oc_filecache' => []]);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('quality metadata: every per-schema object table already has _quality, nothing to do');

		$this->assertSame($schema, $this->step('oc_')->changeSchema($output, static fn () => $schema, []));
		$this->assertSame([], $this->added);
	}

	/**
	 * The step with a configured table prefix.
	 *
	 * @param string $prefix The dbtableprefix.
	 *
	 * @return Version1Date20260903090000 The step.
	 */
	private function step(string $prefix): Version1Date20260903090000 {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn($prefix);
		return new Version1Date20260903090000($config);
	}

	/**
	 * A schema listing the given tables, each with its columns; added columns are recorded.
	 *
	 * @param array<string, array<int, string>> $tables Columns per table name.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schemaWith(array $tables): ISchemaWrapper {
		$doubles = [];
		foreach ($tables as $name => $columns) {
			$table = $this->createTableMock();
			$table->method('getName')->willReturn($name);
			$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => in_array($column, $columns, true));
			$column = $this->createColumnMock();
			$table->method('addColumn')->willReturnCallback(function (string $col, string $type, array $options) use ($name, $column) {
				$this->added[$name] = [$col, $type, $options];
				return $column;
			});
			$doubles[] = $table;
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('getTables')->willReturn($doubles);
		return $schema;
	}
}
