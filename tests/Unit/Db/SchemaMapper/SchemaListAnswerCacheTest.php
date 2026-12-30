<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
class SchemaListAnswerCacheTest extends TestCase {

	/** @var array<string, mixed> */
	private array $stored = [];

	private const ROWS = [['id' => 1, 'updated' => '2026-12-04 08:00:00'], ['id' => '2', 'updated' => '2026-12-04 08:00:01']];

	/**
	 * A cache over an array, as a host with a local memory cache gives it.
	 */
	private function cache(): SchemaListAnswerCache {
		$local = $this->createMock(ICache::class);
		$local->method('get')->willReturnCallback(fn (string $key) => $this->stored[$key] ?? null);
		$local->method('set')->willReturnCallback(function (string $key, $value) {
			$this->stored[$key] = $value;
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(true);
		$factory->method('createLocal')->with('openregister_schema_list')->willReturn($local);

		return new SchemaListAnswerCache(cacheFactory: $factory);
	}

	public function testWithoutALocalCacheNothingIsCached(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(false);

		foreach ([new SchemaListAnswerCache(cacheFactory: null), new SchemaListAnswerCache(cacheFactory: $factory)] as $cache) {
			$this->assertFalse($cache->isAvailable());
			$this->assertNull($cache->key(variant: 'signed-in:1', rows: self::ROWS));
			$cache->put(key: 'k', encoded: 'x');
			$this->assertNull($cache->get(key: 'k'));
		}
	}

	public function testAFactoryThatThrowsCachesNothing(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willThrowException(new \RuntimeException('no cache'));

		$this->assertFalse((new SchemaListAnswerCache(cacheFactory: $factory))->isAvailable());
	}

	public function testTheSameRowsGiveTheSameKey(): void {
		$cache = $this->cache();

		$this->assertTrue($cache->isAvailable());
		$this->assertSame($cache->key(variant: 'signed-in:1', rows: self::ROWS), $cache->key(variant: 'signed-in:1', rows: self::ROWS));
	}

	public function testEveryChangeToTheRowsOrTheVariantIsANewKey(): void {
		$cache = $this->cache();
		$key   = $cache->key(variant: 'signed-in:1', rows: self::ROWS);

		$restamped = self::ROWS;
		$restamped[1]['updated'] = '2026-12-04 08:00:02';
		$added = array_merge(self::ROWS, [['id' => 3, 'updated' => '2026-12-04 08:00:00']]);

		$this->assertNotSame($key, $cache->key(variant: 'signed-in:1', rows: $restamped));
		$this->assertNotSame($key, $cache->key(variant: 'signed-in:1', rows: [self::ROWS[0]]));
		$this->assertNotSame($key, $cache->key(variant: 'signed-in:1', rows: $added));
		$this->assertNotSame($key, $cache->key(variant: 'signed-in:2', rows: self::ROWS));
	}

	public function testARowWithoutAStampIsNotCached(): void {
		$cache = $this->cache();

		$this->assertNull($cache->key(variant: 'v', rows: [['id' => 1, 'updated' => null]]));
		$this->assertNull($cache->key(variant: 'v', rows: [['id' => 1, 'updated' => '']]));
		$this->assertNull($cache->key(variant: 'v', rows: [['id' => null, 'updated' => '2026-12-04']]));
	}

	public function testAnAnswerIsKeptAndFound(): void {
		$cache = $this->cache();
		$key   = (string) $cache->key(variant: 'v', rows: self::ROWS);

		$this->assertNull($cache->get(key: $key));
		$cache->put(key: $key, encoded: '{"results":[]}');
		$this->assertSame('{"results":[]}', $cache->get(key: $key));
	}

	public function testAWriteMakesEveryKeptAnswerUnreachable(): void {
		$cache  = $this->cache();
		$before = (string) $cache->key(variant: 'v', rows: self::ROWS);
		$cache->put(key: $before, encoded: '{"results":[]}');

		$cache->forget();
		$after = (string) $cache->key(variant: 'v', rows: self::ROWS);

		$this->assertNotSame($before, $after);
		$this->assertNull($cache->get(key: $after));

		$cache->forget();
		$this->assertNotSame($after, $cache->key(variant: 'v', rows: self::ROWS));
	}

	/**
	 * A cache whose every call fails, as a memory cache that went away mid-request does.
	 */
	private function failingCache(): SchemaListAnswerCache {
		$local = $this->createMock(ICache::class);
		$local->method('get')->willThrowException(new \RuntimeException('cache gone'));
		$local->method('set')->willThrowException(new \RuntimeException('cache gone'));
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(true);
		$factory->method('createLocal')->willReturn($local);

		return new SchemaListAnswerCache(cacheFactory: $factory);
	}

	public function testACacheThatFailsMissesAndNeverThrows(): void {
		$cache = $this->failingCache();

		$this->assertTrue($cache->isAvailable());
		$cache->put(key: 'k', encoded: 'x');
		$cache->forget();
		$this->assertNull($cache->get(key: 'k'));
		$this->assertSame($this->cache()->key(variant: 'v', rows: self::ROWS), $cache->key(variant: 'v', rows: self::ROWS), 'without a readable generation the key is the one before the first write');
	}

	public function testAnEmptyOrNonStringEntryIsAMiss(): void {
		$cache = $this->cache();
		$this->stored['empty'] = '';
		$this->stored['array'] = ['x'];

		$this->assertNull($cache->get(key: 'empty'));
		$this->assertNull($cache->get(key: 'array'));
		$this->assertNull($cache->get(key: 'absent'));
	}

	public function testANonStringGenerationCountsAsNone(): void {
		$before = $this->cache()->key(variant: 'v', rows: self::ROWS);
		$this->stored['generation'] = 42;

		$this->assertSame($before, $this->cache()->key(variant: 'v', rows: self::ROWS));
	}
}
