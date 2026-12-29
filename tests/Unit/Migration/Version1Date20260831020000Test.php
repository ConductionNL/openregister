<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Migration\Version1Date20260831020000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The counterparty columns on organisations.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260831020000::class)]
class Version1Date20260831020000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testBothColumnsAreAddedAndReported(): void {
		$calls  = [];
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('openregister_organisations: added is_local_tenant, remote_instance_url');

		$this->runChange(table: $this->table(existing: [], calls: $calls), output: $output);

		$this->assertSame(['is_local_tenant', 'remote_instance_url'], array_column($calls, 0));
		$this->assertSame([Types::BOOLEAN, Types::STRING], array_column($calls, 1));
		$this->assertTrue($calls[0][2]['default']);
		$this->assertSame(512, $calls[1][2]['length']);
	}

	public function testOnlyTheMissingColumnIsAddedAndReported(): void {
		$calls  = [];
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('openregister_organisations: added remote_instance_url');

		$this->runChange(table: $this->table(existing: ['is_local_tenant'], calls: $calls), output: $output);

		$this->assertSame(['remote_instance_url'], array_column($calls, 0));
	}

	public function testNothingMissingReportsNothing(): void {
		$calls  = [];
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->runChange(table: $this->table(existing: ['is_local_tenant', 'remote_instance_url'], calls: $calls), output: $output);

		$this->assertSame([], $calls);
	}

	public function testAMissingTableIsWarnedAbout(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('openregister_organisations is absent; skipping the counterparty columns');
		$output->expects($this->never())->method('info');

		$this->runChange(table: null, output: $output);
	}

	/**
	 * A table double that has these columns and records each added column.
	 *
	 * @param list<string> $existing The columns it has.
	 * @param list<array>  $calls    Receives [name, type, options] per addColumn.
	 *
	 * @return mixed The double.
	 */
	private function table(array $existing, array &$calls): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$calls) {
			$calls[] = [$name, $type, $options];
			return $this->createColumnMock();
		});
		return $table;
	}

	/**
	 * Run the change on a schema holding this organisations table, or none.
	 *
	 * @param mixed   $table  The table double, or null.
	 * @param IOutput $output The output double.
	 *
	 * @return void
	 */
	private function runChange(mixed $table, IOutput $output): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn($table !== null);
		$schema->method('getTable')->willReturnCallback(static fn (): mixed => $table);

		$this->assertSame($schema, (new Version1Date20260831020000())->changeSchema($output, static fn () => $schema, []));
	}
}
