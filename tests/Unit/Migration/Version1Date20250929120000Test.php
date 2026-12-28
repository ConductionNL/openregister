<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250929120000;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The report after the `searchable` column landed on schemas.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250929120000::class)]
class Version1Date20250929120000Test extends TestCase {

	public function testExistingSchemasAreCounted(): void {
		$this->assertSame(
			[
				'🔧 Ensuring existing schemas are marked as searchable...',
				'Found 1 existing schemas - all automatically set to searchable=true',
				'🎯 All schemas are now properly configured for SOLR indexing control',
			],
			$this->runReport(row: ['total' => '1'])
		);
	}

	public function testAnIntegerZeroSaysNoSchemas(): void {
		$this->assertContains(
			'ℹ️  No existing schemas found - ready for new schemas with searchable control',
			$this->runReport(row: ['total' => 0])
		);
	}

	public function testAStringZeroFromTheDatabaseSaysNeither(): void {
		// PostgreSQL and MySQL hand COUNT(*) back as a string; '0' matches neither branch.
		$this->assertSame(
			[
				'🔧 Ensuring existing schemas are marked as searchable...',
				'🎯 All schemas are now properly configured for SOLR indexing control',
			],
			$this->runReport(row: ['total' => '0'])
		);
	}

	public function testAFailedCountIsReportedNotThrown(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeQuery')->willThrowException(new RuntimeException('no column'));

		$lines = $this->runReport(row: [], connection: $connection);

		$this->assertSame('❌ Failed to verify schemas: no column', $lines[1]);
		$this->assertCount(4, $lines);
	}

	/**
	 * Run postSchemaChange and collect its lines.
	 *
	 * @param array<string, mixed> $row        The count row.
	 * @param IDBConnection|null   $connection A connection double to use instead.
	 *
	 * @return array<int, string> The info lines.
	 */
	private function runReport(array $row, ?IDBConnection $connection = null): array {
		if ($connection === null) {
			$result = $this->createMock(IResult::class);
			$result->method('fetch')->willReturn($row);
			$connection = $this->createMock(IDBConnection::class);
			$connection->expects($this->once())->method('executeQuery')
				->with('SELECT COUNT(*) as total FROM `oc_openregister_schemas`')->willReturn($result);
		}

		$lines = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		(new Version1Date20250929120000($connection))->postSchemaChange($output, static fn () => null, []);
		return $lines;
	}
}
