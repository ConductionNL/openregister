<?php

/**
 * MagicMetadataColumnHealer: the healthy-table map without a cache, and a
 * cache that refuses the write.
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

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCP\ICache;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicTableSql
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 */
class MagicMetadataColumnHealerMapCacheTest extends TestCase {

	/**
	 * Start and end with an empty process map.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		MagicMetadataColumnHealer::reset();
	}//end setUp()

	/**
	 * Leave no process map behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		MagicMetadataColumnHealer::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A healer on the given cache.
	 *
	 * @param ICache|null               $cache  The distributed cache.
	 * @param MagicMapperInterface|null $mapper The mapper, or a default one.
	 *
	 * @return MagicMetadataColumnHealer
	 */
	private function healer(?ICache $cache, ?MagicMapperInterface $mapper = null): MagicMetadataColumnHealer {
		if ($mapper === null) {
			$mapper = $this->createMock(MagicMapperInterface::class);
			$mapper->method('getMetadataColumnDefinitions')->willReturn([['name' => '_uuid', 'type' => 'string']]);
		}

		return new MagicMetadataColumnHealer(
			new MagicTableSql(
				db: $this->createMock(IDBConnection::class),
				config: $this->createMock(IConfig::class),
				logger: $this->createMock(LoggerInterface::class)
			),
			$mapper,
			$cache
		);
	}//end healer()

	/**
	 * The healer's healthy-table map.
	 *
	 * @param MagicMetadataColumnHealer $healer The healer.
	 *
	 * @return \OCA\OpenRegister\Db\MagicMapper\MagicHealthyTableMap
	 */
	private function mapOf(MagicMetadataColumnHealer $healer): \OCA\OpenRegister\Db\MagicMapper\MagicHealthyTableMap {
		return (new \ReflectionProperty(MagicMetadataColumnHealer::class, 'map'))->getValue($healer);
	}//end mapOf()

	/**
	 * Without a cache the map is empty and nothing is stored.
	 *
	 * @return void
	 */
	public function testWithoutACacheTheMapIsEmptyAndNothingIsStored(): void {
		$healer = $this->healer(cache: null);

		$this->assertSame([], $this->mapOf($healer)->readHealthyMap());
		$this->mapOf($healer)->storeInMap('openregister_table_1_2', time() + 60);
		$this->assertFalse($this->mapOf($healer)->healthyInMap('openregister_table_1_2'));
	}//end testWithoutACacheTheMapIsEmptyAndNothingIsStored()

	/**
	 * A cache that refuses the write is tolerated; the process map still vouches for the table.
	 *
	 * @return void
	 */
	public function testACacheThatRefusesTheWriteIsTolerated(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(null);
		$cache->expects($this->once())->method('set')
			->with($this->stringStartsWith('meta_ok_map_'), $this->arrayHasKey('openregister_table_1_2'), $this->greaterThan(0))
			->willThrowException(new RuntimeException('cache down'));
		$healer = $this->healer(cache: $cache);

		$this->mapOf($healer)->storeInMap('openregister_table_1_2', time() + 60);

		$this->assertTrue($this->mapOf($healer)->healthyInMap('openregister_table_1_2'));
	}//end testACacheThatRefusesTheWriteIsTolerated()

	/**
	 * When the columns cannot be read now, the cached missing list stands.
	 *
	 * @return void
	 */
	public function testUnreadableColumnsKeepTheCachedMissingList(): void {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('getExistingTableColumns')->willThrowException(new RuntimeException('table locked'));

		$missing = (new ReflectionMethod(MagicMetadataColumnHealer::class, 'stillMissing'))
			->invoke($this->healer(cache: null, mapper: $mapper), 'openregister_table_1_2', ['_uuid', '_owner']);

		$this->assertSame(['_uuid', '_owner'], $missing);
	}//end testUnreadableColumnsKeepTheCachedMissingList()
}//end class
