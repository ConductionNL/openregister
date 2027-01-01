<?php

/**
 * An approval sequence ended because a position completed without a decision.
 *
 * Dispatched when the enabled position completes with an outcome that neither
 * approves nor rejects. The sequence is closed as `undecided` and its
 * remaining tasks are terminated before this event fires. Nothing was
 * approved, so {@see TaskSequenceCompletedEvent} is not dispatched.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-completion-that-neither-approves-nor-rejects-ends-the-sequence-as-undecided
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;

/**
 * Carries the undecided sequence and the task whose outcome closed it.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-completion-that-neither-approves-nor-rejects-ends-the-sequence-as-undecided
 */
class TaskSequenceUndecidedEvent extends AbstractTaskSequenceEvent {

	/**
	 * Constructor.
	 *
	 * @param TaskSequence $sequence The closed sequence, as persisted.
	 * @param Task $task The position that completed without a decision.
	 */
	public function __construct(
		private readonly TaskSequence $sequence,
		private readonly Task $task,
	) {
		parent::__construct(sequence: $sequence);

	}//end __construct()

	/**
	 * The sequence the event is about, as the TaskSequence row it was dispatched with.
	 *
	 * @return TaskSequence The sequence as persisted.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-the-four-approval-events-are-replaced-by-a-named-complete-mapping
	 */
	#[\Override]
	public function getSequence(): TaskSequence {
		return $this->sequence;
	}//end getSequence()

	/**
	 * The position that completed without a decision.
	 *
	 * @return Task The task, carrying its outcome and decider.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-completion-that-neither-approves-nor-rejects-ends-the-sequence-as-undecided
	 */
	public function getTask(): Task {
		return $this->task;
	}//end getTask()
}//end class
