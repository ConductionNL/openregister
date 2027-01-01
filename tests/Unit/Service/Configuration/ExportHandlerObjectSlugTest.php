<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface;
use OCA\OpenRegister\Service\Configuration\ExportHandler;
use OCA\OpenRegister\Service\Configuration\ExportHandlerLinked;
use OCA\OpenRegister\Service\Configuration\ExportHandlerScoping;
use OCA\OpenRegister\Service\Configuration\ExportHandlerMappers;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * An exported object always carries a slug the import can find it by.
 *
 * Found live (store-over-federated-config 6.3): a set published with its
 * objects installed on another instance without them, because the objects
 * had no slug and the import passes over a listed object without one.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ExportHandlerObjectSlugTest extends TestCase {

	/**
	 * The exported objects of a register holding the given objects.
	 *
	 * @param array<int, array{uuid: string, slug: string|null}> $rows The stored objects.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function exportedObjects(array $rows): array {
		$register = new Register();
		$register->setId(28);
		$register->setSlug('voorzieningen');

		$schema = new Schema();
		$schema->setId(43);
		$schema->setSlug('fietsenstalling');
		$schema->setProperties(['naam' => ['type' => 'string']]);

		$stored = [];
		foreach ($rows as $row) {
			$object = new ObjectEntity();
			$object->setUuid($row['uuid']);
			$object->setSlug($row['slug']);
			$object->setRegister('28');
			$object->setSchema('43');
			$object->setObject(['naam' => 'Stalling Markt']);
			$stored[] = $object;
		}

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getSchemasByRegisterId')->willReturn([$schema]);
		$registerMapper->method('getIdToSlugMap')->willReturn(['28' => 'voorzieningen']);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('getIdToSlugMap')->willReturn(['43' => 'fietsenstalling']);
		$objects = $this->createMock(MagicMapper::class);
		$objects->method('findAllInRegisterSchemaTable')->willReturn($stored);

		$handler = new ExportHandler(
			mappers: new ExportHandlerMappers(
				schemas: $schemaMapper,
				registers: $registerMapper,
				objects: $objects,
				configurations: $this->createMock(ConfigurationMapper::class)
			),
			linked: new ExportHandlerLinked(mappings: $this->createMock(MappingMapper::class), flows: $this->createMock(ConfigurationFlowTransferInterface::class)),
			logger: new NullLogger()
		);

		return $handler->exportConfig(input: $register, includeObjects: true)['components']['objects'];
	}//end exportedObjects()

	public function testAnObjectWithoutASlugTravelsUnderItsUuid(): void {
		$exported = $this->exportedObjects(rows: [['uuid' => 'c0cf2a4d-b307-46ed-8366-ac1471414133', 'slug' => null]]);

		$this->assertCount(1, $exported);
		$this->assertSame('c0cf2a4d-b307-46ed-8366-ac1471414133', $exported[0]['@self']['slug']);
		$this->assertSame('voorzieningen', $exported[0]['@self']['register']);
		$this->assertSame('fietsenstalling', $exported[0]['@self']['schema']);
	}//end testAnObjectWithoutASlugTravelsUnderItsUuid()

	public function testAnObjectKeepsItsOwnSlug(): void {
		$exported = $this->exportedObjects(rows: [['uuid' => 'bef42876-cef0-42a9-b281-f39151106206', 'slug' => 'stalling-stationsplein']]);

		$this->assertSame('stalling-stationsplein', $exported[0]['@self']['slug']);
	}//end testAnObjectKeepsItsOwnSlug()
}//end class
