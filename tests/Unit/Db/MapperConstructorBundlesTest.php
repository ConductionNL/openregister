<?php

/**
 * The parameter bundles five mappers are built from keep what they were given.
 *
 * FederatedShareMapper, SourceMapper and MappingMapper take a TenantedTable (the
 * connection and the unbound tenancy port); ApplicationMapper, SourceMapper,
 * MappingMapper and ObjectIndexMapper take a bundle of their other services. A
 * bundle that dropped or swapped a service would hand a mapper the wrong one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ApplicationMapperServices;
use OCA\OpenRegister\Db\MappingMapperServices;
use OCA\OpenRegister\Db\ObjectIndexMapperServices;
use OCA\OpenRegister\Db\SourceMapperServices;
use OCA\OpenRegister\Db\TenantedTable;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\ApplicationEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\SourceEventsInterface;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(TenantedTable::class)]
#[CoversClass(ApplicationMapperServices::class)]
#[CoversClass(SourceMapperServices::class)]
#[CoversClass(MappingMapperServices::class)]
#[CoversClass(ObjectIndexMapperServices::class)]
final class MapperConstructorBundlesTest extends TestCase {

	/**
	 * The tenanted table keeps the connection and the port.
	 *
	 * @return void
	 */
	public function testTenantedTableKeepsWhatItWasGiven(): void {
		$db      = $this->createStub(IDBConnection::class);
		$tenancy = $this->createStub(MapperTenancyInterface::class);

		$table = new TenantedTable(db: $db, tenancy: $tenancy);

		$this->assertSame($db, $table->db);
		$this->assertSame($tenancy, $table->tenancy);
	}//end testTenantedTableKeepsWhatItWasGiven()

	/**
	 * The application mapper's bundle keeps the tenancy port and the event announcer.
	 *
	 * @return void
	 */
	public function testApplicationMapperServicesKeepsWhatItWasGiven(): void {
		$tenancy = $this->createStub(MapperTenancyInterface::class);
		$events  = $this->createStub(ApplicationEventsInterface::class);

		$services = new ApplicationMapperServices(tenancy: $tenancy, entityEvents: $events);

		$this->assertSame($tenancy, $services->tenancy);
		$this->assertSame($events, $services->entityEvents);
	}//end testApplicationMapperServicesKeepsWhatItWasGiven()

	/**
	 * The source mapper's bundle keeps the event announcer and the app configuration.
	 *
	 * @return void
	 */
	public function testSourceMapperServicesKeepsWhatItWasGiven(): void {
		$events = $this->createStub(SourceEventsInterface::class);
		$config = $this->createStub(IAppConfig::class);

		$services = new SourceMapperServices(entityEvents: $events, appConfig: $config);

		$this->assertSame($events, $services->entityEvents);
		$this->assertSame($config, $services->appConfig);
	}//end testSourceMapperServicesKeepsWhatItWasGiven()

	/**
	 * The mapping mapper's bundle keeps the cache factory and the logger.
	 *
	 * @return void
	 */
	public function testMappingMapperServicesKeepsWhatItWasGiven(): void {
		$caches = $this->createStub(ICacheFactory::class);
		$logger = $this->createStub(LoggerInterface::class);

		$services = new MappingMapperServices(cacheFactory: $caches, logger: $logger);

		$this->assertSame($caches, $services->cacheFactory);
		$this->assertSame($logger, $services->logger);
	}//end testMappingMapperServicesKeepsWhatItWasGiven()

	/**
	 * The object index mapper's bundle keeps the app configuration and the logger.
	 *
	 * @return void
	 */
	public function testObjectIndexMapperServicesKeepsWhatItWasGiven(): void {
		$config = $this->createStub(IAppConfig::class);
		$logger = $this->createStub(LoggerInterface::class);

		$services = new ObjectIndexMapperServices(appConfig: $config, logger: $logger);

		$this->assertSame($config, $services->appConfig);
		$this->assertSame($logger, $services->logger);
	}//end testObjectIndexMapperServicesKeepsWhatItWasGiven()
}//end class
