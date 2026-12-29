<?php

/**
 * FlowTaskOutcomeBag: what a terminal task tells the steps downstream.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Task\TaskState;

/**
 * The outcome bag of a terminal task, shared by the user-task and portal-task nodes and the bridge
 * that wakes their runs, so the three cannot drift apart.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TaskState is a stateless published vocabulary.
 *
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-outcome-is-written-onto-every-item-not-only-onto-the-run
 */
final class FlowTaskOutcomeBag {

	/**
	 * What a terminal task tells the steps downstream.
	 *
	 * A fixed bag rather than the task row: the row is fifty columns of which
	 * a Switch needs six, and a delegated approval must be routable as
	 * "approved by the deputy under mandate X", which is a different fact from
	 * "approved by the manager". `decided` is what separates a person's
	 * decision from a task that merely ENDED (terminated, expired, waived):
	 * both are terminal, only one is an answer, and collapsing them would let
	 * an expired approval read as an approval (D-6).
	 *
	 * 🔴 `answers` IS PART OF THE BAG, and was not. A step may declare a form;
	 * the values are validated against the subject schema and written to
	 * `task.responses`. Every hop of that had a test — the declaration is
	 * refused if it names a field the schema lacks, the form is rendered, the
	 * values are validated on completion, the row is stored. None of them
	 * asked whether a LATER STEP could read the value, and none could: this
	 * bag omitted the key while {@see PortalTaskNode} has placed one since it
	 * was written. So every answer a person typed into a user-task form was
	 * collected and then discarded.
	 *
	 * Placed HERE rather than in each node, so the two callers cannot drift
	 * apart again — the asymmetry was the whole defect.
	 *
	 * ALWAYS PRESENT, sometimes empty. A missing key would make a downstream
	 * `answers.reason` fail one way when the performer skipped the form and
	 * another way when the step declared none, which teaches every author to
	 * write two guards for one question.
	 *
	 * @param Task $task The terminal task.
	 *
	 * @return array<string, mixed> The outcome bag.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-outcome-is-written-onto-every-item-not-only-onto-the-run
	 */
	public static function of(Task $task): array {
		$state = (string)$task->getState();
		$decided = ($state === Task::STATE_COMPLETED);
		$outcome = (new TaskOutcomeFields())->shownOutcome(task: $task);

		return [
			'taskUuid' => $task->getUuid(),
			'state' => $state,
			'decided' => $decided,
			'outcome' => $outcome,
			'rejected' => ($decided === true && TaskState::isRejectingOutcome(outcome: $outcome) === true),
			'comment' => $task->getComment(),
			'result' => $task->getResultText(),
			'answers' => ($task->getResponses() ?? []),
		] + (new TaskOutcomeFields())->completionFields(task: $task);
	}//end of()
}//end class
