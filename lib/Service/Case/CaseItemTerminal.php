<?php

/**
 * OpenRegister CaseItemTerminal
 *
 * A plan item that reached a terminal state, as the shared clock's cancellation names it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Kernel\Contracts\TimerSubjectRef;

/**
 * The timer subject and the cancellation of one terminal plan item.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */
final class CaseItemTerminal {

	/**
	 * Constructor.
	 *
	 * @param CaseItem $item        The plan item in its terminal state.
	 * @param string   $subjectType The timer subject type of plan items.
	 * @param string   $actor       Who cancels its timers.
	 */
	public function __construct(
		public readonly CaseItem $item,
		public readonly string $subjectType,
		public readonly string $actor,
	) {
	}//end __construct()

	/**
	 * The timer subject: this item, under the plan items' subject type.
	 *
	 * @return TimerSubjectRef The subject.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function subject(): TimerSubjectRef {
		return new TimerSubjectRef(type: $this->subjectType, uuid: (string)$this->item->getUuid());
	}//end subject()

	/**
	 * The cancellation: the item's key and state as the reason, by this actor.
	 *
	 * @return TimerChange The change.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function change(): TimerChange {
		$reason = sprintf("Plan item '%s' is %s.", (string)$this->item->getItemKey(), (string)$this->item->getState());

		return new TimerChange(reason: $reason, actor: $this->actor);
	}//end change()
}//end class
