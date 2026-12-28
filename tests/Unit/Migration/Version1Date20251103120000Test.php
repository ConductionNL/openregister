<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251103120000;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The copy of `openregister_views` into `openregister_view` after the schema change.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251103120000::class)]
class Version1Date20251103120000Test extends TestCase {

	public function testRowsAreCopiedWhenBothTablesExist(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->once())->method('executeQuery')
			->with('INSERT INTO `*PREFIX*openregister_view` SELECT * FROM `*PREFIX*openregister_views`');

		$schema = $this->schema(['openregister_views', 'openregister_view']);
		$schema->expects($this->once())->method('dropTable')->with('openregister_views');

		$lines = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		(new Version1Date20251103120000($connection))->postSchemaChange($output, static fn () => $schema, []);

		$this->assertSame(
			['Copied data from openregister_views to openregister_view', 'Dropped old table openregister_views'],
			$lines
		);
	}

	/**
	 * @return array<string, array{0: array<int, string>}>
	 */
	public static function incompleteProvider(): array {
		return [
			'only the old table' => [['openregister_views']],
			'only the new table' => [['openregister_view']],
			'neither'            => [[]],
		];
	}

	/**
	 * Nothing is copied unless both tables exist.
	 *
	 * @param array<int, string> $tables The tables present.
	 *
	 * @return void
	 */
	#[DataProvider('incompleteProvider')]
	public function testNothingIsCopiedUnlessBothTablesExist(array $tables): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method('executeQuery');
		$schema = $this->schema($tables);
		$schema->expects($this->never())->method('dropTable');

		(new Version1Date20251103120000($connection))->postSchemaChange($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	/**
	 * A schema holding the given tables.
	 *
	 * @param array<int, string> $tables The tables present.
	 *
	 * @return ISchemaWrapper&\PHPUnit\Framework\MockObject\MockObject The double.
	 */
	private function schema(array $tables): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $tables, true));
		return $schema;
	}
}
