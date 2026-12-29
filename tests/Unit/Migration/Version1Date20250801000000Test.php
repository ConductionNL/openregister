<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250801000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The organisation users, owner and slug columns and the uuid and slug unique constraints.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250801000000::class)]
class Version1Date20250801000000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Lines written.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testAFreshTableGetsEveryColumnAndBothConstraints(): void {
		$columns = ['id', 'uuid'];
		$added   = [];
		$indexes = [];
		$table   = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static function (string $name) use (&$columns): bool {
			return in_array($name, $columns, true);
		});
		$table->method('hasIndex')->willReturn(false);
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$added, &$columns) {
			$added[$name] = [$type, $spec];
			$columns[]    = $name;
			return $this->createColumnMock();
		});
		$table->method('addUniqueIndex')->willReturnCallback(static function (array $cols, string $name) use (&$indexes, $table) {
			$indexes[$name] = $cols;
			return $table;
		});

		$schema = $this->schema(true, $table);
		$this->assertSame($schema, (new Version1Date20250801000000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));

		$this->assertSame(
			[
				'users' => [Types::JSON, ['notnull' => false, 'default' => null]],
				'owner' => [Types::STRING, ['notnull' => false, 'length' => 255]],
				'slug'  => [Types::STRING, ['notnull' => false, 'length' => 255]],
			],
			$added
		);
		$this->assertSame(['organisations_uuid_unique' => ['uuid'], 'organisations_slug_unique' => ['slug']], $indexes);
		$this->assertSame(
			[
				'Added users column to organisations table',
				'Added owner column to organisations table',
				'Added slug column to organisations table',
				'Added unique constraint on uuid column',
				'Added unique constraint on slug column',
			],
			$this->messages
		);
	}

	public function testAMigratedTableIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->method('hasIndex')->willReturn(true);
		$table->expects($this->never())->method('addColumn');
		$table->expects($this->never())->method('addUniqueIndex');

		$schema = $this->schema(true, $table);
		(new Version1Date20250801000000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([], $this->messages);
	}

	public function testAConstraintNeedsItsColumn(): void {
		$indexes = [];
		$table   = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $name !== 'uuid');
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => $name === 'organisations_slug_unique');
		$table->method('addUniqueIndex')->willReturnCallback(static function (array $cols, string $name) use (&$indexes, $table) {
			$indexes[] = $name;
			return $table;
		});

		$schema = $this->schema(true, $table);
		(new Version1Date20250801000000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		// Without a uuid column there is no uuid constraint, and the slug constraint already exists.
		$this->assertSame([], $indexes);
		$this->assertSame([], $this->messages);
	}

	public function testAMissingTableChangesNothing(): void {
		$schema = $this->schema(false, null);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20250801000000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame([], $this->messages);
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
			$this->messages[] = $message;
		});
		return $output;
	}
}
