<?php

/**
 * WebhookMapper takes its database connection and tenancy port as one TenantedTable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\TenantedTable;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(WebhookMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantedTable::class)]
final class WebhookMapperTenantedTableTest extends TestCase {

	/**
	 * The table's port is bound to the webhooks table with the mapper's app config.
	 *
	 * @return void
	 */
	public function testTheTenancyPortIsBoundToTheWebhooksTableWithTheAppConfig(): void {
		$config  = $this->createStub(IAppConfig::class);
		$bound   = $this->createStub(MapperTenancyInterface::class);
		$tenancy = $this->createMock(MapperTenancyInterface::class);
		$tenancy->expects($this->once())
			->method('forTable')
			->with('openregister_webhooks', $config, null)
			->willReturn($bound);

		$mapper = new WebhookMapper(table: new TenantedTable(db: $this->createStub(IDBConnection::class), tenancy: $tenancy), appConfig: $config);

		$this->assertSame($bound, (new ReflectionProperty(WebhookMapper::class, 'tenancy'))->getValue($mapper));
	}//end testTheTenancyPortIsBoundToTheWebhooksTableWithTheAppConfig()

	/**
	 * The mapper queries through the table's connection, on the webhooks table.
	 *
	 * @return void
	 */
	public function testTheMapperUsesTheTablesConnection(): void {
		$db      = $this->createStub(IDBConnection::class);
		$tenancy = $this->createStub(MapperTenancyInterface::class);
		$tenancy->method('forTable')->willReturn($tenancy);

		$mapper = new WebhookMapper(table: new TenantedTable(db: $db, tenancy: $tenancy), appConfig: $this->createStub(IAppConfig::class));

		$this->assertSame($db, (new ReflectionProperty(WebhookMapper::class, 'db'))->getValue($mapper));
		$this->assertSame('openregister_webhooks', $mapper->getTableName());
	}//end testTheMapperUsesTheTablesConnection()
}//end class
