<?php

/**
 * ConfigurationMapper: the lookup by source url, the sync queue and the sync status write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use DateTime;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\ConfigurationSyncResult;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * findBySourceUrl(), findBySyncEnabled() and updateSyncStatus().
 */
#[CoversClass(\OCA\OpenRegister\Db\ConfigurationMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationSyncResult::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
final class ConfigurationMapperSyncReadsTest extends TestCase {
	use RecordsQueries;

	/**
	 * The multitenancy flag of each organisation filter applied.
	 *
	 * @var list<bool>
	 */
	private array $filters = [];

	/**
	 * A mapper with the organisation filter recorded, and find()/update() stubbed when asked.
	 *
	 * @param list<string> $stubbed Further methods to stub.
	 *
	 * @return ConfigurationMapper&MockObject
	 */
	private function mapper(array $stubbed=[]): ConfigurationMapper&MockObject {
		$tenancy = $this->createMock(MapperTenancyInterface::class);
		$tenancy->method('forTable')->willReturnSelf();
		$mapper = $this->getMockBuilder(ConfigurationMapper::class)
			->setConstructorArgs([
				$this->recordingDb(),
				$tenancy,
				$this->createMock(IUserSession::class),
				$this->createMock(EntityEventsInterface::class),
			])
			->onlyMethods($stubbed)
			->getMock();
		$tenancy->method('applyOrganisationScope')->willReturnCallback(
			function (IQueryBuilder $qb, OrganisationFilterOptions $options=new OrganisationFilterOptions()): void {
				$this->filters[] = $options->multiTenancyEnabled;
			}
		);

		return $mapper;
	}//end mapper()

	public function testASourceUrlFindsItsNewestConfigurationOrNone(): void {
		$this->results = [[['id' => 8]], []];
		$mapper = $this->mapper();

		$this->assertSame(8, $mapper->findBySourceUrl('https://example.org/c.json')?->getId());
		$this->assertNull($mapper->findBySourceUrl('https://example.org/d.json', systemLookup: true));

		$this->assertSame(
			'select(*) from(openregister_configurations) where(eq(source_url, :p0)) orderBy(created, DESC) setMaxResults(1) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame(['https://example.org/c.json', IQueryBuilder::PARAM_STR], $this->params[':p0'], 'the asked URL is bound');
		$this->assertSame('https://example.org/d.json', $this->params[':p1'][0]);
		$this->assertSame([true, false], $this->filters, 'a system lookup is not organisation-scoped');
	}//end testASourceUrlFindsItsNewestConfigurationOrNone()

	public function testTheSyncQueueIsEnabledConfigurationsLongestUnsyncedFirst(): void {
		$this->mapper()->findBySyncEnabled();
		$this->mapper()->findBySyncEnabled(10, 30);

		$this->assertSame(
			'select(*) from(openregister_configurations) where(eq(sync_enabled, :p0)) orderBy(last_sync_date, ASC) setMaxResults(50) setFirstResult(0) executeQuery()',
			$this->sql(0)
		);
		$this->assertStringContainsString('setMaxResults(10) setFirstResult(30)', $this->sql(1));
		$this->assertSame([true, IQueryBuilder::PARAM_BOOL], $this->params[':p0']);
		$this->assertSame([true, true], $this->filters);
	}//end testTheSyncQueueIsEnabledConfigurationsLongestUnsyncedFirst()

	public function testASyncResultIsWrittenOntoTheConfiguration(): void {
		$configuration = new Configuration();
		$configuration->setId(8);
		$configuration->setUpdated(new DateTime('2020-01-01'));
		$mapper = $this->mapper(['find', 'update']);
		$mapper->method('find')->with(8)->willReturn($configuration);
		$mapper->method('update')->willReturnArgument(0);
		$at = new DateTime('2026-12-06 10:00:00');

		$saved = $mapper->updateSyncStatus(8, new ConfigurationSyncResult(status: 'success', syncDate: $at));

		$this->assertSame('success', $saved->getSyncStatus());
		$this->assertSame($at, $saved->getLastSyncDate());
		$this->assertNotSame('2020-01-01', $saved->getUpdated()?->format('Y-m-d'));
	}//end testASyncResultIsWrittenOntoTheConfiguration()
}//end class
