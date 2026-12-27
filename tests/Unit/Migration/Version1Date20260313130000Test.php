<?php

declare(strict_types=1);

/**
 * Migration Version1Date20260313130000 Tests
 *
 * Tests that the published/depublished column drop migration is idempotent
 * and handles both present and absent columns correctly.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260313130000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;

/**
 * Tests for the published/depublished column drop migration.
 */
class Version1Date20260313130000Test extends TestCase {
	use SchemaTableMockTrait;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var Version1Date20260313130000 */
	private Version1Date20260313130000 $migration;

	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->migration = new Version1Date20260313130000($this->logger);
	}

	/**
	 * Test migration handles tables WITHOUT published columns (idempotent).
	 */
	public function testMigrationIdempotentWithoutColumns(): void {
		$output = $this->createMock(IOutput::class);
		$schema = $this->createMock(ISchemaWrapper::class);

		// No magic tables, no objects table.
		$schema->method('getTableNames')->willReturn(['other_table']);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(false);

		$output->expects($this->once())
			->method('info')
			->with($this->stringContains('No tables'));

		$result = $this->migration->changeSchema($output, fn () => $schema, []);
		$this->assertSame($schema, $result, 'Should hand the schema back so the migrateSchemaOnly() snapshot is reused');
	}

	/**
	 * Test migration drops columns from magic tables that have them.
	 */
	public function testMigrationDropsColumnsFromMagicTables(): void {
		$output = $this->createMock(IOutput::class);
		$schema = $this->createMock(ISchemaWrapper::class);

		$table = $this->createTableMock();
		$table->method('hasColumn')
			->willReturnMap([
				['_published', true],
				['_depublished', true],
			]);
		$table->method('hasIndex')
			->willReturnMap([
				['idx__published', true],
			]);
		$table->expects($this->exactly(2))->method('dropColumn');
		$table->expects($this->once())->method('dropIndex');

		$schema->method('getTableNames')->willReturn(['or_reg_schema']);
		$schema->method('getTable')->with('or_reg_schema')->willReturn($table);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(false);

		$result = $this->migration->changeSchema($output, fn () => $schema, []);
		$this->assertSame($schema, $result, 'Should return schema when changes were made');
	}

	/**
	 * Test migration skips magic tables without published columns.
	 */
	public function testMigrationSkipsMagicTablesWithoutColumns(): void {
		$output = $this->createMock(IOutput::class);
		$schema = $this->createMock(ISchemaWrapper::class);

		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->method('hasIndex')->willReturn(false);
		$table->expects($this->never())->method('dropColumn');
		$table->expects($this->never())->method('dropIndex');

		$schema->method('getTableNames')->willReturn(['or_reg_schema']);
		$schema->method('getTable')->with('or_reg_schema')->willReturn($table);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(false);

		$output->expects($this->once())
			->method('info')
			->with($this->stringContains('No tables'));

		$result = $this->migration->changeSchema($output, fn () => $schema, []);
		$this->assertSame($schema, $result);
	}

	/**
	 * Test migration skips non-magic tables.
	 */
	public function testMigrationSkipsNonMagicTables(): void {
		$output = $this->createMock(IOutput::class);
		$schema = $this->createMock(ISchemaWrapper::class);

		$schema->method('getTableNames')->willReturn([
			'users',
			'openregister_objects',
			'preferences',
		]);
		$schema->expects($this->never())->method('getTable');
		$schema->method('hasTable')->with('openregister_objects')->willReturn(false);

		$result = $this->migration->changeSchema($output, fn () => $schema, []);
		$this->assertSame($schema, $result);
	}

	/**
	 * The objects table loses published, depublished and every published-related index it has.
	 */
	public function testMigrationDropsColumnsAndIndexesFromObjectsTable(): void {
		$output = $this->createMock(IOutput::class);
		$schema = $this->createMock(ISchemaWrapper::class);

		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnMap([
			['published', true],
			['depublished', false],
		]);
		$table->method('hasIndex')->willReturnCallback(
			static fn (string $name): bool => in_array($name, ['objects_published_idx', 'objects_updated_published_idx'], true)
		);
		$table->expects($this->once())->method('dropColumn')->with('published');
		$dropped = [];
		$table->expects($this->exactly(2))->method('dropIndex')->with(
			$this->callback(
				static function (string $name) use (&$dropped): bool {
					$dropped[] = $name;
					return true;
				}
			)
		);

		$schema->method('getTableNames')->willReturn(['openregister_objects']);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(true);
		$schema->method('getTable')->with('openregister_objects')->willReturn($table);
		$output->expects($this->never())->method('info');

		$result = $this->migration->changeSchema($output, fn () => $schema, []);
		$this->assertSame($schema, $result);
		$this->assertSame(['objects_published_idx', 'objects_updated_published_idx'], $dropped);
	}

	/**
	 * Dropping only indexes is not a column change: the migration still says it found nothing.
	 */
	public function testIndexOnlyDropStillReportsNoColumns(): void {
		$output = $this->createMock(IOutput::class);
		$schema = $this->createMock(ISchemaWrapper::class);

		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => $name === 'idx__published');
		$table->expects($this->never())->method('dropColumn');
		$table->expects($this->once())->method('dropIndex')->with('idx__published');

		$schema->method('getTableNames')->willReturn(['or_reg_schema']);
		$schema->method('getTable')->with('or_reg_schema')->willReturn($table);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(false);
		$output->expects($this->once())->method('info')->with($this->stringContains('No tables'));

		$this->assertSame($schema, $this->migration->changeSchema($output, fn () => $schema, []));
	}
}
