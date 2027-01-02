<?php

/**
 * OpenRegister TaskRefusals
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Exception\TaskFormRefusedException;
use OCA\OpenRegister\Exception\TaskMandateRefusedException;
use OCA\OpenRegister\Exception\TaskSubjectNotFoundException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Kernel\Contracts\TaskManagerInterface;
use OCA\OpenRegister\Service\Task\TaskAuthorizationServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The response for a failed task verb, by the kind of failure.
 *
 * A form refusal names its fields; an access denial answers 404 when the
 * caller may not even read the task; a listed failure has a fixed status;
 * anything else is logged and answered 500 without its details.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */
final class TaskRefusals {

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
	 * @param TaskManagerInterface              $tasks         The task store, for the read check of a denial.
	 * @param TaskAuthorizationServiceInterface $authorization The read check.
	 * @param TaskSessionCaller                 $caller        The session user.
	 * @param LoggerInterface|null              $logger        The log for unexpected failures.
	 */
	public function __construct(
		private readonly TaskManagerInterface $tasks,
		private readonly TaskAuthorizationServiceInterface $authorization,
		private readonly TaskSessionCaller $caller,
		private readonly ?LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The response for a failed verb.
	 *
	 * @param Throwable   $failure The failure.
	 * @param string|null $uuid    The task acted on, for the denial mapping.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function responseFor(Throwable $failure, ?string $uuid): JSONResponse {
		if ($failure instanceof TaskFormRefusedException) {
			return self::formRefusal(refused: $failure);
		}

		if ($failure instanceof TaskAccessDeniedException) {
			return $this->accessRefusal(denied: $failure, uuid: $uuid);
		}

		$known = self::knownRefusal(failure: $failure);
		if ($known !== null) {
			return $known;
		}

		$this->logger?->error(
			'[TaskController] Task operation failed: ' . $failure->getMessage(),
			['uuid' => $uuid, 'exception' => $failure]
		);

		return new JSONResponse(['error' => 'The task operation failed. The details are in the server log.'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end responseFor()

	/**
	 * The form contract's refusal: the fields and the kind next to the message.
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
	 * The response for a failure with a fixed status, or null for one not listed.
	 *
	 * @param Throwable $failure The failure.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	private static function knownRefusal(Throwable $failure): ?JSONResponse {
		foreach (self::REFUSAL_STATUS as $class => [$status, $message]) {
			if ($failure instanceof $class) {
				return new JSONResponse(['error' => $message ?? $failure->getMessage()], $status);
			}
		}

		return null;
	}//end knownRefusal()

	/**
	 * An access denial: 404 when the caller may not even read the task, else 403.
	 *
	 * @param TaskAccessDeniedException $denied The denial.
	 * @param string|null               $uuid   The task acted on.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function accessRefusal(TaskAccessDeniedException $denied, ?string $uuid): JSONResponse {
		if ($uuid !== null && $this->mayRead(uuid: $uuid) === false) {
			return new JSONResponse(['error' => 'No such task'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['error' => $denied->getMessage()], Http::STATUS_FORBIDDEN);
	}//end accessRefusal()

	/**
	 * Whether the caller may read the task with this uuid, fail-closed.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return boolean False when absent, invisible or undeterminable.
	 */
	private function mayRead(string $uuid): bool {
		try {
			return $this->authorization->mayRead(task: $this->tasks->get(uuid: $uuid), uid: $this->caller->uid());
		} catch (Throwable) {
			return false;
		}
	}//end mayRead()
}//end class
