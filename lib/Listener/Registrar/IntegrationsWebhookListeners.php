<?php

/**
 * IntegrationsWebhookListeners: the webhook delivery listener slot of the Integrations area.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Registrar;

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
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The webhook delivery slot of the Integrations area: one listener on every
 * object, register and schema change event.
 *
 * IntegrationsListenerRegistrar::webhookDelivery() builds it with new and
 * calls webhookDelivery() at the slot's position, so the pinned listener
 * order (ListenerRegistrationOrderGoldenTest) is unchanged.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class IntegrationsWebhookListeners {

	/**
	 * Every event WebhookEventListener::extractPayload() handles, in registration order.
	 *
	 * @var list<class-string>
	 */
	private const EVENTS = [
		ObjectCreatedEvent::class,
		ObjectUpdatedEvent::class,
		ObjectDeletedEvent::class,
		RegisterCreatedEvent::class,
		RegisterUpdatedEvent::class,
		RegisterDeletedEvent::class,
		SchemaCreatedEvent::class,
		SchemaUpdatedEvent::class,
		SchemaDeletedEvent::class,
	];

	/**
	 * Webhook delivery on object, register and schema changes.
	 *
	 * OPS-2: registered for EVERY event the listener's extractPayload() handles,
	 * not just create; otherwise update, delete, register and schema webhooks
	 * silently never deliver.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
	 */
	public function webhookDelivery(IRegistrationContext $context): void {
		foreach (self::EVENTS as $event) {
			$context->registerEventListener($event, WebhookDeliveryListenerInterface::class);
		}
	}//end webhookDelivery()

	/**
	 * Webhook delivery on lock, unlock, revert, and creation, entering and leaving a geo-fence.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
	 */
	public function objectStateWebhooks(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectLockedEvent::class, WebhookDeliveryListenerInterface::class);
		$context->registerEventListener(ObjectUnlockedEvent::class, WebhookDeliveryListenerInterface::class);
		$context->registerEventListener(ObjectRevertedEvent::class, WebhookDeliveryListenerInterface::class);
		$context->registerEventListener(ObjectCreatedInGeoFenceEvent::class, WebhookDeliveryListenerInterface::class);
		$context->registerEventListener(ObjectEnteredGeoFenceEvent::class, WebhookDeliveryListenerInterface::class);
		$context->registerEventListener(ObjectExitedGeoFenceEvent::class, WebhookDeliveryListenerInterface::class);
	}//end objectStateWebhooks()
}//end class
