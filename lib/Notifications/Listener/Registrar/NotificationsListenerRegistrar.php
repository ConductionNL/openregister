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

use OCA\OpenRegister\Listener\NotificationsAnnotationInstallListener;
use OCA\OpenRegister\Notifications\Listener\ActivityEventListener;
use OCA\OpenRegister\Notifications\Listener\GraphQLSubscriptionListener;
use OCA\OpenRegister\Notifications\Listener\NotificationDedupeAnnotationSyncListener;
use OCA\OpenRegister\Notifications\Listener\NotificationDedupePruneListener;
use OCA\OpenRegister\Notifications\Listener\NotificationDeclarationCheckListener;
use OCA\OpenRegister\Notifications\Listener\ObjectNotificationDismissListener;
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
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A registrar names every listener
 *   and every event it wires; the count grows with the listeners, not with logic.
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
		self::listen(context: $context, wiring: [SystemEntityNotificationListener::class => NotificationEntityEvents::REGISTER_AND_SCHEMA_SAVES]);
	}//end systemEntities()

	/**
	 * Scheduled-notification per-object dedup pruning (Phase 3.4).
	 *
	 * Drops dedup rows on object purge so a re-created UUID re-arms cleanly,
	 * takes a deleted object's notifications out of every bell, and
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
		self::listen(
			context: $context,
			wiring: [
				NotificationDedupePruneListener::class => NotificationEntityEvents::OBJECT_DELETES,
				ObjectNotificationDismissListener::class => NotificationEntityEvents::OBJECT_DELETES,
				NotificationDedupeAnnotationSyncListener::class => NotificationEntityEvents::SCHEMA_SAVES,
			]
		);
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
		self::listen(context: $context, wiring: [GraphQLSubscriptionListener::class => NotificationEntityEvents::OBJECT_CHANGES]);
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
		self::listen(context: $context, wiring: [ActivityEventListener::class => NotificationEntityEvents::ENTITY_LIFECYCLE]);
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
		self::listen(context: $context, wiring: [NotificationsAnnotationInstallListener::class => NotificationEntityEvents::SCHEMA_SAVES]);
	}//end annotationInstall()
	/**
	 * Register each listener on each event of its list, listeners in map order and events in list order.
	 *
	 * @param IRegistrationContext                    $context The registration context.
	 * @param array<class-string, list<class-string>> $wiring  The listener classes, each with its event classes.
	 *
	 * @return void
	 */
	private static function listen(IRegistrationContext $context, array $wiring): void {
		foreach ($wiring as $listener => $events) {
			foreach ($events as $event) {
				$context->registerEventListener($event, $listener);
			}
		}
	}//end listen()
}//end class
