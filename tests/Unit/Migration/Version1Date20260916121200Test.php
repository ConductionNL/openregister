<?php

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260916121200;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The bulk job reversal migration adds only the job columns and index the table lacks.
 */
#[CoversClass(Version1Date20260916121200::class)]
class Version1Date20260916121200Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Columns added, as name => type, in call order.
	 *
	 * @var array<string, string>
	 */
	private array $addedColumns = [];

	/**
	 * Index names added, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $addedIndexes = [];

	/**
	 * Run the step on a job table with the given columns and indexes; the member table is absent.
	 *
	 * @param array<int, string> $columns Columns the job table has.
	 * @param array<int, string> $indexes Indexes the job table has.
	 *
	 * @return array<int, string> The output lines.
	 */
	private function runOnJobTable(array $columns, array $indexes): array {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options = []) {
				$this->addedColumns[$name] = $type;
				return $this->createColumnMock();
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, ?string $name = null) use ($table) {
				$this->addedIndexes[] = (string) $name;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => $name === 'openregister_bulk_jobs');
		$schema->method('getTable')->with('openregister_bulk_jobs')->willReturn($table);

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$step = new ReflectionMethod(Version1Date20260916121200::class, 'changeTargetedSchema');
		$step->invoke(new Version1Date20260916121200(), $output, static fn () => $schema, []);

		return $messages;
	}//end runOnJobTable()

	/**
	 * A job table without the reversal columns gets all four, in order, and the reverses index.
	 *
	 * @return void
	 */
	public function testAnOldJobTableGetsEveryColumnAndTheIndex(): void {
		$messages = $this->runOnJobTable([], []);

		$this->assertSame(
			[
				'reversal_window'    => Types::INTEGER,
				'reversible_until'   => Types::DATETIME,
				'reverses_job_id'    => Types::BIGINT,
				'reversed_by_job_id' => Types::BIGINT,
			],
			$this->addedColumns
		);
		$this->assertSame(['idx_or_bulkjob_reverses'], $this->addedIndexes);
		$this->assertSame(['Added 4 reversal column(s) to the bulk job tables'], $messages);
	}//end testAnOldJobTableGetsEveryColumnAndTheIndex()

	/**
	 * Only the missing columns are added and a present index is left alone.
	 *
	 * @return void
	 */
	public function testOnlyWhatIsMissingIsAdded(): void {
		$messages = $this->runOnJobTable(['reversal_window', 'reverses_job_id'], ['idx_or_bulkjob_reverses']);

		$this->assertSame(['reversible_until' => Types::DATETIME, 'reversed_by_job_id' => Types::BIGINT], $this->addedColumns);
		$this->assertSame([], $this->addedIndexes);
		$this->assertSame(['Added 2 reversal column(s) to the bulk job tables'], $messages);
	}//end testOnlyWhatIsMissingIsAdded()
}//end class
