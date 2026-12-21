<?php

/**
 * RelationFlowEvents: dispatches the relation decision and flow run events.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Registers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Registers;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent;
use OCA\OpenRegister\Event\FlowRunTerminalEvent;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * The relation-decision and terminal flow-run events.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class RelationFlowEvents {
	/**
	 * Narrows an announced entity to the class its event carries.
	 *
	 * @var EntityNarrowing
	 */
	private readonly EntityNarrowing $narrowing;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher the events go to.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
	) {
		$this->narrowing = new EntityNarrowing();
	}//end __construct()

	/**
	 * The decision metadata of an entity relation was updated.
	 *
	 * @param RelationDecisionUpdate $update The relation as stored now, only the fields that changed,
	 *                                       and the user who decided (null for a system write).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function entityRelationDecisionUpdated(RelationDecisionUpdate $update): void {
		$this->dispatcher->dispatchTyped(
			new EntityRelationDecisionUpdatedEvent(
				relation: $this->narrowing->narrow(entity: $update->relation, class: EntityRelation::class),
				changedFields: $update->changedFields,
				actingUser: $update->actingUser
			)
		);
	}//end entityRelationDecisionUpdated()

	/**
	 * A flow run reached a terminal status.
	 *
	 * @param string $runUuid The run's uuid.
	 * @param string $status The terminal status.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function flowRunTerminal(string $runUuid, string $status): void {
		$this->dispatcher->dispatchTyped(new FlowRunTerminalEvent(runUuid: $runUuid, status: $status));
	}//end flowRunTerminal()
}//end class
