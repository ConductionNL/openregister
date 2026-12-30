<?php

/**
 * Unit tests for BreakerBackends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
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

use OCA\OpenRegister\Service\Resilience\BreakerBackends;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;

/**
 * The breaker backends hand the registry back exactly what they were given.
 */
class BreakerBackendsTest extends TestCase {
	/**
	 * The cache factory and the app config come back as the same instances.
	 *
	 * @return void
	 */
	public function testKeepsTheCacheFactoryAndTheAppConfig(): void {
		$cacheFactory = $this->createMock(originalClassName: ICacheFactory::class);
		$appConfig    = $this->createMock(originalClassName: IAppConfig::class);

		$backends = new BreakerBackends(cacheFactory: $cacheFactory, appConfig: $appConfig);

		$this->assertSame(expected: $cacheFactory, actual: $backends->cacheFactory);
		$this->assertSame(expected: $appConfig, actual: $backends->appConfig);
	}//end testKeepsTheCacheFactoryAndTheAppConfig()
}//end class
