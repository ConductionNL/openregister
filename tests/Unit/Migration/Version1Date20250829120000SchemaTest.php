<?php

/**
 * Version1Date20250829120000::changeSchema: the image column and the (organisation, slug) unique indexes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250829120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each change is made only when its table exists and it is still missing.
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250829120000::class)]
final class Version1Date20250829120000SchemaTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * A table double with these columns and indexes.
	 *
	 * @param list<string> $columns The columns it has.
	 * @param list<string> $indexes The indexes it has.
	 *
	 * @return MockObject The table.
	 */
	private function table(array $columns, array $indexes=[]): MockObject {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));

		return $table;
	}//end table()

	/**
	 * Run changeSchema over these tables.
	 *
	 * @param array<string, MockObject> $tables Table name => table double.
	 * @param IOutput                   $output The output.
	 *
	 * @return void
	 */
	private function migrate(array $tables, IOutput $output): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($tables[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name): MockObject => $tables[$name]);

		$migration = new Version1Date20250829120000($this->createMock(IDBConnection::class));
		$this->assertSame($schema, $migration->changeSchema($output, static fn () => $schema, []));
	}//end migrate()

	/**
	 * Missing image column and indexes are all added.
	 *
	 * @return void
	 */
	public function testEveryMissingChangeIsMade(): void {
		$objects   = $this->table(columns: []);
		$registers = $this->table(columns: ['organisation', 'slug']);
		$schemas   = $this->table(columns: ['organisation', 'slug']);
		$objects->expects($this->once())->method('addColumn')->with('image');
		$registers->expects($this->once())->method('addUniqueIndex')
			->with(['organisation', 'slug'], 'registers_organisation_slug_unique');
		$schemas->expects($this->once())->method('addUniqueIndex')
			->with(['organisation', 'slug'], 'schemas_organisation_slug_unique');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->exactly(3))->method('info');
		$output->expects($this->never())->method('warning');

		$this->migrate(
			tables: [
				'openregister_objects'   => $objects,
				'openregister_registers' => $registers,
				'openregister_schemas'   => $schemas,
			],
			output: $output
		);
	}//end testEveryMissingChangeIsMade()

	/**
	 * What already exists is left alone.
	 *
	 * @return void
	 */
	public function testWhatExistsIsLeftAlone(): void {
		$objects   = $this->table(columns: ['image']);
		$registers = $this->table(columns: ['organisation', 'slug'], indexes: ['registers_organisation_slug_unique']);
		$objects->expects($this->never())->method('addColumn');
		$registers->expects($this->never())->method('addUniqueIndex');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->migrate(
			tables: ['openregister_objects' => $objects, 'openregister_registers' => $registers],
			output: $output
		);
	}//end testWhatExistsIsLeftAlone()

	/**
	 * A table without its organisation or slug column gets a warning and no index.
	 *
	 * @return void
	 */
	public function testAMissingColumnIsAWarningNotAnIndex(): void {
		$schemas = $this->table(columns: ['slug']);
		$schemas->expects($this->never())->method('addUniqueIndex');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('Cannot add unique constraint: organisation or slug column missing in schemas table');

		$this->migrate(tables: ['openregister_schemas' => $schemas], output: $output);
	}//end testAMissingColumnIsAWarningNotAnIndex()
}//end class
