<?php

/**
 * Tests for carrying out one planned split of a shared schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SharedSchema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SharedSchema;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaLookup;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\SchemaSplitRun;
use OCA\OpenRegister\Service\SharedSchema\RegisterConfigurationLocator;
use OCA\OpenRegister\Service\SharedSchema\SchemaAttribution;
use OCA\OpenRegister\Service\SharedSchema\SchemaTableMigrator;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaOwnership;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaSplitWriter;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaStore;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A split creates the register's own schema (imported from its configuration, else cloned from the
 * shared one), relinks the register to it and moves the register's rows.
 *
 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
 */
#[CoversClass(SharedSchemaSplitWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaSplitRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\SharedSchema\SchemaAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\SharedSchema\SharedSchemaOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Service\SharedSchema\SharedSchemaStore::class)]
final class SharedSchemaSplitWriterTest extends TestCase {

	/**
	 * The register mapper.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface&MockObject $registers;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * The table migrator.
	 *
	 * @var SchemaTableMigrator&MockObject
	 */
	private SchemaTableMigrator&MockObject $migrator;

	/**
	 * The import handler.
	 *
	 * @var ImportHandler&MockObject
	 */
	private ImportHandler&MockObject $import;

	/**
	 * The register being split off: id 7, using shared schema 3 next to schema 9.
	 *
	 * @var Register
	 */
	private Register $register;

	/**
	 * The writer over mocked mappers, migrator and import handler.
	 *
	 * @var SharedSchemaSplitWriter
	 */
	private SharedSchemaSplitWriter $writer;

	/**
	 * Build the writer and a register that uses shared schema 3.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->migrator  = $this->createMock(SchemaTableMigrator::class);
		$this->import    = $this->createMock(ImportHandler::class);

		$this->register = new Register();
		$this->register->setId(7);
		$this->register->setOwner('alice');
		$this->register->setApplication('myapp');
		$this->register->setSchemas([3, '9']);
		$this->registers->method('find')->willReturn($this->register);

		$this->writer = new SharedSchemaSplitWriter(
			store: new SharedSchemaStore(
				db: $this->createMock(IDBConnection::class),
				registerMapper: $this->registers,
				schemaMapper: $this->schemas,
				migrator: $this->migrator
			),
			ownership: new SharedSchemaOwnership(
				importHandler: $this->import,
				locator: $this->createMock(RegisterConfigurationLocator::class),
				attribution: new SchemaAttribution()
			)
		);
	}//end setUp()

	/**
	 * A schema entity with an id, or without one when null.
	 *
	 * @param int|null $id The id.
	 *
	 * @return Schema The schema.
	 */
	private function schema(?int $id): Schema {
		$schema = new Schema();
		if ($id !== null) {
			$schema->setId($id);
		}

		return $schema;
	}//end schema()

	/**
	 * Expect the migrator to move the rows of the register from schema 3 to the given new schema.
	 *
	 * @param int $newId The replacement schema id.
	 *
	 * @return void
	 */
	private function expectRowsMovedTo(int $newId): void {
		$this->migrator->expects($this->once())->method('migrate')
			->with(
				$this->callback(
					fn (RegisterSchema $table): bool => $table->register === $this->register && (int)$table->schema->getId() === $newId
				),
				3
			)
			->willReturn(['rows' => 12, 'unmapped' => ['legacy'], 'backup' => 'oc_backup_3']);
	}//end expectRowsMovedTo()

	/**
	 * With a configured definition the schema is imported from it, owned by the register's owner and app,
	 * the register is relinked to it and the migrator's outcome is answered.
	 *
	 * @return void
	 */
	public function testAConfiguredDefinitionIsImportedAndTheRegisterRelinked(): void {
		$this->schemas->method('getSlugToIdMap')->willReturn(['cases' => 3]);
		$this->schemas->expects($this->never())->method('createFromArray');
		$this->import->expects($this->once())->method('importSchema')
			->with(
				$this->callback(
					static fn (ImportedSchemaLookup $lookup): bool => $lookup->data === ['slug' => 'cases', 'version' => '2.0.0']
						&& $lookup->options->owner === 'alice'
						&& $lookup->options->appId === 'myapp'
						&& $lookup->options->version === '2.0.0'
						&& $lookup->options->force === true
				),
				['cases' => 3]
			)
			->willReturn($this->schema(id: 40));
		$this->registers->expects($this->once())->method('update')->with($this->register);
		$this->expectRowsMovedTo(newId: 40);
		$run = new SchemaSplitRun(entry: ['schemaId' => 3], target: 7);

		$outcome = $this->writer->split(run: $run, split: ['definition' => ['slug' => 'cases', 'version' => '2.0.0']]);

		self::assertSame(['newSchemaId' => 40, 'rows' => 12, 'unmapped' => ['legacy'], 'backup' => 'oc_backup_3'], $outcome);
		self::assertSame(40, $run->newId);
		self::assertSame([40, '9'], $this->register->getSchemas());
	}//end testAConfiguredDefinitionIsImportedAndTheRegisterRelinked()

	/**
	 * A configured definition without a version is imported as 0.0.1.
	 *
	 * @return void
	 */
	public function testADefinitionWithoutAVersionImportsAsTheFirstVersion(): void {
		$this->schemas->method('getSlugToIdMap')->willReturn([]);
		$this->import->expects($this->once())->method('importSchema')
			->with($this->callback(static fn (ImportedSchemaLookup $lookup): bool => $lookup->options->version === '0.0.1'), [])
			->willReturn($this->schema(id: 41));
		$this->expectRowsMovedTo(newId: 41);

		$this->writer->split(run: new SchemaSplitRun(entry: ['schemaId' => 3], target: 7), split: ['definition' => ['slug' => 'cases']]);
	}//end testADefinitionWithoutAVersionImportsAsTheFirstVersion()

	/**
	 * Without a configured definition the shared schema is cloned for the register's application,
	 * without its identity fields.
	 *
	 * @return void
	 */
	public function testWithoutADefinitionTheSharedSchemaIsClonedForTheRegistersApp(): void {
		$shared = $this->schema(id: 3);
		$shared->setUuid('shared-uuid');
		$shared->setTitle('Cases');
		$shared->setApplication('otherapp');
		$this->schemas->method('find')->with(3)->willReturn($shared);
		$this->import->expects($this->never())->method('importSchema');
		$this->schemas->expects($this->once())->method('createFromArray')
			->with(
				$this->callback(
					static fn (array $clone): bool => $clone['application'] === 'myapp' && $clone['title'] === 'Cases'
						&& array_intersect(['id', 'uuid', 'uri', 'created', 'updated'], array_keys($clone)) === []
				)
			)
			->willReturn($this->schema(id: 50));
		$this->expectRowsMovedTo(newId: 50);

		$outcome = $this->writer->split(run: new SchemaSplitRun(entry: ['schemaId' => 3], target: 7), split: []);

		self::assertSame(50, $outcome['newSchemaId']);
		self::assertSame([50, '9'], $this->register->getSchemas());
	}//end testWithoutADefinitionTheSharedSchemaIsClonedForTheRegistersApp()

	/**
	 * An import that hands back an unsaved schema falls back to cloning the shared one.
	 *
	 * @return void
	 */
	public function testAnUnsavedImportFallsBackToTheClone(): void {
		$this->schemas->method('getSlugToIdMap')->willReturn([]);
		$this->import->method('importSchema')->willReturn($this->schema(id: null));
		$this->schemas->method('find')->willReturn($this->schema(id: 3));
		$this->schemas->expects($this->once())->method('createFromArray')->willReturn($this->schema(id: 51));
		$this->expectRowsMovedTo(newId: 51);

		$outcome = $this->writer->split(run: new SchemaSplitRun(entry: ['schemaId' => 3], target: 7), split: ['definition' => ['slug' => 'cases']]);

		self::assertSame(51, $outcome['newSchemaId']);
	}//end testAnUnsavedImportFallsBackToTheClone()
}//end class
