<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260325120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The file action columns on the files table.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260325120000::class)]
class Version1Date20260325120000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Lines written.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testEveryMissingColumnIsAddedWithItsType(): void {
		$added = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $name === 'category');
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$added) {
			$added[$name] = [$type, $spec['length'] ?? null, $spec['notnull'], $spec['default']];
			return $this->createColumnMock();
		});

		$schema = $this->schema(true, $table);
		$this->assertSame($schema, (new Version1Date20260325120000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));

		$this->assertSame(
			[
				'description' => [Types::TEXT, null, false, null],
				'locked_by' => [Types::STRING, 64, false, null],
				'locked_at' => [Types::DATETIME, null, false, null],
				'lock_expires' => [Types::DATETIME, null, false, null],
				'download_count' => [Types::INTEGER, null, true, 0],
			],
			$added
		);
		$this->assertSame(
			[
				"Added 'description' column to openregister_files",
				"Added 'locked_by' column to openregister_files",
				"Added 'locked_at' column to openregister_files",
				"Added 'lock_expires' column to openregister_files",
				"Added 'download_count' column to openregister_files",
			],
			$this->messages
		);
	}

	public function testATableWithEveryColumnIsSkipped(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->expects($this->never())->method('addColumn');

		$schema = $this->schema(true, $table);
		(new Version1Date20260325120000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['All file action columns already exist on openregister_files, skipping'], $this->messages);
	}

	public function testAMissingTableIsSkipped(): void {
		$schema = $this->schema(false, null);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260325120000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(['Table openregister_files does not exist, skipping migration'], $this->messages);
	}

	/**
	 * A schema that may hold the files table.
	 *
	 * @param boolean $hasTable Whether the table exists.
	 * @param mixed   $table    The table double.
	 *
	 * @return ISchemaWrapper&\PHPUnit\Framework\MockObject\MockObject The double.
	 */
	private function schema(bool $hasTable, mixed $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_files')->willReturn($hasTable);
		if ($table !== null) {
			$schema->method('getTable')->with('openregister_files')->willReturn($table);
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
			$this->messages[] = $message;
		});
		return $output;
	}
}
