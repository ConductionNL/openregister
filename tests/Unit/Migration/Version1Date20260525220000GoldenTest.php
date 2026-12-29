<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260525220000;
use OCA\OpenRegister\Tests\Support\RecordsSchemaCalls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every call the openregister_timetracker_links migration makes, in order, against a recorded golden file.
 *
 * Two runs are recorded: on a schema without the table, and on a schema whose table has none of the
 * columns the migration adds later. The golden file was written from the migration as it was before its
 * table moved into a JSON data file, so each column's type and options, the primary key, every index,
 * the output messages and the order of all of them stay exactly as they were.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260525220000::class)]
class Version1Date20260525220000GoldenTest extends TestCase {
	use RecordsSchemaCalls;

	private const GOLDEN = __DIR__ . '/fixtures/Version1Date20260525220000.golden.json';

	public function testAMissingTableIsCreatedWithTheRecordedCalls(): void {
		$this->assertRecordedRun(existing: [], run: 'create');
	}

	public function testAnExistingTableGetsTheRecordedColumns(): void {
		$this->assertRecordedRun(existing: ['openregister_timetracker_links'], run: 'extend');
	}

	public function testTheGoldenFileCreatesTheTableAndExtendsIt(): void {
		$golden = $this->goldenCalls(file: self::GOLDEN);

		$this->assertSame(['openregister_timetracker_links', 'createTable'], $golden['create'][0]);
		$this->assertNotSame([], array_filter($golden['extend'], static fn (array $call): bool => $call[1] === 'addColumn'));
	}

	/**
	 * Run the migration on a schema with the given tables and compare with one recorded run.
	 *
	 * @param list<string> $existing The tables that already exist.
	 * @param string       $run      The recorded run: create or extend.
	 *
	 * @return void
	 */
	private function assertRecordedRun(array $existing, string $run): void {
		$schema = $this->recordingSchema(existing: $existing);

		$result = (new Version1Date20260525220000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame($this->goldenCalls(file: self::GOLDEN)[$run], $this->calls);
	}
}//end class
