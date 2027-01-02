<?php

/**
 * SchemaImportPersister: an imported schema's create, merge and register link.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SchemaImportControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaImportPersister;
use OCA\OpenRegister\Controller\Support\SchemaImportUpdateServices;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schema\IncomingDefinition;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaInterface;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaImportControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaImportUpdateServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schema\IncomingDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schema\SchemaChangeRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schema\SchemaChangeSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SchemaImportPersister::class)]
final class SchemaImportPersisterTest extends TestCase {

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var RegisterMapperInterface&MockObject */
	private RegisterMapperInterface $registers;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Fresh mappers per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The persister, with or without schema versioning.
	 *
	 * @param SchemaVersioningService|null $versioning The versioning service.
	 *
	 * @return SchemaImportPersister
	 */
	private function persister(?SchemaVersioningService $versioning = null): SchemaImportPersister {
		$updates = null;
		if ($versioning !== null) {
			$updates = new SchemaImportUpdateServices(versioning: $versioning);
		}

		return new SchemaImportPersister(
			new SchemaImportControllerServices(
				importService: $this->createMock(SchemaImportServiceInterface::class),
				schemaMapper: $this->schemas,
				registerMapper: $this->registers,
				updates: $updates
			),
			$this->logger
		);
	}//end persister()

	/**
	 * A schema with id 4, version 1.0.0 and existing configuration.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(4);
		$schema->setVersion('1.0.0');
		$schema->setRequired(['title']);
		$schema->setConfiguration(['objectNameField' => 'title', 'jsonld' => ['@type' => 'Old']]);

		return $schema;
	}//end schema()

	/**
	 * The import options read the request body.
	 *
	 * @return void
	 */
	public function testImportOptionsReadTheParams(): void {
		$options = $this->persister()->importOptions(['slug' => 'zaak', 'title' => 'Zaak']);

		$this->assertSame('zaak', $options->slug);
		$this->assertSame('Zaak', $options->title);
	}//end testImportOptionsReadTheParams()

	/**
	 * A new schema goes through the mapper's canonical create path.
	 *
	 * @return void
	 */
	public function testPersistNewCreatesFromTheSchemaArray(): void {
		$imported = $this->createMock(ImportedSchemaInterface::class);
		$imported->method('toSchemaArray')->willReturn(['title' => 'Zaak']);
		$created = new Schema();
		$this->schemas->expects($this->once())->method('createFromArray')->with(['title' => 'Zaak'])->willReturn($created);

		$this->assertSame($created, $this->persister()->persistNew($imported));
	}//end testPersistNewCreatesFromTheSchemaArray()

	/**
	 * Without versioning a merge writes the properties, the import source with its baseline and the json-ld.
	 *
	 * @return void
	 */
	public function testAMergeWritesPropertiesSourceAndJsonld(): void {
		$schema = $this->schema();
		$merged = ['title' => ['type' => 'string']];
		$stored = new Schema();
		$this->schemas->expects($this->once())->method('update')->with($schema)->willReturn($stored);

		$result = $this->persister()->applyMerge($schema, [
			'merged' => $merged,
			'incomingSource' => ['url' => 'https://example.test/zaak.json'],
			'jsonld' => ['@type' => 'Zaak'],
		]);

		$this->assertSame($stored, $result);
		$this->assertSame($merged, $schema->getProperties());
		$this->assertSame(
			[
				'objectNameField' => 'title',
				'jsonld' => ['@type' => 'Zaak'],
				'importSource' => ['url' => 'https://example.test/zaak.json', 'baseline' => $merged],
			],
			$schema->getConfiguration()
		);
		$this->assertSame('1.0.0', $schema->getVersion());
	}//end testAMergeWritesPropertiesSourceAndJsonld()

	/**
	 * A source or json-ld that is not an array, or an empty json-ld, leaves the configuration as it was.
	 *
	 * @return void
	 */
	public function testAMergeWithoutUsableSourceOrJsonldKeepsTheConfiguration(): void {
		$schema = $this->schema();
		$this->schemas->method('update')->willReturnArgument(0);

		$this->persister()->applyMerge($schema, ['merged' => [], 'incomingSource' => 'nope', 'jsonld' => []]);

		$this->assertSame(['objectNameField' => 'title', 'jsonld' => ['@type' => 'Old']], $schema->getConfiguration());
	}//end testAMergeWithoutUsableSourceOrJsonldKeepsTheConfiguration()

	/**
	 * With versioning, a merge that changes something bumps the version and records the change on the stored schema.
	 *
	 * @return void
	 */
	public function testAVersionedMergeBumpsAndRecords(): void {
		$schema = $this->schema();
		$merged = ['title' => ['type' => 'string'], 'extra' => ['type' => 'integer']];
		$changeSet = new SchemaChangeSet([['kind' => 'added', 'path' => 'extra']], 'minor', 'minor');
		$stored = new Schema();
		$stored->setId(9);
		$stored->setVersion('1.1.0');
		$versioning = $this->createMock(SchemaVersioningService::class);
		$versioning->expects($this->once())->method('classify')->with(
			$schema,
			$this->callback(static fn (IncomingDefinition $incoming): bool => $incoming->definition === ['properties' => $merged, 'required' => ['title']])
		)->willReturn($changeSet);
		$versioning->expects($this->once())->method('nextVersion')->with($schema, $changeSet)->willReturn('1.1.0');
		$versioning->expects($this->once())->method('recordChange')->with(
			9,
			$this->callback(static fn (SchemaChangeRecord $record): bool => $record->changeSet === $changeSet
				&& $record->acknowledged === false && $record->version === '1.1.0' && $record->origin === 'source merge')
		);
		$this->schemas->method('update')->willReturn($stored);

		$this->assertSame($stored, $this->persister($versioning)->applyMerge($schema, ['merged' => $merged]));
		$this->assertSame('1.1.0', $schema->getVersion());
	}//end testAVersionedMergeBumpsAndRecords()

	/**
	 * A merge that changes nothing keeps the version but is still recorded.
	 *
	 * @return void
	 */
	public function testAVersionedMergeWithoutChangesKeepsTheVersion(): void {
		$schema = $this->schema();
		$versioning = $this->createMock(SchemaVersioningService::class);
		$versioning->method('classify')->willReturn(new SchemaChangeSet([], 'none', 'none'));
		$versioning->expects($this->never())->method('nextVersion');
		$versioning->expects($this->once())->method('recordChange');
		$this->schemas->method('update')->willReturnArgument(0);

		$this->persister($versioning)->applyMerge($schema, ['merged' => []]);

		$this->assertSame('1.0.0', $schema->getVersion());
	}//end testAVersionedMergeWithoutChangesKeepsTheVersion()

	/**
	 * A schema not yet in the register is appended; one already there is not written again.
	 *
	 * @return void
	 */
	public function testAssociateAppendsOnlyAMissingSchema(): void {
		$register = new Register();
		$register->setSchemas([1, 2]);
		$this->registers->method('find')->with(7, false)->willReturn($register);
		$this->registers->expects($this->once())->method('update')->with($register);

		$persister = $this->persister();
		$persister->associateWithRegister(7, 3);
		$this->assertSame([1, 2, 3], $register->getSchemas());

		$persister->associateWithRegister(7, 2);
		$this->assertSame([1, 2, 3], $register->getSchemas());
	}//end testAssociateAppendsOnlyAMissingSchema()

	/**
	 * A register that cannot be read is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAssociateLogsAFailure(): void {
		$this->registers->method('find')->willThrowException(new RuntimeException('no register'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Could not associate'),
			['register' => 7, 'schema' => 3, 'error' => 'no register']
		);

		$this->persister()->associateWithRegister(7, 3);
	}//end testAssociateLogsAFailure()
}//end class
