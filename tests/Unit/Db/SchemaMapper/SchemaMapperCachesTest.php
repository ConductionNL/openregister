<?php

/**
 * SchemaMapperCachesTest: the caches SchemaMapper reads, with and without a cache factory.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperCaches;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaMapperCaches::class)]
final class SchemaMapperCachesTest extends TestCase {

	public function testWithoutAFactoryEveryCacheIsDisabledAndTheVersionIsNeverAsked(): void {
		$caches = new SchemaMapperCaches(cacheFactory: null);
		$asked  = 0;
		$version = static function () use (&$asked): string {
			$asked++;
			return '1.0.0';
		};

		$this->assertFalse($caches->rows->isAvailable());
		$this->assertFalse($caches->listAnswers->isAvailable());
		$this->assertFalse($caches->lookups(version: $version)->isEnabled());
		$this->assertSame(0, $asked);
	}

	public function testTheLookupCacheIsBuiltOnceAndAsksTheVersionOnce(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('isLocalCacheAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$factory->method('createLocal')->willReturn($this->createMock(ICache::class));
		$caches = new SchemaMapperCaches(cacheFactory: $factory);
		$asked  = 0;
		$version = static function () use (&$asked): string {
			$asked++;
			return '1.0.0';
		};

		$first = $caches->lookups(version: $version);

		$this->assertSame($first, $caches->lookups(version: $version));
		$this->assertSame(1, $asked);
	}
}//end class
