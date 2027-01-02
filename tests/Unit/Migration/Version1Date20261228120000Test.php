<?php

/**
 * Tests the move of the processing activities table to its English name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCP\DB\Schema\ITable;
use OCA\OpenRegister\Migration\Version1Date20261228120000;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class Version1Date20261228120000Test extends TestCase {

	private const OLD = 'openregister_verwerkingsactiviteiten';

	private const NEW = 'openregister_processing_activities';

	/**
	 * The sqlite database holding both tables.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The connection the migration copies with.
	 *
	 * @var IDBConnection
	 */
	private IDBConnection $db;

	protected function setUp(): void {
		// Version1Date20270102000000 drops the empty Dutch table from the migrated schema, so the
		// pre-copy state this test needs is rebuilt: the old table has the new one's columns.
		$this->database = new MigratedSqliteDatabase($this, [self::NEW]);
		self::cloneTable($this->database, self::NEW, self::OLD);
		$this->db       = $this->database->idbConnection();
	}//end setUp()

	/**
	 * A schema that has the given tables, the old one with its real columns.
	 *
	 * @param string[] $tables The tables the schema has.
	 *
	 * @return ISchemaWrapper
	 */
	private static function cloneTable(MigratedSqliteDatabase $database, string $from, string $to): void {
		$connection = $database->connection();
		$source     = $connection->createSchemaManager()->introspectTable($from);
		$copy       = new \Doctrine\DBAL\Schema\Table($to, $source->getColumns());
		foreach ($connection->getDatabasePlatform()->getCreateTableSQL($copy) as $sql) {
			$connection->executeStatement($sql);
		}
	}//end cloneTable()

	private function schemaWith(array $tables): ISchemaWrapper {
		// What Nextcloud's table wrapper returns: a list of Column objects, not a map keyed by name.
		$columns = array_values($this->database->connection()->createSchemaManager()->listTableColumns(self::OLD));
		$table   = $this->createMock(ITable::class);
		$table->method('getColumns')->willReturn($columns);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $tables, true));
		$schema->method('getTable')->willReturn($table);

		return $schema;
	}//end schemaWith()

	private function seedOld(): void {
		$this->database->insert(
			self::OLD,
			['id' => 7, 'uuid' => 'u-7', 'name' => 'Wmo-aanvragen', 'purpose' => 'Uitvoering van de Wmo', 'legal_basis' => 'legal_obligation']
		);
		$this->database->insert(
			self::OLD,
			['id' => 9, 'uuid' => 'u-9', 'name' => 'Bezwaren', 'purpose' => 'Afhandeling van bezwaren', 'legal_basis' => 'public_task']
		);
	}//end seedOld()

	private function rowsIn(string $table): int {
		return (int) $this->database->connection()->fetchOne('SELECT COUNT(*) FROM '.$table);
	}//end count()

	public function testEveryRowMovesWithItsIdAndTheOldTableIsDropped(): void {
		$this->seedOld();
		$schema = $this->schemaWith([self::OLD, self::NEW]);

		(new Version1Date20261228120000($this->db))->postSchemaChange($this->createMock(IOutput::class), static fn () => $schema, []);

		$rows = $this->database->connection()->fetchAllAssociative('SELECT id, uuid, name FROM '.self::NEW.' ORDER BY id');
		$this->assertSame([7, 9], array_map(static fn (array $row): int => (int) $row['id'], $rows));
		$this->assertSame(['Wmo-aanvragen', 'Bezwaren'], array_column($rows, 'name'));
		$this->assertFalse($this->database->connection()->createSchemaManager()->tablesExist([self::OLD]));
	}//end testEveryRowMovesWithItsIdAndTheOldTableIsDropped()

	public function testASecondRunLeavesTheCopiedRowsAlone(): void {
		$this->seedOld();
		$schema = $this->schemaWith([self::OLD, self::NEW]);
		$step   = new Version1Date20261228120000($this->db);

		$step->postSchemaChange($this->createMock(IOutput::class), static fn () => $schema, []);
		$this->assertSame(2, $this->rowsIn(self::NEW));

		// The old table is gone, so a second run has nothing to do and nothing to duplicate.
		$gone = $this->schemaWith([self::NEW]);
		$step->postSchemaChange($this->createMock(IOutput::class), static fn () => $gone, []);
		$this->assertSame(2, $this->rowsIn(self::NEW));
	}//end testASecondRunLeavesTheCopiedRowsAlone()

	public function testAnInstallWithoutTheOldTableIsLeftAlone(): void {
		$schema = $this->schemaWith([self::NEW]);

		(new Version1Date20261228120000($this->db))->postSchemaChange($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame(0, $this->rowsIn(self::NEW));
	}//end testAnInstallWithoutTheOldTableIsLeftAlone()
}//end class
