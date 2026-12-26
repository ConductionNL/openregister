<?php

/**
 * NotificationsListenerRegistrar: the event listeners of the Notifications component.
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
use OCA\OpenRegister\Listener\NotificationsAnnotationInstallListener;
use OCA\OpenRegister\Notifications\Listener\ActivityEventListener;
use OCA\OpenRegister\Notifications\Listener\GraphQLSubscriptionListener;
use OCA\OpenRegister\Notifications\Listener\NotificationDedupeAnnotationSyncListener;
use OCA\OpenRegister\Notifications\Listener\NotificationDedupePruneListener;
use OCA\OpenRegister\Notifications\Listener\NotificationDeclarationCheckListener;
use OCA\OpenRegister\Notifications\Listener\SystemEntityNotificationListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The body lives in NotificationsListenerWiring, in this component;
 * this class keeps the entry points its callers use.
 *
 * Registers the listeners of the Notifications component on events no other component listens to.
 *
 * An event with listeners from more than one component stays in
 * ListenerRegistrar, in one ordered list, because listeners of one event run
 * in registration order. ListenerRegistrar calls the public slots below at
 * their place in that list, so the order stays where it was while only this
 * component names its listeners.
 */
final class NotificationsListenerRegistrar {

	/**
	 * Register the listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listeners carry their own specs.
	 */
	public static function register(IRegistrationContext $context): void {
		NotificationsListenerWiring::register(context: $context);
	}//end register()

	/**
	 * The notification annotation check on the schema save, in its slot of the declaration checks.
	 *
	 * The caller names the event, so this component does not depend on the schema mapper for it.
	 *
	 * @param IRegistrationContext $context     The registration context.
	 * @param string               $checksEvent The event class the schema save collects its checks with.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function declarationCheck(IRegistrationContext $context, string $checksEvent): void {
		$context->registerEventListener($checksEvent, NotificationDeclarationCheckListener::class);
	}//end declarationCheck()

	/**
	 * The system-entity notification bridge for registers and schemas.
	 *
	 * Routes create/update signals from OpenRegister's own system entities through
	 * the same annotation-notification pipeline used for stored register objects
	 * (spec: openregister-system-notifications).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function systemEntities(IRegistrationContext $context): void {
		$context->registerEventListener(RegisterCreatedEvent::class, SystemEntityNotificationListener::class);
		$context->registerEventListener(RegisterUpdatedEvent::class, SystemEntityNotificationListener::class);
		$context->registerEventListener(SchemaCreatedEvent::class, SystemEntityNotificationListener::class);
		$context->registerEventListener(SchemaUpdatedEvent::class, SystemEntityNotificationListener::class);
	}//end systemEntities()

	/**
	 * Scheduled-notification per-object dedup pruning (Phase 3.4).
	 *
	 * Drops dedup rows on object purge so a re-created UUID re-arms cleanly, and
	 * drops dedup rows for rule keys removed or renamed in the schema annotation
	 * so orphan state does not pile up after edits.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listeners carry their own specs.
	 */
	public static function dedupe(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectDeletedEvent::class, NotificationDedupePruneListener::class);
		$context->registerEventListener(SchemaCreatedEvent::class, NotificationDedupeAnnotationSyncListener::class);
		$context->registerEventListener(SchemaUpdatedEvent::class, NotificationDedupeAnnotationSyncListener::class);
	}//end dedupe()

	/**
	 * A removed draft takes its notification dedup keys with it.
	 *
	 * @param IRegistrationContext $context      The registration context.
	 * @param string               $draftRemoved The event class of a draft's delete.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function draftDedupe(IRegistrationContext $context, string $draftRemoved): void {
		$context->registerEventListener($draftRemoved, NotificationDedupePruneListener::class);
	}//end draftDedupe()

	/**
	 * GraphQL subscription delivery on object writes.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function graphQlSubscriptions(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectCreatedEvent::class, GraphQLSubscriptionListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, GraphQLSubscriptionListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, GraphQLSubscriptionListener::class);
	}//end graphQlSubscriptions()

	/**
	 * The Nextcloud Activity stream for object, register and schema lifecycle.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function activity(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectCreatedEvent::class, ActivityEventListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ActivityEventListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ActivityEventListener::class);
		$context->registerEventListener(RegisterCreatedEvent::class, ActivityEventListener::class);
		$context->registerEventListener(RegisterUpdatedEvent::class, ActivityEventListener::class);
		$context->registerEventListener(RegisterDeletedEvent::class, ActivityEventListener::class);
		$context->registerEventListener(SchemaCreatedEvent::class, ActivityEventListener::class);
		$context->registerEventListener(SchemaUpdatedEvent::class, ActivityEventListener::class);
		$context->registerEventListener(SchemaDeletedEvent::class, ActivityEventListener::class);
	}//end activity()

	/**
	 * The webhook installer for `x-openregister-notifications` entries with `webhook.persistent: true`, on schema save.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function annotationInstall(IRegistrationContext $context): void {
		$context->registerEventListener(SchemaCreatedEvent::class, NotificationsAnnotationInstallListener::class);
		$context->registerEventListener(SchemaUpdatedEvent::class, NotificationsAnnotationInstallListener::class);
	}//end annotationInstall()
}//end class
