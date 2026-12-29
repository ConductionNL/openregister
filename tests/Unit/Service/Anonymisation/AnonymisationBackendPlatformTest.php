<?php

/**
 * The probe cache the anonymisation platform bundle hands out, with and without a cache backend.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendPlatform;
use OCA\OpenRegister\Service\Anonymisation\ProbeResultCache;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(AnonymisationBackendPlatform::class)]
#[UsesClass(ProbeResultCache::class)]
class AnonymisationBackendPlatformTest extends TestCase {

	/**
	 * The probe cache is backed by the distributed cache named for the probe, and nothing is logged.
	 *
	 * @return void
	 */
	public function testTheProbeCacheUsesTheDistributedCache(): void {
		$backend = $this->createMock(ICache::class);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->expects($this->once())
			->method('createDistributed')
			->with('openregister_anon_probe')
			->willReturn($backend);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$cache = $this->platform(factory: $factory)->probeCache(logger: $logger);

		$this->assertSame($backend, $this->backendOf(cache: $cache));
	}//end testTheProbeCacheUsesTheDistributedCache()

	/**
	 * Without a cache backend the probe cache still exists, without a backend, and a warning names why.
	 *
	 * @return void
	 */
	public function testWithoutACacheBackendTheProbeCacheHasNoneAndWarns(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willThrowException(new RuntimeException('no memcache'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with('[AnonymisationBackendService] cache backend unavailable: no memcache');

		$cache = $this->platform(factory: $factory)->probeCache(logger: $logger);

		$this->assertNull($this->backendOf(cache: $cache));
	}//end testWithoutACacheBackendTheProbeCacheHasNoneAndWarns()

	/**
	 * A platform bundle around the given cache factory.
	 *
	 * @param ICacheFactory $factory The cache factory.
	 *
	 * @return AnonymisationBackendPlatform
	 */
	private function platform(ICacheFactory $factory): AnonymisationBackendPlatform {
		return new AnonymisationBackendPlatform(
			appManager: $this->createMock(IAppManager::class),
			appConfig: $this->createMock(IAppConfig::class),
			cacheFactory: $factory,
			clientService: $this->createMock(IClientService::class),
		);
	}//end platform()

	/**
	 * The cache backend a probe cache holds.
	 *
	 * @param ProbeResultCache $cache The probe cache.
	 *
	 * @return ICache|null
	 */
	private function backendOf(ProbeResultCache $cache): ?ICache {
		return (new ReflectionProperty(ProbeResultCache::class, 'cache'))->getValue($cache);
	}//end backendOf()
}//end class
