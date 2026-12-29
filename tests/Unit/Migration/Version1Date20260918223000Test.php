<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260918223000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The working-day roll columns on flow timers and timer events.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260918223000::class)]
class Version1Date20260918223000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testBothTablesGetEveryMissingColumn(): void {
		$calls    = [];
		$timers = $this->table(existing: ['rolled_by'], calls: $calls, label: 'timers');
		$events     = $this->table(existing: [], calls: $calls, label: 'events');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Added roll_to_working_day to openregister_flow_timers');
		$this->runChange(schema: $this->schema(timers: $timers, events: $events), output: $output);

		$this->assertSame(
			[
				'timers column roll_to_working_day ' . Types::STRING,
				'timers column unrolled_at ' . Types::DATETIME,
				'events column unrolled_at ' . Types::DATETIME,
				'events column rolled_by ' . Types::STRING,
			],
			$calls
		);
	}

	public function testOnlyTheRollColumnIsReported(): void {
		$calls  = [];
		$timers = $this->table(existing: ['roll_to_working_day'], calls: $calls, label: 'timers');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$this->runChange(schema: $this->schema(timers: $timers, events: null), output: $output);

		$this->assertSame(['timers column unrolled_at ' . Types::DATETIME, 'timers column rolled_by ' . Types::STRING], $calls);
	}

	public function testNothingMissingReportsNothing(): void {
		$calls = [];
		$events  = $this->table(existing: ['unrolled_at', 'rolled_by'], calls: $calls, label: 'events');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$this->runChange(schema: $this->schema(timers: null, events: $events), output: $output);

		$this->assertSame([], $calls);
	}

	/**
	 * A table double that has these columns and records what is added to it.
	 *
	 * @param list<string> $existing The columns it has.
	 * @param list<string> $calls    Receives one line per addColumn or addIndex.
	 * @param string       $label    The prefix of each line.
	 *
	 * @return mixed The double.
	 */
	private function table(array $existing, array &$calls, string $label): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type) use (&$calls, $label) {
			$calls[] = $label . ' column ' . $name . ' ' . $type;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$calls, $label, $table) {
			$calls[] = $label . ' index ' . $name . ' on ' . implode(',', $cols);
			return $table;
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
		$method = new ReflectionMethod(Version1Date20260918223000::class, 'changeTargetedSchema');
		$this->assertSame($schema, $method->invoke(new Version1Date20260918223000(), $output, static fn () => $schema, []));
	}

	/**
	 * A schema holding the timers and timer events tables, each a double or absent.
	 *
	 * @param mixed $timers The timers table, or null.
	 * @param mixed $events The timer events table, or null.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(mixed $timers, mixed $events): ISchemaWrapper {
		$tables = ['openregister_flow_timers' => $timers, 'openregister_flow_timer_events' => $events];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => ($tables[$name] ?? null) !== null);
		$schema->method('getTable')->willReturnCallback(static fn (string $name): mixed => $tables[$name]);
		return $schema;
	}
}
