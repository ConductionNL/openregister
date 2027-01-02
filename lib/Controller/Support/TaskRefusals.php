<?php

/**
 * The refusals of a failed task verb
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskFormRefusedException;
use OCA\OpenRegister\Exception\TaskMandateRefusedException;
use OCA\OpenRegister\Exception\TaskSubjectNotFoundException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Translates a failed task verb to its HTTP refusal, the same way for every verb.
 *
 * Validation 400, with the offending `fields` and the refusal `kind` beside the
 * message when a form payload was refused; a subject write the schema or lifecycle
 * refused 422; denial 403 for a caller who may READ the task and 404 for one who may
 * not, so a stranger cannot confirm a uuid by probing a verb; conflict 409; absence
 * 404; everything else a LOGGED 500 with a generic message, never the exception text,
 * which for a database failure carries SQL and bound parameters.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */
final class TaskRefusals {

	/**
	 * The status, and a fixed message (null: the exception's own), of each
	 * failure respondWith() answers without logging. The form refusal (a
	 * TaskValidationException that also names its fields) and the access
	 * denial are answered before this list is read.
	 *
	 * - Validation: 400.
	 * - Subject not found: the object a task names is not there for this
	 *   caller, either because it is not there at all or because they may not
	 *   read it. 404 with the object endpoint's own words, so the two are
	 *   indistinguishable and a create cannot be used to find out which
	 *   objects exist.
	 * - Mandate refused: the delegate does not hold what the task requires.
	 *   422 naming the verb and the person, nothing about the subject or the
	 *   rule.
	 * - Subject write refused: the payload passed the form and the SUBJECT
	 *   refused it, on the ordinary save path: not malformed, not completed.
	 * - Conflict: 409, the current state in the message.
	 * - Does not exist: 404.
	 *
	 * @var array<class-string<Throwable>, array{0: int, 1: string|null}>
	 */
	private const REFUSAL_STATUS = [
		TaskValidationException::class          => [Http::STATUS_BAD_REQUEST, null],
		TaskSubjectNotFoundException::class     => [Http::STATUS_NOT_FOUND, null],
		TaskMandateRefusedException::class      => [Http::STATUS_UNPROCESSABLE_ENTITY, null],
		TaskSubjectWriteRefusedException::class => [Http::STATUS_UNPROCESSABLE_ENTITY, null],
		TaskConflictException::class            => [Http::STATUS_CONFLICT, null],
		DoesNotExistException::class            => [Http::STATUS_NOT_FOUND, 'No such task'],
	];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface|null $logger Where an unexpected failure is logged; null logs nothing.
	 */
	public function __construct(
		private readonly ?LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The response for a failed verb, by the kind of failure; see respondWith().
	 *
	 * @param Throwable   $failure The failure.
	 * @param string|null $uuid    The task acted on, for the denial mapping.
	 * @param callable(string): bool $mayRead Whether the caller may read the task with a uuid, fail-closed.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-validation-failure-names-its-fields-and-completes-nothing
	 */
	public function refusalFor(Throwable $failure, ?string $uuid, callable $mayRead): JSONResponse {
		if ($failure instanceof TaskFormRefusedException) {
			return self::formRefusal(refused: $failure);
		}

		if ($failure instanceof TaskAccessDeniedException) {
			return $this->accessRefusal(denied: $failure, uuid: $uuid, mayRead: $mayRead);
		}

		$known = $this->knownRefusal(failure: $failure);
		if ($known !== null) {
			return $known;
		}

		return $this->unexpectedFailure(failure: $failure, uuid: $uuid);
	}//end refusalFor()

	/**
	 * Log a failure no refusal maps, and answer 500 without its details.
	 *
	 * @param Throwable   $failure The failure.
	 * @param string|null $uuid    The task acted on.
	 *
	 * @return JSONResponse The 500.
	 */
	private function unexpectedFailure(Throwable $failure, ?string $uuid): JSONResponse {
		$this->logger?->error(
			'[TaskController] Task operation failed: ' . $failure->getMessage(),
			['uuid' => $uuid, 'exception' => $failure]
		);

		return new JSONResponse(['error' => 'The task operation failed. The details are in the server log.'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end unexpectedFailure()

	/**
	 * The form contract's refusal: the fields machine-readable next to the
	 * message, and the kind, so a client can flag each field and tell an
	 * undeclared key from a missing required input.
	 *
	 * @param TaskFormRefusedException $refused The refusal.
	 *
	 * @return JSONResponse The 400.
	 */
	private static function formRefusal(TaskFormRefusedException $refused): JSONResponse {
		return new JSONResponse(
			[
				'error' => $refused->getMessage(),
				'fields' => $refused->getFields(),
				'kind' => $refused->getKind(),
			],
			Http::STATUS_BAD_REQUEST
		);
	}//end formRefusal()

	/**
	 * The response for a failure with a fixed status (REFUSAL_STATUS), or
	 * null for one that is not listed there.
	 *
	 * @param Throwable $failure The failure.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	private function knownRefusal(Throwable $failure): ?JSONResponse {
		foreach (self::REFUSAL_STATUS as $class => [$status, $message]) {
			if ($failure instanceof $class) {
				return new JSONResponse(['error' => $message ?? $failure->getMessage()], $status);
			}
		}

		return null;
	}//end knownRefusal()

	/**
	 * The response for an access denial: 404 when the caller may not even
	 * read the task, so a denial does not tell which tasks exist; else 403.
	 *
	 * @param TaskAccessDeniedException $denied The denial.
	 * @param string|null               $uuid   The task acted on.
	 * @param callable(string): bool    $mayRead Whether the caller may read the task with a uuid, fail-closed.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	private function accessRefusal(TaskAccessDeniedException $denied, ?string $uuid, callable $mayRead): JSONResponse {
		if ($uuid !== null && $mayRead($uuid) === false) {
			return new JSONResponse(['error' => 'No such task'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['error' => $denied->getMessage()], Http::STATUS_FORBIDDEN);
	}//end accessRefusal()
}//end class
