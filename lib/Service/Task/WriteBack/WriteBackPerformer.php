<?php

/**
 * Runs an admitted calendar verb through the authorized task lifecycle.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task\WriteBack
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-ticking-off-the-vtodo-completes-the-engine-task-through-authorization
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task\WriteBack;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;

/**
 * The step of TaskVtodoWriteBackGate that mutates: the lifecycle performs the verb, and a
 * refusal from it is made visible as a refused write-back before it is rethrown.
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-ticking-off-the-vtodo-completes-the-engine-task-through-authorization
 */
final class WriteBackPerformer {

	/**
	 * Constructor.
	 *
	 * @param TaskServiceInterface $tasks   The authorized lifecycle: the ONLY thing that mutates a task.
	 * @param WriteBackRefusal     $refusal Makes a refusal visible: audit, restore, notice, log.
	 */
	public function __construct(
		private readonly TaskServiceInterface $tasks,
		private readonly WriteBackRefusal $refusal,
	) {
	}//end __construct()

	/**
	 * Perform an admitted calendar verb; a refusal from the lifecycle is
	 * recorded as a refused write-back and rethrown.
	 *
	 * @param WriteBackAttempt $attempt The admitted attempt.
	 *
	 * @return Task The task after the verb.
	 *
	 * @throws TaskAccessDeniedException When the lifecycle denies the verb.
	 * @throws TaskConflictException|TaskValidationException When it refuses it.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-ticking-off-the-vtodo-completes-the-engine-task-through-authorization
	 */
	public function performOrRefuse(WriteBackAttempt $attempt): Task {
		try {
			return $this->perform(attempt: $attempt);
		} catch (TaskAccessDeniedException $denied) {
			// The lifecycle audited this denial already (authorizeOrRecord).
			$this->refusal->refuseRecorded(attempt: $attempt, reason: $denied->getMessage());
			throw $denied;
		} catch (TaskConflictException | TaskValidationException $refused) {
			$this->refusal->refuse(attempt: $attempt, reason: $refused->getMessage());
			throw $refused;
		}
	}//end performOrRefuse()

	/**
	 * Run the verb through the authorized lifecycle.
	 *
	 * @param WriteBackAttempt $attempt The attempt, its verb one of the gate's VERBS.
	 *
	 * @return Task The task after the verb.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-ticking-off-the-vtodo-completes-the-engine-task-through-authorization
	 */
	private function perform(WriteBackAttempt $attempt): Task {
		if ($attempt->verb === 'cancel') {
			return $this->tasks->cancel(ref: new TaskActorRef(uuid: $attempt->taskUuid, actor: $attempt->actor), reason: 'Cancelled from the calendar.');
		}

		return $this->tasks->completeWithAnswer(uuid: $attempt->taskUuid, answer: new TaskAnswer(outcome: 'done'), actor: $attempt->actor);
	}//end perform()
}//end class
