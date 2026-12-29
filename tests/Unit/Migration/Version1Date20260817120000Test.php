<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260817120000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\DB\Schema\ITable;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The smart_picker_enabled column on schemas, and the report after it landed.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260817120000::class)]
class Version1Date20260817120000Test extends TestCase {

	public function testExistingSchemasAreCounted(): void {
		$this->assertSame(
			[
				'🔧 Verifying existing schemas default to smart_picker_enabled = false...',
				'Found 1 existing schemas - all automatically set to smart_picker_enabled=false',
				'🎯 All schemas are now properly configured for schema-scoped Smart Picker gating',
			],
			$this->runReport(row: ['total' => '1'])
		);
	}

	public function testAnIntegerZeroSaysNoSchemas(): void {
		$this->assertContains(
			'ℹ️  No existing schemas found - ready for new schemas with Smart Picker gating',
			$this->runReport(row: ['total' => 0])
		);
	}

	public function testAStringZeroFromTheDatabaseSaysNeither(): void {
		// PostgreSQL and MySQL hand COUNT(*) back as a string; '0' matches neither branch.
		$this->assertSame(
			[
				'🔧 Verifying existing schemas default to smart_picker_enabled = false...',
				'🎯 All schemas are now properly configured for schema-scoped Smart Picker gating',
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

	public function testAMissingSchemasTableIsSkipped(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_schemas')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		[$returned, $lines] = $this->runChange(schema: $schema);

		$this->assertSame($schema, $returned);
		$this->assertSame('⚠️  Schemas table not found, skipping smart_picker_enabled column addition', $lines[1]);
	}

	public function testAnExistingColumnIsLeftAlone(): void {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->with('smart_picker_enabled')->willReturn(true);
		$table->expects($this->never())->method('addColumn');

		[, $lines] = $this->runChange(schema: $this->schemaWith(table: $table));

		$this->assertSame(
			['🔧 Adding smart_picker_enabled column to schemas table...', 'ℹ️  smart_picker_enabled column already exists, skipping...'],
			$lines
		);
	}

	public function testTheColumnIsAddedOffByDefaultAndExplained(): void {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturn(false);
		$table->expects($this->once())->method('addColumn')->with(
			'smart_picker_enabled',
			Types::BOOLEAN,
			['notnull' => true, 'default' => false, 'comment' => 'Whether a schema-scoped Smart Picker provider is functionally active for this schema']
		);

		[, $lines] = $this->runChange(schema: $this->schemaWith(table: $table));

		$this->assertCount(6, $lines);
		$this->assertSame('✅ Added smart_picker_enabled column with default value false', $lines[1]);
		$this->assertSame('🚀 Existing schemas default to false — opt-in, unlike the searchable flag!', $lines[5]);
	}

	/**
	 * A schema wrapper that has the schemas table.
	 *
	 * @param ITable $table The table.
	 *
	 * @return ISchemaWrapper
	 */
	private function schemaWith(ITable $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->with('openregister_schemas')->willReturn($table);
		return $schema;
	}

	/**
	 * Run changeSchema and collect what it returns and says.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return array{0: ISchemaWrapper|null, 1: array<int, string>}
	 */
	private function runChange(ISchemaWrapper $schema): array {
		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$returned = (new Version1Date20260817120000($this->createMock(IDBConnection::class)))->changeSchema($output, static fn () => $schema, []);
		return [$returned, $lines];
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

		(new Version1Date20260817120000($connection))->postSchemaChange($output, static fn () => null, []);
		return $lines;
	}
}
