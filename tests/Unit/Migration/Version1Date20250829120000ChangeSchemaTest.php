<?php

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250829120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The schema step of the slug-uniqueness migration: the image column on the objects table and the
 * unique (organisation, slug) index on the registers and schemas tables.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20250829120000
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class Version1Date20250829120000ChangeSchemaTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * The objects table gets a nullable text image column, once.
	 *
	 * @return void
	 */
	public function testTheImageColumnIsAddedWhenMissing(): void {
		$objects = $this->createTableMock();
		$objects->method('hasColumn')->with('image')->willReturn(false);
		$objects->expects($this->once())->method('addColumn')->with(
			'image',
			Types::TEXT,
			$this->callback(static fn (array $options): bool => $options['notnull'] === false && str_contains($options['comment'], 'Image'))
		);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Added image column to openregister_objects table');
		$output->expects($this->never())->method('warning');

		$this->changeSchemaWith(tables: ['openregister_objects' => $objects], output: $output);
	}

	/**
	 * An objects table that already has the column is left alone.
	 *
	 * @return void
	 */
	public function testAnExistingImageColumnIsKept(): void {
		$objects = $this->createTableMock();
		$objects->method('hasColumn')->with('image')->willReturn(true);
		$objects->expects($this->never())->method('addColumn');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->changeSchemaWith(tables: ['openregister_objects' => $objects], output: $output);
	}

	/**
	 * Registers get their index named after the table; schemas, without a slug column, get a warning instead.
	 *
	 * @return void
	 */
	public function testEachTableGetsItsOwnIndexOrWarning(): void {
		$registers = $this->createTableMock();
		$registers->method('hasColumn')->willReturn(true);
		$registers->method('hasIndex')->with('registers_organisation_slug_unique')->willReturn(false);
		$registers->expects($this->once())->method('addUniqueIndex')->with(['organisation', 'slug'], 'registers_organisation_slug_unique');

		$schemas = $this->createTableMock();
		$schemas->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $name === 'organisation');
		$schemas->expects($this->never())->method('addUniqueIndex');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Added unique constraint on (organisation, slug) for registers table');
		$output->expects($this->once())->method('warning')->with(
			'Cannot add unique constraint: organisation or slug column missing in schemas table'
		);

		$this->changeSchemaWith(tables: ['openregister_registers' => $registers, 'openregister_schemas' => $schemas], output: $output);
	}

	/**
	 * An index that is already there is not added twice.
	 *
	 * @return void
	 */
	public function testAnExistingIndexIsNotAddedAgain(): void {
		$schemas = $this->createTableMock();
		$schemas->method('hasColumn')->willReturn(true);
		$schemas->method('hasIndex')->with('schemas_organisation_slug_unique')->willReturn(true);
		$schemas->expects($this->never())->method('addUniqueIndex');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->never())->method('warning');

		$this->changeSchemaWith(tables: ['openregister_schemas' => $schemas], output: $output);
	}

	/**
	 * Run changeSchema on a schema holding exactly these tables, and check it hands the schema back.
	 *
	 * @param array<string, MockObject> $tables The tables, by name.
	 * @param IOutput                   $output The output double.
	 *
	 * @return void
	 */
	private function changeSchemaWith(array $tables, IOutput $output): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($tables[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name): MockObject => $tables[$name]);

		$migration = new Version1Date20250829120000($this->createMock(IDBConnection::class));

		$this->assertSame($schema, $migration->changeSchema($output, static fn (): ISchemaWrapper => $schema, []));
	}
}
