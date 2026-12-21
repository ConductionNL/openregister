<?php

/**
 * MagicTableHandler: relation columns that need a retype are migrated first,
 * and an expired table-exists cache entry is dropped.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnVerification;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCacheState;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicColumnVerification
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicTableCacheState
 * @uses   \OCA\OpenRegister\Db\MagicMapper
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicTableSql
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 */
class MagicTableHandlerRetypeAndCacheTest extends TestCase {

	private const CACHE_KEY = 'retype-cache-test_1_2';

	/**
	 * Drop the cache entry this test writes.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		MagicMapper::unsetTableExistsCache(key: self::CACHE_KEY);
		parent::tearDown();
	}//end tearDown()

	/**
	 * The connection bundle, on mocks.
	 *
	 * @return MagicTableSql
	 */
	private function sql(): MagicTableSql {
		return new MagicTableSql(
			db: $this->createMock(IDBConnection::class),
			config: $this->createMock(IConfig::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end sql()

	/**
	 * The column verification the handler delegates to, on the given mapper.
	 *
	 * @param MagicMapperInterface $mapper The mapper.
	 *
	 * @return MagicColumnVerification
	 */
	private function verification(MagicMapperInterface $mapper): MagicColumnVerification {
		return new MagicColumnVerification(sql: $this->sql(), magicMapper: $mapper);
	}//end verification()

	/**
	 * Relation columns needing a retype are migrated to varchar and reported with the JSONB ones.
	 *
	 * @return void
	 */
	public function testRelationColumnsAreMigratedAndReported(): void {
		$columns = ['current' => ['owner' => ['type' => 'jsonb']], 'required' => ['owner' => ['type' => 'string']]];
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('findJsonbColumnsNeedingRetype')->willReturn(['tags']);
		$mapper->method('findRelationColumnsNeedingRetype')->willReturn(['owner']);
		$mapper->expects($this->once())->method('migrateRelationColumnsToVarchar')->with(
			'oc_openregister_table_1_2',
			$this->callback(static fn (MagicColumnDrift $drift): bool => $drift->current === $columns['current'] && $drift->required === $columns['required'])
		);

		$result = (new ReflectionMethod(MagicColumnVerification::class, 'retypeColumns'))
			->invoke($this->verification(mapper: $mapper), 'oc_openregister_table_1_2', $columns);

		$this->assertSame(['tags', 'owner'], $result);
	}//end testRelationColumnsAreMigratedAndReported()

	/**
	 * Without relation columns to retype nothing is migrated.
	 *
	 * @return void
	 */
	public function testNoRelationColumnsMeansNoMigration(): void {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('findJsonbColumnsNeedingRetype')->willReturn(['tags']);
		$mapper->method('findRelationColumnsNeedingRetype')->willReturn([]);
		$mapper->expects($this->never())->method('migrateRelationColumnsToVarchar');

		$result = (new ReflectionMethod(MagicColumnVerification::class, 'retypeColumns'))
			->invoke($this->verification(mapper: $mapper), 't', ['current' => [], 'required' => []]);

		$this->assertSame(['tags'], $result);
	}//end testNoRelationColumnsMeansNoMigration()

	/**
	 * An expired table-exists entry is not used and is removed; a fresh one is used.
	 *
	 * @return void
	 */
	public function testAnExpiredExistsEntryIsDropped(): void {
		$state = new MagicTableCacheState(sql: $this->sql(), magicMapper: $this->createMock(MagicMapperInterface::class));

		MagicMapper::setTableExistsCache(key: self::CACHE_KEY, value: time());
		$this->assertTrue($state->hasFreshExistsCache(cacheKey: self::CACHE_KEY));

		MagicMapper::setTableExistsCache(key: self::CACHE_KEY, value: time() - MagicMapper::TABLE_CACHE_TIMEOUT - 1);
		$this->assertFalse($state->hasFreshExistsCache(cacheKey: self::CACHE_KEY));
		$this->assertNull(MagicMapper::getTableExistsCache(key: self::CACHE_KEY));
	}//end testAnExpiredExistsEntryIsDropped()
}//end class
