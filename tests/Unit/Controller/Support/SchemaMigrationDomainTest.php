<?php

/**
 * Unit tests for SchemaMigrationDomain and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SchemaMigrationConversion;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationRun;
use OCA\OpenRegister\Controller\Support\SchemaMigrationServices;
use OCA\OpenRegister\Service\Schema\PropertyConversionServiceInterface;
use OCA\OpenRegister\Service\Schema\RenameReferenceWarnings;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 *
 * @covers \OCA\OpenRegister\Controller\Support\SchemaMigrationConversion
 * @covers \OCA\OpenRegister\Controller\Support\SchemaMigrationDomain
 * @covers \OCA\OpenRegister\Controller\Support\SchemaMigrationRun
 * @covers \OCA\OpenRegister\Controller\Support\SchemaMigrationServices
 */
class SchemaMigrationDomainTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$revalidationService = $this->double(SchemaRevalidatorInterface::class);
		$migrationService = $this->double(SchemaMigrationServiceInterface::class);
		$objectReader = $this->double(SchemaObjectReaderInterface::class);
		$conversions = $this->double(PropertyConversionServiceInterface::class);
		$renameWarnings = $this->double(RenameReferenceWarnings::class);

		$services = new SchemaMigrationDomain(
			migration: new SchemaMigrationRun(
				services: new SchemaMigrationServices(
					revalidationService: $revalidationService,
					migrationService: $migrationService
				),
				objectReader: $objectReader
			),
			conversion: new SchemaMigrationConversion(
				conversions: $conversions,
				renameWarnings: $renameWarnings
			)
		);

		$this->assertSame($revalidationService, $services->revalidationService);
		$this->assertSame($migrationService, $services->migrationService);
		$this->assertSame($objectReader, $services->objectReader);
		$this->assertSame($conversions, $services->conversions);
		$this->assertSame($renameWarnings, $services->renameWarnings);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$revalidationService = $this->double(SchemaRevalidatorInterface::class);
		$migrationService = $this->double(SchemaMigrationServiceInterface::class);
		$objectReader = $this->double(SchemaObjectReaderInterface::class);

		$services = new SchemaMigrationDomain(
			migration: new SchemaMigrationRun(
				services: new SchemaMigrationServices(
					revalidationService: $revalidationService,
					migrationService: $migrationService
				),
				objectReader: $objectReader
			),
			conversion: new SchemaMigrationConversion()
		);

		$this->assertNull($services->conversions);
		$this->assertNull($services->renameWarnings);
	}//end testTheOptionalServicesDefaultToNull()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
