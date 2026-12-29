<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260915061500;
use OCA\OpenRegister\Tests\Support\RecordsSchemaCalls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every call the migration makes, in order, against a recorded golden file.
 *
 * Each run starts from a schema where only the named tables exist, without any of the columns or
 * indexes the migration adds. The golden file was written from the migration as it was before its
 * tables and columns moved into a JSON data file, so each column's type and options, the primary keys,
 * every index, the output messages and the order of all of them stay exactly as they were.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260915061500::class)]
class Version1Date20260915061500GoldenTest extends TestCase {
	use RecordsSchemaCalls;

	private const GOLDEN = __DIR__ . '/fixtures/Version1Date20260915061500.golden.json';

	/**
	 * The recorded runs: run name => the tables that exist before it.
	 *
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function runs(): array {
		return [
			'tables absent' => ['tables absent', []],
			'tables present' => ['tables present', ['openregister_favourites', 'openregister_object_views']],
		];
	}

	#[DataProvider('runs')]
	public function testTheRunMakesExactlyTheRecordedCalls(string $run, array $existing): void {
		$schema = $this->recordingSchema(existing: $existing);

		$result = (new Version1Date20260915061500())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame($this->goldenCalls(file: self::GOLDEN)[$run], $this->calls);
	}

	public function testTheGoldenFileRecordsEveryRun(): void {
		$this->assertSame(array_keys(self::runs()), array_keys($this->goldenCalls(file: self::GOLDEN)));
	}
}//end class
