<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250626031231;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The source column on registers and schemas becomes nullable with the default `internal`.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250626031231::class)]
class Version1Date20250626031231Test extends TestCase {
	use SchemaTableMockTrait;

	public function testBothSourceColumnsAreRelaxed(): void {
		$this->runChange(tables: [
			'openregister_registers' => $this->tableWithSource(),
			'openregister_schemas'   => $this->tableWithSource(),
		]);
	}

	public function testAnAbsentTableOrColumnIsLeftAlone(): void {
		$withoutSource = $this->createTableMock();
		$withoutSource->method('hasColumn')->with('source')->willReturn(false);
		$withoutSource->expects($this->never())->method('getColumn');

		$this->runChange(tables: ['openregister_schemas' => $withoutSource]);
	}

	/**
	 * A table double with a source column that expects to be made nullable with the default once.
	 *
	 * @return mixed The double.
	 */
	private function tableWithSource(): mixed {
		$column = $this->createColumnMock();
		$column->expects($this->once())->method('setNotnull')->with(false);
		$column->expects($this->once())->method('setDefault')->with('internal');

		$table = $this->createTableMock();
		$table->method('hasColumn')->with('source')->willReturn(true);
		$table->method('getColumn')->with('source')->willReturn($column);
		return $table;
	}

	/**
	 * Run the change on a schema holding these tables; any other is absent.
	 *
	 * @param array<string, mixed> $tables The table doubles by name.
	 *
	 * @return void
	 */
	private function runChange(array $tables): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($tables[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name): mixed => $tables[$name]);

		$this->assertSame($schema, (new Version1Date20250626031231())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
