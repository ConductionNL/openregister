<?php

/**
 * IntegrationsListenerRegistrar: the event listeners of the Integrations area, one slot per position.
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
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialSecretPurgeListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffQueueDrainListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafScriptListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookDeliveryListenerInterface;
use OCP\App\Events\AppEnableEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;

/**
 * Subscribes the Integrations area's listeners, one public slot per position.
 *
 * Listeners on one event run in the order they were registered, and that
 * order is pinned (ListenerRegistrationOrderGoldenTest). So Integrations does
 * not register its listeners in a block of its own: each slot holds the lines
 * of one position, and the registrar that owns the ordered list calls the slot
 * exactly where those lines stood.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class IntegrationsListenerRegistrar {

	/**
	 * The object, register and schema changes that deliver webhooks, in registration order.
	 */
	private const WEBHOOK_DELIVERY_EVENTS = [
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
	public static function webhookDelivery(IRegistrationContext $context): void {
		foreach (self::WEBHOOK_DELIVERY_EVENTS as $event) {
			$context->registerEventListener($event, WebhookDeliveryListenerInterface::class);
		}
	}//end webhookDelivery()

	/**
	 * Remove a brokered credential's stored secret when its object is deleted by any route.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/credential-delete-purges-secret/specs/credential-broker/spec.md#requirement-deleting-a-credential-by-any-route-removes-its-stored-secret
	 */
	public static function credentialSecretPurge(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectDeletedEvent::class, CredentialSecretPurgeListenerInterface::class);
	}//end credentialSecretPurge()

	/**
	 * Webhook delivery on lock, unlock and revert.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
	 */
	public static function objectStateWebhooks(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectLockedEvent::class, WebhookDeliveryListenerInterface::class);
		$context->registerEventListener(ObjectUnlockedEvent::class, WebhookDeliveryListenerInterface::class);
		$context->registerEventListener(ObjectRevertedEvent::class, WebhookDeliveryListenerInterface::class);
	}//end objectStateWebhooks()

	/**
	 * The queue-mode handoff drain (ADR-051): on schema save and on app enable a provider may have appeared.
	 *
	 * The fallback HandoffQueueDrainJob catches the rest.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listeners-must-be-registered-in-applicationphp-via-registereventlistener
	 */
	public static function handoffQueueDrain(IRegistrationContext $context): void {
		$context->registerEventListener(SchemaCreatedEvent::class, HandoffQueueDrainListenerInterface::class);
		$context->registerEventListener(SchemaUpdatedEvent::class, HandoffQueueDrainListenerInterface::class);
		$context->registerEventListener(AppEnableEvent::class, HandoffQueueDrainListenerInterface::class);
	}//end handoffQueueDrain()

	/**
	 * The leaf script: enqueues each providing app's `leaves` bundle on pages that render cross-app leaves.
	 *
	 * IntegrationGlobalScriptListener installs the shared integration registry
	 * on every page; this is the other half, without which a cross-app leaf
	 * reaches discovery and renders nothing (measured 2026-09-04).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listeners-must-be-registered-in-applicationphp-via-registereventlistener
	 */
	public static function leafScript(IRegistrationContext $context): void {
		$context->registerEventListener(BeforeTemplateRenderedEvent::class, LeafScriptListenerInterface::class);
	}//end leafScript()
}//end class
