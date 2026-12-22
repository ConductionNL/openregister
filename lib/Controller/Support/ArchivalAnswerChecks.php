<?php

/**
 * OpenRegister archival answer checks
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\LinkConflictsNotAcknowledgedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads a reviewer's answer from the request and settles the link conflicts it overrides.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalAnswerChecks {
	/**
	 * Assignment, sign-off and the decision history.
	 *
	 * @var DestructionReviewServiceInterface
	 */
	private readonly DestructionReviewServiceInterface $reviews;

	/**
	 * Constructor.
	 *
	 * @param ArchivalControllerServices $services The archival controller services.
	 */
	public function __construct(ArchivalControllerServices $services) {
		$this->reviews = $services->decisions->reviews;
	}//end __construct()

	/**
	 * Read the reviewer's answer from the request and refuse one that is not an answer.
	 *
	 * @param string   $userId  The reviewer answering.
	 * @param IRequest $request The request.
	 *
	 * @return ArchivalAnswerRequest|JSONResponse The answer, or 400 for an unknown answer.
	 */
	public function readAnswer(string $userId, IRequest $request): ArchivalAnswerRequest|JSONResponse {
		$answer = (string)$request->getParam('answer', '');
		$reason = (string)$request->getParam('reason', '');
		$newDate = $this->newDateParam(request: $request);

		if (in_array($answer, DestructionReviewServiceInterface::ANSWERS, true) === false) {
			return $this->notAnAnswer(answer: $answer);
		}

		$acknowledged = filter_var($request->getParam('acknowledgeConflicts', false), FILTER_VALIDATE_BOOLEAN);

		return new ArchivalAnswerRequest(
			answer: new ArchivalReviewAnswer(answer: $answer, reason: $reason, newDate: $newDate, reviewer: $userId),
			acknowledged: $acknowledged
		);
	}//end readAnswer()

	/**
	 * The 400 for an answer that is not one of the review answers.
	 *
	 * @param string $answer What was sent.
	 *
	 * @return JSONResponse
	 */
	private function notAnAnswer(string $answer): JSONResponse {
		$answers = implode(', ', DestructionReviewServiceInterface::ANSWERS);

		return new JSONResponse(
			data: ['error' => sprintf('"%s" is not a review answer; the answers are %s', $answer, $answers)],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end notAnAnswer()

	/**
	 * The new archiefactiedatum a postpone answer gives.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return string|null The date as sent, or null when none was sent.
	 */
	private function newDateParam(IRequest $request): ?string {
		$newDate = $request->getParam('newArchiefactiedatum');
		if ($newDate === null) {
			return null;
		}

		return (string)$newDate;
	}//end newDateParam()

	/**
	 * The link conflicts a destroy answer overrides, or 422 when they were not acknowledged.
	 *
	 * @param ArchivalReviewEntry   $target The list and the entry answered.
	 * @param ArchivalAnswerRequest $asked  The reviewer's answer and whether they acknowledged the conflicts.
	 *
	 * @return array|JSONResponse The overridden conflicts (empty when none), or 422 listing them.
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-destroying-over-a-conflict-needs-an-explicit-acknowledgement
	 */
	public function acknowledgedConflicts(ArchivalReviewEntry $target, ArchivalAnswerRequest $asked): array|JSONResponse {
		try {
			return $this->reviews->assertConflictsAcknowledged(
				entryUuid: $target->entryId,
				answer: $asked->answer->answer,
				acknowledged: $asked->acknowledged
			);
		} catch (LinkConflictsNotAcknowledgedException $e) {
			return $this->unacknowledgedConflicts(e: $e);
		}
	}//end acknowledgedConflicts()

	/**
	 * The refusal of a destroy over link conflicts nobody acknowledged.
	 *
	 * @param LinkConflictsNotAcknowledgedException $e The refusal, with the conflicts.
	 *
	 * @return JSONResponse A 422 naming the conflicts.
	 */
	private function unacknowledgedConflicts(LinkConflictsNotAcknowledgedException $e): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => $e->getMessage(),
				'linkConflicts' => $e->getConflicts(),
				'linkConflictsTruncated' => $e->isTruncated(),
			],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end unacknowledgedConflicts()
}//end class
