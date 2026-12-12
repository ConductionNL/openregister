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
use OCA\OpenRegister\Middleware\Support\LeanListenerManifest;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * @covers \OCA\OpenRegister\Middleware\LeanListenerManifestMiddleware
 * @uses \OCA\OpenRegister\Middleware\Support\LeanListenerManifest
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
			container: $this->services(appManager: $appManager, dispatcher: $this->createMock(IEventDispatcher::class), cacheFactory: $cacheFactory)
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
			container: $this->services(appManager: $this->createMock(IAppManager::class), dispatcher: $this->createMock(IEventDispatcher::class), cacheFactory: $cacheFactory)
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
			container: $this->services(appManager: $this->createMock(IAppManager::class), dispatcher: $this->createMock(IEventDispatcher::class), cacheFactory: $this->createMock(ICacheFactory::class))
		);
		$middleware->beforeController(controller: 'ObjectsController', methodName: 'index');
		$this->addToAssertionCount(1);
	}//end testFailureIsSwallowed()
	/**
	 * Flag on, with a dispatcher that lists its listeners: the write-event counts and the OpenRegister events
	 * another app listens to are stored under the keys of the installed app versions.
	 *
	 * @return void
	 */
	public function testRecordsCountsAndForeignEventsWhileFlagIsOn(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('1');
		$versions   = ['openregister' => '2.2.0', 'core' => '34.0.7'];
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppInstalledVersions')->with(true)->willReturn($versions);

		$symfony = new EventDispatcher();
		$symfony->addListener(LeanListenerManifest::EVENTS[0], static fn () => null);
		$symfony->addListener('OCA\\OpenRegister\\Event\\ObjectCreatedEvent', [new \ArrayObject(), 'count']);

		$stored = [];
		$cache  = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(null);
		$cache->method('set')->willReturnCallback(
			static function (string $key, mixed $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->expects($this->once())->method('createDistributed')->with('openregister_lean')->willReturn($cache);

		$middleware = new LeanListenerManifestMiddleware(
			appConfig: $appConfig,
			container: $this->services(appManager: $appManager, dispatcher: $this->wrapping(symfony: $symfony), cacheFactory: $cacheFactory)
		);
		$middleware->beforeController(controller: 'ObjectsController', methodName: 'index');

		$counts = array_fill_keys(LeanListenerManifest::EVENTS, 0);
		$counts[LeanListenerManifest::EVENTS[0]] = 1;
		$counts[LeanListenerManifest::EVENTS[2]] = 1;
		$this->assertSame(
			[
				LeanListenerManifest::key(appVersions: $versions)        => $counts,
				LeanListenerManifest::foreignKey(appVersions: $versions) => ['OCA\\OpenRegister\\Event\\ObjectCreatedEvent'],
			],
			$stored
		);
	}//end testRecordsCountsAndForeignEventsWhileFlagIsOn()

	/**
	 * On the lean entry point itself nothing is read or recorded: its listeners are not the full stack's.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function testDoesNothingOnTheLeanEntryPoint(): void {
		define('OPENREGISTER_LEAN', true);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('getValueString');

		$middleware = new LeanListenerManifestMiddleware(
			appConfig: $appConfig,
			container: $this->services(appManager: $this->createMock(IAppManager::class), dispatcher: $this->createMock(IEventDispatcher::class), cacheFactory: $this->createMock(ICacheFactory::class))
		);
		$middleware->beforeController(controller: 'ObjectsController', methodName: 'index');
	}//end testDoesNothingOnTheLeanEntryPoint()

	/**
	 * An IEventDispatcher exposing a Symfony dispatcher, as Nextcloud's does.
	 *
	 * @param EventDispatcher $symfony The Symfony dispatcher.
	 *
	 * @return IEventDispatcher The wrapper.
	 */
	private function wrapping(EventDispatcher $symfony): IEventDispatcher {
		return new class ($symfony) implements IEventDispatcher {
			/**
			 * @param EventDispatcher $symfony The Symfony dispatcher.
			 */
			public function __construct(private EventDispatcher $symfony) {
			}

			/**
			 * @return EventDispatcher The Symfony dispatcher.
			 */
			public function getSymfonyDispatcher(): EventDispatcher {
				return $this->symfony;
			}

			public function addListener(string $eventName, callable $listener, int $priority=0): void {
			}

			public function removeListener(string $eventName, callable $listener): void {
			}

			public function addServiceListener(string $eventName, string $className, int $priority=0): void {
			}

			public function hasListeners(string $eventName): bool {
				return false;
			}

			public function dispatch(string $eventName, Event $event): void {
			}

			public function dispatchTyped(Event $event): void {
			}
		};
	}//end wrapping()

	/**
	 * A container serving the three services the middleware resolves.
	 *
	 * @param IAppManager      $appManager   The app manager.
	 * @param IEventDispatcher $dispatcher   The event dispatcher.
	 * @param ICacheFactory    $cacheFactory The cache factory.
	 *
	 * @return ContainerInterface The container.
	 */
	private function services(IAppManager $appManager, IEventDispatcher $dispatcher, ICacheFactory $cacheFactory): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[IAppManager::class, $appManager],
				[IEventDispatcher::class, $dispatcher],
				[ICacheFactory::class, $cacheFactory],
			]
		);
		return $container;
	}//end services()
}//end class
