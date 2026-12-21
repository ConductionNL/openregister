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
	 * The [event, listener] pairs of systemEntities(), in registration order.
	 *
	 * @var list<array{0: class-string, 1: class-string}>
	 */
	private const SYSTEM_ENTITIES = [
		[RegisterCreatedEvent::class, SystemEntityNotificationListener::class],
		[RegisterUpdatedEvent::class, SystemEntityNotificationListener::class],
		[SchemaCreatedEvent::class, SystemEntityNotificationListener::class],
		[SchemaUpdatedEvent::class, SystemEntityNotificationListener::class],
	];

	/**
	 * The [event, listener] pairs of dedupe(), in registration order.
	 *
	 * @var list<array{0: class-string, 1: class-string}>
	 */
	private const DEDUPE = [
		[ObjectDeletedEvent::class, NotificationDedupePruneListener::class],
		[SchemaCreatedEvent::class, NotificationDedupeAnnotationSyncListener::class],
		[SchemaUpdatedEvent::class, NotificationDedupeAnnotationSyncListener::class],
	];

	/**
	 * The [event, listener] pairs of graphQlSubscriptions(), in registration order.
	 *
	 * @var list<array{0: class-string, 1: class-string}>
	 */
	private const GRAPHQL_SUBSCRIPTIONS = [
		[ObjectCreatedEvent::class, GraphQLSubscriptionListener::class],
		[ObjectUpdatedEvent::class, GraphQLSubscriptionListener::class],
		[ObjectDeletedEvent::class, GraphQLSubscriptionListener::class],
	];

	/**
	 * The [event, listener] pairs of activity(), in registration order.
	 *
	 * @var list<array{0: class-string, 1: class-string}>
	 */
	private const ACTIVITY = [
		[ObjectCreatedEvent::class, ActivityEventListener::class],
		[ObjectUpdatedEvent::class, ActivityEventListener::class],
		[ObjectDeletedEvent::class, ActivityEventListener::class],
		[RegisterCreatedEvent::class, ActivityEventListener::class],
		[RegisterUpdatedEvent::class, ActivityEventListener::class],
		[RegisterDeletedEvent::class, ActivityEventListener::class],
		[SchemaCreatedEvent::class, ActivityEventListener::class],
		[SchemaUpdatedEvent::class, ActivityEventListener::class],
		[SchemaDeletedEvent::class, ActivityEventListener::class],
	];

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
		self::registerAll(context: $context, pairs: self::SYSTEM_ENTITIES);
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
		self::registerAll(context: $context, pairs: self::DEDUPE);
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
		self::registerAll(context: $context, pairs: self::GRAPHQL_SUBSCRIPTIONS);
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
		self::registerAll(context: $context, pairs: self::ACTIVITY);
	}//end activity()

	/**
	 * Register each [event, listener] pair, in the order given.
	 *
	 * @param IRegistrationContext                          $context The registration context.
	 * @param list<array{0: class-string, 1: class-string}> $pairs   The pairs to register.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listeners carry their own specs.
	 */
	private static function registerAll(IRegistrationContext $context, array $pairs): void {
		foreach ($pairs as [$event, $listener]) {
			$context->registerEventListener($event, $listener);
		}
	}//end registerAll()
}//end class
