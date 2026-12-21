<?php

declare(strict_types=1);

/**
 * CacheHandler Coverage Tests
 *
 * Tests targeting uncovered lines/branches in CacheHandler.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   OpenRegister Team
 * @license  EUPL-1.2
 * @link     https://github.com/OpenRegister/OpenRegister
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\CacheHandlerRuntime;
use OCA\OpenRegister\Service\Object\CacheHandlerStores;
use OCA\OpenRegister\Service\Object\CacheNameScopeSources;
use OCP\AppFramework\IAppContainer;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IMemcache;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * Coverage-focused unit tests for CacheHandler
 *
 * Targets uncovered lines in:
 * - cacheObject (eviction path)
 * - clearSearchCache (pattern filtering, distributed cache failure)
 * - clearSchemaRelatedCaches (distributed cache failure, null schemaId)
 * - invalidateForObjectChange (create, update, delete operations)
 * - clearObjectFromCache
 * - clearAllCaches (distributed cache failures)
 * - setObjectName (distributed failure)
 * - getSingleObjectName (distributed cache hit/miss, org found)
 * - getDistributedNameCacheCount (cache exception)
 * - clearNameCache (distributed failure)
 * - persistNameCacheToDistributed (failure)
 * - queryTableForNames
 */
class CacheHandlerCoverageTest extends TestCase {
	/** @var MagicMapper&MockObject */
	private MagicMapper $objectMapper;

	/** @var OrganisationMapper&MockObject */
	private OrganisationMapper $organisationMapper;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var ICacheFactory&MockObject */
	private ICacheFactory $cacheFactory;

	/** @var IMemcache&MockObject */
	private IMemcache $queryCache;

	/** @var IMemcache&MockObject */
	private IMemcache $nameDistributedCache;

	/** @var IAppContainer&MockObject */
	private IAppContainer $container;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	/** @var array Service map for container mock — tests can add services here. */
	private array $containerServices = [];

	/** @var RegisterMapper&MockObject */
	private RegisterMapper $registerMapper;

	/** @var SchemaMapper&MockObject */
	private SchemaMapper $schemaMapper;

	/** @var IDBConnection&MockObject */
	private IDBConnection $db;

	/** @var IAppConfig&MockObject */
	private IAppConfig $appConfig;

	protected function setUp(): void {
		parent::setUp();

		$this->objectMapper = $this->createMock(MagicMapper::class);
		// This suite pins cache mechanics, not the read rule: the object read
		// path admits every object (CacheHandlerNameReadRightsTest pins the rule).
		$this->objectMapper->method('filterReadableUuids')
			->willReturnCallback(fn (int $registerId, int $schemaId, array $uuids): array => array_values($uuids));
		$this->organisationMapper = $this->createMock(OrganisationMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->queryCache = $this->createMock(IMemcache::class);
		$this->nameDistributedCache = $this->createMock(IMemcache::class);
		$this->container = $this->createMock(IAppContainer::class);
		$this->userSession = $this->createMock(IUserSession::class);

		// Set up container callback that uses containerServices map.
		// Tests can add services to $this->containerServices before calling createHandler.
		$this->containerServices = [];
		$this->containerServices[\OCA\OpenRegister\Db\MagicMapperInterface::class] = $this->objectMapper;

		$servicesRef = &$this->containerServices;
		$this->container->method('get')
			->willReturnCallback(function (string $class) use (&$servicesRef) {
				return $servicesRef[$class] ?? null;
			});
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->db = $this->createMock(IDBConnection::class);

		// These coverage tests predate SEC-CTRL-2 step 2 and assert the resolver
		// with no tenant boundary in force — a real supported configuration.
		// The tenant-scoped behaviour is covered by CacheHandlerTenantScopeTest.
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')
			->willReturnCallback(function (string $app, string $key, string $default = '') {
				if ($app === 'openregister' && $key === 'multitenancy') {
					return '{"enabled":false}';
				}

				return $default;
			});
	}

	/**
	 * Create a CacheHandler with distributed caches enabled.
	 */
	private function createHandler(
		bool $withDistributedCache = true,
		bool $withContainer = true,
	): CacheHandler {
		if ($withDistributedCache === true) {
			$this->cacheFactory->method('createDistributed')
				->willReturnCallback(function ($prefix) {
					if ($prefix === 'openregister_query_results') {
						return $this->queryCache;
					}
					return $this->nameDistributedCache;
				});
		}

		$effectiveContainer = null;
		if ($withContainer === true) {
			$effectiveContainer = $this->container;
		}

		return new CacheHandler(
			stores: new CacheHandlerStores(
				organisationMapper: $this->organisationMapper,
				registerMapper: $this->registerMapper,
				schemaMapper: $this->schemaMapper,
				db: $this->db
			),
			runtime: new CacheHandlerRuntime(
				logger: $this->logger,
				cacheFactory: $withDistributedCache ? $this->cacheFactory : null,
				container: $effectiveContainer
			),
			nameScope: new CacheNameScopeSources(
				userSession: $this->userSession,
				groupManager: null,
				appConfig: $this->appConfig
			)
		);
	}

	/**
	 * A real ObjectEntity with basic properties.
	 *
	 * `register`, `schema` and `organisation` are string fields, so they are set as strings.
	 */
	private function createObjectEntity(int $id = 1, string $uuid = 'abc-123-def'): ObjectEntity {
		$obj = new ObjectEntity();
		$obj->setId($id);
		$obj->setUuid($uuid);
		$obj->setRegister('1');
		$obj->setSchema('2');
		$obj->setOrganisation('1');
		$obj->setName('Test Object');
		$obj->setObject(['name' => 'Test']);
		$obj->setSlug('test-object');
		$obj->setUri('http://example.com/test');

		return $obj;
	}

	/**
	 * Helper to invoke private methods via reflection.
	 */
	private function invokeMethod(CacheHandler $handler, string $methodName, array $args = []) {
		$ref = new ReflectionMethod(CacheHandler::class, $methodName);
		$ref->setAccessible(true);
		return $ref->invoke($handler, ...$args);
	}

	/**
	 * Helper to set private property via reflection.
	 */
	private function setProperty(CacheHandler $handler, string $propertyName, $value): void {
		$ref = new ReflectionClass(CacheHandler::class);
		$prop = $ref->getProperty($propertyName);
		$prop->setAccessible(true);
		$prop->setValue($handler, $value);
	}

	// =========================================================================
	// Constructor - distributed cache init failure
	// =========================================================================

	public function testConstructorHandlesCacheFactoryException(): void {
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')
			->willThrowException(new \Exception('Redis unavailable'));

		$handler = new CacheHandler(
			stores: new CacheHandlerStores(
				organisationMapper: $this->organisationMapper
			),
			runtime: new CacheHandlerRuntime(
				logger: $this->logger,
				cacheFactory: $cacheFactory
			),
			nameScope: new CacheNameScopeSources(
				userSession: $this->userSession
			)
		);

		// Should still construct without error
		$this->assertInstanceOf(CacheHandler::class, $handler);
		// Without the distributed cache the handler keeps names in memory.
		$handler->setObjectName('uuid-1', 'Name 1');
		$this->assertSame(1, $handler->getStats()['name_cache_size']);
		$this->assertSame(0, $handler->getDistributedNameCacheCount());
	}

	// =========================================================================
	// getObject
	// =========================================================================

	public function testGetObjectCacheHit(): void {
		$handler = $this->createHandler(false, false);
		$entity = $this->createObjectEntity(1, 'uuid-1');

		// Pre-populate cache via reflection. BUG-OBJ-6: the object cache is now keyed
		// per active organisation ("<org>|<rawKey>"); with no session user the scope
		// sentinel is "__no_org__".
		$this->setProperty($handler, 'objectCache', ['__no_org__|uuid-1' => $entity]);

		$result = $handler->getObject('uuid-1');
		$this->assertSame($entity, $result);
	}

	public function testGetObjectCacheMissLoadsFromDb(): void {
		$handler = $this->createHandler(false, true);
		$entity = $this->createObjectEntity(1, 'uuid-1');

		$this->objectMapper->method('find')
			->willReturn($entity);

		$result = $handler->getObject('uuid-1');
		$this->assertSame($entity, $result);
	}

	public function testGetObjectCacheMissDbException(): void {
		$handler = $this->createHandler(false, false);

		$this->objectMapper->method('find')
			->willThrowException(new \Exception('not found'));

		$result = $handler->getObject('nonexistent');
		$this->assertNull($result);
	}

	// =========================================================================
	// getStats
	// =========================================================================

	public function testGetStatsEmptyCache(): void {
		$handler = $this->createHandler(false, false);
		$stats = $handler->getStats();

		$this->assertSame(0, $stats['hits']);
		$this->assertSame(0, $stats['misses']);
		$this->assertSame(0.0, $stats['hit_rate']);
		$this->assertSame(0.0, $stats['query_hit_rate']);
		$this->assertSame(0.0, $stats['name_hit_rate']);
	}

	public function testGetStatsWithHitsAndMisses(): void {
		$handler = $this->createHandler(false, false);

		// Trigger some hits and misses
		$entity = $this->createObjectEntity(1, 'uuid-1');
		// BUG-OBJ-6: object cache keyed per active organisation ("__no_org__" sentinel).
		$this->setProperty($handler, 'objectCache', ['__no_org__|uuid-1' => $entity]);

		$handler->getObject('uuid-1'); // hit
		$this->objectMapper->method('find')
			->willThrowException(new \Exception('not found'));
		$handler->getObject('uuid-miss'); // miss

		$stats = $handler->getStats();
		$this->assertSame(1, $stats['hits']);
		$this->assertSame(1, $stats['misses']);
		$this->assertSame(50.0, $stats['hit_rate']);
	}

	// =========================================================================
	// preloadObjects
	// =========================================================================

	public function testPreloadObjectsEmpty(): void {
		$handler = $this->createHandler(false, false);
		$result = $handler->preloadObjects([]);
		$this->assertSame([], $result);
	}

	public function testPreloadObjectsAllCached(): void {
		$handler = $this->createHandler(false, false);
		$entity = $this->createObjectEntity(1, 'uuid-1');
		// BUG-OBJ-6: object cache keyed per active organisation ("__no_org__" sentinel).
		$this->setProperty($handler, 'objectCache', ['__no_org__|uuid-1' => $entity]);

		$result = $handler->preloadObjects(['uuid-1']);
		$this->assertCount(1, $result);
	}

	public function testPreloadObjectsFromDb(): void {
		$handler = $this->createHandler(false, true);
		$entity = $this->createObjectEntity(1, 'uuid-1');

		$this->objectMapper->method('findMultiple')
			->willReturn([$entity]);

		$result = $handler->preloadObjects(['uuid-1']);
		$this->assertCount(1, $result);
	}

	public function testPreloadObjectsDbException(): void {
		$handler = $this->createHandler(false, false);

		$this->objectMapper->method('findMultiple')
			->willThrowException(new \Exception('db error'));

		$result = $handler->preloadObjects(['uuid-1', 'uuid-2']);
		$this->assertSame([], $result);
	}

	// =========================================================================
	// cacheObject - eviction
	// =========================================================================

	public function testCacheObjectEviction(): void {
		$handler = $this->createHandler(false, false);

		// Fill cache to max
		$cache = [];
		for ($i = 0; $i < 1000; $i++) {
			$entity = $this->createObjectEntity($i, "uuid-$i");
			$cache["uuid-$i"] = $entity;
		}
		$this->setProperty($handler, 'objectCache', $cache);

		// Add one more to trigger eviction
		$newEntity = $this->createObjectEntity(9999, 'uuid-new');
		$this->invokeMethod($handler, 'cacheObject', [$newEntity]);

		// Cache should be smaller now (evicted 20%)
		$ref = new ReflectionClass(CacheHandler::class);
		$cacheProp = $ref->getProperty('objectCache');
		$cacheProp->setAccessible(true);
		$currentCache = $cacheProp->getValue($handler);

		$this->assertLessThan(1002, count($currentCache));
		// BUG-OBJ-6: new entries are stored under the tenant-scoped key.
		$this->assertArrayHasKey('__no_org__|uuid-new', $currentCache);
	}

	// =========================================================================
	// clearSearchCache
	// =========================================================================

	public function testClearSearchCacheWithPattern(): void {
		$handler = $this->createHandler();
		$this->setProperty($handler, 'inMemoryQueryCache', [
			'schema_1_query' => ['data'],
			'schema_2_query' => ['data'],
			'other_query' => ['data'],
		]);

		$this->queryCache->expects($this->once())->method('clear');

		$handler->clearSearchCache('schema_1');

		$ref = new ReflectionClass(CacheHandler::class);
		$prop = $ref->getProperty('inMemoryQueryCache');
		$prop->setAccessible(true);
		$remaining = $prop->getValue($handler);

		$this->assertArrayNotHasKey('schema_1_query', $remaining);
		$this->assertArrayHasKey('other_query', $remaining);
	}

	public function testClearSearchCacheNoPattern(): void {
		$handler = $this->createHandler();
		$this->setProperty($handler, 'inMemoryQueryCache', ['key' => 'value']);

		$handler->clearSearchCache();

		$ref = new ReflectionClass(CacheHandler::class);
		$prop = $ref->getProperty('inMemoryQueryCache');
		$prop->setAccessible(true);
		$this->assertEmpty($prop->getValue($handler));
	}

	public function testClearSearchCacheDistributedFailure(): void {
		$handler = $this->createHandler();

		$this->queryCache->expects($this->once())->method('clear')
			->willThrowException(new \Exception('Redis down'));

		// Should not throw
		$this->logger->expects($this->once())
			->method('warning')
			->with('[CacheHandler] Failed to clear search cache', $this->anything());

		$handler->clearSearchCache();
	}

	// =========================================================================
	// clearAllCaches
	// =========================================================================

	public function testClearAllCachesSuccess(): void {
		$handler = $this->createHandler();

		$entity = $this->createObjectEntity(1, 'uuid-1');
		$this->setProperty($handler, 'objectCache', ['uuid-1' => $entity]);
		$this->setProperty($handler, 'nameCache', ['uuid-1' => 'Test']);

		$this->queryCache->expects($this->once())->method('clear');
		$this->nameDistributedCache->expects($this->once())->method('clear');

		$handler->clearAllCaches();

		$ref = new ReflectionClass(CacheHandler::class);
		$objCacheProp = $ref->getProperty('objectCache');
		$objCacheProp->setAccessible(true);
		$this->assertEmpty($objCacheProp->getValue($handler));
	}

	public function testClearAllCachesDistributedFailures(): void {
		$handler = $this->createHandler();

		$this->queryCache->expects($this->once())->method('clear')
			->willThrowException(new \Exception('Redis failure'));
		$this->nameDistributedCache->expects($this->once())->method('clear')
			->willThrowException(new \Exception('Redis failure'));

		// Should not throw
		$this->logger->expects($this->exactly(2))->method('warning');

		$handler->clearAllCaches();
	}

	// =========================================================================
	// clearCache (legacy)
	// =========================================================================

	public function testClearCacheDelegatesToClearAllCaches(): void {
		$handler = $this->createHandler(false, false);
		$handler->setObjectName('uuid-1', 'Name 1');
		$this->assertSame(1, $handler->getStats()['name_cache_size']);

		$handler->clearCache();

		$this->assertSame(0, $handler->getStats()['name_cache_size']);
	}

	// =========================================================================
	// setObjectName
	// =========================================================================

	public function testSetObjectNameSuccess(): void {
		$handler = $this->createHandler();

		$this->nameDistributedCache->expects($this->once())
			->method('set')
			->with('name_uuid-1', ['n' => 'Test Object', 'o' => null, 's' => null], $this->anything());

		$handler->setObjectName('uuid-1', 'Test Object');

		$ref = new ReflectionClass(CacheHandler::class);
		$prop = $ref->getProperty('nameCache');
		$prop->setAccessible(true);
		$nameCache = $prop->getValue($handler);
		$this->assertSame('Test Object', $nameCache['uuid-1']);
	}

	public function testSetObjectNameDistributedFailure(): void {
		$handler = $this->createHandler();

		$this->nameDistributedCache->method('set')
			->willThrowException(new \Exception('Redis failure'));

		// Should not throw
		$handler->setObjectName('uuid-1', 'Test Object');

		$ref = new ReflectionClass(CacheHandler::class);
		$prop = $ref->getProperty('nameCache');
		$prop->setAccessible(true);
		$nameCache = $prop->getValue($handler);
		$this->assertSame('Test Object', $nameCache['uuid-1']);
	}

	public function testSetObjectNameCachesForMaxTtl(): void {
		$handler = $this->createHandler();

		// Names are always cached for MAX_CACHE_TTL (86400)
		$this->nameDistributedCache->expects($this->once())
			->method('set')
			->with('name_uuid-1', ['n' => 'Test', 'o' => null, 's' => null], 86400);

		$handler->setObjectName('uuid-1', 'Test');
	}

	// =========================================================================
	// getSingleObjectName
	// =========================================================================

	public function testGetSingleObjectNameInMemoryHit(): void {
		$handler = $this->createHandler();
		$this->setProperty($handler, 'nameCache', ['uuid-1' => 'Cached Name']);
		$this->setProperty($handler, 'nameSources', ['uuid-1' => '1:1']);

		$result = $handler->getSingleObjectName('uuid-1');
		$this->assertSame('Cached Name', $result);
	}

	public function testGetSingleObjectNameDistributedHit(): void {
		$handler = $this->createHandler();

		// SEC-CTRL-2 step 2: tenancy-bearing envelope, not a bare string.
		$this->nameDistributedCache->method('get')
			->with('name_uuid-1')
			->willReturn(['n' => 'Distributed Name', 'o' => null, 's' => '1:1']);

		$result = $handler->getSingleObjectName('uuid-1');
		$this->assertSame('Distributed Name', $result);
	}

	public function testGetSingleObjectNameDistributedFailure(): void {
		$handler = $this->createHandler();

		$this->nameDistributedCache->method('get')
			->willThrowException(new \Exception('Redis failure'));

		$this->objectMapper->method('findAcrossAllSources')
			->willReturn(['object' => null]);
		$this->organisationMapper->method('findByUuid')
			->willThrowException(new \Exception('not found'));

		$result = $handler->getSingleObjectName('uuid-1');
		$this->assertNull($result);
	}

	// =========================================================================
	// getDistributedNameCacheCount
	// =========================================================================

	public function testGetDistributedNameCacheCountNoCache(): void {
		$handler = $this->createHandler(false, false);
		$result = $handler->getDistributedNameCacheCount();
		$this->assertSame(0, $result);
	}

	public function testGetDistributedNameCacheCountWithValue(): void {
		$handler = $this->createHandler();
		$this->nameDistributedCache->method('get')
			->with('_metadata_count')
			->willReturn(42);

		$result = $handler->getDistributedNameCacheCount();
		$this->assertSame(42, $result);
	}

	public function testGetDistributedNameCacheCountNullValue(): void {
		$handler = $this->createHandler();
		$this->nameDistributedCache->method('get')
			->with('_metadata_count')
			->willReturn(null);

		$result = $handler->getDistributedNameCacheCount();
		$this->assertSame(0, $result);
	}

	public function testGetDistributedNameCacheCountException(): void {
		$handler = $this->createHandler();
		$this->nameDistributedCache->method('get')
			->willThrowException(new \Exception('failure'));

		$result = $handler->getDistributedNameCacheCount();
		$this->assertSame(0, $result);
	}

	// =========================================================================
	// clearNameCache
	// =========================================================================

	public function testClearNameCacheSuccess(): void {
		$handler = $this->createHandler();
		$this->setProperty($handler, 'nameCache', ['uuid-1' => 'Test']);

		$this->nameDistributedCache->expects($this->once())->method('clear');

		$handler->clearNameCache();

		$ref = new ReflectionClass(CacheHandler::class);
		$prop = $ref->getProperty('nameCache');
		$prop->setAccessible(true);
		$this->assertEmpty($prop->getValue($handler));
	}

	public function testClearNameCacheDistributedFailure(): void {
		$handler = $this->createHandler();

		$this->nameDistributedCache->expects($this->once())->method('clear')
			->willThrowException(new \Exception('Redis failure'));

		$handler->setObjectName('uuid-1', 'Name 1');
		$this->logger->expects($this->once())
			->method('warning')
			->with('[CacheHandler] Failed to clear distributed name cache', $this->anything());

		$handler->clearNameCache();

		// The local names are dropped even though the distributed clear failed.
		$this->assertSame(0, $handler->getStats()['name_cache_size']);
	}

	// =========================================================================
	// invalidateForObjectChange
	// =========================================================================

	public function testInvalidateForObjectChangeCreate(): void {
		$handler = $this->createHandler();
		$entity = $this->createObjectEntity(1, 'uuid-1');

		// No index service available
		$this->container->method('get')
			->willThrowException(new \Exception('not available'));

		$handler->invalidateForObjectChange($entity, 'create');

		// A created object's name is cached right away, under both its UUID and its numeric id.
		$this->assertSame(2, $handler->getStats()['name_cache_size']);
	}

	public function testInvalidateForObjectChangeDelete(): void {
		$handler = $this->createHandler();
		$entity = $this->createObjectEntity(1, 'uuid-1');

		$this->container->method('get')
			->willThrowException(new \Exception('not available'));

		$handler->invalidateForObjectChange($entity, 'delete');

		// Name should be cleared from in-memory cache
		$ref = new ReflectionClass(CacheHandler::class);
		$prop = $ref->getProperty('nameCache');
		$prop->setAccessible(true);
		$cache = $prop->getValue($handler);
		$this->assertArrayNotHasKey('uuid-1', $cache);
	}

	public function testInvalidateForObjectChangeDeleteDistributedFailure(): void {
		$handler = $this->createHandler();
		$entity = $this->createObjectEntity(1, 'uuid-1');

		$this->container->method('get')
			->willThrowException(new \Exception('not available'));

		$this->nameDistributedCache->method('remove')
			->willThrowException(new \Exception('Redis failure'));

		// Should not throw
		$handler->setObjectName('uuid-1', 'Name 1');

		$handler->invalidateForObjectChange($entity, 'delete');

		// The deleted object's name is gone locally even though the distributed remove failed.
		$this->assertSame(0, $handler->getStats()['name_cache_size']);
	}

	public function testInvalidateForObjectChangeNullObject(): void {
		$handler = $this->createHandler();

		$handler->setObjectName('uuid-1', 'Name 1');

		$handler->invalidateForObjectChange(null, 'unknown', 1, 2);

		// Without an object no name is added or dropped.
		$this->assertSame(1, $handler->getStats()['name_cache_size']);
	}

	public function testInvalidateForObjectChangeWithExplicitIds(): void {
		$handler = $this->createHandler();
		$entity = $this->createObjectEntity(1, 'uuid-1');

		$this->container->method('get')
			->willThrowException(new \Exception('not available'));

		$handler->invalidateForObjectChange($entity, 'update', 10, 20);

		// Cached under both its UUID and its numeric id.
		$this->assertSame(2, $handler->getStats()['name_cache_size']);
	}

	// =========================================================================
	// persistNameCacheToDistributed
	// =========================================================================

	public function testPersistNameCacheToDistributedNoCache(): void {
		$handler = $this->createHandler(false, false);
		$result = $this->invokeMethod($handler, 'persistNameCacheToDistributed', []);
		$this->assertSame(0, $result);
	}

	public function testPersistNameCacheToDistributedSuccess(): void {
		$handler = $this->createHandler();
		$this->setProperty($handler, 'nameCache', [
			'uuid-1' => 'Name 1',
			'uuid-2' => 'Name 2',
		]);

		$result = $this->invokeMethod($handler, 'persistNameCacheToDistributed', []);
		$this->assertSame(2, $result);
	}

	public function testPersistNameCacheToDistributedFailure(): void {
		$handler = $this->createHandler();
		$this->setProperty($handler, 'nameCache', [
			'uuid-1' => 'Name 1',
		]);

		$this->nameDistributedCache->method('set')
			->willThrowException(new \Exception('Redis failure'));

		$result = $this->invokeMethod($handler, 'persistNameCacheToDistributed', []);
		$this->assertSame(0, $result);
	}

	// =========================================================================
	// getMultipleObjectNames - empty input
	// =========================================================================

	public function testGetMultipleObjectNamesEmpty(): void {
		$handler = $this->createHandler(false, false);
		$result = $handler->getMultipleObjectNames([]);
		$this->assertSame([], $result);
	}

	// =========================================================================
	// getAllObjectNames
	// =========================================================================

	public function testGetAllObjectNamesTriggersWarmup(): void {
		$handler = $this->createHandler(false, false);

		$this->organisationMapper->method('findAllWithUserCount')->willReturn([]);
		$this->objectMapper->method('findAllListed')->willReturn([]);

		$result = $handler->getAllObjectNames();
		$this->assertIsArray($result);
		$this->assertSame([], $result);
		$this->assertSame(1, $handler->getStats()['name_warmups']);
	}

	public function testGetAllObjectNamesForceWarmup(): void {
		$handler = $this->createHandler(false, false);
		$this->setProperty($handler, 'nameCache', ['uuid-1' => 'Name 1']);

		$this->organisationMapper->method('findAllWithUserCount')->willReturn([]);
		$this->objectMapper->method('findAllListed')->willReturn([]);

		$result = $handler->getAllObjectNamesAfterWarmup();
		$this->assertIsArray($result);
		// The forced warmup rebuilds the cache from the sources, which hold nothing.
		$this->assertSame([], $result);
		$this->assertSame(1, $handler->getStats()['name_warmups']);
	}

	// =========================================================================
	// Tenant scope of the object cache, eviction, and an unnamed organisation
	// =========================================================================

	public function testAnOrganisationLookupThatFailsScopesTheObjectCacheToNoOrganisation(): void {
		$handler = $this->createHandler(false, false);
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->organisationMapper->method('getActiveOrganisationWithFallback')->willThrowException(new \RuntimeException('db down'));
		$entity = $this->createObjectEntity(1, 'uuid-1');
		$this->setProperty($handler, 'objectCache', ['__no_org__|uuid-1' => $entity]);

		$this->assertSame($entity, $handler->getObject('uuid-1'));
	}

	public function testATinyCacheEvictsAtLeastItsOldestEntry(): void {
		$handler = $this->createHandler(false, true);
		$this->setProperty($handler, 'maxCacheSize', 2);
		$first = $this->createObjectEntity(1, 'uuid-1');
		$second = $this->createObjectEntity(2, 'uuid-2');
		$third = $this->createObjectEntity(3, 'uuid-3');
		$this->objectMapper->method('find')->willReturnOnConsecutiveCalls($first, $second, $third);

		$handler->getObject('uuid-1');
		$handler->getObject('uuid-2');
		$handler->getObject('uuid-3');

		$ref = new ReflectionClass(CacheHandler::class);
		$cache = $ref->getProperty('objectCache')->getValue($handler);
		$this->assertArrayNotHasKey('__no_org__|uuid-1', $cache);
		$this->assertArrayHasKey('__no_org__|uuid-3', $cache);
	}

	public function testAnOrganisationWithoutNameOrUuidAnswersNoName(): void {
		$handler = $this->createHandler(false, false);
		$organisation = new \OCA\OpenRegister\Db\Organisation();
		$this->organisationMapper->expects($this->once())->method('findByUuid')->with('org-x')->willReturn($organisation);

		$this->assertNull($handler->getSingleObjectName('org-x'));
		$this->assertSame(0, $handler->getStats()['name_cache_size']);
	}
}
