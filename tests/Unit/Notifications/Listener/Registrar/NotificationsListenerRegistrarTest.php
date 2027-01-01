<?php

/**
 * NotificationsListenerRegistrarTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Listener\Registrar;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Event\DraftDeletedEvent;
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
use OCA\OpenRegister\Notifications\Listener\ObjectNotificationDismissListener;
use OCA\OpenRegister\Notifications\Listener\NotificationDeclarationCheckListener;
use OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar;
use OCA\OpenRegister\Notifications\Listener\SystemEntityNotificationListener;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each slot registers exactly the listeners it names, in the order ListenerRegistrar had them.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar::class)]
final class NotificationsListenerRegistrarTest extends TestCase {

	/**
	 * The pairs a slot registered, in order.
	 *
	 * @param callable $slot Calls the slot with the recording context.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function recorded(callable $slot): array {
		$context = new RecordingRegistrationContext();
		$slot($context);

		return array_map(static fn (array $r): array => [$r['event'], $r['listener']], $context->listeners);
	}//end recorded()

	/**
	 * The declaration check is registered on the event its caller names.
	 *
	 * @return void
	 */
	public function testTheDeclarationCheckListensOnTheNamedEvent(): void {
		$this->assertSame(
			[[SchemaDeclarationChecksInterface::class, NotificationDeclarationCheckListener::class]],
			$this->recorded(
				static fn ($c) => NotificationsListenerRegistrar::declarationCheck(context: $c, checksEvent: SchemaDeclarationChecksInterface::class)
			)
		);
	}//end testTheDeclarationCheckListensOnTheNamedEvent()

	/**
	 * The system-entity bridge covers register and schema creates and updates.
	 *
	 * @return void
	 */
	public function testTheSystemEntityBridge(): void {
		$listener = SystemEntityNotificationListener::class;
		$this->assertSame(
			[
				[RegisterCreatedEvent::class, $listener],
				[RegisterUpdatedEvent::class, $listener],
				[SchemaCreatedEvent::class, $listener],
				[SchemaUpdatedEvent::class, $listener],
			],
			$this->recorded(static fn ($c) => NotificationsListenerRegistrar::systemEntities(context: $c))
		);
	}//end testTheSystemEntityBridge()

	/**
	 * Dedup pruning follows object deletes and schema saves; a removed draft prunes too.
	 *
	 * @return void
	 */
	public function testTheDedupeListeners(): void {
		$this->assertSame(
			[
				[ObjectDeletedEvent::class, NotificationDedupePruneListener::class],
				[ObjectDeletedEvent::class, ObjectNotificationDismissListener::class],
				[SchemaCreatedEvent::class, NotificationDedupeAnnotationSyncListener::class],
				[SchemaUpdatedEvent::class, NotificationDedupeAnnotationSyncListener::class],
			],
			$this->recorded(static fn ($c) => NotificationsListenerRegistrar::dedupe(context: $c))
		);
		$this->assertSame(
			[[DraftDeletedEvent::class, NotificationDedupePruneListener::class]],
			$this->recorded(
				static fn ($c) => NotificationsListenerRegistrar::draftDedupe(context: $c, draftRemoved: DraftDeletedEvent::class)
			)
		);
	}//end testTheDedupeListeners()

	/**
	 * GraphQL subscriptions follow every object write.
	 *
	 * @return void
	 */
	public function testTheGraphQlSubscriptions(): void {
		$listener = GraphQLSubscriptionListener::class;
		$this->assertSame(
			[
				[ObjectCreatedEvent::class, $listener],
				[ObjectUpdatedEvent::class, $listener],
				[ObjectDeletedEvent::class, $listener],
			],
			$this->recorded(static fn ($c) => NotificationsListenerRegistrar::graphQlSubscriptions(context: $c))
		);
	}//end testTheGraphQlSubscriptions()

	/**
	 * The activity stream follows object, register and schema lifecycle.
	 *
	 * @return void
	 */
	public function testTheActivityStream(): void {
		$listener = ActivityEventListener::class;
		$this->assertSame(
			[
				[ObjectCreatedEvent::class, $listener],
				[ObjectUpdatedEvent::class, $listener],
				[ObjectDeletedEvent::class, $listener],
				[RegisterCreatedEvent::class, $listener],
				[RegisterUpdatedEvent::class, $listener],
				[RegisterDeletedEvent::class, $listener],
				[SchemaCreatedEvent::class, $listener],
				[SchemaUpdatedEvent::class, $listener],
				[SchemaDeletedEvent::class, $listener],
			],
			$this->recorded(static fn ($c) => NotificationsListenerRegistrar::activity(context: $c))
		);
	}//end testTheActivityStream()

	/**
	 * The persistent-webhook installer follows schema create and update, and nothing else.
	 *
	 * @return void
	 */
	public function testTheAnnotationInstaller(): void {
		$listener = NotificationsAnnotationInstallListener::class;
		$this->assertSame(
			expected: [
				[SchemaCreatedEvent::class, $listener],
				[SchemaUpdatedEvent::class, $listener],
			],
			actual: $this->recorded(static fn ($c) => NotificationsListenerRegistrar::annotationInstall(context: $c))
		);
	}//end testTheAnnotationInstaller()
}//end class
