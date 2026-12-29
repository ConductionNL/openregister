<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250929120000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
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

	public function testAMissingColumnIsAddedAndExplained(): void {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->with('searchable')->willReturn(false);
		$table->expects($this->once())->method('addColumn')->with(
			'searchable',
			Types::BOOLEAN,
			[
				'notnull' => true,
				'default' => true,
				'comment' => 'Whether objects of this schema should be indexed in SOLR for searching',
			]
		);

		$this->assertSame(
			[
				'🔧 Adding searchable column to schemas table...',
				'✅ Added searchable column with default value true',
				'🎯 This enables per-schema SOLR indexing control:',
				'   • searchable = true → Objects indexed in SOLR (searchable)',
				'   • searchable = false → Objects excluded from SOLR (not searchable)',
				'🚀 Existing schemas default to searchable for backward compatibility!',
			],
			$this->runChange(table: $table)
		);
	}

	public function testAnExistingColumnIsLeftAlone(): void {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->with('searchable')->willReturn(true);
		$table->expects($this->never())->method('addColumn');

		$this->assertSame(
			['🔧 Adding searchable column to schemas table...', 'ℹ️  Searchable column already exists, skipping...'],
			$this->runChange(table: $table)
		);
	}

	public function testAMissingSchemasTableIsSkipped(): void {
		$this->assertSame(
			['🔧 Adding searchable column to schemas table...', '⚠️  Schemas table not found, skipping searchable column addition'],
			$this->runChange(table: null)
		);
	}

	/**
	 * Run changeSchema against a schema holding this table, or none, and collect its lines.
	 *
	 * @param ITable|null $table The schemas table double, or null when the table is absent.
	 *
	 * @return array<int, string> The info lines.
	 */
	private function runChange(?ITable $table): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_schemas')->willReturn($table !== null);
		if ($table !== null) {
			$schema->method('getTable')->with('openregister_schemas')->willReturn($table);
		}

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$migration = new Version1Date20250929120000($this->createMock(IDBConnection::class));
		$this->assertSame($schema, $migration->changeSchema($output, static fn () => $schema, []));
		return $lines;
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
