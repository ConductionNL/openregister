<?php

/**
 * Tests for OrganisationSourceEvents, which dispatches the organisation and source lifecycle events.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Event\OrganisationCreatedEvent;
use OCA\OpenRegister\Event\OrganisationDeletedEvent;
use OCA\OpenRegister\Event\OrganisationUpdatedEvent;
use OCA\OpenRegister\Event\SourceCreatedEvent;
use OCA\OpenRegister\Event\SourceDeletedEvent;
use OCA\OpenRegister\Event\SourceUpdatedEvent;
use OCA\OpenRegister\Service\Registers\OrganisationSourceEvents;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * Each method dispatches its own typed event carrying the entities it was given, and refuses the wrong entity.
 */
final class OrganisationSourceEventsTest extends TestCase {

	/**
	 * The events dispatched so far.
	 *
	 * @var Event[]
	 */
	private array $dispatched = [];

	/**
	 * The events helper under test.
	 *
	 * @var OrganisationSourceEvents
	 */
	private OrganisationSourceEvents $events;

	/**
	 * A helper whose dispatcher records every typed event.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->dispatched[] = $event;
			}
		);
		$this->events = new OrganisationSourceEvents(dispatcher: $dispatcher);
	}//end setUp()

	/**
	 * Created, updated and deleted organisations each get their own event with the right entities.
	 *
	 * @return void
	 */
	public function testOrganisationEvents(): void {
		$new = new Organisation();
		$old = new Organisation();

		$this->events->organisationCreated(organisation: $new);
		$this->events->organisationUpdated(newOrganisation: $new, oldOrganisation: $old);
		$this->events->organisationDeleted(organisation: $old);

		self::assertCount(expectedCount: 3, haystack: $this->dispatched);
		self::assertInstanceOf(expected: OrganisationCreatedEvent::class, actual: $this->dispatched[0]);
		self::assertSame(expected: $new, actual: $this->dispatched[0]->getOrganisation());
		self::assertInstanceOf(expected: OrganisationUpdatedEvent::class, actual: $this->dispatched[1]);
		self::assertSame(expected: $new, actual: $this->dispatched[1]->getNewOrganisation());
		self::assertSame(expected: $old, actual: $this->dispatched[1]->getOldOrganisation());
		self::assertInstanceOf(expected: OrganisationDeletedEvent::class, actual: $this->dispatched[2]);
		self::assertSame(expected: $old, actual: $this->dispatched[2]->getOrganisation());
	}//end testOrganisationEvents()

	/**
	 * Created, updated and deleted sources each get their own event with the right entities.
	 *
	 * @return void
	 */
	public function testSourceEvents(): void {
		$new = new Source();
		$old = new Source();

		$this->events->sourceCreated(source: $new);
		$this->events->sourceUpdated(newSource: $new, oldSource: $old);
		$this->events->sourceDeleted(source: $old);

		self::assertCount(expectedCount: 3, haystack: $this->dispatched);
		self::assertInstanceOf(expected: SourceCreatedEvent::class, actual: $this->dispatched[0]);
		self::assertSame(expected: $new, actual: $this->dispatched[0]->getSource());
		self::assertInstanceOf(expected: SourceUpdatedEvent::class, actual: $this->dispatched[1]);
		self::assertSame(expected: $new, actual: $this->dispatched[1]->getNewSource());
		self::assertSame(expected: $old, actual: $this->dispatched[1]->getOldSource());
		self::assertInstanceOf(expected: SourceDeletedEvent::class, actual: $this->dispatched[2]);
		self::assertSame(expected: $old, actual: $this->dispatched[2]->getSource());
	}//end testSourceEvents()

	/**
	 * A source passed where an organisation is expected is refused and nothing is dispatched.
	 *
	 * @return void
	 */
	public function testWrongEntityIsRefused(): void {
		try {
			$this->events->organisationCreated(organisation: new Source());
			self::fail(message: 'A source was accepted as an organisation.');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString(needle: 'Organisation', haystack: $e->getMessage());
		}

		self::assertSame(expected: [], actual: $this->dispatched);
	}//end testWrongEntityIsRefused()
}//end class
