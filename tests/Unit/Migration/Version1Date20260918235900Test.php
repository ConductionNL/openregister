<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260918235900;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Version1Date20260918235900 adds the calendar index to the flow timers table once both calendar
 * columns exist, says so when they do not, and returns the schema whatever it finds.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20260918235900::class)]
class Version1Date20260918235900Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Indexes added, as [columns, name], in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $indexes = [];

	/**
	 * Output lines, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	/**
	 * Run the change on a schema with or without the timers table holding the given columns and indexes.
	 *
	 * @param bool               $exists  Whether the flow timers table exists.
	 * @param array<int, string> $present Columns and indexes the table has.
	 *
	 * @return void
	 */
	private function runChange(bool $exists, array $present=[]): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(fn (string $name): bool => in_array($name, $present, true));
		$table->method('hasIndex')->willReturnCallback(fn (string $name): bool => in_array($name, $present, true));
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, ?string $name=null) use ($table) {
				$this->indexes[] = [$cols, $name];
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flow_timers')->willReturn($exists);
		$schema->method('getTable')->with('openregister_flow_timers')->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		$method = new ReflectionMethod(Version1Date20260918235900::class, 'changeTargetedSchema');
		$this->assertSame($schema, $method->invoke(new Version1Date20260918235900(), $output, static fn () => $schema, []));
	}

	public function testAMissingTableIsLeftAlone(): void {
		$this->runChange(false);

		$this->assertSame([], $this->indexes);
		$this->assertSame([], $this->messages);
	}

	public function testTheIndexLeadsOnTheCalendarSlug(): void {
		$this->runChange(true, ['calendar_slug', 'state']);

		$this->assertSame([[['calendar_slug', 'state'], 'or_flowtimer_cal_idx']], $this->indexes);
		$this->assertSame(['Added or_flowtimer_cal_idx to openregister_flow_timers'], $this->messages);
	}

	public function testAnExistingIndexIsNotAddedAgain(): void {
		$this->runChange(true, ['calendar_slug', 'state', 'or_flowtimer_cal_idx']);

		$this->assertSame([], $this->indexes);
		$this->assertSame([], $this->messages);
	}

	public function testAMissingCalendarColumnSkipsTheIndexAndSaysSo(): void {
		foreach ([['state'], ['calendar_slug'], []] as $present) {
			$this->indexes  = [];
			$this->messages = [];
			$this->runChange(true, $present);

			$this->assertSame([], $this->indexes);
			$this->assertSame(['openregister_flow_timers has no calendar columns yet; skipping the calendar index'], $this->messages);
		}
	}
}//end class
