<?php

/**
 * Unit tests for MapperTenancy, Core's implementation of the mapper tenancy port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Tenancy
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Tenancy;

use OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The port hands out bound copies and delegates to MultiTenancyTrait.
 */
class MapperTenancyTest extends TestCase {

	/**
	 * A fresh, unbound MapperTenancy over mocks.
	 *
	 * @return MapperTenancy The service.
	 */
	private function tenancy(): MapperTenancy {
		return new MapperTenancy(
			db: $this->createMock(IDBConnection::class),
			organisationMapper: $this->createMock(OrganisationMapperInterface::class),
			userSession: $this->createMock(IUserSession::class),
			groupManager: $this->createMock(IGroupManager::class)
		);
	}//end tenancy()

	/**
	 * forTable() answers a copy bound to the table and leaves the service itself unbound.
	 *
	 * @return void
	 */
	public function testForTableBindsACopy(): void {
		$service = $this->tenancy();
		$bound   = $service->forTable(
			tableName: 'openregister_sources',
			appConfig: $this->createMock(IAppConfig::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertInstanceOf(MapperTenancyInterface::class, $bound);
		$this->assertNotSame($service, $bound);
		$this->assertSame('openregister_sources', $bound->getTableName());
		$this->assertSame('', $service->getTableName());
	}//end testForTableBindsACopy()

	/**
	 * With multi-tenancy off for the query, the filter adds nothing, as the trait does.
	 *
	 * @return void
	 */
	public function testFilterOffLeavesTheQueryAlone(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('andWhere');

		$this->tenancy()->forTable(tableName: 'openregister_sources')->applyOrganisationScope(qb: $qb, options: new OrganisationFilterOptions(multiTenancyEnabled: false));
	}//end testFilterOffLeavesTheQueryAlone()
}//end class
