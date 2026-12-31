<?php

/**
 * Tests for the mappers bundle the archival services read through.
 *
 * Pins that the register and schema mappers come off the schema catalog and
 * that the object reader and writer are kept as given.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Archival\ArchivalRegisterMappers;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ArchivalRegisterMappers.
 */
class ArchivalRegisterMappersTest extends TestCase {

	public function testTheRegisterAndSchemaMappersComeOffTheCatalog(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$schemas   = $this->createMock(SchemaMapperInterface::class);
		$catalog   = $this->createMock(SchemaCatalogInterface::class);
		$catalog->expects($this->once())->method('registers')->willReturn($registers);
		$catalog->expects($this->once())->method('schemas')->willReturn($schemas);

		$mappers = new ArchivalRegisterMappers(
			$catalog,
			$this->createMock(ObjectReaderInterface::class),
			$this->createMock(ObjectWriterInterface::class)
		);

		$this->assertSame($registers, $mappers->registerMapper);
		$this->assertSame($schemas, $mappers->schemaMapper);
	}

	public function testTheObjectReaderAndWriterAreKeptAsGiven(): void {
		$reader  = $this->createMock(ObjectReaderInterface::class);
		$writer  = $this->createMock(ObjectWriterInterface::class);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($this->createMock(RegisterMapperInterface::class));
		$catalog->method('schemas')->willReturn($this->createMock(SchemaMapperInterface::class));

		$mappers = new ArchivalRegisterMappers($catalog, $reader, $writer);

		$this->assertSame($reader, $mappers->objectReader);
		$this->assertSame($writer, $mappers->objectWriter);
	}
}
