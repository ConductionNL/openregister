<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250830120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The copy of a configuration's `owner` into `app` after the schema change.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250830120000::class)]
class Version1Date20250830120000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testOwnerIsCopiedIntoAppWhenBothColumnsExist(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->once())->method('executeStatement')
			->with('UPDATE `*PREFIX*openregister_configurations` SET `app` = `owner`');

		$table = $this->table(['owner', 'app']);
		$table->expects($this->once())->method('dropColumn')->with('owner');

		$this->runCopy($connection, $this->schema(true, $table));
	}

	/**
	 * @return array<string, array{0: array<int, string>}>
	 */
	public static function incompleteProvider(): array {
		return [
			'no owner' => [['app']],
			'no app'   => [['owner']],
			'neither'  => [[]],
		];
	}

	/**
	 * A table missing either column is left alone.
	 *
	 * @param array<int, string> $columns The columns present.
	 *
	 * @return void
	 */
	#[DataProvider('incompleteProvider')]
	public function testATableMissingEitherColumnIsLeftAlone(array $columns): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method('executeStatement');
		$table = $this->table($columns);
		$table->expects($this->never())->method('dropColumn');

		$this->runCopy($connection, $this->schema(true, $table));
	}

	public function testWithoutTheTableNothingHappens(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method('executeStatement');
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_configurations')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->runCopy($connection, $schema);
	}

	/**
	 * Run postSchemaChange.
	 *
	 * @param IDBConnection  $connection The connection double.
	 * @param ISchemaWrapper $schema     The schema double.
	 *
	 * @return void
	 */
	private function runCopy(IDBConnection $connection, ISchemaWrapper $schema): void {
		(new Version1Date20250830120000($connection))->postSchemaChange($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	/**
	 * A schema holding the configurations table.
	 *
	 * @param boolean $hasTable Whether the table exists.
	 * @param mixed   $table    The table double.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(bool $hasTable, mixed $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_configurations')->willReturn($hasTable);
		$schema->method('getTable')->with('openregister_configurations')->willReturn($table);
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
}
