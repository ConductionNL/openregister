<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261106140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20261106140000: a nullable flows column on configurations.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261106140000
 */
class Version1Date20261106140000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheFlowsColumnIsAddedNullableWhenAbsent(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('flows')->willReturn(false);
		$table->expects($this->once())->method('addColumn')
			->with('flows', Types::TEXT, ['notnull' => false, 'default' => null])
			->willReturn($this->createMock(IColumn::class));

		$this->change(schema: $this->schema(hasTable: true, table: $table));
	}

	public function testAnExistingFlowsColumnIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('flows')->willReturn(true);
		$table->expects($this->never())->method('addColumn');

		$this->change(schema: $this->schema(hasTable: true, table: $table));
	}

	public function testAnInstallWithoutTheTableIsLeftAlone(): void {
		$table  = $this->createTableMock();
		$schema = $this->schema(hasTable: false, table: $table);
		$table->expects($this->never())->method('addColumn');

		$this->assertSame($schema, $this->change(schema: $schema));
	}

	private function change(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version1Date20261106140000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	private function schema(bool $hasTable, object $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_configurations')->willReturn($hasTable);
		$schema->method('getTable')->with('openregister_configurations')->willReturn($table);
		return $schema;
	}
}
