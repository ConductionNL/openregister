<?php

/**
 * Unit tests for BreakerStore: where a circuit breaker keeps its state.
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

use OCA\OpenRegister\Service\Resilience\BreakerReporting;
use OCA\OpenRegister\Service\Resilience\BreakerStore;
use OCA\OpenRegister\Service\Resilience\BreakerThresholds;
use OCA\OpenRegister\Service\Resilience\CircuitBreaker;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IMemcache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The store and the reporting keep what they are given, and the breaker reads its sharing from the store.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
#[CoversClass(BreakerStore::class)]
#[CoversClass(BreakerReporting::class)]
#[CoversClass(CircuitBreaker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resilience\BreakerThresholds::class)]
final class BreakerStoreTest extends TestCase {

	/**
	 * The store keeps its cache and sharing, and a store without a cache is allowed.
	 *
	 * @return void
	 */
	public function testTheStoreKeepsItsCacheAndSharing(): void {
		$cache = $this->createMock(IMemcache::class);

		$shared = new BreakerStore(cache: $cache, shared: true);
		$none   = new BreakerStore(cache: null, shared: false);

		$this->assertSame($cache, $shared->cache);
		$this->assertTrue($shared->shared);
		$this->assertNull($none->cache);
		$this->assertFalse($none->shared);
	}//end testTheStoreKeepsItsCacheAndSharing()

	/**
	 * The reporting keeps its logger and listener; the listener is optional.
	 *
	 * @return void
	 */
	public function testTheReportingKeepsItsLoggerAndListener(): void {
		$logger   = new NullLogger();
		$listener = static function (string $key, bool $open, int $coolDown): void {
		};

		$this->assertSame($logger, (new BreakerReporting(logger: $logger, onChange: $listener))->logger);
		$this->assertSame($listener, (new BreakerReporting(logger: $logger, onChange: $listener))->onChange);
		$this->assertNull((new BreakerReporting(logger: $logger))->onChange);
	}//end testTheReportingKeepsItsLoggerAndListener()

	/**
	 * The breaker says it is shared exactly when its store is.
	 *
	 * @return void
	 */
	public function testTheBreakerIsSharedWhenItsStoreIs(): void {
		foreach ([true, false] as $shared) {
			$breaker = new CircuitBreaker(
				store: new BreakerStore(cache: null, shared: $shared),
				thresholds: new BreakerThresholds(),
				clock: $this->createMock(ITimeFactory::class),
				reporting: new BreakerReporting(logger: new NullLogger())
			);

			$this->assertSame($shared, $breaker->shared);
		}
	}//end testTheBreakerIsSharedWhenItsStoreIs()
}//end class
