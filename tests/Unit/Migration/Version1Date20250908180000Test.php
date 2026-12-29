<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250908180000;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The `ON UPDATE CURRENT_TIMESTAMP` change (MySQL syntax) on the objects table's `updated` column.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250908180000::class)]
class Version1Date20250908180000Test extends TestCase {

	public function testTheColumnIsModifiedAndReported(): void {
		$sent = [];
		$connection = $this->createMock(IDBConnection::class);
		$connection->expects($this->once())->method('executeStatement')
			->willReturnCallback(static function (string $sql) use (&$sent): int {
				$sent[] = preg_replace('/\s+/', ' ', $sql);
				return 0;
			});

		$lines = $this->runModify($connection);

		$this->assertSame(
			['ALTER TABLE `oc_openregister_objects` MODIFY COLUMN `updated` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],
			$sent
		);
		$this->assertSame(
			[
				'🔧 Modifying updated column to auto-update on row changes...',
				'✅ Updated column now auto-updates on row modifications',
				'🎯 This enables precise create vs update tracking:',
				'   • created = updated → Object was just created (INSERT)',
				'   • created ≠ updated → Object was updated (UPDATE)',
				'🚀 Bulk imports can now distinguish creates vs updates per-object!',
			],
			$lines
		);
	}

	public function testAPlatformThatRefusesItIsReportedNotThrown(): void {
		// PostgreSQL has no MODIFY COLUMN / ON UPDATE; the step must not fail the upgrade there.
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeStatement')->willThrowException(new RuntimeException('syntax error at or near "MODIFY"'));

		$lines = $this->runModify($connection);

		$this->assertSame(
			[
				'🔧 Modifying updated column to auto-update on row changes...',
				'❌ Failed to modify updated column: syntax error at or near "MODIFY"',
				'⚠️  This may prevent precise create/update tracking',
				'💡 Manual SQL fix: See migration docs for ALTER TABLE command',
			],
			$lines
		);
	}

	/**
	 * Run postSchemaChange and collect its lines.
	 *
	 * @param IDBConnection $connection The connection double.
	 *
	 * @return array<int, string> The info lines.
	 */
	private function runModify(IDBConnection $connection): array {
		$lines = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		(new Version1Date20250908180000($connection))->postSchemaChange($output, static fn () => null, []);
		return $lines;
	}
}
