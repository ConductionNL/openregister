<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261113120100;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Scheduled reports gain `kind` and `options`, and `register_id` becomes nullable.
 *
 * Called outside Nextcloud's migration service, so the targeted step runs its schema change
 * directly on the schema handed in.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261113120100::class)]
class Version1Date20261113120100Test extends TestCase {
	use SchemaTableMockTrait;

	public function testAnOldTableIsBroughtUpToDate(): void {
		$added    = [];
		$relaxed  = [];
		$register = $this->createColumnMock();
		$register->method('getNotnull')->willReturn(true);
		$register->method('setNotnull')->willReturnCallback(static function (bool $value) use (&$relaxed, $register) {
			$relaxed[] = $value;
			return $register;
		});
		$table = $this->table(['register_id' => $register], $added);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Added kind and options to openregister_scheduled_reports');

		$schema = $this->schemaWith($table);
		$this->assertSame($schema, (new Version1Date20261113120100())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame(
			[
				['kind', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'export']],
				['options', Types::TEXT, ['notnull' => false]],
			],
			$added
		);
		$this->assertSame([false], $relaxed);
	}

	public function testAnUpToDateTableIsLeftQuietly(): void {
		$added    = [];
		$register = $this->createColumnMock();
		$register->method('getNotnull')->willReturn(false);
		$register->expects($this->never())->method('setNotnull');
		$table  = $this->table(['kind' => $this->createColumnMock(), 'options' => $this->createColumnMock(), 'register_id' => $register], $added);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$schema = $this->schemaWith($table);
		$this->assertSame($schema, (new Version1Date20261113120100())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame([], $added);
	}

	public function testOnlyTheNullabilityChangeStillReports(): void {
		$added    = [];
		$register = $this->createColumnMock();
		$register->method('getNotnull')->willReturn(true);
		$register->expects($this->once())->method('setNotnull')->with(false);
		$table  = $this->table(['kind' => $this->createColumnMock(), 'options' => $this->createColumnMock(), 'register_id' => $register], $added);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info');

		$schema = $this->schemaWith($table);
		(new Version1Date20261113120100())->changeSchema($output, static fn () => $schema, []);
		$this->assertSame([], $added);
	}

	public function testATableWithoutRegisterIdOnlyGainsTheColumns(): void {
		$added = [];
		$table = $this->table([], $added);
		$table->expects($this->never())->method('getColumn');

		$schema = $this->schemaWith($table);
		(new Version1Date20261113120100())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
		$this->assertSame(['kind', 'options'], array_column($added, 0));
	}

	public function testAMissingTableIsLeft(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20261113120100())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	/**
	 * A table double holding the given columns, recording added ones.
	 *
	 * @param array<string, object>    $columns Existing columns by name.
	 * @param array<int, array<mixed>> $added   Added columns, collected.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject The table double.
	 */
	private function table(array $columns, array &$added): \PHPUnit\Framework\MockObject\MockObject {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => isset($columns[$name]));
		$table->method('getColumn')->willReturnCallback(static fn (string $name) => $columns[$name]);
		$column = $this->createColumnMock();
		$table->method('addColumn')->willReturnCallback(static function (string $name, string $type, array $options) use (&$added, $column) {
			$added[] = [$name, $type, $options];
			return $column;
		});
		return $table;
	}

	/**
	 * A schema holding the scheduled-reports table.
	 *
	 * @param object $table The table double.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schemaWith(object $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_scheduled_reports')->willReturn(true);
		$schema->method('getTable')->with('openregister_scheduled_reports')->willReturn($table);
		return $schema;
	}
}
