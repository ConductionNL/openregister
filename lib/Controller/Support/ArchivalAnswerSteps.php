<?php

/**
 * OpenRegister archival answer steps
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
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Reads a reviewer's answer from the request and carries it out against the record.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalAnswerSteps {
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
	 * The answer to a recorded decision: the decision just made and the entry as it now stands.
	 *
	 * @param array  $listData The list's data after the decision.
	 * @param string $entryId  The record UUID the entry is about.
	 *
	 * @return JSONResponse The decision and the entry.
	 */
	public function decidedAnswer(array $listData, string $entryId): JSONResponse {
		$decisions = ($listData['decisions'] ?? []);
		$decision = end($decisions);
		$entry = $this->reviews->entry(listData: $listData, entryUuid: $entryId);

		return new JSONResponse(data: ['decision' => $decision, 'entry' => $entry], statusCode: Http::STATUS_OK);
	}//end decidedAnswer()

	/**
	 * Read the reviewer's answer from the request and refuse one that is not an answer.
	 *
	 * @param string   $userId  The reviewer answering.
	 * @param IRequest $request The request.
	 *
	 * @return ArchivalReviewAnswer|JSONResponse The answer, or 400 for an unknown answer.
	 */
	public function readAnswer(string $userId, IRequest $request): ArchivalReviewAnswer|JSONResponse {
		$answer = (string)$request->getParam('answer', '');
		$reason = (string)$request->getParam('reason', '');
		$newDate = $this->newDateParam(request: $request);

		if (in_array($answer, DestructionReviewServiceInterface::ANSWERS, true) === false) {
			$answers = implode(', ', DestructionReviewServiceInterface::ANSWERS);
			return new JSONResponse(
				data: ['error' => sprintf('"%s" is not a review answer; the answers are %s', $answer, $answers)],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return new ArchivalReviewAnswer(answer: $answer, reason: $reason, newDate: $newDate, reviewer: $userId);
	}//end readAnswer()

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
	 * Carry the answer out on the record, then write it into the list's data.
	 *
	 * @param ArchivalReviewEntry              $target     The list and the entry answered.
	 * @param ArchivalReviewAnswer             $answer     The reviewer's answer.
	 * @param array<int, array<string, mixed>> $overridden The link conflicts an acknowledged destroy overrides.
	 *
	 * @return array|JSONResponse The list data with the decision, or 400 / 500.
	 */
	public function carryOutAnswer(ArchivalReviewEntry $target, ArchivalReviewAnswer $answer, array $overridden = []): array|JSONResponse {
		try {
			return $this->applyAnswer(target: $target, answer: $answer, overridden: $overridden);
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
	 * @param ArchivalReviewEntry  $target     The list and the entry answered.
	 * @param ArchivalReviewAnswer $answer     The reviewer's answer.
	 * @param array                $overridden The link conflicts a destroy overrides.
	 *
	 * @return array The list's data with the answer recorded.
	 *
	 * @throws InvalidArgumentException When the answer is not valid for the entry.
	 * @throws RuntimeException         When the outcome could not be carried out.
	 */
	private function applyAnswer(ArchivalReviewEntry $target, ArchivalReviewAnswer $answer, array $overridden): array {
		$given = $this->givenAnswer(answer: $answer);
		$transferRef = $this->outcomes->apply(entryUuid: $target->entryId, given: $given);

		return $this->reviews->recordAnswer(
			listData: $target->listData,
			entryUuid: $target->entryId,
			given: $given,
			transferRef: $transferRef,
			overriddenConflicts: $overridden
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

	/**
	 * The audit context of a review answer; a destroy says how many link conflicts it overrode.
	 *
	 * @param ArchivalReviewAnswer $answer     The answer given.
	 * @param array<mixed>         $overridden The link conflicts a destroy overrides.
	 *
	 * @return array<string, mixed>
	 */
	public function decisionContext(ArchivalReviewAnswer $answer, array $overridden): array {
		$context = [
			'answer' => $answer->answer,
			'reviewer' => $answer->reviewer,
		];
		// The other answers destroy nothing.
		if ($answer->answer === DestructionReviewServiceInterface::ANSWER_DESTROY) {
			$context['overriddenConflicts'] = count($overridden);
		}

		return $context;
	}//end decisionContext()
}//end class
