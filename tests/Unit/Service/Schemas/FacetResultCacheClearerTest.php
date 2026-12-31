<?php

/**
 * Direct tests of FacetResultCacheClearer::clearAll().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer::class)]
class FacetResultCacheClearerTest extends TestCase {

	/**
	 * Caches cleared, as "<kind>:<name>".
	 *
	 * @var array<int, string>
	 */
	private array $cleared = [];

	/**
	 * A cache that records its clear, or fails it.
	 *
	 * @param string $label What to record.
	 * @param bool   $fails Whether clear() throws.
	 *
	 * @return ICache
	 */
	private function cache(string $label, bool $fails = false): ICache {
		$cache = $this->createMock(ICache::class);
		$cache->method('clear')->willReturnCallback(
			function () use ($label, $fails): bool {
				if ($fails === true) {
					throw new RuntimeException('down');
				}

				$this->cleared[] = $label;
				return true;
			}
		);

		return $cache;
	}

	/**
	 * Every facet cache is cleared in the distributed cache, and the clear is logged.
	 *
	 * @return void
	 */
	public function testClearsEveryFacetCacheDistributed(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturnCallback(fn (string $name): ICache => $this->cache(label: 'distributed:' . $name));
		$factory->expects($this->never())->method('createLocal');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug');

		(new FacetResultCacheClearer(cacheFactory: $factory, logger: $logger))->clearAll();

		$this->assertSame(['distributed:openregister_facets', 'distributed:openregister_facet_labels'], $this->cleared);
	}

	/**
	 * A distributed cache that fails falls back to the local one; one that fails both is skipped and the rest still cleared.
	 *
	 * @return void
	 */
	public function testFallsBackToLocalAndKeepsGoing(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturnCallback(fn (string $name): ICache => $this->cache(label: 'distributed:' . $name, fails: true));
		$factory->method('createLocal')->willReturnCallback(
			fn (string $name): ICache => $this->cache(label: 'local:' . $name, fails: ($name === 'openregister_facets'))
		);

		(new FacetResultCacheClearer(cacheFactory: $factory, logger: $this->createMock(LoggerInterface::class)))->clearAll();

		$this->assertSame(['local:openregister_facet_labels'], $this->cleared);
	}
}
