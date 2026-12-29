<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251216100000;
use OCA\OpenRegister\Tests\Support\RecordsSchemaCalls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every call the openregister_webhook_logs migration makes, in order, against a recorded golden file.
 *
 * Two runs are recorded: on a schema without the table, and on one where it already exists. The golden
 * file was written from the migration as it was before its table moved into a JSON data file, so each
 * column's type and options, the primary key, every index, the output messages and the order of all of
 * them stay exactly as they were.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251216100000::class)]
class Version1Date20251216100000GoldenTest extends TestCase {
	use RecordsSchemaCalls {
		recordingTable as private recordingPlainTable;
	}

	private const GOLDEN = __DIR__ . '/fixtures/Version1Date20251216100000.golden.json';

	/**
	 * The recorded runs: run name => the tables that exist before it.
	 *
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function runs(): array {
		return [
			'table absent' => ['table absent', []],
			'table present' => ['table present', ['openregister_webhook_logs']],
		];
	}

	#[DataProvider('runs')]
	public function testTheRunMakesExactlyTheRecordedCalls(string $run, array $existing): void {
		$schema = $this->recordingSchema(existing: $existing);

		$result = (new Version1Date20251216100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame($this->goldenCalls(file: self::GOLDEN)[$run], $this->calls);
	}

	public function testTheGoldenFileRecordsEveryRun(): void {
		$golden = $this->goldenCalls(file: self::GOLDEN);

		$this->assertSame(array_keys(self::runs()), array_keys($golden));
		$this->assertContains(['openregister_webhook_logs', 'createTable'], $golden['table absent']);
	}

	/**
	 * A recording table that also records the foreign key the migration adds.
	 *
	 * @param string $name The table name.
	 *
	 * @return mixed The double.
	 */
	private function recordingTable(string $name): mixed {
		$table = $this->recordingPlainTable($name);
		$table->method('addForeignKeyConstraint')->willReturnCallback(function (...$arguments) use ($name, $table) {
			$this->calls[] = [$name, 'addForeignKeyConstraint', ...$arguments];
			return $table;
		});

		return $table;
	}
}//end class
