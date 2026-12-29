<?php

/**
 * Unit tests for BreakerCacheResolver: which state store a circuit breaker gets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Resilience
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resilience;

use OCA\OpenRegister\Service\Resilience\BreakerCacheResolver;
use OCA\OpenRegister\Service\Resilience\BreakerStore;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IMemcache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A distributed memcache is shared, a local one is not, and without either every call passes.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
#[CoversClass(BreakerCacheResolver::class)]
#[UsesClass(BreakerStore::class)]
final class BreakerCacheResolverTest extends TestCase {

	/**
	 * An available distributed memcache is the store, shared by every worker.
	 *
	 * @return void
	 */
	public function testADistributedMemcacheIsSharedByEveryWorker(): void {
		$cache   = $this->createMock(IMemcache::class);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->with('openregister_breakers')->willReturn($cache);

		$store = (new BreakerCacheResolver(cacheFactory: $factory, logger: new NullLogger()))->store();

		$this->assertSame($cache, $store->cache);
		$this->assertTrue($store->shared);
	}//end testADistributedMemcacheIsSharedByEveryWorker()

	/**
	 * Without a distributed memcache a local one is the store, not shared.
	 *
	 * @return void
	 */
	public function testALocalMemcacheIsNotShared(): void {
		$local   = $this->createMock(IMemcache::class);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$factory->method('createLocal')->with('openregister_breakers')->willReturn($local);

		$store = (new BreakerCacheResolver(cacheFactory: $factory, logger: new NullLogger()))->store();

		$this->assertSame($local, $store->cache);
		$this->assertFalse($store->shared);
	}//end testALocalMemcacheIsNotShared()

	/**
	 * A factory that fails gives no store and a warning, so every call passes.
	 *
	 * @return void
	 */
	public function testAFailingFactoryGivesNoStoreAndAWarning(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willThrowException(new RuntimeException('redis down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('redis down'));

		$store = (new BreakerCacheResolver(cacheFactory: $factory, logger: $logger))->store();

		$this->assertNull($store->cache);
		$this->assertFalse($store->shared);
	}//end testAFailingFactoryGivesNoStoreAndAWarning()
}//end class
