<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251107120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The configuration `type` column becomes NOT NULL with default 'default'.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251107120000::class)]
class Version1Date20251107120000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheTypeColumnGetsItsDefaultAndNotNull(): void {
		$column = $this->createColumnMock();
		$column->expects($this->once())->method('setDefault')->with('default');
		$column->expects($this->once())->method('setNotnull')->with(true);
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('type')->willReturn(true);
		$table->method('getColumn')->with('type')->willReturn($column);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Added default value to openregister_configurations.type column');

		$schema = $this->schemaWith($table);
		$this->assertSame($schema, (new Version1Date20251107120000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testATableWithoutTypeIsLeft(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->expects($this->never())->method('getColumn');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$schema = $this->schemaWith($table);
		$this->assertSame($schema, (new Version1Date20251107120000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testAMissingTableIsLeft(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20251107120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	/**
	 * A schema holding the configurations table.
	 *
	 * @param object $table The table double.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schemaWith(object $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_configurations')->willReturn(true);
		$schema->method('getTable')->with('openregister_configurations')->willReturn($table);
		return $schema;
	}
}
