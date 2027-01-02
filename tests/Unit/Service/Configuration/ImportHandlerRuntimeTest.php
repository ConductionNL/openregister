<?php

/**
 * ImportHandlerRuntime unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingImportStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords;
use OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime;
use OCA\OpenRegister\Service\Configuration\ImportHandlerServices;
use OCA\OpenRegister\Service\Configuration\SchemaImportSteps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The runtime carries the app data path and the logger into the import services.
 */
#[CoversClass(ImportHandlerRuntime::class)]
#[UsesClass(ImportHandlerServices::class)]
#[UsesClass(ConfigurationImportRecords::class)]
#[UsesClass(SchemaImportSteps::class)]
final class ImportHandlerRuntimeTest extends TestCase {

	/**
	 * The runtime keeps the path and the logger it was given.
	 *
	 * @return void
	 */
	public function testKeepsItsPathAndLogger(): void {
		$logger  = $this->createMock(LoggerInterface::class);
		$runtime = new ImportHandlerRuntime(appDataPath: '/data/openregister', logger: $logger);

		$this->assertSame('/data/openregister', $runtime->appDataPath);
		$this->assertSame($logger, $runtime->logger);
	}//end testKeepsItsPathAndLogger()

	/**
	 * The services built on a runtime read its path and logger, and keep the
	 * records, schema steps and object service they were given.
	 *
	 * @return void
	 */
	public function testTheServicesReadTheRuntimeTheyWereBuiltOn(): void {
		$logger        = $this->createMock(LoggerInterface::class);
		$records       = new ConfigurationImportRecords(
			configurations: $this->createMock(ConfigurationMapperInterface::class),
			mappings: $this->createMock(MappingImportStoreInterface::class),
			appConfig: $this->createMock(IAppConfig::class)
		);
		$schemaSteps   = new SchemaImportSteps();
		$objectService = $this->createMock(ObjectOperationsInterface::class);

		$services = new ImportHandlerServices(
			records: $records,
			schemaSteps: $schemaSteps,
			objectService: $objectService,
			runtime: new ImportHandlerRuntime(appDataPath: '/apps-data', logger: $logger)
		);

		$this->assertSame('/apps-data', $services->appDataPath);
		$this->assertSame($logger, $services->logger);
		$this->assertSame($records, $services->records);
		$this->assertSame($schemaSteps, $services->schemaSteps);
		$this->assertSame($objectService, $services->objectService);
	}//end testTheServicesReadTheRuntimeTheyWereBuiltOn()
}//end class
