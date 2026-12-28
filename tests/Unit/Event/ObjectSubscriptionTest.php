<?php

/**
 * ObjectSubscription carries the parameters of ObjectEventSubscription::subscribe() as one value.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectSubscription;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The defaults are those of subscribe(), and every value given is kept as given.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
#[CoversClass(ObjectSubscription::class)]
final class ObjectSubscriptionTest extends TestCase {

	/**
	 * Without filters or priority the subscription covers every register and schema in the default slot.
	 *
	 * @return void
	 */
	public function testTheDefaultsCoverEverythingInTheDefaultSlot(): void {
		$subscription = new ObjectSubscription(event: ObjectCreatedEvent::class, listener: 'Some\\Listener');

		self::assertSame(ObjectCreatedEvent::class, $subscription->event);
		self::assertSame('Some\\Listener', $subscription->listener);
		self::assertNull($subscription->registers);
		self::assertNull($subscription->schemas);
		self::assertNull($subscription->priority);
	}//end testTheDefaultsCoverEverythingInTheDefaultSlot()

	/**
	 * Every value given is kept as given.
	 *
	 * @return void
	 */
	public function testEveryValueGivenIsKept(): void {
		$subscription = new ObjectSubscription(
			event: ObjectCreatedEvent::class, listener: 'Some\\Listener', registers: ['r1'], schemas: ['s1', '7'], priority: -5
		);

		self::assertSame(['r1'], $subscription->registers);
		self::assertSame(['s1', '7'], $subscription->schemas);
		self::assertSame(-5, $subscription->priority);
	}//end testEveryValueGivenIsKept()
}//end class
