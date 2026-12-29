<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250622212509;
use OCA\OpenRegister\Tests\Support\RecordsSchemaCalls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every call the organisations and data access profiles migration makes, in order, against a recorded golden file.
 *
 * Two runs are recorded, both on a schema whose objects, schemas and registers tables lack the columns this
 * migration adds: once without the two new tables, and once with them. The golden
 * file was written from the migration as it was before its tables moved into a JSON data file, so each
 * column's type and options, the primary key, every index, the output messages and the order of all of
 * them stay exactly as they were.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250622212509::class)]
class Version1Date20250622212509GoldenTest extends TestCase {
	use RecordsSchemaCalls;

	private const EXTENDED = ['openregister_objects', 'openregister_schemas', 'openregister_registers'];

	private const GOLDEN = __DIR__ . '/fixtures/Version1Date20250622212509.golden.json';

	/**
	 * The recorded runs: run name => the tables that exist before it.
	 *
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function runs(): array {
		return [
			'tables absent' => ['tables absent', self::EXTENDED],
			'tables present' => ['tables present', [...self::EXTENDED, 'openregister_organisations', 'openregister_data_access_profiles']],
		];
	}

	#[DataProvider('runs')]
	public function testTheRunMakesExactlyTheRecordedCalls(string $run, array $existing): void {
		$schema = $this->recordingSchema(existing: $existing);

		$result = (new Version1Date20250622212509())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame($this->goldenCalls(file: self::GOLDEN)[$run], $this->calls);
	}

	public function testTheGoldenFileRecordsEveryRun(): void {
		$golden = $this->goldenCalls(file: self::GOLDEN);

		$this->assertSame(array_keys(self::runs()), array_keys($golden));
		$this->assertContains(['openregister_organisations', 'createTable'], $golden['tables absent']);
		$this->assertContains(['openregister_data_access_profiles', 'createTable'], $golden['tables absent']);
	}
}//end class
