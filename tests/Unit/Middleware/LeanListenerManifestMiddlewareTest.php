<?php

/**
 * LeanListenerManifestMiddlewareTest: the full stack records the write listeners only while the lean entry
 * point is on, and never fails a request.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\LeanListenerManifestMiddleware;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Middleware\LeanListenerManifestMiddleware
 */
class LeanListenerManifestMiddlewareTest extends TestCase {

	/**
	 * Flag off: no dispatcher, app or cache access beyond reading the flag.
	 *
	 * @return void
	 */
	public function testDoesNothingWhileFlagIsOff(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('0');
		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects($this->never())->method('getAppInstalledVersions');
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->expects($this->never())->method('createDistributed');

		$middleware = new LeanListenerManifestMiddleware(
			appConfig: $appConfig,
			appManager: $appManager,
			dispatcher: $this->createMock(IEventDispatcher::class),
			cacheFactory: $cacheFactory
		);
		$middleware->beforeController(controller: 'ObjectsController', methodName: 'index');
	}//end testDoesNothingWhileFlagIsOff()

	/**
	 * A dispatcher that cannot list its listeners records nothing.
	 *
	 * @return void
	 */
	public function testRecordsNothingWithoutListenerListing(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('1');
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->expects($this->never())->method('createDistributed');

		$middleware = new LeanListenerManifestMiddleware(
			appConfig: $appConfig,
			appManager: $this->createMock(IAppManager::class),
			dispatcher: $this->createMock(IEventDispatcher::class),
			cacheFactory: $cacheFactory
		);
		$middleware->beforeController(controller: 'ObjectsController', methodName: 'index');
	}//end testRecordsNothingWithoutListenerListing()

	/**
	 * A failure while reading the flag never reaches the request.
	 *
	 * @return void
	 */
	public function testFailureIsSwallowed(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willThrowException(new RuntimeException('config down'));

		$middleware = new LeanListenerManifestMiddleware(
			appConfig: $appConfig,
			appManager: $this->createMock(IAppManager::class),
			dispatcher: $this->createMock(IEventDispatcher::class),
			cacheFactory: $this->createMock(ICacheFactory::class)
		);
		$middleware->beforeController(controller: 'ObjectsController', methodName: 'index');
		$this->addToAssertionCount(1);
	}//end testFailureIsSwallowed()
}//end class
