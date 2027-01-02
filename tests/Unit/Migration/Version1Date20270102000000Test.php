<?php

/**
 * Tests for the step that drops the empty Dutch processing activities table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20270102000000;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class Version1Date20270102000000Test extends TestCase {

	private const OLD = 'openregister_verwerkingsactiviteiten';

	private const NEW = 'openregister_processing_activities';

	private static function cloneTable(MigratedSqliteDatabase $database, string $from, string $to): void {
		$connection = $database->connection();
		$source     = $connection->createSchemaManager()->introspectTable($from);
		$copy       = new \Doctrine\DBAL\Schema\Table($to, $source->getColumns());
		foreach ($connection->getDatabasePlatform()->getCreateTableSQL($copy) as $sql) {
			$connection->executeStatement($sql);
		}
	}//end cloneTable()

	private function databaseWithOldTable(): MigratedSqliteDatabase {
		// The migrated schema has no Dutch table any more: rebuild it with the new table's columns.
		$database = new MigratedSqliteDatabase($this, [self::NEW]);
		self::cloneTable($database, self::NEW, self::OLD);

		return $database;
	}//end databaseWithOldTable()

	private function schema(bool $hasOld): ISchemaWrapper&MockObject {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => $name === self::NEW || ($hasOld === true && $name === self::OLD));

		return $schema;
	}//end schema()

	private function runStep(MigratedSqliteDatabase $database, ISchemaWrapper $schema, ?IOutput $output = null): void {
		$step = new Version1Date20270102000000($database->idbConnection());
		$step->changeSchema($output ?? $this->createMock(IOutput::class), static fn () => $schema, []);
	}//end run()

	public function testAFreshInstallLosesItsEmptyDutchTable(): void {
		$database = $this->databaseWithOldTable();
		$schema   = $this->schema(hasOld: true);
		$schema->expects($this->once())->method('dropTable')->with(self::OLD);

		$this->runStep($database, $schema);
	}//end testAFreshInstallLosesItsEmptyDutchTable()

	public function testAnUpgradeWithUncopiedRowsKeepsTheOldTable(): void {
		$database = $this->databaseWithOldTable();
		$database->insert(self::OLD, ['id' => 7, 'uuid' => 'u-7', 'name' => 'Wmo-aanvragen', 'purpose' => 'Uitvoering van de Wmo', 'legal_basis' => 'legal_obligation']);
		$schema = $this->schema(hasOld: true);
		$schema->expects($this->never())->method('dropTable');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning');

		$this->runStep($database, $schema, $output);
	}//end testAnUpgradeWithUncopiedRowsKeepsTheOldTable()

	public function testAnInstallWithoutTheOldTableIsLeftAlone(): void {
		$database = new MigratedSqliteDatabase($this, [self::NEW]);
		$schema   = $this->schema(hasOld: false);
		$schema->expects($this->never())->method('dropTable');

		$this->runStep($database, $schema);
	}//end testAnInstallWithoutTheOldTableIsLeftAlone()

	public function testATableOnlyInThisRunsSchemaIsDropped(): void {
		$database = new MigratedSqliteDatabase($this, [self::NEW]);
		$schema   = $this->schema(hasOld: true);
		$schema->expects($this->once())->method('dropTable')->with(self::OLD);

		$this->runStep($database, $schema);
	}//end testATableOnlyInThisRunsSchemaIsDropped()
}//end class
