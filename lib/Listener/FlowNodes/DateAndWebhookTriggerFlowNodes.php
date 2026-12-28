<?php

/**
 * The entry points that wait on something outside the editor: a date on a record and a call from another system.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\FlowNodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\FlowNodes;

use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNodeInterface;

/**
 * The entry points that wait on something outside the editor: a date on a record and a call from another system.
 *
 * Split out of TriggerFlowNodes (unit interfacing: its constructor took five parameters).
 *
 * Listed in registration order.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final readonly class DateAndWebhookTriggerFlowNodes {
	/**
	 * Bundle the nodes.
	 *
	 * @param TriggerCalendarNodeInterface $triggerCalendar The "At a date on a record" entry point.
	 * @param TriggerWebhookNodeInterface  $triggerWebhook  The "When another system calls" entry point.
	 */
	public function __construct(
		private TriggerCalendarNodeInterface $triggerCalendar,
		private TriggerWebhookNodeInterface $triggerWebhook,
	) {
	}//end __construct()

	/**
	 * The nodes, in registration order.
	 *
	 * @return list<IFlowNode>
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function nodes(): array {
		return [$this->triggerCalendar, $this->triggerWebhook];
	}//end nodes()
}//end class
