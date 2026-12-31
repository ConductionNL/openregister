<?php

/**
 * The inline form path: accepted field values through the ordinary object write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineInterface;
use RuntimeException;

/**
 * Runs a task form's lifecycle transition on its subject and names a refusal the way the task API does.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
 */
final class TaskSubjectTransitionRun {

	/**
	 * Constructor.
	 *
	 * @param TransitionEngineInterface $engine The one allowlist, and the transition write.
	 */
	public function __construct(
		private readonly TransitionEngineInterface $engine,
	) {
	}//end __construct()

	/**
	 * The transition path: allowlist, merge and lifecycle flip in one save.
	 *
	 * @param TaskSubjectTransition $target The subject object and the lifecycle action.
	 * @param array<string, mixed>  $data   The submitted values.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\InvalidTransitionInputException When the allowlist refuses; the caller names it.
	 * @throws TaskAccessDeniedException When the caller may not transition the object.
	 * @throws TaskSubjectWriteRefusedException When the schema or the lifecycle refuses.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
	 */
	public function run(TaskSubjectTransition $target, array $data): void {
		try {
			$this->engine->transition(objectId: $target->objectUuid, action: $target->action, data: $data);
		} catch (NotAuthorizedException $denied) {
			throw new TaskAccessDeniedException(message: $denied->getMessage());
		} catch (LifecycleSubjectNotFoundException $missing) {
			throw self::subjectNotFound(missing: $missing);
		} catch (HookStoppedException | ValidationException | CustomValidationException | RuntimeException $refused) {
			throw new TaskSubjectWriteRefusedException(message: $refused->getMessage(), previous: $refused);
		}
	}//end run()

	/**
	 * The task-side answer to the engine's "subject not found".
	 *
	 * The engine reports a subject the caller may not READ as "not found",
	 * so the object endpoints do not leak its existence. The task endpoint
	 * has already shown this performer the task, so it keeps answering a
	 * read denial as the access denial it was.
	 *
	 * @param LifecycleSubjectNotFoundException $missing The engine's report.
	 *
	 * @return TaskAccessDeniedException|TaskSubjectWriteRefusedException The translated exception.
	 */
	private static function subjectNotFound(LifecycleSubjectNotFoundException $missing): TaskAccessDeniedException|TaskSubjectWriteRefusedException {
		$cause = $missing->getPrevious();
		if ($cause instanceof NotAuthorizedException) {
			return new TaskAccessDeniedException(message: $cause->getMessage());
		}

		return new TaskSubjectWriteRefusedException(message: $missing->getMessage(), previous: $missing);
	}//end subjectNotFound()
}//end class
