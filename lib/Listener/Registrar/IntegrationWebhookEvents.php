<?php

/**
 * IntegrationWebhookEvents: the events the webhook delivery listener is subscribed to.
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

/**
 * Names the two event lists the webhook delivery listener is registered for, in registration order.
 *
 * IntegrationsListenerRegistrar subscribes the listener to each event in the
 * order given here; that order is pinned by ListenerRegistrationOrderGoldenTest.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
 */
final class IntegrationWebhookEvents {

	/**
	 * The object, register and schema create, update and delete events.
	 *
	 * OPS-2: every event the listener's extractPayload() handles, not just
	 * create; otherwise update, delete, register and schema webhooks never deliver.
	 *
	 * @return list<class-string> The event classes, in registration order.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
	 */
	public static function entityChanges(): array {
		return [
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
	}//end entityChanges()

	/**
	 * The object lock, unlock and revert events.
	 *
	 * @return list<class-string> The event classes, in registration order.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
	 */
	public static function objectStateChanges(): array {
		return [
			ObjectLockedEvent::class,
			ObjectUnlockedEvent::class,
			ObjectRevertedEvent::class,
		];
	}//end objectStateChanges()
}//end class
