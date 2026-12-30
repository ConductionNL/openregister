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
use OCA\OpenRegister\Middleware\Support\LeanMinimalPlan;
use OCP\EventDispatcher\Event;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

#[CoversClass(\OCA\OpenRegister\Middleware\LeanListenerManifestMiddleware::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\LeanListenerManifest::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\LeanMinimalPlan::class)]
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
	 * On the lean entry point itself nothing is read or recorded: its listeners are not the full stack's.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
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
	 * Flag on with a listing dispatcher: the counts land in the distributed cache under the key of the
	 * installed app versions, and the minimal-boot plan (the apps that listen to OpenRegister events, and the
	 * listener counts of those events) under the plan key.
	 *
	 * @return void
	 */
	public function testRecordsTheListenerCountsUnderTheAppVersionsKey(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('1');
		$versions   = ['openregister' => '1.2.3', 'dossiq' => '0.9.0'];
		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects($this->once())->method('getAppInstalledVersions')->with(true)->willReturn($versions);
		$appManager->method('getEnabledApps')->willReturn(['openregister', 'dossiq']);
		if (method_exists(IAppManager::class, 'getAppNamespace') === true) {
			$appManager->method('getAppNamespace')->willReturnMap([['openregister', 'OCA\\OpenRegister'], ['dossiq', 'OCA\\Dossiq']]);
		}

		$written = [];
		$cache   = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(null);
		$cache->method('set')->willReturnCallback(
			static function (string $key, mixed $value, int $ttl) use (&$written): bool {
				$written[$key] = [$value, $ttl];
				return true;
			}
		);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->expects($this->once())->method('createDistributed')->with('openregister_lean')->willReturn($cache);

		$middleware = new LeanListenerManifestMiddleware(
			appConfig: $appConfig,
			container: $this->services(appManager: $appManager, dispatcher: $this->listingDispatcher(), cacheFactory: $cacheFactory)
		);
		$middleware->beforeController(controller: 'ObjectsController', methodName: 'create');

		$this->assertSame(
			[
				LeanListenerManifest::key(appVersions: $versions)        => [
					[
						LeanListenerManifest::EVENTS[0] => 0,
						LeanListenerManifest::EVENTS[1] => 1,
						LeanListenerManifest::EVENTS[2] => 1,
					],
					86400,
				],
				LeanMinimalPlan::key(appVersions: $versions)             => [
					[
						'apps'   => ['dossiq'],
						'counts' => [LeanListenerManifest::EVENTS[2] => 1, LeanListenerManifest::EVENTS[1] => 1],
					],
					86400,
				],
			],
			$written
		);
	}//end testRecordsTheListenerCountsUnderTheAppVersionsKey()

	/**
	 * A recorded plan whose listener counts still match is kept: no enabled-app walk, no plan write; the
	 * listener manifest is still recorded.
	 *
	 * @return void
	 */
	public function testAPlanThatStillHoldsIsNotCapturedAgain(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('1');
		$versions   = ['openregister' => '1.2.3', 'dossiq' => '0.9.0'];
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppInstalledVersions')->willReturn($versions);
		$appManager->expects($this->never())->method('getEnabledApps');
		if (method_exists(IAppManager::class, 'getAppNamespace') === true) {
			$appManager->expects($this->never())->method('getAppNamespace');
		}

		$planKey = LeanMinimalPlan::key(appVersions: $versions);
		$held    = [
			'apps'   => ['dossiq'],
			'counts' => [LeanListenerManifest::EVENTS[2] => 1, LeanListenerManifest::EVENTS[1] => 1],
		];
		$written = [];
		$cache   = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(static fn (string $key): ?array => $key === $planKey ? $held : null);
		$cache->method('set')->willReturnCallback(
			static function (string $key, mixed $value) use (&$written): bool {
				$written[] = $key;
				return true;
			}
		);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$middleware = new LeanListenerManifestMiddleware(
			appConfig: $appConfig,
			container: $this->services(appManager: $appManager, dispatcher: $this->listingDispatcher(), cacheFactory: $cacheFactory)
		);
		$middleware->beforeController(controller: 'ObjectsController', methodName: 'create');

		$this->assertSame([LeanListenerManifest::key(appVersions: $versions)], $written);
	}//end testAPlanThatStillHoldsIsNotCapturedAgain()

	/**
	 * A dispatcher whose Symfony listing has an own and a foreign listener on OpenRegister events.
	 *
	 * @return IEventDispatcher The dispatcher.
	 */
	private function listingDispatcher(): IEventDispatcher {
		$listing = new class {
			/**
			 * OpenRegister's own listener on the creating event, another app's on the created event and on a
			 * Nextcloud event; all events when no name is given, as Symfony's dispatcher answers.
			 *
			 * @param string|null $event The event name, or null for every event.
			 *
			 * @return array<int|string, mixed>
			 */
			public function getListeners(?string $event = null): array {
				$all = [
					LeanListenerManifest::EVENTS[1] => [['OCA\\OpenRegister\\Listener\\OwnListener', 'handle']],
					LeanListenerManifest::EVENTS[2] => [['OCA\\Dossiq\\Listener\\CaseListener', 'handle']],
					'OCP\\User\\Events\\UserCreatedEvent' => [['OCA\\Dossiq\\Listener\\UserListener', 'handle']],
				];
				if ($event === null) {
					return $all;
				}

				return ($all[$event] ?? []);
			}
		};

		return new class ($listing) implements IEventDispatcher {
			/**
			 * @param object $listing The listener listing.
			 */
			public function __construct(private object $listing) {
			}

			/**
			 * @return object The listing.
			 */
			public function getSymfonyDispatcher(): object {
				return $this->listing;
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
	}//end listingDispatcher()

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
