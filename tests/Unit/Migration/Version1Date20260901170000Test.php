<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260901170000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The flow timer, fire and event tables are created when absent.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260901170000::class)]
class Version1Date20260901170000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TIMERS = 'openregister_flow_timers';
	private const FIRES  = 'openregister_flow_timer_fires';
	private const EVENTS = 'openregister_flow_timer_events';

	public function testEveryAbsentTableIsCreatedInOrder(): void {
		$this->assertSame([self::TIMERS, self::FIRES, self::EVENTS], $this->createdWith(existing: []));
	}

	public function testOnlyTheAbsentTableIsCreated(): void {
		$this->assertSame([self::FIRES], $this->createdWith(existing: [self::TIMERS, self::EVENTS]));
	}

	public function testNothingIsCreatedWhenEveryTableExists(): void {
		$this->assertSame([], $this->createdWith(existing: [self::TIMERS, self::FIRES, self::EVENTS]));
	}

	/**
	 * Run the change on a schema holding these tables and list what it created.
	 *
	 * @param list<string> $existing The tables that exist.
	 *
	 * @return list<string> The tables created, in order.
	 */
	private function createdWith(array $existing): array {
		$created = [];
		$schema  = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(function (string $name) use (&$created) {
			$created[] = $name;
			return $this->createTableMock();
		});

		$this->assertSame($schema, (new Version1Date20260901170000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
		return $created;
	}
}
