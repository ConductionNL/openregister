<?php

/**
 * The catalogue cache keeps information_schema answers across requests and
 * drops them all on a structure change.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache;
use OCA\OpenRegister\Db\MagicMapper\MagicNumberColumnSizes;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IMemcache;
use PHPUnit\Framework\TestCase;

/**
 * Hit, miss, generation bump, end-of-request bump, version change and the disabled cache.
 */
class MagicCatalogueCacheTest extends TestCase {

	private IMemcache $local;

	private IMemcache $shared;

	protected function setUp(): void {
		parent::setUp();
		MagicCatalogueCache::reset();
		$this->local = self::memoryCache();
		$this->shared = self::memoryCache();
	}//end setUp()

	protected function tearDown(): void {
		MagicCatalogueCache::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * An in-memory memcache, enough for the cache's get/set/add calls.
	 *
	 * @return IMemcache The cache.
	 */
	public static function memoryCache(): IMemcache {
		return new class implements IMemcache {
			/** @var array<string, mixed> */
			public array $data = [];

			public function get($key) {
				return $this->data[$key] ?? null;
			}

			public function set($key, $value, $ttl = 0) {
				$this->data[$key] = $value;
				return true;
			}

			public function hasKey($key) {
				return isset($this->data[$key]);
			}

			public function remove($key) {
				unset($this->data[$key]);
				return true;
			}

			public function clear($prefix = '') {
				$this->data = [];
				return true;
			}

			public static function isAvailable(): bool {
				return true;
			}

			public function add($key, $value, $ttl = 0) {
				if (isset($this->data[$key]) === true) {
					return false;
				}

				$this->data[$key] = $value;
				return true;
			}

			public function inc($key, $step = 1) {
				return false;
			}

			public function dec($key, $step = 1) {
				return false;
			}

			public function cas($key, $old, $new) {
				return false;
			}

			public function cad($key, $old) {
				return false;
			}

			public function ncad(string $key, mixed $old): bool {
				return false;
			}
		};
	}//end memoryCache()

	private function cache(string $version = '1.0.0'): MagicCatalogueCache {
		return new MagicCatalogueCache(local: $this->local, shared: $this->shared, version: $version);
	}//end cache()

	public function testAStoredAnswerIsReadBackByALaterRequest(): void {
		$this->cache()->set(kind: 'exists', table: 'openregister_table_1_2', value: true);

		// A later request: the process statics are gone, the caches are not.
		MagicCatalogueCache::reset();

		$this->assertTrue($this->cache()->get(kind: 'exists', table: 'openregister_table_1_2'));
	}//end testAStoredAnswerIsReadBackByALaterRequest()

	public function testAnUnknownEntryIsAMiss(): void {
		$this->assertNull($this->cache()->get(kind: 'columns', table: 'oc_openregister_table_1_2'));
	}//end testAnUnknownEntryIsAMiss()

	public function testNullIsNeverStored(): void {
		$this->cache()->set(kind: 'exists', table: 't', value: null);

		$this->assertSame([], array_filter($this->local->data ?? [], static fn ($v) => $v === null));
		$this->assertNull($this->cache()->get(kind: 'exists', table: 't'));
	}//end testNullIsNeverStored()

	public function testABumpHidesEveryEntryFromEveryRequest(): void {
		$cache = $this->cache();
		$cache->set(kind: 'exists', table: 't', value: true);
		$cache->set(kind: 'columns', table: 'oc_t', value: ['names' => ['a' => true], 'types' => ['a' => 'text']]);

		$cache->bump();

		$this->assertNull($cache->get(kind: 'exists', table: 't'));
		MagicCatalogueCache::reset();
		$this->assertNull($this->cache()->get(kind: 'columns', table: 'oc_t'), 'Another request reads the new generation from the shared cache.');
	}//end testABumpHidesEveryEntryFromEveryRequest()

	public function testTheEndOfRequestBumpHidesWhatWasCachedAfterTheFirstBump(): void {
		$cache = $this->cache();
		$cache->bump();

		// A concurrent request caches the structure it read before the DDL committed.
		$this->cache()->set(kind: 'columns', table: 'oc_t', value: ['names' => [], 'types' => []]);

		$cache->flushPendingBump();
		MagicCatalogueCache::reset();

		$this->assertNull($this->cache()->get(kind: 'columns', table: 'oc_t'));
	}//end testTheEndOfRequestBumpHidesWhatWasCachedAfterTheFirstBump()

	public function testTheEndOfRequestBumpRunsOnlyAfterABump(): void {
		$cache = $this->cache();
		$cache->set(kind: 'exists', table: 't', value: true);

		$cache->flushPendingBump();

		$this->assertTrue($cache->get(kind: 'exists', table: 't'));
	}//end testTheEndOfRequestBumpRunsOnlyAfterABump()

	public function testAnotherAppVersionStartsFromAnEmptyCache(): void {
		$this->cache(version: '1.0.0')->set(kind: 'exists', table: 't', value: true);

		$this->assertNull($this->cache(version: '1.0.1')->get(kind: 'exists', table: 't'));
	}//end testAnotherAppVersionStartsFromAnEmptyCache()

	public function testWithoutCachesEveryLookupMissesAndNothingIsStored(): void {
		$cache = new MagicCatalogueCache(local: null, shared: null);
		$cache->set(kind: 'exists', table: 't', value: true);
		$cache->bump();

		$this->assertFalse($cache->isEnabled());
		$this->assertNull($cache->get(kind: 'exists', table: 't'));
	}//end testWithoutCachesEveryLookupMissesAndNothingIsStored()

	public function testTheFactoryGivesADisabledCacheWithoutALocalCache(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(false);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createLocal')->willReturn($this->local);
		$factory->method('createDistributed')->willReturn($this->shared);

		$cache = MagicCatalogueCache::fromFactory(factory: $factory, version: '1');
		$cache->set(kind: 'exists', table: 't', value: true);

		$this->assertFalse($cache->isEnabled());
		$this->assertNull($cache->get(kind: 'exists', table: 't'));
	}//end testTheFactoryGivesADisabledCacheWithoutALocalCache()

	public function testTheFactoryUsesTheLocalAndTheDistributedCache(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(true);
		$factory->method('isAvailable')->willReturn(true);
		$factory->expects($this->once())->method('createLocal')->with('openregister_catalogue')->willReturn($this->local);
		$factory->expects($this->once())->method('createDistributed')->with('openregister_catalogue')->willReturn($this->shared);

		$cache = MagicCatalogueCache::fromFactory(factory: $factory, version: '1');
		$cache->set(kind: 'exists', table: 't', value: true);

		$this->assertTrue($cache->isEnabled());
		$this->assertTrue($cache->get(kind: 'exists', table: 't'));
	}//end testTheFactoryUsesTheLocalAndTheDistributedCache()

	public function testNumberSizesComeFromTheCacheWithoutAQuery(): void {
		$cache = $this->cache();
		$cache->set(kind: 'sizes', table: 'oc_openregister_table_9_9', value: ['amount' => ['precision' => 12, 'scale' => 2]]);

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('prepare');

		$sizes = new MagicNumberColumnSizes(db: $db, tablePrefix: 'oc_', catalogue: $cache);

		$this->assertSame(['amount' => ['precision' => 12, 'scale' => 2]], $sizes->sizes(tableName: 'openregister_table_9_9'));
		$sizes->forget(fullTableName: 'oc_openregister_table_9_9');
	}//end testNumberSizesComeFromTheCacheWithoutAQuery()
}//end class
