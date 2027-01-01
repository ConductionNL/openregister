<?php

/**
 * SchemaFetchCache: a fetched schema is kept for its max-age (capped), read back only when well-formed, and rebuilt as a document.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchCache;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchCache::class)]
final class SchemaFetchCacheTest extends TestCase {

	/** @var ICache&MockObject */
	private ICache $cache;

	/**
	 * The fetch cache over a distributed cache double, created once under its own prefix, or never when unused.
	 *
	 * @param bool $used Whether the test reaches the cache
	 *
	 * @return SchemaFetchCache
	 */
	private function fetchCache(bool $used=true): SchemaFetchCache {
		$this->cache = $this->createMock(ICache::class);
		$factory     = $this->createMock(ICacheFactory::class);
		$expected    = $this->never();
		if ($used === true) {
			$expected = $this->once();
		}

		$factory->expects($expected)->method('createDistributed')->with('openregister-schema-import')->willReturn($this->cache);

		return new SchemaFetchCache(cacheFactory: $factory);
	}//end fetchCache()

	/**
	 * An entry without cache control is kept for the default five minutes, without the header.
	 *
	 * @return void
	 */
	public function testStoresForTheDefaultTtl(): void {
		$fetch = $this->fetchCache();
		$this->cache->expects($this->once())->method('set')->with('k', '{"url":"u","body":"b"}', 300);

		$fetch->store(key: 'k', entry: ['url' => 'u', 'body' => 'b']);
	}//end testStoresForTheDefaultTtl()

	/**
	 * A max-age is honoured, in any casing, and capped at an hour; the header is not stored.
	 *
	 * @return void
	 */
	public function testMaxAgeIsHonouredAndCapped(): void {
		$fetch = $this->fetchCache();
		$ttls  = [];
		$this->cache->expects($this->exactly(2))->method('set')->willReturnCallback(
			static function (string $key, mixed $value, int $ttl) use (&$ttls): bool {
				$ttls[$key] = [$value, $ttl];
				return true;
			}
		);

		$fetch->store(key: 'short', entry: ['body' => 'b', 'cacheControl' => 'public, MAX-AGE=120']);
		$fetch->store(key: 'long', entry: ['body' => 'b', 'cacheControl' => 'max-age=86400']);

		$this->assertSame(['short' => ['{"body":"b"}', 120], 'long' => ['{"body":"b"}', 3600]], $ttls);
	}//end testMaxAgeIsHonouredAndCapped()

	/**
	 * A max-age of zero is not stored at all; the cache is not even opened.
	 *
	 * @return void
	 */
	public function testMaxAgeZeroIsNotStored(): void {
		$fetch = $this->fetchCache(used: false);
		$this->cache->expects($this->never())->method('set');

		$fetch->store(key: 'k', entry: ['body' => 'b', 'cacheControl' => 'no-cache, max-age=0']);
	}//end testMaxAgeZeroIsNotStored()

	/**
	 * A stored entry with a string body is read back; anything else is a miss.
	 *
	 * @return void
	 */
	public function testCachedReadsOnlyWellFormedEntries(): void {
		$fetch  = $this->fetchCache();
		$stored = [
			'hit'     => '{"url":"u","body":"{}"}',
			'miss'    => null,
			'array'   => ['body' => 'b'],
			'garbled' => '{not json',
			'nobody'  => '{"url":"u"}',
			'numeric' => '{"body":5}',
		];
		$this->cache->method('get')->willReturnCallback(static fn (string $key): mixed => $stored[$key]);

		$this->assertSame(['url' => 'u', 'body' => '{}'], $fetch->cached(key: 'hit'));
		foreach (['miss', 'array', 'garbled', 'nobody', 'numeric'] as $key) {
			$this->assertNull($fetch->cached(key: $key), $key);
		}
	}//end testCachedReadsOnlyWellFormedEntries()

	/**
	 * A cached entry becomes a document, with null for headers that are absent or not text.
	 *
	 * @return void
	 */
	public function testDocumentFromEntry(): void {
		$document = (new SchemaFetchCache(cacheFactory: $this->createMock(ICacheFactory::class)))->document(
			entry: ['url' => 'https://example.org/s.json', 'body' => '{}', 'contentType' => 'application/json', 'etag' => 5, 'source' => 'cache']
		);

		$this->assertSame('https://example.org/s.json', $document->url);
		$this->assertSame('{}', $document->body);
		$this->assertSame('application/json', $document->contentType);
		$this->assertNull($document->etag);
		$this->assertNull($document->lastModified);
		$this->assertSame('cache', $document->source);
	}//end testDocumentFromEntry()
}//end class
