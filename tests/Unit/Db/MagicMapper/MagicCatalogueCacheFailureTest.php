<?php

/**
 * MagicCatalogueCache when its caches are missing, plain or failing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache;
use OCA\OpenRegister\Tests\Unit\Db\ArrayCacheDouble;
use OCP\IAppConfig;
use OCP\ICache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

/**
 * Every cache failure reads as a miss: the catalogue then goes to the database, never to an error.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class MagicCatalogueCacheFailureTest extends TestCase {

	protected function setUp(): void {
		MagicCatalogueCache::reset();
	}//end setUp()

	protected function tearDown(): void {
		MagicCatalogueCache::reset();
	}//end tearDown()

	/**
	 * A container without a usable cache factory gives a switched-off cache.
	 *
	 * @return void
	 */
	public function testAContainerWithoutAFactoryGivesASwitchedOffCache(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('getValueString');

		$throwing = $this->createMock(ContainerInterface::class);
		$throwing->method('get')->willThrowException(new RuntimeException('not registered'));
		$this->assertFalse(MagicCatalogueCache::fromContainer(container: $throwing, appConfig: $appConfig)->isEnabled());

		$foreign = $this->createMock(ContainerInterface::class);
		$foreign->method('get')->willReturn(new stdClass());
		$this->assertFalse(MagicCatalogueCache::fromContainer(container: $foreign, appConfig: $appConfig)->isEnabled());
	}//end testAContainerWithoutAFactoryGivesASwitchedOffCache()

	/**
	 * A plain (non-memcache) shared cache gets a first generation set, and entries round-trip.
	 *
	 * @return void
	 */
	public function testAPlainSharedCacheGetsAFirstGeneration(): void {
		$shared = new ArrayCacheDouble();
		$cache  = new MagicCatalogueCache(local: new ArrayCacheDouble(), shared: $shared, version: '1.0');

		$cache->set(kind: 'exists', table: 'oc_t', value: true);

		$this->assertTrue($cache->get(kind: 'exists', table: 'oc_t'));
		$this->assertIsString($shared->get('generation'));
		$this->assertNotSame('', $shared->get('generation'));
	}//end testAPlainSharedCacheGetsAFirstGeneration()

	/**
	 * A shared cache that keeps no generation, or throws on reading it, switches entries off.
	 *
	 * @return void
	 */
	public function testNoGenerationMeansNoEntries(): void {
		$forgetful = $this->createMock(ICache::class);
		$forgetful->method('get')->willReturn(null);
		$throwing = $this->createMock(ICache::class);
		$throwing->method('get')->willThrowException(new RuntimeException('cache down'));

		foreach ([$forgetful, $throwing] as $shared) {
			MagicCatalogueCache::reset();
			$local = $this->createMock(ICache::class);
			$local->expects($this->never())->method('get');
			$local->expects($this->never())->method('set');
			$cache = new MagicCatalogueCache(local: $local, shared: $shared);

			$cache->set(kind: 'exists', table: 'oc_t', value: true);
			$this->assertNull($cache->get(kind: 'exists', table: 'oc_t'));
		}
	}//end testNoGenerationMeansNoEntries()

	/**
	 * A local cache that throws on read or write is a miss, not an error.
	 *
	 * @return void
	 */
	public function testAThrowingLocalCacheIsAMiss(): void {
		$local = $this->createMock(ICache::class);
		$local->expects($this->once())->method('set')->willThrowException(new RuntimeException('full'));
		$local->expects($this->once())->method('get')->willThrowException(new RuntimeException('down'));
		$cache = new MagicCatalogueCache(local: $local, shared: new ArrayCacheDouble());

		$cache->set(kind: 'columns', table: 'oc_t', value: ['id']);

		$this->assertNull($cache->get(kind: 'columns', table: 'oc_t'));
	}//end testAThrowingLocalCacheIsAMiss()

	/**
	 * A bump whose generation cannot be written marks the cache unusable for the rest of the process.
	 *
	 * @return void
	 */
	public function testAFailedBumpMakesTheCacheUnusable(): void {
		$shared = $this->createMock(ICache::class);
		$shared->method('get')->willReturn('abc123');
		$shared->method('set')->willThrowException(new RuntimeException('read-only'));
		$local = $this->createMock(ICache::class);
		$local->expects($this->never())->method('get');
		$cache = new MagicCatalogueCache(local: $local, shared: $shared);

		$cache->bump();

		$this->assertNull($cache->get(kind: 'exists', table: 'oc_t'));
	}//end testAFailedBumpMakesTheCacheUnusable()
}//end class
