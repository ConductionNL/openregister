<?php

/**
 * Tests for RouteUrls: Core's route URLs through the shared template cache.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\RouteTemplateSource;
use OCA\OpenRegister\Service\Object\RouteUrls;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\RouteUrls::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\RouteTemplateSource::class)]
class RouteUrlsTest extends TestCase {
	/**
	 * A URL the shared cache holds is returned without asking the route table.
	 *
	 * @return void
	 */
	public function testACachedUrlSkipsTheRouteTable(): void {
		$urls = $this->createMock(type: IURLGenerator::class);
		$urls->method('getBaseUrl')->willReturn('https://example.test');
		$urls->expects($this->never())->method('linkToRouteAbsolute');
		$cache = $this->createMock(type: ICache::class);
		$cache->method('get')->willReturn('https://example.test/apps/openregister/');

		$routes = new RouteUrls(urls: $urls, source: $this->source(cache: $cache));

		$this->assertSame(
			expected: 'https://example.test/apps/openregister/',
			actual: $routes->absolute(route: 'openregister.dashboard.page')
		);
	}//end testACachedUrlSkipsTheRouteTable()

	/**
	 * A URL the cache lacks comes from the route table and is kept for the next process.
	 *
	 * @return void
	 */
	public function testAMissedUrlIsBuiltOnceAndKept(): void {
		$urls = $this->createMock(type: IURLGenerator::class);
		$urls->method('getBaseUrl')->willReturn('https://example.test');
		$urls->expects($this->once())
			->method('linkToRouteAbsolute')
			->with('openregister.dashboard.page')
			->willReturn('https://example.test/apps/openregister/');
		$cache = $this->createMock(type: ICache::class);
		$cache->method('get')->willReturn(null);
		$cache->expects($this->once())
			->method('set')
			->with($this->stringStartsWith('route-template-'), 'https://example.test/apps/openregister/', 3600);

		$routes = new RouteUrls(urls: $urls, source: $this->source(cache: $cache));

		$this->assertSame(
			expected: 'https://example.test/apps/openregister/',
			actual: $routes->absolute(route: 'openregister.dashboard.page')
		);
	}//end testAMissedUrlIsBuiltOnceAndKept()

	/**
	 * Without a cache factory every URL comes straight from the route table.
	 *
	 * @return void
	 */
	public function testWithoutACacheTheRouteTableAnswers(): void {
		$urls = $this->createMock(type: IURLGenerator::class);
		$urls->expects($this->once())
			->method('linkToRouteAbsolute')
			->with('openregister.dashboard.page')
			->willReturn('https://example.test/apps/openregister/');

		$routes = new RouteUrls(urls: $urls, source: new RouteTemplateSource());

		$this->assertSame(
			expected: 'https://example.test/apps/openregister/',
			actual: $routes->absolute(route: 'openregister.dashboard.page')
		);
	}//end testWithoutACacheTheRouteTableAnswers()

	/**
	 * A template source over the given cache, for OpenRegister 1.0.0.
	 *
	 * @param ICache $cache The shared cache.
	 *
	 * @return RouteTemplateSource
	 */
	private function source(ICache $cache): RouteTemplateSource {
		$factory = $this->createMock(type: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$apps = $this->createMock(type: IAppManager::class);
		$apps->method('getAppVersion')->willReturn('1.0.0');

		return new RouteTemplateSource(cacheFactory: $factory, appManager: $apps);
	}//end source()
}//end class
