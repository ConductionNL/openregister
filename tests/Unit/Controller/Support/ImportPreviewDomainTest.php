<?php

/**
 * Unit tests for ImportPreviewDomain and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ImportPreviewBasePlanning;
use OCA\OpenRegister\Controller\Support\ImportPreviewBaseRunning;
use OCA\OpenRegister\Controller\Support\ImportPreviewBases;
use OCA\OpenRegister\Controller\Support\ImportPreviewDomain;
use OCA\OpenRegister\Controller\Support\ImportPreviewFiles;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseImportRollback;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCA\OpenRegister\Service\Import\NocoDbConnection;
use OCA\OpenRegister\Service\Import\SourceRowReaderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ImportPreviewBasePlanning::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ImportPreviewBaseRunning::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ImportPreviewBases::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ImportPreviewDomain::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ImportPreviewFiles::class)]
class ImportPreviewDomainTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$service = $this->double(ImportPreviewServiceInterface::class);
		$reader = $this->double(SourceRowReaderInterface::class);
		$basePlanner = $this->double(BaseImportPlanner::class);
		$baseConnection = $this->double(NocoDbConnection::class);
		$baseRun = $this->double(BaseImportRun::class);
		$baseRollback = $this->double(BaseImportRollback::class);

		$services = new ImportPreviewDomain(
			preview: new ImportPreviewFiles(
				service: $service,
				reader: $reader
			),
			bases: new ImportPreviewBases(
				planning: new ImportPreviewBasePlanning(
					basePlanner: $basePlanner,
					baseConnection: $baseConnection
				),
				running: new ImportPreviewBaseRunning(
					baseRun: $baseRun,
					baseRollback: $baseRollback
				)
			)
		);

		$this->assertSame($service, $services->service);
		$this->assertSame($reader, $services->reader);
		$this->assertSame($basePlanner, $services->basePlanner);
		$this->assertSame($baseConnection, $services->baseConnection);
		$this->assertSame($baseRun, $services->baseRun);
		$this->assertSame($baseRollback, $services->baseRollback);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$service = $this->double(ImportPreviewServiceInterface::class);
		$reader = $this->double(SourceRowReaderInterface::class);

		$services = new ImportPreviewDomain(
			preview: new ImportPreviewFiles(
				service: $service,
				reader: $reader
			),
			bases: new ImportPreviewBases(
				planning: new ImportPreviewBasePlanning(),
				running: new ImportPreviewBaseRunning()
			)
		);

		$this->assertNull($services->basePlanner);
		$this->assertNull($services->baseConnection);
		$this->assertNull($services->baseRun);
		$this->assertNull($services->baseRollback);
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
