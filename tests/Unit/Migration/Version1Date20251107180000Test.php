<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251107180000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The agent `tools` and `user` columns.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251107180000::class)]
class Version1Date20251107180000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Lines written, prefixed with their level.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testBothColumnsAreAddedWithTheirTypes(): void {
		$added = [];
		$columns = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static function (string $name) use (&$columns): bool {
			return in_array($name, $columns, true);
		});
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$added, &$columns) {
			$added[$name] = [$type, $spec['length'] ?? null, $spec['notnull']];
			$columns[] = $name;
			return $this->createColumnMock();
		});

		$schema = $this->schema(true, $table);
		$this->assertSame($schema, (new Version1Date20251107180000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));

		$this->assertSame(['tools' => [Types::TEXT, null, false], 'user' => [Types::STRING, 255, false]], $added);
		// A real table reports the column it just added, so 'already exists' follows 'Added' for user.
		$this->assertSame(
			[
				'info: ✅ Added tools column to agents table',
				'info: ✅ Added user column to agents table',
				'info: ℹ️  user column already exists in agents table',
			],
			$this->messages
		);
	}

	public function testExistingColumnsAreLeft(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->expects($this->never())->method('addColumn');

		$schema = $this->schema(true, $table);
		(new Version1Date20251107180000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(
			['info: ℹ️  tools column already exists in agents table', 'info: ℹ️  user column already exists in agents table'],
			$this->messages
		);
	}

	public function testAMissingTableIsWarned(): void {
		$schema = $this->schema(false, null);
		$schema->expects($this->never())->method('getTable');

		(new Version1Date20251107180000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['warning: ⚠️  openregister_agents table does not exist'], $this->messages);
	}

	public function testThePostStepOnlyReports(): void {
		(new Version1Date20251107180000())->postSchemaChange($this->recordingOutput(), static fn () => null, []);

		$this->assertCount(3, $this->messages);
		$this->assertSame('info: ✅ Migration complete - Agents can now use LLphant function tools', $this->messages[0]);
	}

	/**
	 * A schema that may hold the agents table.
	 *
	 * @param boolean $hasTable Whether the table exists.
	 * @param mixed   $table    The table double.
	 *
	 * @return ISchemaWrapper&\PHPUnit\Framework\MockObject\MockObject The double.
	 */
	private function schema(bool $hasTable, mixed $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_agents')->willReturn($hasTable);
		if ($table !== null) {
			$schema->method('getTable')->with('openregister_agents')->willReturn($table);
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
