<?php

/**
 * Tests for the cache payload of a metric's samples.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability;

use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\AppHost\Observability\MetricSampleCache;
use OCP\ICache;
use PHPUnit\Framework\TestCase;

/**
 * A cached payload decodes back to the samples it was made from, or to nothing.
 */
final class MetricSampleCacheTest extends TestCase {

	/**
	 * A cache answering the given value for every key.
	 *
	 * @param mixed $value The cached value.
	 *
	 * @return ICache
	 */
	private function cache(mixed $value): ICache {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn($value);
		return $cache;
	}//end cache()

	/**
	 * Encoded samples decode to equal samples.
	 *
	 * @return void
	 */
	public function testEncodedSamplesDecodeToEqualSamples(): void {
		$codec   = new MetricSampleCache();
		$sample  = new MetricSample(name: 'jobs', type: 'gauge', help: 'Open jobs', samples: [['labels' => ['q' => 'a'], 'value' => 3]]);
		$payload = $codec->encodeSamples(samples: [$sample]);

		$restored = $codec->cachedSamples(cache: $this->cache(value: $payload), cacheKey: 'app:jobs');
		$this->assertNotNull($restored);
		$this->assertCount(1, $restored);
		$this->assertSame('jobs', $restored[0]->name);
		$this->assertSame('gauge', $restored[0]->type);
		$this->assertSame('Open jobs', $restored[0]->help);
		$this->assertSame([['labels' => ['q' => 'a'], 'value' => 3]], $restored[0]->samples);
	}//end testEncodedSamplesDecodeToEqualSamples()

	/**
	 * A missing, malformed or partial payload reads as no cached payload.
	 *
	 * @return void
	 */
	public function testUnusablePayloads(): void {
		$codec = new MetricSampleCache();
		$this->assertNull($codec->cachedSamples(cache: $this->cache(value: null), cacheKey: 'k'));
		$this->assertNull($codec->cachedSamples(cache: $this->cache(value: 'not json'), cacheKey: 'k'));
		$partial = '[{"name":"a","type":"gauge","samples":[]},{"name":"b"}]';
		$this->assertNull($codec->cachedSamples(cache: $this->cache(value: $partial), cacheKey: 'k'));
	}//end testUnusablePayloads()

	/**
	 * A row without help gets an empty help, and non-array samples become empty.
	 *
	 * @return void
	 */
	public function testMissingHelpAndSamplesDefaultToEmpty(): void {
		$restored = (new MetricSampleCache())->cachedSamples(
			cache: $this->cache(value: '[{"name":"a","type":"counter","samples":5}]'),
			cacheKey: 'k'
		);
		$this->assertNotNull($restored);
		$this->assertSame('', $restored[0]->help);
		$this->assertSame([], $restored[0]->samples);
	}//end testMissingHelpAndSamplesDefaultToEmpty()
}//end class
