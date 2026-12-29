<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251110000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The organisation parent column and its index.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251110000000::class)]
class Version1Date20251110000000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Lines written, prefixed with their level.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testAFreshTableGetsTheColumnAndTheIndex(): void {
		$columns = [];
		$indexes = [];
		$added   = [];
		$table   = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static function (string $name) use (&$indexes): bool {
			return isset($indexes[$name]);
		});
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$added) {
			$added[$name] = [$type, $spec['length'], $spec['notnull']];
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$indexes, $table) {
			$indexes[$name] = $cols;
			return $table;
		});

		$schema = $this->schema(true, $table);
		$this->assertSame($schema, (new Version1Date20251110000000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));

		$this->assertSame(['parent' => [Types::STRING, 255, false]], $added);
		$this->assertSame(['parent_organisation_idx' => ['parent']], $indexes);
		$this->assertSame(
			[
				'info: 🏗️  Adding organisation hierarchy support...',
				'info:   📝 Adding organisations.parent column for hierarchy support',
				'info:     ✅ organisations.parent column added',
				'info:   📝 Adding index on parent column',
				'info:     ✅ Index on parent column added',
				// A real table reports the index it just added, so 'already exists' follows 'added'.
				'info:   ℹ️  Index on parent column already exists',
				'info: ',
				'info: 🎉 Organisation hierarchy support added successfully!',
			],
			array_slice($this->messages, 0, 8)
		);
		$this->assertCount(8 + 16, $this->messages);
		$this->assertSame('info: ', end($this->messages));
	}

	public function testAnExistingColumnStillGetsItsIndex(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->method('hasIndex')->willReturnOnConsecutiveCalls(false, true);
		$table->expects($this->never())->method('addColumn');
		$table->expects($this->once())->method('addIndex')->with(['parent'], 'parent_organisation_idx');

		$schema = $this->schema(true, $table);
		(new Version1Date20251110000000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(
			[
				'info: 🏗️  Adding organisation hierarchy support...',
				'info:   ℹ️  organisations.parent column already exists',
				'info:   📝 Adding index on parent column',
				'info:     ✅ Index on parent column added',
				'info:   ℹ️  Index on parent column already exists',
				'info: ',
				'info: 🎉 Organisation hierarchy support added successfully!',
			],
			array_slice($this->messages, 0, 7)
		);
	}

	public function testAConfiguredTableIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->method('hasIndex')->willReturn(true);
		$table->expects($this->never())->method('addColumn');
		$table->expects($this->never())->method('addIndex');

		$schema = $this->schema(true, $table);
		(new Version1Date20251110000000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(
			[
				'info: 🏗️  Adding organisation hierarchy support...',
				'info:   ℹ️  organisations.parent column already exists',
				'info:   ℹ️  Index on parent column already exists',
				'info: ',
				'info: ℹ️  No changes needed - organisation hierarchy already configured',
			],
			$this->messages
		);
	}

	public function testAMissingTableIsWarned(): void {
		$schema = $this->schema(false, null);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20251110000000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(
			[
				'info: 🏗️  Adding organisation hierarchy support...',
				'warning:   ⚠️  organisations table not found - skipping hierarchy migration',
			],
			$this->messages
		);
	}

	/**
	 * A schema that may hold the organisations table.
	 *
	 * @param boolean $hasTable Whether the table exists.
	 * @param mixed   $table    The table double.
	 *
	 * @return ISchemaWrapper&\PHPUnit\Framework\MockObject\MockObject The double.
	 */
	private function schema(bool $hasTable, mixed $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_organisations')->willReturn($hasTable);
		if ($table !== null) {
			$schema->method('getTable')->with('openregister_organisations')->willReturn($table);
		}

		return $schema;
	}

	/**
	 * An output double that records its lines.
	 *
	 * @return IOutput The double.
	 */
	private function recordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = 'info: ' . $message;
		});
		$output->method('warning')->willReturnCallback(function (string $message): void {
			$this->messages[] = 'warning: ' . $message;
		});
		return $output;
	}
}
