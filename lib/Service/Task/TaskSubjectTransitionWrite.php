<?php

/**
 * Runs a task form's lifecycle transition on its subject and answers its refusals task-side.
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
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskFormRefusedException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use RuntimeException;

/**
 * The transition path of TaskFormSubjectWriter: the engine's write, and the
 * engine's refusals translated into the task endpoint's own exceptions.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
 */
final class TaskSubjectTransitionWrite {
	/**
	 * Set up the write.
	 *
	 * @param TransitionEngine $engine The one allowlist, and the transition write.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
	 */
	public function __construct(
		private readonly TransitionEngine $engine,
	) {
	}//end __construct()

	/**
	 * The transition path: allowlist, merge and lifecycle flip in one save.
	 *
	 * @param TaskSubjectTransition $target The subject object and the lifecycle action.
	 * @param array<string, mixed> $data The submitted values.
	 *
	 * @return void
	 *
	 * @throws TaskFormRefusedException When the allowlist refuses.
	 * @throws TaskAccessDeniedException When the caller may not transition the object.
	 * @throws TaskSubjectWriteRefusedException When the schema or the lifecycle refuses.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
	 */
	public function transition(TaskSubjectTransition $target, array $data): void {
		try {
			$this->engine->transition(objectId: $target->objectUuid, action: $target->action, data: $data);
		} catch (InvalidTransitionInputException $refused) {
			// The engine's kind is not recoverable from its declaration here,
			// so read it off the message the same method wrote.
			throw self::refusal(refused: $refused, declared: null);
		} catch (NotAuthorizedException $denied) {
			throw new TaskAccessDeniedException(message: $denied->getMessage());
		} catch (LifecycleSubjectNotFoundException $missing) {
			throw self::subjectNotFound(missing: $missing);
		} catch (HookStoppedException | ValidationException | CustomValidationException | RuntimeException $refused) {
			throw new TaskSubjectWriteRefusedException(message: $refused->getMessage(), previous: $refused);
		}
	}//end transition()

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

	/**
	 * The task-side 400 for an allowlist refusal, its kind derived rather than guessed.
	 *
	 * @param InvalidTransitionInputException $refused The engine's refusal.
	 * @param array<int, array{field: string, required: bool}>|null $declared The declaration, when this class holds it.
	 *
	 * @return TaskFormRefusedException The translated refusal.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-validation-failure-names-its-fields-and-completes-nothing
	 */
	public function refusal(InvalidTransitionInputException $refused, ?array $declared): TaskFormRefusedException {
		return new TaskFormRefusedException(
			message: $refused->getMessage(),
			kind: self::refusalKind(refused: $refused, declared: $declared),
			fields: $refused->getFields()
		);
	}//end refusal()

	/**
	 * Whether an allowlist refusal names missing or undeclared fields.
	 *
	 * @param InvalidTransitionInputException $refused The engine's refusal.
	 * @param array<int, array{field: string, required: bool}>|null $declared The declaration, when known.
	 *
	 * @return string One of the TaskFormRefusedException kinds.
	 */
	private static function refusalKind(InvalidTransitionInputException $refused, ?array $declared): string {
		if ($declared !== null) {
			return self::declaredKind(fields: $refused->getFields(), declared: $declared);
		}

		if (str_contains($refused->getMessage(), 'missing required') === true) {
			return TaskFormRefusedException::KIND_MISSING;
		}

		return TaskFormRefusedException::KIND_UNDECLARED;
	}//end refusalKind()

	/**
	 * Missing when every refused field was declared, undeclared otherwise.
	 *
	 * @param array<int, string> $fields The refused fields.
	 * @param array<int, array{field: string, required: bool}> $declared The declaration.
	 *
	 * @return string One of the TaskFormRefusedException kinds.
	 */
	private static function declaredKind(array $fields, array $declared): string {
		if ($fields !== [] && array_diff($fields, array_column($declared, 'field')) === []) {
			return TaskFormRefusedException::KIND_MISSING;
		}

		return TaskFormRefusedException::KIND_UNDECLARED;
	}//end declaredKind()
}//end class
