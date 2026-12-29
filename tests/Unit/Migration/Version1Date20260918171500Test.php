<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260918171500;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Version1Date20260918171500 gives the audit trail table its cause and cause_run columns and their
 * index, each only when missing, and returns the schema whatever it finds.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20260918171500::class)]
class Version1Date20260918171500Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Calls made on the table double, in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * Run the change on a schema with or without the audit table holding the given columns and indexes.
	 *
	 * @param bool               $exists  Whether the audit trail table exists.
	 * @param array<int, string> $present Columns and indexes the table has.
	 *
	 * @return void
	 */
	private function runChange(bool $exists, array $present=[]): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(fn (string $name): bool => in_array($name, $present, true));
		$table->method('hasIndex')->willReturnCallback(fn (string $name): bool => in_array($name, $present, true));
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options=[]) {
				$this->calls[] = ['addColumn', $name, $type, $options];
				return $this->createColumnMock();
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, ?string $name=null) use ($table) {
				$this->calls[] = ['addIndex', $cols, $name];
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_audit_trails')->willReturn($exists);
		$schema->method('getTable')->with('openregister_audit_trails')->willReturn($table);

		$method = new ReflectionMethod(Version1Date20260918171500::class, 'changeTargetedSchema');
		$result = $method->invoke(new Version1Date20260918171500(), $this->createMock(IOutput::class), static fn () => $schema, []);
		$this->assertSame($schema, $result);
	}

	public function testAMissingTableIsLeftAlone(): void {
		$this->runChange(false);

		$this->assertSame([], $this->calls);
	}

	public function testAnOldTableGetsBothColumnsAndTheIndex(): void {
		$this->runChange(true);

		$this->assertSame(
			[
				['addColumn', 'cause', Types::STRING, ['notnull' => false, 'length' => 32]],
				['addColumn', 'cause_run', Types::STRING, ['notnull' => false, 'length' => 64]],
				['addIndex', ['cause', 'cause_run'], 'or_audit_cause'],
			],
			$this->calls
		);
	}

	public function testOnlyWhatIsMissingIsAdded(): void {
		$this->runChange(true, ['cause', 'or_audit_cause']);

		$this->assertSame([['addColumn', 'cause_run', Types::STRING, ['notnull' => false, 'length' => 64]]], $this->calls);
	}

	public function testAnUpToDateTableGetsNothing(): void {
		$this->runChange(true, ['cause', 'cause_run', 'or_audit_cause']);

		$this->assertSame([], $this->calls);
	}
}//end class
