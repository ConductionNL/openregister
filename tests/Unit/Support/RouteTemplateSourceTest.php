<?php

/**
 * Tests for RouteTemplateSource: the shared cache and the scope of the route URL templates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\Support\RouteTemplateSource;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Support\RouteTemplateSource::class)]
class RouteTemplateSourceTest extends TestCase {
	/**
	 * The cache is the distributed cache of the template cache name.
	 *
	 * @return void
	 */
	public function testCacheIsTheNamedDistributedCache(): void {
		$cache   = $this->createMock(originalClassName: ICache::class);
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->expects($this->once())
			->method('createDistributed')
			->with('openregister-route-templates')
			->willReturn($cache);

		$source = new RouteTemplateSource(cacheFactory: $factory);

		$this->assertSame(expected: $cache, actual: $source->cache());
	}//end testCacheIsTheNamedDistributedCache()

	/**
	 * The scope is OpenRegister's version.
	 *
	 * @return void
	 */
	public function testScopeIsOpenRegistersVersion(): void {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->expects($this->once())
			->method('getAppVersion')
			->with('openregister')
			->willReturn('1.2.3');

		$source = new RouteTemplateSource(appManager: $apps);

		$this->assertSame(expected: '1.2.3', actual: $source->scope());
	}//end testScopeIsOpenRegistersVersion()

	/**
	 * Without collaborators there is no cache and the scope is empty.
	 *
	 * @return void
	 */
	public function testWithoutCollaboratorsNoCacheAndEmptyScope(): void {
		$source = new RouteTemplateSource();

		$this->assertNull(actual: $source->cache());
		$this->assertSame(expected: '', actual: $source->scope());
	}//end testWithoutCollaboratorsNoCacheAndEmptyScope()
}//end class
