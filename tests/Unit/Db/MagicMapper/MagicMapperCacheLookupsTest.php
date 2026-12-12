<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The two caches MagicMapper resolves from its container: the table build lock
 * takes a distributed memory cache only when one is configured and is a real
 * IMemcache, and falls back to the database lock (null) otherwise or when the
 * container fails; the search's catalogue-probe cache is the factory's local
 * cache, or null when the container has no factory or fails.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IMemcache;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper
 */
class MagicMapperCacheLookupsTest extends TestCase {

	/**
	 * A mapper whose container answers ICacheFactory with $factory (or throws it when it is a Throwable).
	 *
	 * @param mixed $factory What the container hands out for ICacheFactory.
	 *
	 * @return MagicMapper
	 */
	private function mapper(mixed $factory): MagicMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($factory) {
				if ($id !== ICacheFactory::class) {
					return $this->createMock($id);
				}

				if ($factory instanceof \Throwable) {
					throw $factory;
				}

				return $factory;
			}
		);

		return new MagicMapper(
			$this->createMock(IDBConnection::class),
			new MagicMapperLookups($this->createMock(SchemaMapper::class), $this->createMock(RegisterMapper::class), $container),
			new MagicMapperIdentity(
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class),
				$this->createMock(IUserManager::class)
			),
			new MagicMapperRuntime(
				$this->createMock(IConfig::class),
				$this->createMock(IAppConfig::class),
				$this->createMock(IEventDispatcher::class),
				$this->createMock(LoggerInterface::class)
			)
		);
	}//end mapper()

	private function call(MagicMapper $mapper, string $method): mixed {
		return (new \ReflectionMethod($mapper, $method))->invoke($mapper);
	}//end call()

	public function testTheBuildLockUsesTheConfiguredDistributedMemcache(): void {
		$lock    = $this->createMock(IMemcache::class);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturnCallback(
			fn (string $prefix = ''): ICache => $prefix === 'openregister_build_lock' ? $lock : $this->createMock(ICache::class)
		);

		self::assertSame($lock, $this->call($this->mapper($factory), 'buildLocks'));
	}//end testTheBuildLockUsesTheConfiguredDistributedMemcache()

	public function testWithoutAnAvailableMemoryCacheTheBuildLockFallsBackToTheDatabase(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(false);
		$asked = [];
		$factory->method('createDistributed')->willReturnCallback(
			function (string $prefix = '') use (&$asked): IMemcache {
				$asked[] = $prefix;
				return $this->createMock(IMemcache::class);
			}
		);

		self::assertNull($this->call($this->mapper($factory), 'buildLocks'));
		self::assertNotContains('openregister_build_lock', $asked, 'no lock cache is made when none is available');
	}//end testWithoutAnAvailableMemoryCacheTheBuildLockFallsBackToTheDatabase()

	public function testADistributedCacheThatIsNoMemcacheCannotHoldTheBuildLock(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($this->createMock(ICache::class));

		self::assertNull($this->call($this->mapper($factory), 'buildLocks'));
	}//end testADistributedCacheThatIsNoMemcacheCannotHoldTheBuildLock()

	public function testAContainerWithoutACacheFactoryLeavesBothCachesOut(): void {
		$mapper = $this->mapper(new \stdClass());

		self::assertNull($this->call($mapper, 'buildLocks'));
		self::assertNull($this->call($mapper, 'createProbeCache'));
	}//end testAContainerWithoutACacheFactoryLeavesBothCachesOut()

	public function testAFailingContainerLeavesBothCachesOut(): void {
		$mapper = $this->mapper(new RuntimeException('no cache factory registered'));

		self::assertNull($this->call($mapper, 'buildLocks'));
		self::assertNull($this->call($mapper, 'createProbeCache'));
	}//end testAFailingContainerLeavesBothCachesOut()

	public function testTheProbeCacheIsTheFactorysLocalCache(): void {
		$cache   = $this->createMock(ICache::class);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createLocal')->willReturnCallback(
			fn (string $prefix = ''): ICache => $prefix === 'openregister_search_probes' ? $cache : $this->createMock(ICache::class)
		);

		self::assertSame($cache, $this->call($this->mapper($factory), 'createProbeCache'));
	}//end testTheProbeCacheIsTheFactorysLocalCache()
}//end class
