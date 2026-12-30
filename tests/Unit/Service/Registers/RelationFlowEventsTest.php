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
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			callback: function (Event $event): void {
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
		$actor    = $this->createMock(originalClassName: IUser::class);
		$changes  = ['skipAnonymization' => ['previous' => false, 'new' => true]];

		$this->events()->entityRelationDecisionUpdated(
			update: new RelationDecisionUpdate(relation: $relation, changedFields: $changes, actingUser: $actor)
		);

		$this->assertCount(expectedCount: 1, haystack: $this->dispatched);
		$event = $this->dispatched[0];
		$this->assertInstanceOf(expected: EntityRelationDecisionUpdatedEvent::class, actual: $event);
		$this->assertSame(expected: $relation, actual: $event->getRelation());
		$this->assertSame(expected: $changes, actual: $event->getChangedFields());
		$this->assertSame(expected: $actor, actual: $event->getActingUser());
		$this->assertTrue(condition: $event->isSkipAnonymizationActivated());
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
			$this->fail(message: 'A register was accepted as an entity relation.');
		} catch (InvalidArgumentException $error) {
			$this->assertStringContainsString(needle: 'EntityRelationInterface', haystack: $error->getMessage());
		}

		$this->assertSame(expected: [], actual: $this->dispatched);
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

		$this->assertCount(expectedCount: 1, haystack: $this->dispatched);
		$event = $this->dispatched[0];
		$this->assertInstanceOf(expected: FlowRunTerminalEvent::class, actual: $event);
		$this->assertSame(expected: 'run-1', actual: $event->getRunUuid());
		$this->assertSame(expected: 'failed', actual: $event->getStatus());
		$this->assertSame(expected: 3, actual: $event->getFailedWrites());
	}//end testATerminalRunCarriesItsStatusAndFailedWrites()
}//end class
