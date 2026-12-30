<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260901123000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The subject-scoped flow-run index: added once, reported, and left alone after.
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260901123000::class)]
class Version1Date20260901123000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheIndexIsAddedAndExplained(): void {
		$table = $this->createTableMock();
		$table->method('hasIndex')->with('or_flowrun_org_subject_idx')->willReturn(false);
		$table->expects($this->once())->method('addIndex')
			->with(['organisation', 'subject_uuid', 'status', 'id'], 'or_flowrun_org_subject_idx');

		$this->assertSame(
			[
				'Added or_flowrun_org_subject_idx on openregister_flow_runs(organisation, subject_uuid, status, id): '
				. 'the subject-scoped live and completed reads are a range scan on one case '
				. 'rather than a walk over every run of the tenant.',
			],
			$this->runChange(table: $table)
		);
	}

	public function testAnExistingIndexIsReportedAndLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasIndex')->with('or_flowrun_org_subject_idx')->willReturn(true);
		$table->expects($this->never())->method('addIndex');

		$this->assertSame(
			['or_flowrun_org_subject_idx already present on openregister_flow_runs; nothing to do.'],
			$this->runChange(table: $table)
		);
	}

	public function testAMissingTableIsSkippedSilently(): void {
		$this->assertSame([], $this->runChange(table: null));
	}

	/**
	 * Run changeSchema against a schema holding this flow-runs table, or none, and collect its lines.
	 *
	 * @param mixed $table The flow-runs table double, or null when the table is absent.
	 *
	 * @return array<int, string> The info lines.
	 */
	private function runChange(mixed $table): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flow_runs')->willReturn($table !== null);
		if ($table !== null) {
			$schema->method('getTable')->with('openregister_flow_runs')->willReturn($table);
		}

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20260901123000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
