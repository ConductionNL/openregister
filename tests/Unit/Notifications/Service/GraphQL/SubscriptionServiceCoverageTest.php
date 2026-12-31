<?php

/**
 * SubscriptionService's APCu event buffer: what pushEvent() writes and what
 * eventsMatching() reads back.
 *
 * APCu is absent in the unit sandbox, so function_exists(), apcu_enabled(),
 * apcu_fetch(), apcu_store(), apcu_add(), apcu_inc() and apcu_delete() are shadowed in SubscriptionService's namespace
 * by doubles below backed by an in-memory store. They pass through to the real
 * functions unless a test switches the double on, so the sibling tests that
 * rely on APCu being absent are unaffected.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\GraphQL {

	use OCA\OpenRegister\Tests\Unit\Notifications\Service\GraphQL\SubscriptionApcu;

	/**
	 * Shadows function_exists() for SubscriptionService; passes through unless the APCu double is installed.
	 *
	 * @param string $function The function.
	 *
	 * @return bool
	 */
	function function_exists(string $function): bool {
		if ($function === 'apcu_enabled' && SubscriptionApcu::$installed === true) {
			return true;
		}

		return \function_exists($function);
	}//end function_exists()

	/**
	 * Shadows apcu_enabled() for SubscriptionService.
	 *
	 * @return bool
	 */
	function apcu_enabled(): bool {
		if (SubscriptionApcu::$installed === true) {
			return SubscriptionApcu::$enabled;
		}

		return \apcu_enabled();
	}//end apcu_enabled()

	/**
	 * Shadows apcu_fetch() for SubscriptionService.
	 *
	 * @param string $key The key.
	 *
	 * @return mixed
	 */
	function apcu_fetch(string $key): mixed {
		if (SubscriptionApcu::$installed === true) {
			return (SubscriptionApcu::$store[$key] ?? false);
		}

		return \apcu_fetch($key);
	}//end apcu_fetch()

	/**
	 * Shadows apcu_store() for SubscriptionService.
	 *
	 * @param string  $key   The key.
	 * @param mixed   $value The value.
	 * @param integer $ttl   The time to live.
	 *
	 * @return bool
	 */
	function apcu_store(string $key, mixed $value, int $ttl = 0): bool {
		if (SubscriptionApcu::$installed === true) {
			SubscriptionApcu::$store[$key] = $value;
			SubscriptionApcu::$ttls[$key]  = $ttl;
			return true;
		}

		return \apcu_store($key, $value, $ttl);
	}//end apcu_store()
	/**
	 * Shadows apcu_add() for SubscriptionService.
	 *
	 * @param string  $key   The key.
	 * @param mixed   $value The value.
	 * @param integer $ttl   The time to live.
	 *
	 * @return bool
	 */
	function apcu_add(string $key, mixed $value, int $ttl = 0): bool {
		if (SubscriptionApcu::$installed === true) {
			if (array_key_exists($key, SubscriptionApcu::$store) === true) {
				return false;
			}

			SubscriptionApcu::$store[$key] = $value;
			SubscriptionApcu::$ttls[$key]  = $ttl;
			return true;
		}

		return \apcu_add($key, $value, $ttl);
	}//end apcu_add()

	/**
	 * Shadows apcu_inc() for SubscriptionService; a missing key fails, as on older APCu.
	 *
	 * @param string    $key     The key.
	 * @param integer   $step    The step.
	 * @param bool|null $success Whether it counted.
	 *
	 * @return int|false
	 */
	function apcu_inc(string $key, int $step = 1, ?bool &$success = null): int|false {
		if (SubscriptionApcu::$installed === true) {
			if (is_int(SubscriptionApcu::$store[$key] ?? null) === false) {
				$success = false;
				return false;
			}

			SubscriptionApcu::$store[$key] += $step;
			$success = true;
			return SubscriptionApcu::$store[$key];
		}

		return \apcu_inc($key, $step, $success);
	}//end apcu_inc()

	/**
	 * Shadows apcu_delete() for SubscriptionService.
	 *
	 * @param string $key The key.
	 *
	 * @return bool
	 */
	function apcu_delete(string $key): bool {
		if (SubscriptionApcu::$installed === true) {
			$had = array_key_exists($key, SubscriptionApcu::$store);
			unset(SubscriptionApcu::$store[$key], SubscriptionApcu::$ttls[$key]);
			return $had;
		}

		return \apcu_delete($key);
	}//end apcu_delete()
}

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\GraphQL {

	// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

	use OCA\OpenRegister\Db\ObjectEntity;
	use OCA\OpenRegister\Db\Schema;
	use OCA\OpenRegister\Db\SchemaMapperInterface;
	use OCA\OpenRegister\Notifications\Service\GraphQL\EventStreamFilter;
	use OCA\OpenRegister\Notifications\Service\GraphQL\SubscriptionService;
	use OCA\OpenRegister\Service\Object\PermissionAsk;
	use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
	use PHPUnit\Framework\MockObject\MockObject;
	use PHPUnit\Framework\TestCase;
	use RuntimeException;

	/**
	 * What APCu offers SubscriptionService in the current test.
	 */
	final class SubscriptionApcu {

		/**
		 * Whether the double replaces APCu (function_exists('apcu_enabled') answers true).
		 *
		 * @var bool
		 */
		public static bool $installed = false;

		/**
		 * What apcu_enabled() answers while installed.
		 *
		 * @var bool
		 */
		public static bool $enabled = true;

		/**
		 * The stored values, by key.
		 *
		 * @var array<string, mixed>
		 */
		public static array $store = [];

		/**
		 * The TTL each key was stored with.
		 *
		 * @var array<string, int>
		 */
		public static array $ttls = [];

		/**
		 * Back to pass-through.
		 *
		 * @return void
		 */
		public static function reset(): void {
			self::$installed = false;
			self::$enabled   = true;
			self::$store     = [];
			self::$ttls      = [];
		}//end reset()
	}//end class

	/**
	 * Pins how events reach and leave the APCu buffer.
	 */
	#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Notifications\Service\GraphQL\SubscriptionService::class)]
	#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\GraphQL\EventStreamFilter::class)]
	#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
	#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
	#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
	final class SubscriptionServiceCoverageTest extends TestCase {

		private const SEQUENCE = 'openregister_graphql_events_seq';

		private const PREFIX = 'openregister_graphql_event_';

		/**
		 * Schema mapper mock.
		 *
		 * @var SchemaMapperInterface&MockObject
		 */
		private SchemaMapperInterface&MockObject $schemas;

		/**
		 * Permission check mock.
		 *
		 * @var PermissionCheckInterface&MockObject
		 */
		private PermissionCheckInterface&MockObject $permissions;

		/**
		 * Service under test.
		 *
		 * @var SubscriptionService
		 */
		private SubscriptionService $service;

		protected function setUp(): void {
			parent::setUp();
			SubscriptionApcu::reset();
			SubscriptionApcu::$installed = true;

			$this->schemas     = $this->createMock(SchemaMapperInterface::class);
			$this->permissions = $this->createMock(PermissionCheckInterface::class);
			$this->service     = new SubscriptionService($this->schemas, $this->permissions);
		}//end setUp()

		protected function tearDown(): void {
			SubscriptionApcu::reset();
			parent::tearDown();
		}//end tearDown()

		/**
		 * An object as the listener hands it over.
		 *
		 * @return ObjectEntity
		 */
		private function object(): ObjectEntity {
			$object = new ObjectEntity();
			$object->setUuid('obj-1');
			$object->setRegister('10');
			$object->setSchema('3');
			$object->setOwner('alice');
			$object->setObject(['title' => 'Melding']);

			return $object;
		}//end object()

		/**
		 * A buffered event.
		 *
		 * @param string   $id     The event id.
		 * @param int|null $schema The schema, or null for none.
		 * @param int|null $age    Seconds since the event, defaults to now.
		 *
		 * @return array<string, mixed>
		 */
		private function event(string $id, ?int $schema = null, int $age = 0): array {
			$object = ['uuid' => $id.'-obj', 'register' => 10];
			if ($schema !== null) {
				$object['schema'] = $schema;
			}

			return ['id' => $id, 'action' => 'create', 'timestamp' => (time() - $age), 'object' => $object];
		}//end event()

		/**
		 * Puts events in the buffer as consecutive pushes ending at the given sequence number.
		 *
		 * @param array<int, array<string, mixed>> $events The events, oldest first.
		 * @param int                              $newest The sequence number of the last one.
		 *
		 * @return void
		 */
		private function buffered(array $events, ?int $newest = null): void {
			$newest   = ($newest ?? count($events));
			$sequence = ($newest - count($events) + 1);
			foreach ($events as $event) {
				SubscriptionApcu::$store[self::PREFIX.$sequence] = $event;
				$sequence++;
			}

			SubscriptionApcu::$store[self::SEQUENCE] = $newest;
		}//end buffered()

		/**
		 * The buffered events with their sequence numbers, in sequence order.
		 *
		 * @return array<int, array<string, mixed>>
		 */
		private function bufferContents(): array {
			$events = [];
			foreach (SubscriptionApcu::$store as $key => $value) {
				if (str_starts_with($key, self::PREFIX) === true) {
					$events[(int) substr($key, strlen(self::PREFIX))] = $value;
				}
			}

			ksort($events);
			return $events;
		}//end bufferContents()

		public function testWithoutApcuNothingIsBuffered(): void {
			SubscriptionApcu::$installed = false;

			$this->service->pushEvent('create', $this->object());

			$this->assertSame([], SubscriptionApcu::$store);
		}//end testWithoutApcuNothingIsBuffered()

		public function testWithApcuDisabledNothingIsBuffered(): void {
			SubscriptionApcu::$enabled = false;

			$this->service->pushEvent('create', $this->object());

			$this->assertSame([], SubscriptionApcu::$store);
		}//end testWithApcuDisabledNothingIsBuffered()

		public function testASequenceApcuCannotCountBuffersNothing(): void {
			SubscriptionApcu::$store[self::SEQUENCE] = 'not-a-counter';

			$this->service->pushEvent('create', $this->object());

			$this->assertSame([self::SEQUENCE => 'not-a-counter'], SubscriptionApcu::$store);
		}//end testASequenceApcuCannotCountBuffersNothing()

		public function testACreateIsBufferedWithTheObjectAndItsData(): void {
			$before = time();
			$this->service->pushEvent('create', $this->object());

			$this->assertSame(1, SubscriptionApcu::$store[self::SEQUENCE]);
			$buffer = $this->bufferContents();
			$this->assertSame([1], array_keys($buffer));
			$event = $buffer[1];
			$this->assertSame(['id', 'action', 'timestamp', 'object'], array_keys($event));
			$this->assertStringStartsWith('gql_1_', $event['id']);
			$this->assertSame('create', $event['action']);
			$this->assertGreaterThanOrEqual($before, $event['timestamp']);
			$this->assertSame(
				[
					'uuid' => 'obj-1',
					'register' => '10',
					'schema' => '3',
					'owner' => 'alice',
					'data' => ['id' => 'obj-1', 'title' => 'Melding'],
				],
				$event['object']
			);
			$this->assertSame(300, SubscriptionApcu::$ttls[self::PREFIX.'1']);
		}//end testACreateIsBufferedWithTheObjectAndItsData()

		public function testADeleteIsBufferedWithoutTheObjectData(): void {
			$this->service->pushEvent('delete', $this->object());

			$event = $this->bufferContents()[1];
			$this->assertSame('delete', $event['action']);
			$this->assertArrayNotHasKey('data', $event['object']);
			$this->assertSame('obj-1', $event['object']['uuid']);
		}//end testADeleteIsBufferedWithoutTheObjectData()

		public function testAPushWritesOnlyItsOwnEvent(): void {
			$this->buffered([$this->event('old')], 41);
			$stored = SubscriptionApcu::$store[self::PREFIX.'41'];

			$this->service->pushEvent('update', $this->object());

			$this->assertSame(42, SubscriptionApcu::$store[self::SEQUENCE]);
			$this->assertSame($stored, SubscriptionApcu::$store[self::PREFIX.'41']);
			$this->assertStringStartsWith('gql_42_', SubscriptionApcu::$store[self::PREFIX.'42']['id']);
			$this->assertSame('update', SubscriptionApcu::$store[self::PREFIX.'42']['action']);
		}//end testAPushWritesOnlyItsOwnEvent()

		public function testTwoPushesGetDistinctOrderedSlots(): void {
			$this->permissions->method('hasPermission')->willReturn(true);
			$this->service->pushEvent('create', $this->object());
			$this->service->pushEvent('update', $this->object());

			$events = $this->service->eventsMatching(new EventStreamFilter());

			$this->assertSame(['create', 'update'], array_column($events, 'action'));
			$this->assertNotSame($events[0]['id'], $events[1]['id']);
		}//end testTwoPushesGetDistinctOrderedSlots()

		public function testEventsOlderThanFiveMinutesAreNotReturned(): void {
			$this->buffered([$this->event('stale', null, 301), $this->event('fresh', null, 10)]);

			$this->assertSame(['fresh'], array_column($this->service->eventsMatching(new EventStreamFilter()), 'id'));
		}//end testEventsOlderThanFiveMinutesAreNotReturned()

		public function testTheBufferIsCappedAtAThousandEvents(): void {
			$this->permissions->method('hasPermission')->willReturn(true);
			$events = [];
			for ($i = 0; $i < 1000; $i++) {
				$events[] = $this->event('e'.$i);
			}

			$this->buffered($events);

			$this->service->pushEvent('create', $this->object());

			$buffer = $this->bufferContents();
			$this->assertCount(1000, $buffer);
			$this->assertArrayNotHasKey(1, $buffer);
			$this->assertSame('e1', $buffer[2]['id']);
			$this->assertSame('obj-1', $buffer[1001]['object']['uuid']);

			$returned = $this->service->eventsMatching(new EventStreamFilter());
			$this->assertCount(1000, $returned);
			$this->assertSame('e1', $returned[0]['id']);
		}//end testTheBufferIsCappedAtAThousandEvents()

		public function testAnEmptyBufferMatchesNothing(): void {
			$this->schemas->expects($this->never())->method('find');

			$this->assertSame([], $this->service->eventsMatching(new EventStreamFilter()));

			SubscriptionApcu::$store[self::SEQUENCE] = 0;
			$this->assertSame([], $this->service->eventsMatching(new EventStreamFilter()));
		}//end testAnEmptyBufferMatchesNothing()

		public function testAClientResumesAfterItsLastEvent(): void {
			$this->permissions->method('hasPermission')->willReturn(true);
			$this->service->pushEvent('create', $this->object());
			$this->service->pushEvent('update', $this->object());
			$this->service->pushEvent('delete', $this->object());
			$first = $this->service->eventsMatching(new EventStreamFilter());

			$after = $this->service->eventsMatching(new EventStreamFilter($first[0]['id']));

			$this->assertSame(['update', 'delete'], array_column($after, 'action'));
		}//end testAClientResumesAfterItsLastEvent()

		public function testALastIdWhoseSlotHoldsAnotherEventMatchesNothing(): void {
			$this->buffered([$this->event('gql_1_other'), $this->event('gql_2_x')]);

			$this->assertSame([], $this->service->eventsMatching(new EventStreamFilter('gql_1_gone')));
		}//end testALastIdWhoseSlotHoldsAnotherEventMatchesNothing()

		public function testWithApcuDisabledNothingMatches(): void {
			SubscriptionApcu::$enabled = false;
			$this->buffered([$this->event('e1')]);

			$this->assertSame([], $this->service->eventsMatching(new EventStreamFilter()));
		}//end testWithApcuDisabledNothingMatches()

		public function testOnlyEventsAfterTheLastIdOnReadableSchemasAreReturned(): void {
			$readable   = new Schema();
			$unreadable = new Schema();
			$this->buffered(
				[
					$this->event('e1', 1),
					$this->event('e2', 1),
					$this->event('e3', 2),
					$this->event('e4'),
					$this->event('e5', 3),
				]
			);

			$this->schemas->expects($this->exactly(3))
				->method('find')
				->willReturnCallback(
					static function (int $id) use ($readable, $unreadable): Schema {
						return match ($id) {
							1 => $readable,
							2 => $unreadable,
							default => throw new RuntimeException('schema gone'),
						};
					}
				);
			$this->permissions->expects($this->exactly(2))
				->method('hasPermission')
				->willReturnCallback(static fn (PermissionAsk $ask): bool => $ask->schema === $readable && $ask->action === 'read');

			$events = $this->service->eventsMatching(new EventStreamFilter('e1'));

			$this->assertSame(['e2', 'e4'], array_column($events, 'id'));
		}//end testOnlyEventsAfterTheLastIdOnReadableSchemasAreReturned()
	}//end class
}
