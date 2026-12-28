<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251102180000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The move of an organisation's `roles` into a new `groups` column.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251102180000::class)]
class Version1Date20251102180000Test extends TestCase {
	use SchemaTableMockTrait;

	private const COPY = 'UPDATE `*PREFIX*openregister_organisations` SET `groups` = `roles` '
		. 'WHERE (`groups` = \'[]\' OR `groups` IS NULL) AND `roles` IS NOT NULL';

	/**
	 * Info lines written.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testGroupsIsAddedNextToRoles(): void {
		$table = $this->table(['roles']);
		$table->expects($this->once())->method('addColumn')
			->with('groups', Types::JSON, $this->callback(static fn (array $o): bool => $o['notnull'] === false && $o['default'] === null))
			->willReturn($this->createColumnMock());

		$schema = $this->schema($table);
		$this->assertSame($schema, $this->migration()->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(['   ✓ Added groups column'], $this->messages);
	}

	public function testAnExistingGroupsColumnIsLeft(): void {
		$table = $this->table(['roles', 'groups']);
		$table->expects($this->never())->method('addColumn');

		$schema = $this->schema($table);
		$this->migration()->changeSchema($this->recordingOutput(), static fn () => $schema, []);
		$this->assertSame(['   ⚠️  Groups column already exists'], $this->messages);
	}

	public function testNoRolesAndNoGroupsAddsNothing(): void {
		$table = $this->table([]);
		$table->expects($this->never())->method('addColumn');

		$schema = $this->schema($table);
		$this->migration()->changeSchema($this->recordingOutput(), static fn () => $schema, []);
		$this->assertSame([], $this->messages);
	}

	public function testThePreStepOnlyAnnouncesWhenRolesNeedMoving(): void {
		$schema = $this->schema($this->table(['roles']));
		$this->migration()->preSchemaChange($this->recordingOutput(), static fn () => $schema, []);
		$this->assertSame(
			['🔧 Preparing to rename roles to groups in organisations table...', '   ✓ Ready to migrate roles column to groups'],
			$this->messages
		);

		$this->messages = [];
		$schema = $this->schema($this->table(['roles', 'groups']));
		$this->migration()->preSchemaChange($this->recordingOutput(), static fn () => $schema, []);
		$this->assertSame(['🔧 Preparing to rename roles to groups in organisations table...'], $this->messages);
	}

	public function testRolesAreCopiedIntoEmptyGroupsAndCounted(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->once())->method('executeUpdate')->with(self::COPY)->willReturn(1);

		$schema = $this->schema($this->table(['roles', 'groups']));
		$this->migration($connection)->postSchemaChange($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(
			[
				'📋 Migrating data from roles to groups...',
				'   ✓ Copied data from roles to groups for 1 organisations',
				'✅ Migration completed successfully - organisations now use groups',
			],
			$this->messages
		);
	}

	public function testNothingToCopySaysSo(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeUpdate')->willReturn(0);

		$schema = $this->schema($this->table(['roles', 'groups']));
		$this->migration($connection)->postSchemaChange($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame('   ℹ️  No data to migrate (already migrated or roles column empty)', $this->messages[1]);
	}

	public function testAFailedCopyIsSkippedNotThrown(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeUpdate')->willThrowException(new RuntimeException('no roles column'));

		$schema = $this->schema($this->table(['groups']));
		$this->migration($connection)->postSchemaChange($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(
			[
				'📋 Migrating data from roles to groups...',
				'   ℹ️  Data migration skipped (roles column may not exist)',
				'✅ Migration completed successfully - organisations now use groups',
			],
			$this->messages
		);
	}

	public function testWithoutTheTableNothingRuns(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method('executeUpdate');
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$migration = $this->migration($connection);
		$migration->postSchemaChange($this->recordingOutput(), static fn () => $schema, []);
		$migration->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([], $this->messages);
	}

	/**
	 * The migration over a connection double.
	 *
	 * @param IDBConnection|null $connection The connection double.
	 *
	 * @return Version1Date20251102180000 The migration.
	 */
	private function migration(?IDBConnection $connection = null): Version1Date20251102180000 {
		return new Version1Date20251102180000($connection ?? $this->createMock(IDBConnection::class));
	}

	/**
	 * A schema holding the organisations table.
	 *
	 * @param mixed $table The table double.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(mixed $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_organisations')->willReturn(true);
		$schema->method('getTable')->with('openregister_organisations')->willReturn($table);
		return $schema;
	}

	/**
	 * A table double holding the given columns.
	 *
	 * @param array<int, string> $columns The columns present.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		return $table;
	}

	/**
	 * An output double that records its info lines.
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
