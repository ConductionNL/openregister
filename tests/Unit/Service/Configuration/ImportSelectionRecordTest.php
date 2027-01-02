<?php

/**
 * Unit tests for ImportSelectionRecord.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Service\Configuration\ImportSelectionRecord;
use OCA\OpenRegister\Service\Configuration\RemoteVersionCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(ImportSelectionRecord::class)]
class ImportSelectionRecordTest extends TestCase {

	/**
	 * A record over this mapper.
	 *
	 * @param ConfigurationMapperInterface $mapper The mapper.
	 *
	 * @return ImportSelectionRecord The record.
	 */
	private function record(ConfigurationMapperInterface $mapper): ImportSelectionRecord {
		$logger   = $this->createMock(LoggerInterface::class);
		$versions = new RemoteVersionCheck(configurationMapper: $mapper, logger: $logger, container: $this->createMock(ContainerInterface::class));

		return new ImportSelectionRecord(configurationMapper: $mapper, logger: $logger, remoteVersions: $versions);
	}//end record()

	/**
	 * An entity with this id.
	 *
	 * @param int $id The id.
	 *
	 * @return Configuration The entity.
	 */
	private function entity(int $id): Configuration {
		$entity = new Configuration();
		$entity->setId($id);
		return $entity;
	}//end entity()

	/**
	 * The imported ids are added to the tracked ones without duplicates, and the configuration is saved.
	 *
	 * @return void
	 */
	public function testTheImportedIdsAreTrackedOnceAndSaved(): void {
		$configuration = new Configuration();
		$configuration->setRegisters([1]);
		$mapper = $this->createMock(ConfigurationMapperInterface::class);
		$mapper->expects($this->once())->method('update')->with($configuration);

		$this->record($mapper)->record(
			configuration: $configuration,
			result: ['registers' => [$this->entity(1), $this->entity(2), 'not an entity'], 'schemas' => [$this->entity(5)]],
			whole: true
		);

		$this->assertSame([1, 2], $configuration->getRegisters());
		$this->assertSame([5], $configuration->getSchemas());
		$this->assertSame([], $configuration->getObjects());
	}//end testTheImportedIdsAreTrackedOnceAndSaved()

	/**
	 * The remote document's version becomes the local version, and a document without one changes nothing.
	 *
	 * @return void
	 */
	public function testTheRemoteVersionIsStoredWhenTheDocumentNamesOne(): void {
		$record        = $this->record($this->createMock(ConfigurationMapperInterface::class));
		$configuration = new Configuration();
		$configuration->setLocalVersion('1.0.0');

		$record->storeRemoteVersion(configuration: $configuration, remoteData: ['info' => []]);
		$this->assertSame('1.0.0', $configuration->getLocalVersion());

		$record->storeRemoteVersion(configuration: $configuration, remoteData: ['info' => ['version' => '1.4.0']]);
		$this->assertSame('1.4.0', $configuration->getLocalVersion());
	}//end testTheRemoteVersionIsStoredWhenTheDocumentNamesOne()

	/**
	 * An empty selection is the whole document.
	 *
	 * @return void
	 */
	public function testAnEmptySelectionIsTheWholeDocument(): void {
		$document = ['version' => '1.0.0', 'components' => ['schemas' => ['a' => []]]];

		$record   = $this->record($this->createMock(ConfigurationMapperInterface::class));

		$this->assertSame($document, $record->selectedPart(remoteData: $document, selection: []));
	}//end testAnEmptySelectionIsTheWholeDocument()
}//end class
