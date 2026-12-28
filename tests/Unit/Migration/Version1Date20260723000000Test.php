<?php

/**
 * Unit tests for the migration that widens slug-uniqueness to (organisation, application, slug).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCP\DB\Schema\ITable;
use OCA\OpenRegister\Migration\Version1Date20260723000000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each table swaps its own narrow index for its own wide one, and a table without the columns is left alone.
 *
 * @coversDefaultClass \OCA\OpenRegister\Migration\Version1Date20260723000000
 */
class Version1Date20260723000000Test extends TestCase {

	/**
	 * A table double that has the three columns and only the given indexes.
	 *
	 * @param array<int, string> $indexes The index names the table has.
	 * @param bool               $columns Whether the three columns exist.
	 *
	 * @return ITable&MockObject The table.
	 */
	private function table(array $indexes, bool $columns=true): ITable {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->willReturn($columns);
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));

		return $table;

	}//end table()

	/**
	 * The registers and schemas tables each drop their own narrow index and add their own wide one.
	 *
	 * @return void
	 *
	 * @covers ::changeSchema
	 */
	public function testEachTableSwapsItsOwnIndexes(): void {
		$registers = $this->table(indexes: ['registers_organisation_slug_unique']);
		$registers->expects($this->once())->method('dropIndex')->with('registers_organisation_slug_unique');
		$registers->expects($this->once())->method('addUniqueIndex')->with(['organisation', 'application', 'slug'], 'registers_org_app_slug_unique');

		$schemas = $this->table(indexes: ['schemas_organisation_slug_unique']);
		$schemas->expects($this->once())->method('dropIndex')->with('schemas_organisation_slug_unique');
		$schemas->expects($this->once())->method('addUniqueIndex')->with(['organisation', 'application', 'slug'], 'schemas_org_app_slug_unique');

		$this->migrateTables(tables: ['openregister_registers' => $registers, 'openregister_schemas' => $schemas]);

	}//end testEachTableSwapsItsOwnIndexes()

	/**
	 * A table already migrated is not touched again.
	 *
	 * @return void
	 *
	 * @covers ::changeSchema
	 */
	public function testAMigratedTableIsLeftAlone(): void {
		$registers = $this->table(indexes: ['registers_org_app_slug_unique']);
		$registers->expects($this->never())->method('dropIndex');
		$registers->expects($this->never())->method('addUniqueIndex');

		$this->migrateTables(tables: ['openregister_registers' => $registers]);

	}//end testAMigratedTableIsLeftAlone()

	/**
	 * A table without the three columns gets a warning and no index change.
	 *
	 * @return void
	 *
	 * @covers ::changeSchema
	 */
	public function testATableWithoutTheColumnsIsWarnedAbout(): void {
		$schemas = $this->table(indexes: ['schemas_organisation_slug_unique'], columns: false);
		$schemas->expects($this->never())->method('dropIndex');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('openregister_schemas'));

		$this->migrateTables(tables: ['openregister_schemas' => $schemas], output: $output);

	}//end testATableWithoutTheColumnsIsWarnedAbout()

	public function testEachKeyColumnIsRequiredOnItsOwn(): void {
		foreach (['organisation', 'application', 'slug'] as $missing) {
			$schemas = $this->createMock(ITable::class);
			$schemas->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $name !== $missing);
			$schemas->method('hasIndex')->willReturn(true);
			$schemas->expects($this->never())->method('dropIndex');
			$schemas->expects($this->never())->method('addUniqueIndex');
			$output = $this->createMock(IOutput::class);
			$output->expects($this->once())->method('warning')->with($this->stringContains('openregister_schemas'));

			$this->migrateTables(tables: ['openregister_schemas' => $schemas], output: $output);
		}
	}//end testEachKeyColumnIsRequiredOnItsOwn()

	/**
	 * Run the migration over a schema that holds the given tables.
	 *
	 * @param array<string, ITable> $tables The tables by name.
	 * @param IOutput|null         $output The output, or a silent double.
	 *
	 * @return void
	 */
	private function migrateTables(array $tables, ?IOutput $output=null): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($tables[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name): ITable => $tables[$name]);

		$migration = new Version1Date20260723000000();
		$answer = $migration->changeSchema($output ?? $this->createMock(IOutput::class), static fn (): ISchemaWrapper => $schema, []);

		$this->assertSame($schema, $answer);

	}//end migrateTables()
}//end class
