<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ImportPreviewLookup, register and schema: an entity passed in is used as it
 * is, an id is looked up, and a missing or unknown one is refused with a
 * message that names what was not found.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Import\ImportPreviewLookup;
use OCA\OpenRegister\Service\Import\ImportPreviewMatching;
use OCA\OpenRegister\Service\Import\ImportPreviewTargets;
use OCA\OpenRegister\Service\Import\MatchResolver;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\MigrationPackService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Import\ImportPreviewLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportPreviewMatching::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportPreviewTargets::class)]
final class ImportPreviewLookupTargetsTest extends TestCase {

	private RegisterMapperInterface&MockObject $registers;

	private SchemaMapperInterface&MockObject $schemas;

	private ImportPreviewLookup $lookup;

	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->lookup    = new ImportPreviewLookup(
			targets: new ImportPreviewTargets(
				registers: $this->registers,
				schemas: $this->schemas,
				validateObject: $this->createMock(ObjectWriterInterface::class),
				objectService: $this->createMock(ObjectOperationsInterface::class)
			),
			matching: new ImportPreviewMatching(
				matchResolver: $this->createMock(MatchResolver::class),
				mappingEngine: $this->createMock(MappingEngine::class),
				packService: $this->createMock(MigrationPackService::class),
				importService: $this->createMock(ImportService::class)
			)
		);
	}

	public function testARegisterEntityIsUsedWithoutALookup(): void {
		$register = new Register();
		$this->registers->expects($this->never())->method('find');

		$this->assertSame($register, $this->lookup->register($register));
	}

	public function testARegisterIdIsLookedUp(): void {
		$register = new Register();
		$this->registers->expects($this->once())->method('find')->with('zaken')->willReturn($register);

		$this->assertSame($register, $this->lookup->register('zaken'));
	}

	public function testAMissingRegisterIsRefused(): void {
		$this->registers->expects($this->never())->method('find');

		foreach ([null, ''] as $value) {
			try {
				$this->lookup->register($value);
				$this->fail('A missing register should be refused.');
			} catch (InvalidArgumentException $exception) {
				$this->assertSame('A register is required to preview an import.', $exception->getMessage());
			}
		}
	}

	public function testAnUnknownRegisterIsRefusedByName(): void {
		$missing = new DoesNotExistException('none');
		$this->registers->method('find')->willThrowException($missing);

		try {
			$this->lookup->register(42);
			$this->fail('An unknown register should be refused.');
		} catch (InvalidArgumentException $exception) {
			$this->assertSame('Register "42" was not found.', $exception->getMessage());
			$this->assertSame($missing, $exception->getPrevious());
		}
	}

	public function testASchemaEntityIsUsedWithoutALookup(): void {
		$schema = new Schema();
		$this->schemas->expects($this->never())->method('find');

		$this->assertSame($schema, $this->lookup->schema($schema));
	}

	public function testASchemaIdIsLookedUp(): void {
		$schema = new Schema();
		$this->schemas->expects($this->once())->method('find')->with('cases')->willReturn($schema);

		$this->assertSame($schema, $this->lookup->schema('cases'));
	}

	public function testAMissingSchemaIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A schema is required to preview an import.');

		$this->lookup->schema('');
	}

	public function testAnUnknownSchemaIsRefusedByName(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('none'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Schema "cases" was not found.');

		$this->lookup->schema('cases');
	}
}
