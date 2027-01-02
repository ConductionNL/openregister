<?php

/**
 * Tests for filtered object-event subscription.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Event\ObjectSubscription;
use OCA\OpenRegister\Listener\ObjectEventProxyListener;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Counting stand-in for a subscribed listener.
 *
 * @template-implements IEventListener<Event>
 */
final class SpyObjectListener implements IEventListener {

	/**
	 * How many times this listener was invoked.
	 *
	 * @var integer
	 */
	public int $calls = 0;

	/**
	 * Record an invocation.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 */
	public function handle(Event $event): void {
		$this->calls++;

	}//end handle()
}//end class

/**
 * Covers the numeric-declaration defect: a register/schema declared by id must
 * actually MATCH, not merely stop crashing.
 *
 * The regression these tests pin is two-layered, and only the second layer is
 * about behaviour. `normalise()` deduplicated through array keys, so PHP
 * coerced the numeric-string key `'62'` to `int 62`, and `strtolower(int)`
 * under `strict_types` is a fatal `TypeError` — every object write returned a
 * 500. Casting the keys back to string stops the crash but is NOT the fix on
 * its own: a numeric token would then be resolved as a slug, match no row, and
 * the listener would silently never fire. Proving "no longer 500s" would pass
 * against a completely dead listener, so every test here that matters asserts
 * an INVOCATION.
 */
class ObjectEventSubscriptionTest extends TestCase {

	/**
	 * The subscribed listener spy.
	 *
	 * @var SpyObjectListener
	 */
	private SpyObjectListener $spy;

	/**
	 * The proxy under test.
	 *
	 * @var ObjectEventProxyListener
	 */
	private ObjectEventProxyListener $proxy;

	/**
	 * Build a proxy whose container resolves the spy and whose filter is on.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		ObjectEventSubscription::reset();

		$this->spy = new SpyObjectListener();

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) {
				if ($id === SpyObjectListener::class) {
					return $this->spy;
				}

				throw new \RuntimeException('unexpected service ' . $id);
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('on');

		$this->proxy = new ObjectEventProxyListener(
			$container,
			$appConfig,
			$this->createMock(ICacheFactory::class),
			$this->createMock(LoggerInterface::class)
		);

	}//end setUp()

	/**
	 * Drop declarations so one test cannot leak into the next.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ObjectEventSubscription::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * Declare a subscription through the boot-time entry point.
	 *
	 * @param array<int,string>|null $registers Register tokens.
	 * @param array<int,string>|null $schemas Schema tokens.
	 *
	 * @return void
	 */
	private function declare(?array $registers = null, ?array $schemas = null): void {
		ObjectEventSubscription::subscribe(
			dispatcher: $this->createMock(IEventDispatcher::class),
			event: ObjectCreatedEvent::class,
			listener: SpyObjectListener::class,
			registers: $registers,
			schemas: $schemas
		);

	}//end declare()

	/**
	 * Dispatch a create event for an object in the given register/schema.
	 *
	 * Both are written as the ids the entity actually carries, which is what
	 * `MagicMapper` stores.
	 *
	 * @param string $register Register id.
	 * @param string $schema Schema id.
	 *
	 * @return void
	 */
	private function dispatch(string $register, string $schema): void {
		$object = new ObjectEntity();
		$object->setRegister($register);
		$object->setSchema($schema);

		$this->proxy->handle(new ObjectCreatedEvent($object));

	}//end dispatch()

	/**
	 * A schema declared by numeric id INVOKES the listener.
	 *
	 * This is the positive control for the whole numeric-token path. Without
	 * token classification the id would be resolved as a slug, match nothing,
	 * and this assertion would read 0.
	 *
	 * @return void
	 */
	public function testNumericSchemaIdDeclarationInvokesListener(): void {
		$this->declare(schemas: ['62']);

		$this->dispatch(register: '17', schema: '62');

		$this->assertSame(1, $this->spy->calls, 'A schema declared by id must invoke the listener.');

	}//end testNumericSchemaIdDeclarationInvokesListener()

	/**
	 * A register declared by numeric id INVOKES the listener.
	 *
	 * @return void
	 */
	public function testNumericRegisterIdDeclarationInvokesListener(): void {
		$this->declare(registers: ['17']);

		$this->dispatch(register: '17', schema: '62');

		$this->assertSame(1, $this->spy->calls, 'A register declared by id must invoke the listener.');

	}//end testNumericRegisterIdDeclarationInvokesListener()

	/**
	 * A numeric declaration still SKIPS an object it does not name.
	 *
	 * The complement of the positive control: a filter that invoked everything
	 * would also pass the two tests above.
	 *
	 * @return void
	 */
	public function testNumericIdDeclarationSkipsOtherSchema(): void {
		$this->declare(schemas: ['62']);

		$this->dispatch(register: '17', schema: '999');

		$this->assertSame(0, $this->spy->calls, 'A schema declared by id must not invoke for another schema.');

	}//end testNumericIdDeclarationSkipsOtherSchema()

	/**
	 * Both filters must pass when register and schema are both declared by id.
	 *
	 * @return void
	 */
	public function testNumericRegisterAndSchemaMustBothMatch(): void {
		$this->declare(registers: ['17'], schemas: ['62']);

		$this->dispatch(register: '18', schema: '62');

		$this->assertSame(0, $this->spy->calls, 'A non-matching register must veto a matching schema.');

	}//end testNumericRegisterAndSchemaMustBothMatch()

	/**
	 * Dispatching a numeric declaration does not raise a TypeError.
	 *
	 * The original crash: `array_keys()` handed back `int 62`, and
	 * `strtolower(int)` is fatal under `strict_types`. Kept as an explicit
	 * regression pin so the 500 cannot come back silently behind the
	 * behavioural assertions above.
	 *
	 * @return void
	 */
	public function testNumericDeclarationDoesNotRaiseTypeError(): void {
		$this->declare(registers: ['17'], schemas: ['62']);

		$this->dispatch(register: '17', schema: '62');

		$this->assertSame(1, $this->spy->calls);

	}//end testNumericDeclarationDoesNotRaiseTypeError()

	/**
	 * Numeric tokens survive normalisation as strings.
	 *
	 * @return void
	 */
	public function testNumericTokensAreStoredAsStrings(): void {
		$this->declare(schemas: ['62', '62', '7']);

		$subscriptions = ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class);

		$this->assertCount(1, $subscriptions);
		$this->assertSame(['62', '7'], $subscriptions[0]['schemas']);

		foreach ($subscriptions[0]['schemas'] as $token) {
			$this->assertIsString($token, 'A numeric token must not be coerced to int by the dedup.');
		}

	}//end testNumericTokensAreStoredAsStrings()

	/**
	 * Id tokens are kept out of the slug-resolution list.
	 *
	 * Sending an id to `findIdsBySlugs()` cannot match and only widens the
	 * query the mechanism exists to keep bounded.
	 *
	 * @return void
	 */
	public function testIdTokensAreExcludedFromSlugResolution(): void {
		$this->declare(registers: ['17', 'procest'], schemas: ['62', 'bezwaar']);

		$this->assertSame(['procest'], ObjectEventSubscription::declaredRegisterTokens());
		$this->assertSame(['bezwaar'], ObjectEventSubscription::declaredSchemaTokens());

	}//end testIdTokensAreExcludedFromSlugResolution()

	/**
	 * Token classification treats only unsigned digit runs as ids.
	 *
	 * @return void
	 */
	public function testIsIdTokenClassification(): void {
		$this->assertTrue(ObjectEventSubscription::isIdToken('62'));
		$this->assertTrue(ObjectEventSubscription::isIdToken('0'));
		$this->assertFalse(ObjectEventSubscription::isIdToken('bezwaar'));
		$this->assertFalse(ObjectEventSubscription::isIdToken('-1'));
		$this->assertFalse(ObjectEventSubscription::isIdToken('1.5'));
		$this->assertFalse(ObjectEventSubscription::isIdToken('1e3'));
		$this->assertFalse(ObjectEventSubscription::isIdToken('123abc'));

	}//end testIsIdTokenClassification()

	/**
	 * The subscription count is the observable invariant.
	 *
	 * An app whose guard fell back to unfiltered registration contributes
	 * nothing here, which is what makes a silent fallback detectable.
	 *
	 * @return void
	 */
	public function testSubscriptionCountIsObservable(): void {
		$this->assertSame(0, ObjectEventSubscription::subscriptionCount());

		$this->declare(schemas: ['62']);
		$this->declare(schemas: ['63']);

		$this->assertSame(2, ObjectEventSubscription::subscriptionCount());
		$this->assertSame(
			[ObjectCreatedEvent::class => [SpyObjectListener::class, SpyObjectListener::class]],
			ObjectEventSubscription::subscribedListeners()
		);

	}//end testSubscriptionCountIsObservable()

	/**
	 * `subscribe()` registers the shared proxy exactly once per event class.
	 *
	 * @return void
	 */
	public function testSubscribeRegistersProxyOncePerEvent(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())
			->method('addServiceListener')
			->with(ObjectCreatedEvent::class, ObjectEventProxyListener::class);

		foreach (['62', '63', '64'] as $schema) {
			ObjectEventSubscription::subscribe(
				dispatcher: $dispatcher,
				event: ObjectCreatedEvent::class,
				listener: SpyObjectListener::class,
				schemas: [$schema]
			);
		}

	}//end testSubscribeRegistersProxyOncePerEvent()

	/**
	 * Without a priority, subscribe() keeps the single default-slot proxy and
	 * registers no priority slot.
	 *
	 * @return void
	 */
	public function testSubscribeWithoutPriorityKeepsTheDefaultSlot(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('addServiceListener');
		$dispatcher->expects($this->never())->method('addListener');

		ObjectEventSubscription::subscribe(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: SpyObjectListener::class
		);

		$this->assertCount(1, ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class));
		$this->assertSame([], ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class, 10));

	}//end testSubscribeWithoutPriorityKeepsTheDefaultSlot()

	/**
	 * A priority registers one slot per event and priority at that priority,
	 * and never the default-slot proxy.
	 *
	 * @return void
	 */
	public function testSubscribeWithPriorityRegistersOneSlotPerEventAndPriority(): void {
		$registered = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('addListener');
		$dispatcher->method('addServiceListener')->willReturnCallback(
			function (string $event, string $listener, int $priority) use (&$registered): void {
				$registered[] = [$event, $listener, $priority];
			}
		);

		foreach ([10, 10, -5] as $priority) {
			ObjectEventSubscription::subscribe(
				dispatcher: $dispatcher,
				event: ObjectCreatedEvent::class,
				listener: SpyObjectListener::class,
				priority: $priority
			);
		}

		$this->assertSame(
			[
				[ObjectCreatedEvent::class, ObjectEventSubscription::SLOT_LISTENER, 10],
				[ObjectCreatedEvent::class, ObjectEventSubscription::SLOT_LISTENER, -5],
			],
			$registered
		);
		$this->assertSame(ObjectEventSubscription::class, ObjectEventSubscription::SLOT_LISTENER);
		$this->assertCount(2, ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class, 10));
		$this->assertCount(1, ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class, -5));
		$this->assertSame(
			expected: [],
			actual: ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class),
			message: 'A prioritised subscription must not join the default slot.'
		);
		$this->assertSame(3, ObjectEventSubscription::subscriptionCount());

	}//end testSubscribeWithPriorityRegistersOneSlotPerEventAndPriority()

	/**
	 * The typed form joins the default slot without a priority and a slot of its own with one.
	 *
	 * @return void
	 */
	public function testSubscribeToJoinsTheSlotItsPriorityNames(): void {
		$registered = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('addServiceListener')->willReturnCallback(
			function (string $event, string $listener, int $priority=0) use (&$registered): void {
				$registered[] = [$event, $listener, $priority];
			}
		);

		ObjectEventSubscription::subscribeTo(
			dispatcher: $dispatcher,
			subscription: (new ObjectSubscription(event: ObjectCreatedEvent::class, listener: SpyObjectListener::class))->forSchemas(schemas: ['62'])
		);
		ObjectEventSubscription::subscribeTo(
			dispatcher: $dispatcher,
			subscription: (new ObjectSubscription(event: ObjectCreatedEvent::class, listener: SpyObjectListener::class))->atPriority(priority: 10)
		);

		$this->assertSame(
			[
				[ObjectCreatedEvent::class, ObjectEventProxyListener::class, 0],
				[ObjectCreatedEvent::class, ObjectEventSubscription::SLOT_LISTENER, 10],
			],
			$registered
		);
		$this->assertSame(
			[['listener' => SpyObjectListener::class, 'registers' => null, 'schemas' => ['62']]],
			ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class)
		);
		$this->assertCount(1, ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class, 10));
	}//end testSubscribeToJoinsTheSlotItsPriorityNames()

	/**
	 * The deprecated subscribe() records the same subscriptions as the typed form.
	 *
	 * @return void
	 */
	public function testTheDeprecatedSubscribeRecordsWhatTheTypedFormRecords(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		ObjectEventSubscription::subscribe(
			dispatcher: $dispatcher,
			event: ObjectCreatedEvent::class,
			listener: SpyObjectListener::class,
			registers: ['r'],
			schemas: ['s'],
			priority: 5
		);
		$wrapped = ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class, 5);

		ObjectEventSubscription::reset();
		ObjectEventSubscription::subscribeTo(
			dispatcher: $dispatcher,
			subscription: (new ObjectSubscription(event: ObjectCreatedEvent::class, listener: SpyObjectListener::class))
				->forRegisters(registers: ['r'])
				->forSchemas(schemas: ['s'])
				->atPriority(priority: 5)
		);

		$this->assertNotSame([], $wrapped);
		$this->assertSame($wrapped, ObjectEventSubscription::subscriptionsFor(ObjectCreatedEvent::class, 5));
	}//end testTheDeprecatedSubscribeRecordsWhatTheTypedFormRecords()

	/**
	 * The proxy runs a priority slot's subscriptions from handleAt() only:
	 * handle() (the default slot) and another priority leave them alone.
	 *
	 * @return void
	 */
	public function testProxyRunsAPrioritySlotOnlyFromThatSlot(): void {
		ObjectEventSubscription::subscribe(
			dispatcher: $this->createMock(IEventDispatcher::class),
			event: ObjectCreatedEvent::class,
			listener: SpyObjectListener::class,
			schemas: ['62'],
			priority: 10
		);

		$object = new ObjectEntity();
		$object->setRegister('17');
		$object->setSchema('62');
		$event = new ObjectCreatedEvent($object);

		$this->proxy->handle($event);
		$this->proxy->handleAt($event, 5);
		$this->assertSame(0, $this->spy->calls, 'Only the slot the subscription was declared in may run it.');

		$this->proxy->handleAt($event, 10);
		$this->assertSame(1, $this->spy->calls);

		$other = new ObjectEntity();
		$other->setRegister('17');
		$other->setSchema('999');
		$this->proxy->handleAt(new ObjectCreatedEvent($other), 10);
		$this->assertSame(1, $this->spy->calls, 'A priority slot still filters by schema.');

	}//end testProxyRunsAPrioritySlotOnlyFromThatSlot()

	/**
	 * The slot listener runs each slot in the dispatcher's order, highest
	 * priority first, and starts again on a second dispatch of the same event.
	 *
	 * @return void
	 */
	public function testSlotListenerRunsTheSlotsInPriorityOrder(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		foreach ([-5, 10] as $priority) {
			ObjectEventSubscription::subscribe(
				dispatcher: $dispatcher,
				event: ObjectCreatedEvent::class,
				listener: SpyObjectListener::class,
				schemas: [(string) (100 + $priority)],
				priority: $priority
			);
		}

		$object = new ObjectEntity();
		$object->setRegister('17');
		$object->setSchema('110');
		$event = new ObjectCreatedEvent($object);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectEventSubscription::PROXY_LISTENER)->willReturn($this->proxy);
		$slot = new ObjectEventSubscription(container: $container);

		$slot->handle($event);
		$this->assertSame(1, $this->spy->calls, 'The first call is the priority-10 slot.');
		$slot->handle($event);
		$this->assertSame(1, $this->spy->calls, 'The second call is the priority -5 slot, declared for another schema.');
		$slot->handle($event);
		$this->assertSame(2, $this->spy->calls, 'A second dispatch starts again at the highest slot.');
		$slot->handle(new ObjectUpdatingEvent($object, $object));
		$this->assertSame(2, $this->spy->calls, 'An event without a slot runs nothing.');

	}//end testSlotListenerRunsTheSlotsInPriorityOrder()

	/**
	 * A prioritised subscription's slug filters take part in slug resolution.
	 *
	 * @return void
	 */
	public function testPrioritisedSlugsAreDeclaredForResolution(): void {
		ObjectEventSubscription::subscribe(
			dispatcher: $this->createMock(IEventDispatcher::class),
			event: ObjectCreatedEvent::class,
			listener: SpyObjectListener::class,
			registers: ['dossiq'],
			schemas: ['case'],
			priority: 10
		);

		$this->assertSame(['dossiq'], ObjectEventSubscription::declaredRegisterTokens());
		$this->assertSame(['case'], ObjectEventSubscription::declaredSchemaTokens());
		$this->assertSame([ObjectCreatedEvent::class => [SpyObjectListener::class]], ObjectEventSubscription::subscribedListeners());

	}//end testPrioritisedSlugsAreDeclaredForResolution()

	/**
	 * A declaration of neither register nor schema still means "all".
	 *
	 * @return void
	 */
	public function testUndeclaredSubscriptionInvokesForEverything(): void {
		$this->declare();

		$this->dispatch(register: '999', schema: '999');

		$this->assertSame(1, $this->spy->calls, 'Declaring nothing must still mean all.');

	}//end testUndeclaredSubscriptionInvokesForEverything()

	/**
	 * A pre-update event is filtered by the schema of the object being written.
	 *
	 * ObjectUpdatingEvent has getNewObject() and no getObject(). Before the
	 * proxy read getNewObject(), this event was undecidable and the listener
	 * ran for every update in every register.
	 *
	 * @return void
	 */
	public function testUpdatingEventSkipsOtherSchema(): void {
		$this->declareUpdating(schemas: ['62']);

		$this->dispatchUpdating(register: '17', schema: '999');

		$this->assertSame(0, $this->spy->calls, 'A pre-update listener declared for one schema must not run for another.');

	}//end testUpdatingEventSkipsOtherSchema()

	/**
	 * A pre-update event still reaches a listener declared for its schema.
	 *
	 * The positive control for the test above: a proxy that skipped every
	 * update would pass that one too.
	 *
	 * @return void
	 */
	public function testUpdatingEventInvokesDeclaredSchema(): void {
		$this->declareUpdating(schemas: ['62']);

		$this->dispatchUpdating(register: '17', schema: '62');

		$this->assertSame(1, $this->spy->calls, 'A pre-update listener must run for the schema it declared.');

	}//end testUpdatingEventInvokesDeclaredSchema()

	/**
	 * Declare a subscription to the pre-update event.
	 *
	 * @param array<int,string>|null $schemas Schema tokens.
	 *
	 * @return void
	 */
	private function declareUpdating(?array $schemas = null): void {
		ObjectEventSubscription::subscribe(
			dispatcher: $this->createMock(IEventDispatcher::class),
			event: ObjectUpdatingEvent::class,
			listener: SpyObjectListener::class,
			registers: null,
			schemas: $schemas
		);

	}//end declareUpdating()

	/**
	 * Dispatch a real pre-update event for an object in the given register/schema.
	 *
	 * @param string $register Register id.
	 * @param string $schema Schema id.
	 *
	 * @return void
	 */
	private function dispatchUpdating(string $register, string $schema): void {
		$object = new ObjectEntity();
		$object->setRegister($register);
		$object->setSchema($schema);

		$this->proxy->handle(new ObjectUpdatingEvent($object, null));

	}//end dispatchUpdating()
}//end class
