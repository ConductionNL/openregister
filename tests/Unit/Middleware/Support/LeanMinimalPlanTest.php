<?php

/**
 * LeanMinimalPlanTest: the minimal boot registers exactly the apps that listen to an OpenRegister event, and
 * serves only while its listener counts equal the full stack's.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\LeanMinimalPlan;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICache;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

class LeanMinimalPlanTest extends TestCase {

	private const CREATED = 'OCA\\OpenRegister\\Event\\ObjectCreatedEvent';

	private const RESOLVERS = 'OCA\\OpenRegister\\Service\\Flow\\Principal\\RegisterPrincipalResolversEvent';

	private const NAMESPACES = ['Dossiq' => 'dossiq', 'Files' => 'files', 'OpenRegister' => 'openregister'];

	/**
	 * The key changes with the enabled apps and versions, not with their order, and differs from the manifest's.
	 *
	 * @return void
	 */
	public function testKeyFollowsAppsAndVersions(): void {
		$key = LeanMinimalPlan::key(appVersions: ['openregister' => '2.2.0', 'dossiq' => '1.0']);

		$this->assertStringStartsWith('lean.plan.', $key);
		$this->assertSame($key, LeanMinimalPlan::key(appVersions: ['dossiq' => '1.0', 'openregister' => '2.2.0']));
		$this->assertNotSame($key, LeanMinimalPlan::key(appVersions: ['dossiq' => '1.1', 'openregister' => '2.2.0']));
	}//end testKeyFollowsAppsAndVersions()

	/**
	 * Owner classes map to their app: core for Nextcloud's own, null for anything that is no enabled app.
	 *
	 * @return void
	 */
	public function testAppOfMapsOwnersToApps(): void {
		$this->assertSame('core', LeanMinimalPlan::appOf(owner: 'OC\\Files\\Node\\HookConnector', namespaceApps: []));
		$this->assertSame('core', LeanMinimalPlan::appOf(owner: '\\OCP\\Something', namespaceApps: []));
		$this->assertSame('dossiq', LeanMinimalPlan::appOf(owner: 'OCA\\Dossiq\\Listener\\X', namespaceApps: self::NAMESPACES));
		$this->assertNull(LeanMinimalPlan::appOf(owner: 'OCA\\Disabled\\Listener\\X', namespaceApps: self::NAMESPACES));
		$this->assertNull(LeanMinimalPlan::appOf(owner: '', namespaceApps: self::NAMESPACES));
		$this->assertNull(LeanMinimalPlan::appOf(owner: 'Vendor\\Thing', namespaceApps: self::NAMESPACES));
	}//end testAppOfMapsOwnersToApps()

	/**
	 * One unknown owner and there is no plan: the minimal boot could not register it.
	 *
	 * @return void
	 */
	public function testOwnerAppsAreSortedUniqueOrNothing(): void {
		$owners = ['OCA\\Files\\A', 'OCA\\Dossiq\\B', 'OCA\\Dossiq\\C'];

		$this->assertSame(['dossiq', 'files'], LeanMinimalPlan::ownerApps(owners: $owners, namespaceApps: self::NAMESPACES));
		$this->assertSame([], LeanMinimalPlan::ownerApps(owners: [], namespaceApps: self::NAMESPACES));
		$this->assertNull(LeanMinimalPlan::ownerApps(owners: [...$owners, 'OCA\\Gone\\D'], namespaceApps: self::NAMESPACES));
	}//end testOwnerAppsAreSortedUniqueOrNothing()

	/**
	 * Only OpenRegister events count, and only another app's listener names an app.
	 *
	 * @return void
	 */
	public function testCaptureListsOtherAppsAndCountsOwnEvents(): void {
		$symfony = new EventDispatcher();
		$symfony->addListener(self::CREATED, $this->listener(class: 'OCA\\OpenRegister\\Listener\\Own'));
		$symfony->addListener(self::RESOLVERS, $this->listener(class: 'OCA\\OpenRegister\\Listener\\Own'));
		$symfony->addListener(self::RESOLVERS, $this->listener(class: 'OCA\\Dossiq\\Listener\\Resolver'));
		$symfony->addListener('OCP\\User\\Events\\UserDeletedEvent', $this->listener(class: 'OCA\\Files\\Listener\\Gone'));

		$this->assertSame(
			['apps' => ['dossiq'], 'counts' => [self::CREATED => 1, self::RESOLVERS => 2]],
			LeanMinimalPlan::capture(dispatcher: $this->wrapping(symfony: $symfony), namespaceApps: self::NAMESPACES)
		);

		$symfony->addListener(self::CREATED, $this->listener(class: 'OCA\\Unknown\\Listener\\X'));
		$this->assertNull(LeanMinimalPlan::capture(dispatcher: $this->wrapping(symfony: $symfony), namespaceApps: self::NAMESPACES));
	}//end testCaptureListsOtherAppsAndCountsOwnEvents()

	/**
	 * A dispatcher without a Symfony dispatcher gives neither counts nor a plan.
	 *
	 * @return void
	 */
	public function testUnreadableDispatcherGivesNothing(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);

		$this->assertNull(LeanMinimalPlan::counts(dispatcher: $dispatcher));
		$this->assertNull(LeanMinimalPlan::capture(dispatcher: $dispatcher, namespaceApps: []));
	}//end testUnreadableDispatcherGivesNothing()

	/**
	 * A recorded plan comes back; it holds only for equal counts; a malformed entry is no plan.
	 *
	 * @return void
	 */
	public function testRecordedPlanHoldsOnlyForEqualCounts(): void {
		$store = [];
		$plans = new LeanMinimalPlan(cache: $this->memoryCache(store: $store));
		$plan  = ['apps' => ['dossiq'], 'counts' => [self::CREATED => 2]];

		$this->assertNull($plans->plan(key: 'k'), 'nothing recorded');
		$this->assertFalse($plans->holds(key: 'k', counts: [self::CREATED => 2]));

		$plans->record(key: 'k', plan: $plan);
		$this->assertSame($plan, $plans->plan(key: 'k'));
		$this->assertTrue($plans->holds(key: 'k', counts: [self::CREATED => 2]));
		$this->assertFalse($plans->holds(key: 'k', counts: [self::CREATED => 1]), 'the minimal boot misses a listener');

		$store['k'] = ['apps' => 'dossiq'];
		$this->assertNull($plans->plan(key: 'k'));
	}//end testRecordedPlanHoldsOnlyForEqualCounts()

	/**
	 * Recording the plan that is already there writes nothing; a changed plan is written.
	 *
	 * @return void
	 */
	public function testSamePlanIsNotWrittenAgain(): void {
		$plan    = ['apps' => ['dossiq'], 'counts' => [self::CREATED => 2]];
		$changed = ['apps' => ['dossiq', 'pipelinq'], 'counts' => [self::CREATED => 3]];
		$store   = ['k' => $plan];
		$written = [];
		$cache   = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$store) {
			return $store[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value, int $ttl) use (&$store, &$written): bool {
			$store[$key] = $value;
			$written[]   = [$key, $value, $ttl];
			return true;
		});
		$plans = new LeanMinimalPlan(cache: $cache);

		$plans->record(key: 'k', plan: $plan);
		$this->assertSame([], $written, 'an unchanged plan is not written again');

		$plans->record(key: 'k', plan: $changed);
		$this->assertSame([['k', $changed, 86400]], $written, 'a changed plan is kept for a day');
	}//end testSamePlanIsNotWrittenAgain()

	/**
	 * A listener object that stands for a class, as Nextcloud's lazy service listeners do.
	 *
	 * @param string $class The listener class it stands for.
	 *
	 * @return object The callable listener.
	 */
	private function listener(string $class): object {
		return new class ($class) {
			/**
			 * @param string $class The listener class it stands for.
			 */
			public function __construct(private string $class) {
			}

			/**
			 * Callable.
			 *
			 * @return void
			 */
			public function __invoke(): void {
			}
		};
	}//end listener()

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
	 * An ICache over an array the test can reach.
	 *
	 * @param array<string, mixed> $store The backing store.
	 *
	 * @return ICache The cache.
	 */
	private function memoryCache(array &$store): ICache {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$store) {
			return $store[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$store): bool {
			$store[$key] = $value;
			return true;
		});
		return $cache;
	}//end memoryCache()
}//end class
