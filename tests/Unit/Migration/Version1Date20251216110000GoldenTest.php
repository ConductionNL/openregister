<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251216110000;
use OCA\OpenRegister\Tests\Support\RecordsSchemaCalls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every call the openregister_webhook_logs column migration makes, in order, against a recorded golden file.
 *
 * Two runs are recorded: on a schema without the table, and on one where the table lacks the column. The golden
 * file was written from the migration as it was before it was restructured, so the column's type and
 * options, the output messages and the order of all of them stay exactly as they were.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251216110000::class)]
class Version1Date20251216110000GoldenTest extends TestCase {
	use RecordsSchemaCalls;

	private const GOLDEN = __DIR__ . '/fixtures/Version1Date20251216110000.golden.json';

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

		$result = (new Version1Date20251216110000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame($this->goldenCalls(file: self::GOLDEN)[$run], $this->calls);
	}

	public function testTheGoldenFileRecordsEveryRun(): void {
		$golden = $this->goldenCalls(file: self::GOLDEN);

		$this->assertSame(array_keys(self::runs()), array_keys($golden));
		$this->assertSame([], $golden['table absent']);
		$this->assertSame('addColumn', $golden['table present'][0][1]);
	}
}//end class
