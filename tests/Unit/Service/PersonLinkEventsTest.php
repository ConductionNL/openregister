<?php

/**
 * PersonLinkEventsTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\PersonLinkEvents}: each call
 * dispatches its own typed event carrying the link it was given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Event\AbstractPersonLinkEvent;
use OCA\OpenRegister\Event\PersonLinkedEvent;
use OCA\OpenRegister\Event\PersonLinkUpdatedEvent;
use OCA\OpenRegister\Event\PersonUnlinkedEvent;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PersonLinkEventsInterface;
use OCA\OpenRegister\Service\PersonLinkEvents;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * Linked, updated and unlinked each dispatch one typed event with the link.
 */
final class PersonLinkEventsTest extends TestCase {

	/**
	 * Each call dispatches exactly its own event type, carrying the same link.
	 *
	 * @return void
	 */
	public function testEachCallDispatchesItsOwnEvent(): void {
		$dispatched = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use (&$dispatched): void {
				$dispatched[] = $event;
			}
		);

		$link   = new ContactLink();
		$events = new PersonLinkEvents($dispatcher);
		$events->linked(link: $link);
		$events->updated(link: $link);
		$events->unlinked(link: $link);

		$this->assertSame(
			[PersonLinkedEvent::class, PersonLinkUpdatedEvent::class, PersonUnlinkedEvent::class],
			array_map(static fn (Event $event): string => $event::class, $dispatched)
		);
		foreach ($dispatched as $event) {
			$this->assertInstanceOf(AbstractPersonLinkEvent::class, $event);
			$this->assertSame($link, $event->getLink());
		}
	}//end testEachCallDispatchesItsOwnEvent()

	/**
	 * Through the Integrations port, linked and unlinked dispatch the same events.
	 *
	 * @return void
	 */
	public function testThePortDispatchesTheLinkedAndUnlinkedEvents(): void {
		$dispatched = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use (&$dispatched): void {
				$dispatched[] = $event::class;
			}
		);

		$port = new PersonLinkEvents($dispatcher);
		$this->assertInstanceOf(PersonLinkEventsInterface::class, $port);
		$port->linked(link: new ContactLink());
		$port->unlinked(link: new ContactLink());

		$this->assertSame([PersonLinkedEvent::class, PersonUnlinkedEvent::class], $dispatched);
	}//end testThePortDispatchesTheLinkedAndUnlinkedEvents()
}//end class
