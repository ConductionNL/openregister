<?php

/**
 * OpenRegister archival answer carrier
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

use InvalidArgumentException;
use OCA\OpenRegister\Service\Archival\AnswerOutcome;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Carries a reviewer's answer out against the record and writes it into the list's data.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalAnswerCarrier {
	/**
	 * Assignment, sign-off and the decision history.
	 *
	 * @var DestructionReviewServiceInterface
	 */
	private readonly DestructionReviewServiceInterface $reviews;

	/**
	 * Carries an answer out against the record.
	 *
	 * @var ReviewOutcomeServiceInterface
	 */
	private readonly ReviewOutcomeServiceInterface $outcomes;

	/**
	 * Logger instance.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param ArchivalControllerServices $services The archival controller services.
	 */
	public function __construct(ArchivalControllerServices $services) {
		$this->reviews = $services->decisions->reviews;
		$this->outcomes = $services->decisions->outcomes;
		$this->logger = $services->session->logger;
	}//end __construct()

	/**
	 * Carry the answer out on the record, then write it into the list's data.
	 *
	 * @param ArchivalReviewEntry      $target The list and the entry answered.
	 * @param ArchivalOverriddenAnswer $given  The reviewer's answer and the link conflicts an acknowledged destroy overrides.
	 *
	 * @return array|JSONResponse The list data with the decision, or 400 / 500.
	 */
	public function carryOutAnswer(ArchivalReviewEntry $target, ArchivalOverriddenAnswer $given): array|JSONResponse {
		try {
			return $this->applyAnswer(target: $target, given: $given);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			$this->logger->error('[ArchivalController] Review answer could not be carried out: ' . $e->getMessage());
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end carryOutAnswer()

	/**
	 * Carry out a reviewer's answer and record it on the list.
	 *
	 * @param ArchivalReviewEntry      $target The list and the entry answered.
	 * @param ArchivalOverriddenAnswer $given  The reviewer's answer and the link conflicts a destroy overrides.
	 *
	 * @return array The list's data with the answer recorded.
	 *
	 * @throws InvalidArgumentException When the answer is not valid for the entry.
	 * @throws RuntimeException         When the outcome could not be carried out.
	 */
	private function applyAnswer(ArchivalReviewEntry $target, ArchivalOverriddenAnswer $given): array {
		$answer = $this->givenAnswer(answer: $given->answer);
		$transferRef = $this->outcomes->apply(entryUuid: $target->entryId, given: $answer);

		return $this->reviews->recordAnswer(
			listData: $target->listData,
			entryUuid: $target->entryId,
			given: $answer,
			outcome: new AnswerOutcome(transferRef: $transferRef, overriddenConflicts: $given->overridden)
		);
	}//end applyAnswer()

	/**
	 * The review service's form of a reviewer's answer.
	 *
	 * @param ArchivalReviewAnswer $answer The answer as the request gave it.
	 *
	 * @return ReviewerAnswer The validated answer.
	 *
	 * @throws InvalidArgumentException When the answer is not valid.
	 */
	private function givenAnswer(ArchivalReviewAnswer $answer): ReviewerAnswer {
		return $this->reviews->reviewerAnswer(
			answer: $answer->answer,
			reason: $answer->reason,
			newDate: $answer->newDate,
			reviewer: $answer->reviewer
		);
	}//end givenAnswer()
}//end class
