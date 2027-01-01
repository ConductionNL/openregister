<?php

/**
 * RecordEventsInterface: Announce a relation decision change and a flow run reaching its end.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\EntityEvents
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\EntityEvents;

use OCA\OpenRegister\Kernel\Contracts\FlowRunEnding;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;

/**
 * Announce a relation decision change and a flow run reaching its end.
 *
 * One role of EntityEventsInterface, which extends every role.
 */
interface RecordEventsInterface {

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
	public function entityRelationDecisionUpdated(RelationDecisionUpdate $update): void;

	/**
	 * A flow run reached a terminal status.
	 *
	 * @param FlowRunEnding $ending The run's uuid, terminal status and failed-write count.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function flowRunTerminal(FlowRunEnding $ending): void;
}//end interface
