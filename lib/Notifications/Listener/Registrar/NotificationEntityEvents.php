<?php

/**
 * NotificationEntityEvents: the entity event classes the Notifications listeners are registered on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Notifications\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Listener\Registrar;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;

/**
 * Named lists of event classes, in the order their listeners must be registered.
 *
 * NotificationsListenerRegistrar loops over these lists, so it names its
 * listeners and leaves the event classes to this one place.
 */
final class NotificationEntityEvents {

	/**
	 * A stored object was created, updated or deleted.
	 *
	 * @var list<class-string> The event classes, in registration order.
	 */
	public const OBJECT_CHANGES = [
		ObjectCreatedEvent::class,
		ObjectUpdatedEvent::class,
		ObjectDeletedEvent::class,
	];

	/**
	 * A stored object was deleted (purged).
	 *
	 * @var list<class-string> The event classes, in registration order.
	 */
	public const OBJECT_DELETES = [ObjectDeletedEvent::class];

	/**
	 * A schema was created or updated.
	 *
	 * @var list<class-string> The event classes, in registration order.
	 */
	public const SCHEMA_SAVES = [
		SchemaCreatedEvent::class,
		SchemaUpdatedEvent::class,
	];

	/**
	 * A register or a schema was created or updated.
	 *
	 * @var list<class-string> The event classes, in registration order.
	 */
	public const REGISTER_AND_SCHEMA_SAVES = [
		RegisterCreatedEvent::class,
		RegisterUpdatedEvent::class,
		SchemaCreatedEvent::class,
		SchemaUpdatedEvent::class,
	];

	/**
	 * Every create, update and delete of an object, a register or a schema.
	 *
	 * @var list<class-string> The event classes, in registration order.
	 */
	public const ENTITY_LIFECYCLE = [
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
}//end class
