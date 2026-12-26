<?php

/**
 * Tests for SchemaFetchCache, the distributed cache of fetched schema documents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchCache;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Entries live for the provider's max-age, capped at an hour, or five minutes without one; max-age=0 stores nothing.
 */
final class SchemaFetchCacheTest extends TestCase {

	/**
	 * The distributed cache behind the fetch cache.
	 *
	 * @var ICache&MockObject
	 */
	private ICache&MockObject $store;

	/**
	 * The fetch cache under test.
	 *
	 * @var SchemaFetchCache
	 */
	private SchemaFetchCache $cache;

	/**
	 * A fetch cache over a mocked distributed cache, opened at most once and only when used.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = $this->createMock(originalClassName: ICache::class);
		$factory     = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->expects($this->atMost(allowedInvocations: 1))
			->method('createDistributed')
			->with('openregister-schema-import')
			->willReturn(value: $this->store);

		$this->cache = new SchemaFetchCache(cacheFactory: $factory);
	}//end setUp()

	/**
	 * Stores an entry with the given Cache-Control and returns the ttl it was stored for, or null.
	 *
	 * @param string|null $cacheControl The header value.
	 *
	 * @return int|null The ttl.
	 */
	private function ttlFor(?string $cacheControl): ?int {
		$ttl = null;
		$this->store->method('set')->willReturnCallback(
			function (string $key, string $value, int $seconds) use (&$ttl): bool {
				self::assertStringNotContainsString(needle: 'cacheControl', haystack: $value);
				$ttl = $seconds;
				return true;
			}
		);

		$this->cache->store(key: 'k', entry: ['url' => 'https://x/s.json', 'body' => '{}', 'cacheControl' => $cacheControl]);

		return $ttl;
	}//end ttlFor()

	/**
	 * Without a max-age an entry lives five minutes.
	 *
	 * @return void
	 */
	public function testDefaultTtl(): void {
		self::assertSame(expected: 300, actual: $this->ttlFor(cacheControl: null));
	}//end testDefaultTtl()

	/**
	 * The provider's max-age is honoured, in any case.
	 *
	 * @return void
	 */
	public function testMaxAgeIsHonoured(): void {
		self::assertSame(expected: 120, actual: $this->ttlFor(cacheControl: 'public, MAX-AGE=120'));
	}//end testMaxAgeIsHonoured()

	/**
	 * A max-age above an hour is capped at an hour.
	 *
	 * @return void
	 */
	public function testMaxAgeIsCappedAtAnHour(): void {
		self::assertSame(expected: 3600, actual: $this->ttlFor(cacheControl: 'max-age=86400'));
	}//end testMaxAgeIsCappedAtAnHour()

	/**
	 * A max-age of zero stores nothing.
	 *
	 * @return void
	 */
	public function testMaxAgeZeroStoresNothing(): void {
		$this->store->expects($this->never())->method('set');

		$this->cache->store(key: 'k', entry: ['body' => '{}', 'cacheControl' => 'max-age=0']);
	}//end testMaxAgeZeroStoresNothing()

	/**
	 * A stored entry reads back; a missing, undecodable or bodyless one reads as nothing.
	 *
	 * @return void
	 */
	public function testCachedReadsOnlyEntriesWithABody(): void {
		$this->store->method('get')->willReturnMap(
			valueMap: [
				['good', json_encode(['url' => 'u', 'body' => '{"a":1}'])],
				['missing', null],
				['garbage', 'not json'],
				['bodyless', json_encode(['url' => 'u'])],
			]
		);

		self::assertSame(expected: ['url' => 'u', 'body' => '{"a":1}'], actual: $this->cache->cached(key: 'good'));
		self::assertNull(actual: $this->cache->cached(key: 'missing'));
		self::assertNull(actual: $this->cache->cached(key: 'garbage'));
		self::assertNull(actual: $this->cache->cached(key: 'bodyless'));
	}//end testCachedReadsOnlyEntriesWithABody()

	/**
	 * An entry becomes a fetched document; header fields that are not strings become null.
	 *
	 * @return void
	 */
	public function testDocumentFromEntry(): void {
		$document = $this->cache->document(
			entry: ['url' => 'https://x/s.json', 'body' => '{}', 'contentType' => 'application/json', 'etag' => 42, 'source' => 'cache']
		);

		self::assertSame(expected: 'https://x/s.json', actual: $document->url);
		self::assertSame(expected: '{}', actual: $document->body);
		self::assertSame(expected: 'application/json', actual: $document->contentType);
		self::assertNull(actual: $document->etag);
		self::assertNull(actual: $document->lastModified);
		self::assertSame(expected: 'cache', actual: $document->source);
	}//end testDocumentFromEntry()
}//end class
