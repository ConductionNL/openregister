<?php

/**
 * The outcome and completion fields of a terminal task's outcome bag.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-outcome-is-written-onto-every-item-not-only-onto-the-run
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Task;

/**
 * Reads a task's outcome and completion fields and the budget and stream facts of its wake-up, split out of {@see FlowTaskBridge}.
 *
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-outcome-is-written-onto-every-item-not-only-onto-the-run
 */
class TaskOutcomeFields {

	/**
	 * The task's outcome; an undecided task without one shows its state instead.
	 *
	 * @param Task $task The task.
	 *
	 * @return string|null The outcome.
	 */
	public function shownOutcome(Task $task): ?string {
		$state = (string)$task->getState();
		$outcome = $task->getOutcome();
		if ($state !== Task::STATE_COMPLETED && ($outcome === null || trim($outcome) === '')) {
			return $state;
		}

		return $outcome;
	}//end shownOutcome()

	/**
	 * Who completed the task, when, and on whose behalf.
	 *
	 * @param Task $task The task.
	 *
	 * @return array<string, mixed> The completion fields of the outcome bag.
	 */
	public function completionFields(Task $task): array {
		return [
			'completedBy' => $task->getCompletedBy(),
			'completedAt' => $task->getCompletedAt()?->format('c'),
			'performerType' => $task->getPerformerType(),
			'assignee' => $task->getAssignee(),
			'onBehalfOf' => $task->getOnBehalfOf(),
			'mandate' => $task->getMandate(),
		];
	}//end completionFields()

	/**
	 * The firings a budget allows. The node's own re-entry is the first firing of the resumed
	 * stream and is the completion LANDING, not the run being pushed: `N` transitions past the
	 * node is therefore N + 1 firings; "all" is passed through.
	 *
	 * @param FlowAdvanceBudget $budget The node's budget.
	 *
	 * @return int|string The firings, or the stored unlimited value.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	public function firingsFor(FlowAdvanceBudget $budget): int|string {
		if ($budget->isUnlimited() === true) {
			return $budget->toStored();
		}

		return ((int)$budget->transitions() + 1);
	}//end firingsFor()

	/**
	 * The id of the first live stream standing on the node or on one of its joins.
	 *
	 * @param array  $streams The run's streams.
	 * @param string $nodeId  The node.
	 *
	 * @return string|null The stream id, or null when none stands there.
	 */
	public function liveStreamOn(array $streams, string $nodeId): string|null {
		$joinPrefix = $nodeId . FlowGraph::PLACE_JOIN;
		foreach ($streams as $stream) {
			if ($stream->isTerminal() === true) {
				continue;
			}

			$place = (string)$stream->getPlace();
			if ($place === $nodeId || str_starts_with($place, $joinPrefix) === true) {
				return (string)$stream->getStreamId();
			}
		}

		return null;
	}//end liveStreamOn()
}//end class
