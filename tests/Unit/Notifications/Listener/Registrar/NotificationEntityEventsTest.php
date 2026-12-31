<?php

/**
 * NotificationEntityEventsTest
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

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Notifications\Listener\Registrar\NotificationEntityEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each list names exactly its events, in registration order, and every entry is a real class.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationEntityEvents::class)]
final class NotificationEntityEventsTest extends TestCase {

	/**
	 * The lists hold their events in the order listeners are registered.
	 *
	 * @return void
	 */
	public function testEachListHoldsItsEventsInOrder(): void {
		$this->assertSame(
			expected: [ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class],
			actual: NotificationEntityEvents::OBJECT_CHANGES
		);
		$this->assertSame(expected: [ObjectDeletedEvent::class], actual: NotificationEntityEvents::OBJECT_DELETES);
		$this->assertSame(expected: [SchemaCreatedEvent::class, SchemaUpdatedEvent::class], actual: NotificationEntityEvents::SCHEMA_SAVES);
		$this->assertSame(
			expected: [RegisterCreatedEvent::class, RegisterUpdatedEvent::class, SchemaCreatedEvent::class, SchemaUpdatedEvent::class],
			actual: NotificationEntityEvents::REGISTER_AND_SCHEMA_SAVES
		);
		$this->assertSame(
			expected: [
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
			actual: NotificationEntityEvents::ENTITY_LIFECYCLE
		);
	}//end testEachListHoldsItsEventsInOrder()

	/**
	 * No list names an event twice or a class that does not exist.
	 *
	 * @return void
	 */
	public function testEveryEntryIsAnExistingClassNamedOnce(): void {
		$lists = [
			NotificationEntityEvents::OBJECT_CHANGES,
			NotificationEntityEvents::OBJECT_DELETES,
			NotificationEntityEvents::SCHEMA_SAVES,
			NotificationEntityEvents::REGISTER_AND_SCHEMA_SAVES,
			NotificationEntityEvents::ENTITY_LIFECYCLE,
		];
		foreach ($lists as $events) {
			$this->assertSame(expected: array_values(array_unique($events)), actual: $events);
			foreach ($events as $event) {
				$this->assertTrue(condition: class_exists($event), message: $event.' does not exist');
			}
		}
	}//end testEveryEntryIsAnExistingClassNamedOnce()
}//end class
