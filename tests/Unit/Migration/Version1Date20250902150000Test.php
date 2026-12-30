<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250902150000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20250902150000 adds the facets column to openregister_schemas once, with its fixed type and options, and returns
 * the schema whatever it finds.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20250902150000::class)]
class Version1Date20250902150000Test extends TestCase {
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
	 * @param bool $tableExists  Whether openregister_schemas exists.
	 * @param bool $columnExists Whether it already has the facets column.
	 *
	 * @return void
	 */
	private function runStep(bool $tableExists, bool $columnExists): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('facets')->willReturn($columnExists);
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options=[]) {
				$this->added[] = [$name, $type, $options];
				return $this->createColumnMock();
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_schemas')->willReturn($tableExists);
		$schema->method('getTable')->with('openregister_schemas')->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		$this->assertSame($schema, (new Version1Date20250902150000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testAMissingColumnIsAddedWithItsOptions(): void {
		$this->runStep(true, false);

		$this->assertSame(
			[
				[
					'facets',
					Types::JSON,
					['notnull' => false, 'default' => null, 'comment' => 'Pre-computed facetable field configurations for performance optimization'],
				],
			],
			$this->added
		);
		$this->assertSame(['Added facets column to openregister_schemas table for facet caching'], $this->messages);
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
