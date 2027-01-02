<?php

/**
 * Direct tests for the AllEntityEvents methods no test named: the organisation and register events, the
 * terminal flow-run event, and the refusal of an entity of the wrong class.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\FlowRunTerminalEvent;
use OCA\OpenRegister\Event\OrganisationCreatedEvent;
use OCA\OpenRegister\Event\OrganisationDeletedEvent;
use OCA\OpenRegister\Event\OrganisationUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\FlowRunEnding;
use OCA\OpenRegister\Tests\Unit\Support\AllEntityEvents;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Registers\ApplicationConfigurationEvents::class)]
#[CoversClass(\OCA\OpenRegister\Service\Registers\OrganisationSourceEvents::class)]
#[CoversClass(\OCA\OpenRegister\Service\Registers\RegisterSchemaEvents::class)]
#[CoversClass(\OCA\OpenRegister\Service\Registers\RelationFlowEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\EntityNarrowing::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractOrganisationEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\FlowRunTerminalEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\OrganisationUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractRegisterEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\RegisterUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\FlowRunEnding::class)]
final class RolePublishersDirectTest extends TestCase {

	/**
	 * Events dispatched, in order.
	 *
	 * @var list<Event>
	 */
	private array $dispatched = [];

	/**
	 * A publisher whose dispatcher records every typed event.
	 *
	 * @return AllEntityEvents
	 */
	private function publisher(): AllEntityEvents {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->dispatched[] = $event;
			}
		);

		return new AllEntityEvents($dispatcher);
	}

	/**
	 * Each organisation announcement dispatches its own event carrying the organisation(s).
	 *
	 * @return void
	 */
	public function testOrganisationAnnouncementsDispatchTheirEvents(): void {
		$new = new Organisation();
		$old = new Organisation();
		$publisher = $this->publisher();

		$publisher->organisationCreated($new);
		$publisher->organisationUpdated($new, $old);
		$publisher->organisationDeleted($old);

		$this->assertCount(3, $this->dispatched);
		$this->assertInstanceOf(OrganisationCreatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getOrganisation());
		$this->assertInstanceOf(OrganisationUpdatedEvent::class, $this->dispatched[1]);
		$this->assertSame($new, $this->dispatched[1]->getNewOrganisation());
		$this->assertSame($old, $this->dispatched[1]->getOldOrganisation());
		$this->assertInstanceOf(OrganisationDeletedEvent::class, $this->dispatched[2]);
		$this->assertSame($old, $this->dispatched[2]->getOrganisation());
	}

	/**
	 * Each register announcement dispatches its own event carrying the register(s).
	 *
	 * @return void
	 */
	public function testRegisterAnnouncementsDispatchTheirEvents(): void {
		$new = new Register();
		$old = new Register();
		$publisher = $this->publisher();

		$publisher->registerCreated($new);
		$publisher->registerUpdated($new, $old);
		$publisher->registerDeleted($old);

		$this->assertCount(3, $this->dispatched);
		$this->assertInstanceOf(RegisterCreatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getRegister());
		$this->assertInstanceOf(RegisterUpdatedEvent::class, $this->dispatched[1]);
		$this->assertSame($new, $this->dispatched[1]->getNewRegister());
		$this->assertSame($old, $this->dispatched[1]->getOldRegister());
		$this->assertInstanceOf(RegisterDeletedEvent::class, $this->dispatched[2]);
		$this->assertSame($old, $this->dispatched[2]->getRegister());
	}

	/**
	 * A terminal flow run dispatches its uuid, status and failed-write count.
	 *
	 * @return void
	 */
	public function testAFlowRunTerminalDispatchesItsUuidStatusAndFailedWrites(): void {
		$this->publisher()->flowRunTerminal((new FlowRunEnding(runUuid: 'run-1', status: 'completed'))->withFailedWrites(count: 2));

		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf(FlowRunTerminalEvent::class, $this->dispatched[0]);
		$this->assertSame('run-1', $this->dispatched[0]->getRunUuid());
		$this->assertSame('completed', $this->dispatched[0]->getStatus());
		$this->assertSame(2, $this->dispatched[0]->getFailedWrites());
	}

	/**
	 * An entity of the wrong class is refused before anything is dispatched.
	 *
	 * @return void
	 */
	public function testAnEntityOfTheWrongClassIsRefused(): void {
		$publisher = $this->publisher();

		try {
			$publisher->organisationCreated(new Schema());
			$this->fail('a schema is not an organisation');
		} catch (InvalidArgumentException $refusal) {
			$this->assertSame('Expected ' . Organisation::class . ', got ' . Schema::class . '.', $refusal->getMessage());
		}

		try {
			$publisher->organisationUpdated(new Organisation(), new Register());
			$this->fail('a register is not an organisation');
		} catch (InvalidArgumentException $refusal) {
			$this->assertStringContainsString(Register::class, $refusal->getMessage());
		}

		$this->assertSame([], $this->dispatched);
	}
}//end class
