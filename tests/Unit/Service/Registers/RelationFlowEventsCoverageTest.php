<?php

/**
 * Unit tests for RelationFlowEvents: the typed events a relation decision and a flow run ending dispatch.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

use InvalidArgumentException;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent;
use OCA\OpenRegister\Event\FlowRunTerminalEvent;
use OCA\OpenRegister\Kernel\Contracts\FlowRunEnding;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCA\OpenRegister\Service\Registers\RelationFlowEvents;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Each dispatch carries its input over; a relation that is not an EntityRelation is refused before dispatch.
 */
class RelationFlowEventsCoverageTest extends TestCase {

	/**
	 * A relation decision dispatches one EntityRelationDecisionUpdatedEvent with the relation, fields and user.
	 *
	 * @return void
	 */
	public function testRelationDecisionDispatchesItsEvent(): void {
		$relation = new EntityRelation();
		$user     = $this->createMock(originalClassName: IUser::class);
		$captured = null;

		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use (&$captured): void {
				$captured = $event;
			}
		);

		$update = new RelationDecisionUpdate(relation: $relation, changedFields: ['decision'], actingUser: $user);
		(new RelationFlowEvents(dispatcher: $dispatcher))->entityRelationDecisionUpdated(update: $update);

		$this->assertInstanceOf(expected: EntityRelationDecisionUpdatedEvent::class, actual: $captured);
		$this->assertSame(expected: $relation, actual: $captured->getRelation());
		$this->assertSame(expected: ['decision'], actual: $captured->getChangedFields());
		$this->assertSame(expected: $user, actual: $captured->getActingUser());
	}//end testRelationDecisionDispatchesItsEvent()

	/**
	 * Another entity in place of the relation is refused and nothing is dispatched.
	 *
	 * @return void
	 */
	public function testOtherEntityIsRefusedBeforeDispatch(): void {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');

		$this->expectException(exception: InvalidArgumentException::class);

		$update = new RelationDecisionUpdate(relation: new Schema(), changedFields: [], actingUser: null);
		(new RelationFlowEvents(dispatcher: $dispatcher))->entityRelationDecisionUpdated(update: $update);
	}//end testOtherEntityIsRefusedBeforeDispatch()

	/**
	 * A flow run ending dispatches one FlowRunTerminalEvent with its uuid, status and failed-write count.
	 *
	 * @return void
	 */
	public function testFlowRunEndingDispatchesItsEvent(): void {
		$captured   = null;
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use (&$captured): void {
				$captured = $event;
			}
		);

		$ending = (new FlowRunEnding(runUuid: 'run-1', status: 'failed'))->withFailedWrites(count: 3);
		(new RelationFlowEvents(dispatcher: $dispatcher))->flowRunTerminal(ending: $ending);

		$this->assertInstanceOf(expected: FlowRunTerminalEvent::class, actual: $captured);
		$this->assertSame(expected: 'run-1', actual: $captured->getRunUuid());
		$this->assertSame(expected: 'failed', actual: $captured->getStatus());
		$this->assertSame(expected: 3, actual: $captured->getFailedWrites());
	}//end testFlowRunEndingDispatchesItsEvent()

}//end class
