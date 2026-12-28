<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251222000000;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The repair that sets a schema's NULL `required` to an empty list.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251222000000::class)]
class Version1Date20251222000000Test extends TestCase {

	/**
	 * Lines written, prefixed with their level.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testNullRequiredBecomesAnEmptyListAndIsCounted(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->once())->method('executeUpdate')
			->with("UPDATE `*PREFIX*openregister_schemas` SET `required` = '[]' WHERE `required` IS NULL")->willReturn(1);

		$this->runRepair($connection, true);

		$this->assertSame(
			[
				'info: 📋 Fixing NULL required fields in schemas...',
				'info:    ✓ Fixed required field for 1 schemas',
				'info: ✅ Migration completed successfully - all schemas now have valid required fields',
			],
			$this->messages
		);
	}

	public function testNothingToFixSaysSo(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeUpdate')->willReturn(0);

		$this->runRepair($connection, true);

		$this->assertSame('info:    ℹ️  No schemas needed fixing (all had valid required fields)', $this->messages[1]);
	}

	public function testAFailedUpdateIsWarnedNotThrown(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeUpdate')->willThrowException(new RuntimeException('locked'));

		$this->runRepair($connection, true);

		$this->assertSame(
			[
				'info: 📋 Fixing NULL required fields in schemas...',
				'warning:    ⚠️  Error during migration: locked',
				'warning:    ⚠️  This may cause validation errors during object creation',
			],
			$this->messages
		);
	}

	public function testWithoutTheTableNothingRuns(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->never())->method('executeUpdate');

		$this->runRepair($connection, false);

		$this->assertSame(['info:    ℹ️  Table openregister_schemas does not exist, skipping migration'], $this->messages);
	}

	/**
	 * Run postSchemaChange.
	 *
	 * @param IDBConnection $connection The connection double.
	 * @param boolean       $hasTable   Whether the schemas table exists.
	 *
	 * @return void
	 */
	private function runRepair(IDBConnection $connection, bool $hasTable): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_schemas')->willReturn($hasTable);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = 'info: ' . $message;
		});
		$output->method('warning')->willReturnCallback(function (string $message): void {
			$this->messages[] = 'warning: ' . $message;
		});

		(new Version1Date20251222000000($connection))->postSchemaChange($output, static fn () => $schema, []);
	}
}
