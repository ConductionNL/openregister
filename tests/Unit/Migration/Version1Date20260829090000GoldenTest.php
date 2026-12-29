<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260829090000;
use OCA\OpenRegister\Tests\Support\RecordsSchemaCalls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every call the migration makes on a schema without the flow definition and version stores, in order, against a recorded golden file.
 *
 * The golden file was written from the migration as it was before its table and column definitions
 * moved into a JSON data file, so each column's type and options, the primary keys, every index (unique
 * or not, its name and columns), the output messages and the order of all of them stay exactly as they were.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260829090000::class)]
class Version1Date20260829090000GoldenTest extends TestCase {
	use RecordsSchemaCalls;

	private const GOLDEN = __DIR__ . '/fixtures/Version1Date20260829090000.golden.json';

	public function testTheSchemaGetsExactlyTheRecordedCalls(): void {
		$schema = $this->recordingSchema(existing: ['openregister_flows', 'openregister_flow_runs']);

		$result = (new Version1Date20260829090000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame($this->goldenCalls(file: self::GOLDEN), $this->calls);
	}

	public function testTheGoldenFileAddsEveryColumn(): void {
		$added = array_filter($this->goldenCalls(file: self::GOLDEN), static fn (array $call): bool => $call[1] === 'addColumn');

		$this->assertCount(19, $added);
	}
}//end class
