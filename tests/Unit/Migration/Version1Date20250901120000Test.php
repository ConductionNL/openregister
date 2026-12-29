<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250901120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20250901120000 adds the summary column to openregister_objects once, with its fixed type and options, and returns
 * the schema whatever it finds.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20250901120000::class)]
class Version1Date20250901120000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Columns added, as [name, type, options], in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $added = [];

	/**
	 * Output lines, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	/**
	 * Run the step with or without the table, and with or without the column.
	 *
	 * @param bool $tableExists  Whether openregister_objects exists.
	 * @param bool $columnExists Whether it already has the summary column.
	 *
	 * @return void
	 */
	private function runStep(bool $tableExists, bool $columnExists): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('summary')->willReturn($columnExists);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options=[]) {
				$this->added[] = [$name, $type, $options];
				return $this->createColumnMock();
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_objects')->willReturn($tableExists);
		$schema->method('getTable')->with('openregister_objects')->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		$this->assertSame($schema, (new Version1Date20250901120000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testAMissingColumnIsAddedWithItsOptions(): void {
		$this->runStep(true, false);

		$this->assertSame(
			[['summary', 'text', ['notnull' => false, 'default' => null, 'comment' => 'Summary of the object extracted from configured schema property']]],
			$this->added
		);
		$this->assertSame(['Added summary column to openregister_objects table'], $this->messages);
	}

	public function testAnExistingColumnIsLeftAlone(): void {
		$this->runStep(true, true);

		$this->assertSame([], $this->added);
		$this->assertSame([], $this->messages);
	}

	public function testAMissingTableIsLeftAlone(): void {
		$this->runStep(false, false);

		$this->assertSame([], $this->added);
		$this->assertSame([], $this->messages);
	}
}//end class
