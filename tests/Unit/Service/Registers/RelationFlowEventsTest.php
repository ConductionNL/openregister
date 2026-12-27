<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

use InvalidArgumentException;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent;
use OCA\OpenRegister\Event\FlowRunTerminalEvent;
use OCA\OpenRegister\Kernel\Contracts\FlowRunEnding;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCA\OpenRegister\Service\Registers\RelationFlowEvents;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * The relation-decision and terminal flow-run events RelationFlowEvents dispatches.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class RelationFlowEventsTest extends TestCase {

	/**
	 * The events dispatched so far.
	 *
	 * @var list<Event>
	 */
	private array $dispatched = [];

	/**
	 * The service under test, dispatching into $dispatched.
	 *
	 * @return RelationFlowEvents
	 */
	private function events(): RelationFlowEvents {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->dispatched[] = $event;
			}
		);

		return new RelationFlowEvents(dispatcher: $dispatcher);
	}//end events()

	/**
	 * A decision update dispatches the relation, the changed fields and the acting user.
	 *
	 * @return void
	 */
	public function testADecisionUpdateCarriesTheRelationItsChangesAndTheActor(): void {
		$relation = new EntityRelation();
		$actor    = $this->createMock(IUser::class);
		$changes  = ['skipAnonymization' => ['previous' => false, 'new' => true]];

		$this->events()->entityRelationDecisionUpdated(
			update: new RelationDecisionUpdate(relation: $relation, changedFields: $changes, actingUser: $actor)
		);

		$this->assertCount(1, $this->dispatched);
		$event = $this->dispatched[0];
		$this->assertInstanceOf(EntityRelationDecisionUpdatedEvent::class, $event);
		$this->assertSame($relation, $event->getRelation());
		$this->assertSame($changes, $event->getChangedFields());
		$this->assertSame($actor, $event->getActingUser());
		$this->assertTrue($event->isSkipAnonymizationActivated());
	}//end testADecisionUpdateCarriesTheRelationItsChangesAndTheActor()

	/**
	 * An entity that is not a relation is refused and nothing is dispatched.
	 *
	 * @return void
	 */
	public function testAnEntityThatIsNotARelationIsRefused(): void {
		$events = $this->events();

		try {
			$events->entityRelationDecisionUpdated(
				update: new RelationDecisionUpdate(relation: new Register(), changedFields: [], actingUser: null)
			);
			$this->fail('A register was accepted as an entity relation.');
		} catch (InvalidArgumentException $error) {
			$this->assertStringContainsString('EntityRelationInterface', $error->getMessage());
		}

		$this->assertSame([], $this->dispatched);
	}//end testAnEntityThatIsNotARelationIsRefused()

	/**
	 * A terminal run dispatches its uuid, status and failed-write count.
	 *
	 * @return void
	 */
	public function testATerminalRunCarriesItsStatusAndFailedWrites(): void {
		$this->events()->flowRunTerminal(
			ending: (new FlowRunEnding(runUuid: 'run-1', status: 'failed'))->withFailedWrites(count: 3)
		);

		$this->assertCount(1, $this->dispatched);
		$event = $this->dispatched[0];
		$this->assertInstanceOf(FlowRunTerminalEvent::class, $event);
		$this->assertSame('run-1', $event->getRunUuid());
		$this->assertSame('failed', $event->getStatus());
		$this->assertSame(3, $event->getFailedWrites());
	}//end testATerminalRunCarriesItsStatusAndFailedWrites()
}//end class
