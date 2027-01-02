<?php

/**
 * Unit tests for ImportPreviewLookup: what an import preview names must resolve to something.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Import\ImportPreviewLookup;
use OCA\OpenRegister\Service\Import\ImportPreviewMatching;
use OCA\OpenRegister\Service\Import\ImportPreviewTargets;
use OCA\OpenRegister\Service\Import\SchemaMappingCheck;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\MigrationPackService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Registers, schemas and saved column mappings resolve or are refused with a readable message.
 */
#[CoversClass(ImportPreviewLookup::class)]
#[UsesClass(ImportPreviewTargets::class)]
#[UsesClass(ImportPreviewMatching::class)]
#[UsesClass(SchemaMappingCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ImportPreviewLookupTest extends TestCase {
	private RegisterMapperInterface&MockObject $registers;
	private SchemaMapperInterface&MockObject $schemas;
	private MigrationPackService&MockObject $packs;
	private ImportPreviewLookup $lookup;

	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->packs     = $this->createMock(MigrationPackService::class);

		$targets  = new ImportPreviewTargets(
			registers: $this->registers,
			schemas: $this->schemas,
			validateObject: $this->createMock(ObjectWriterInterface::class),
			objectService: $this->createMock(ObjectOperationsInterface::class)
		);
		$matching = new ImportPreviewMatching(
			matchResolver: $this->createMock(MatchLookupInterface::class),
			mappingEngine: $this->createMock(MappingEngine::class),
			packService: $this->packs,
			importService: $this->createMock(ImportService::class)
		);

		$this->lookup = new ImportPreviewLookup(targets: $targets, matching: $matching);
	}

	private function schemaWith(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		return $schema;
	}

	private function packWith(array $definition): MigrationPack&MockObject {
		$pack = $this->createMock(MigrationPack::class);
		$pack->method('getDefinitionArray')->willReturn($definition);
		return $pack;
	}

	public function testARegisterObjectPassesThroughWithoutALookup(): void {
		$register = new Register();
		$this->registers->expects(self::never())->method('find');

		self::assertSame($register, $this->lookup->register($register));
	}

	public function testARegisterReferenceIsLookedUp(): void {
		$register = new Register();
		$this->registers->expects(self::once())->method('find')->with('people')->willReturn($register);

		self::assertSame($register, $this->lookup->register('people'));
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function emptyReferences(): array {
		return ['null' => [null], 'empty string' => ['']];
	}

	/**
	 * Refused.
	 */
	#[DataProvider('emptyReferences')]
	public function testAnEmptyRegisterReferenceIsRefused(mixed $value): void {
		$this->registers->expects(self::never())->method('find');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A register is required to preview an import.');

		$this->lookup->register($value);
	}

	public function testAnUnknownRegisterIsRefusedAndKeepsItsCause(): void {
		$cause = new DoesNotExistException('nope');
		$this->registers->method('find')->willThrowException($cause);

		try {
			$this->lookup->register('ghost');
			self::fail('An unknown register must be refused.');
		} catch (InvalidArgumentException $exception) {
			self::assertSame('Register "ghost" was not found.', $exception->getMessage());
			self::assertSame($cause, $exception->getPrevious());
		}
	}

	public function testASchemaObjectPassesThroughWithoutALookup(): void {
		$schema = new Schema();
		$this->schemas->expects(self::never())->method('find');

		self::assertSame($schema, $this->lookup->schema($schema));
	}

	public function testASchemaReferenceIsLookedUp(): void {
		$schema = new Schema();
		$this->schemas->expects(self::once())->method('find')->with('person')->willReturn($schema);

		self::assertSame($schema, $this->lookup->schema('person'));
	}

	/**
	 * Refused.
	 */
	#[DataProvider('emptyReferences')]
	public function testAnEmptySchemaReferenceIsRefused(mixed $value): void {
		$this->schemas->expects(self::never())->method('find');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A schema is required to preview an import.');

		$this->lookup->schema($value);
	}

	public function testAnUnknownSchemaIsRefusedAndKeepsItsCause(): void {
		$cause = new DoesNotExistException('nope');
		$this->schemas->method('find')->willThrowException($cause);

		try {
			$this->lookup->schema('ghost');
			self::fail('An unknown schema must be refused.');
		} catch (InvalidArgumentException $exception) {
			self::assertSame('Schema "ghost" was not found.', $exception->getMessage());
			self::assertSame($cause, $exception->getPrevious());
		}
	}

	public function testAMappingThatFitsTheSchemaIsReturned(): void {
		$definition = ['fieldMappings' => [['source' => 'Naam', 'target' => 'name']]];
		$this->packs->expects(self::once())->method('findByPackSlug')->with('people-csv')->willReturn($this->packWith($definition));

		$result = $this->lookup->pack('people-csv', $this->schemaWith(['name' => ['type' => 'string']]));

		self::assertSame($definition, $result);
	}

	public function testAnUnknownMappingIsRefusedAndKeepsItsCause(): void {
		$cause = new DoesNotExistException('nope');
		$this->packs->method('findByPackSlug')->willThrowException($cause);

		try {
			$this->lookup->pack('ghost', $this->schemaWith(['name' => ['type' => 'string']]));
			self::fail('An unknown mapping must be refused.');
		} catch (InvalidArgumentException $exception) {
			self::assertSame('Column mapping "ghost" was not found.', $exception->getMessage());
			self::assertSame($cause, $exception->getPrevious());
		}
	}

	public function testAMappingOntoOneMissingPropertyNamesIt(): void {
		$definition = ['fieldMappings' => [['source' => 'a', 'target' => 'name'], ['source' => 'b', 'target' => 'age']]];
		$this->packs->method('findByPackSlug')->willReturn($this->packWith($definition));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Column mapping "people-csv" maps onto a property the schema does not have: age.');

		$this->lookup->pack('people-csv', $this->schemaWith(['name' => ['type' => 'string']]));
	}

	public function testAMappingOntoSeveralMissingPropertiesNamesThemAll(): void {
		$definition = ['fieldMappings' => [['source' => 'a', 'target' => 'age'], ['source' => 'b', 'target' => 'city']]];
		$this->packs->method('findByPackSlug')->willReturn($this->packWith($definition));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Column mapping "people-csv" maps onto properties the schema does not have: age, city.');

		$this->lookup->pack('people-csv', $this->schemaWith(['name' => ['type' => 'string']]));
	}
}
