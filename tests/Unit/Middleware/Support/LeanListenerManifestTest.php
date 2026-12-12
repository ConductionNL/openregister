<?php

/**
 * LeanListenerManifestTest: a create is served lean only while its write listeners equal the full stack's.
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

use OCA\OpenRegister\Middleware\Support\LeanListenerManifest;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICache;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * @covers \OCA\OpenRegister\Middleware\Support\LeanListenerManifest
 */
class LeanListenerManifestTest extends TestCase {

	/**
	 * The key changes with the enabled apps and versions, not with their order.
	 *
	 * @return void
	 */
	public function testKeyFollowsAppsAndVersions(): void {
		$key = LeanListenerManifest::key(appVersions: ['openregister' => '2.2.0', 'files' => '2.0']);

		$this->assertSame($key, LeanListenerManifest::key(appVersions: ['files' => '2.0', 'openregister' => '2.2.0']));
		$this->assertNotSame($key, LeanListenerManifest::key(appVersions: ['files' => '2.0', 'openregister' => '2.3.0']));
		$this->assertNotSame($key, LeanListenerManifest::key(appVersions: ['openregister' => '2.2.0']));
	}//end testKeyFollowsAppsAndVersions()

	/**
	 * Recorded counts match equal counts and nothing else.
	 *
	 * @return void
	 */
	public function testMatchesOnlyRecordedEqualCounts(): void {
		$manifest = new LeanListenerManifest(cache: $this->memoryCache());
		$counts   = array_fill_keys(LeanListenerManifest::EVENTS, 3);

		$this->assertFalse($manifest->matches(key: 'k', counts: $counts), 'nothing recorded');

		$manifest->record(key: 'k', counts: $counts);
		$this->assertTrue($manifest->matches(key: 'k', counts: $counts));

		$fewer = $counts;
		$fewer[LeanListenerManifest::EVENTS[2]] = 2;
		$this->assertFalse($manifest->matches(key: 'k', counts: $fewer), 'the lean path misses a listener');
		$this->assertFalse($manifest->matches(key: 'k', counts: null), 'counts unknown');
		$this->assertFalse($manifest->matches(key: 'other', counts: $counts), 'another instance state');
	}//end testMatchesOnlyRecordedEqualCounts()

	/**
	 * Recording the same counts again writes nothing.
	 *
	 * @return void
	 */
	public function testRecordSkipsUnchangedCounts(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(['a' => 1]);
		$cache->expects($this->never())->method('set');

		(new LeanListenerManifest(cache: $cache))->record(key: 'k', counts: ['a' => 1]);
	}//end testRecordSkipsUnchangedCounts()

	/**
	 * A dispatcher without a listener listing gives no counts; one with it gives a count per event.
	 *
	 * @return void
	 */
	public function testSnapshotCountsListenersPerEvent(): void {
		$this->assertNull(LeanListenerManifest::snapshot(dispatcher: $this->createMock(IEventDispatcher::class)));

		$listing = new class {
			/**
			 * Two listeners for the created event, none otherwise.
			 *
			 * @param string $event The event name.
			 *
			 * @return array<int, callable>
			 */
			public function getListeners(string $event): array {
				if ($event === LeanListenerManifest::EVENTS[2]) {
					return [static fn () => null, static fn () => null];
				}

				return [];
			}
		};
		$dispatcher = new class ($listing) implements IEventDispatcher {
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

		$counts = LeanListenerManifest::snapshot(dispatcher: $dispatcher);
		$this->assertSame(
			[LeanListenerManifest::EVENTS[0] => 0, LeanListenerManifest::EVENTS[1] => 0, LeanListenerManifest::EVENTS[2] => 2],
			$counts
		);
	}//end testSnapshotCountsListenersPerEvent()

	/**
	 * Listener owners: a closure counts by its scope, an array callable by its object, a wrapped service
	 * listener by the class it names.
	 *
	 * @return void
	 */
	public function testOwnerNamesTheListenerClass(): void {
		$this->assertSame(self::class, LeanListenerManifest::owner(listener: static fn () => null));
		$this->assertSame(self::class, LeanListenerManifest::owner(listener: [$this, 'testOwnerNamesTheListenerClass']));
		$this->assertSame('Some\\Func', LeanListenerManifest::owner(listener: 'Some\\Func'));
		$this->assertSame('', LeanListenerManifest::owner(listener: 42));

		$wrapped = new class ('\\OCA\\Other\\Listener\\OnCreated') {
			/**
			 * @param string $class The listener class it stands for.
			 */
			public function __construct(private string $class) {
			}
		};
		$this->assertSame('OCA\\Other\\Listener\\OnCreated', LeanListenerManifest::owner(listener: $wrapped));
		$this->assertSame(\ArrayObject::class, LeanListenerManifest::owner(listener: new \ArrayObject()));
	}//end testOwnerNamesTheListenerClass()

	/**
	 * Only OpenRegister events with a listener from outside OpenRegister are reported.
	 *
	 * @return void
	 */
	public function testForeignEventsListsOpenRegisterEventsWithOtherListeners(): void {
		$this->assertNull(LeanListenerManifest::foreignEvents(dispatcher: $this->createMock(IEventDispatcher::class)));

		$symfony = new EventDispatcher();
		$own     = new class ('OCA\\OpenRegister\\Listener\\Own') {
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
		$other   = new class ('OCA\\Dossiq\\Listener\\Resolver') {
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
		$symfony->addListener('OCA\\OpenRegister\\Event\\ObjectCreatedEvent', $own);
		$symfony->addListener('OCA\\OpenRegister\\Service\\Flow\\Principal\\RegisterPrincipalResolversEvent', $own);
		$symfony->addListener('OCA\\OpenRegister\\Service\\Flow\\Principal\\RegisterPrincipalResolversEvent', $other);
		$symfony->addListener('OCP\\User\\Events\\UserDeletedEvent', $other);

		$this->assertSame(
			['OCA\\OpenRegister\\Service\\Flow\\Principal\\RegisterPrincipalResolversEvent'],
			LeanListenerManifest::foreignEvents(dispatcher: $this->wrapping(symfony: $symfony))
		);
	}//end testForeignEventsListsOpenRegisterEventsWithOtherListeners()

	/**
	 * The minimal boot is allowed only after a normal request recorded an empty list.
	 *
	 * @return void
	 */
	public function testNoForeignListenersOnlyForARecordedEmptyList(): void {
		$manifest = new LeanListenerManifest(cache: $this->memoryCache());
		$key      = LeanListenerManifest::foreignKey(appVersions: ['openregister' => '2.2.0', 'core' => '34.0.7']);
		$this->assertSame($key, LeanListenerManifest::foreignKey(appVersions: ['core' => '34.0.7', 'openregister' => '2.2.0']));
		$this->assertNotSame($key, LeanListenerManifest::key(appVersions: ['openregister' => '2.2.0', 'core' => '34.0.7']));

		$this->assertFalse($manifest->noForeignListeners(key: $key), 'nothing recorded yet');
		$manifest->recordForeign(key: $key, events: ['OCA\\OpenRegister\\Event\\ObjectCreatedEvent']);
		$this->assertFalse($manifest->noForeignListeners(key: $key));
		$manifest->recordForeign(key: $key, events: []);
		$this->assertTrue($manifest->noForeignListeners(key: $key));
	}//end testNoForeignListenersOnlyForARecordedEmptyList()

	/**
	 * A wrapped listener whose `class` is not a string has no owner that can be told.
	 *
	 * @return void
	 */
	public function testOwnerIsEmptyForANonStringWrappedClass(): void {
		$wrapped = new class (['OCA\\Other\\Listener']) {
			/**
			 * @param array<int, string> $class Not a class name.
			 */
			public function __construct(private array $class) {
			}
		};
		$this->assertSame('', LeanListenerManifest::owner(listener: $wrapped));
	}//end testOwnerIsEmptyForANonStringWrappedClass()

	/**
	 * Recording the same foreign-event list again writes nothing; a changed list is written with the TTL.
	 *
	 * @return void
	 */
	public function testRecordForeignSkipsAnUnchangedList(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->with('f')->willReturn(['OCA\\OpenRegister\\Event\\ObjectCreatedEvent']);
		$cache->expects($this->once())->method('set')->with('f', [], 86400);

		$manifest = new LeanListenerManifest(cache: $cache);
		$manifest->recordForeign(key: 'f', events: ['OCA\\OpenRegister\\Event\\ObjectCreatedEvent']);
		$manifest->recordForeign(key: 'f', events: []);
	}//end testRecordForeignSkipsAnUnchangedList()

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
	 * An in-memory ICache.
	 *
	 * @return ICache The cache.
	 */
	private function memoryCache(): ICache {
		$store = [];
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
