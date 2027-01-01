<?php

/**
 * The webhook delivery slots of the Integrations listener registrar.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Listener\Registrar;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedInGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectEnteredGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectExitedGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectLockedEvent;
use OCA\OpenRegister\Event\ObjectRevertedEvent;
use OCA\OpenRegister\Event\ObjectUnlockedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookDeliveryListenerInterface;
use OCA\OpenRegister\Listener\Registrar\IntegrationsWebhookListeners;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\Registrar\IntegrationsWebhookListeners::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class IntegrationsWebhookListenersTest extends TestCase {

	/**
	 * The events a slot registers the webhook delivery listener on, in order.
	 *
	 * @param callable $slot Called with the registration context.
	 *
	 * @return list<string>
	 */
	private function registered(callable $slot): array {
		$events  = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			function (string $event, string $listener) use (&$events): void {
				$this->assertSame(WebhookDeliveryListenerInterface::class, $listener);
				$events[] = $event;
			}
		);
		$slot($context);

		return $events;
	}//end registered()

	/**
	 * Delivery is wired to every object, register and schema change event, in the pinned order.
	 *
	 * @return void
	 */
	public function testDeliveryIsWiredToEveryChangeEventInOrder(): void {
		$events = $this->registered(static fn (IRegistrationContext $context) => (new IntegrationsWebhookListeners())->webhookDelivery(context: $context));

		$this->assertSame(
			[
				ObjectCreatedEvent::class,
				ObjectUpdatedEvent::class,
				ObjectDeletedEvent::class,
				RegisterCreatedEvent::class,
				RegisterUpdatedEvent::class,
				RegisterDeletedEvent::class,
				SchemaCreatedEvent::class,
				SchemaUpdatedEvent::class,
				SchemaDeletedEvent::class,
			],
			$events
		);
	}//end testDeliveryIsWiredToEveryChangeEventInOrder()

	/**
	 * Lock, unlock, revert and creation inside a geo-fence each deliver webhooks too.
	 *
	 * @return void
	 */
	public function testLockUnlockAndRevertAreWired(): void {
		$events = $this->registered(
			static fn (IRegistrationContext $context) => (new IntegrationsWebhookListeners())->objectStateWebhooks(context: $context)
		);

		$this->assertSame(
			[ObjectLockedEvent::class, ObjectUnlockedEvent::class, ObjectRevertedEvent::class, ObjectCreatedInGeoFenceEvent::class, ObjectEnteredGeoFenceEvent::class, ObjectExitedGeoFenceEvent::class],
			$events
		);
	}//end testLockUnlockAndRevertAreWired()
}//end class
