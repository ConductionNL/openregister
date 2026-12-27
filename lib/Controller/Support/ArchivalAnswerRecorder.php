<?php

/**
 * OpenRegister archival answer recorder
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

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Records a reviewer's answer on a destruction-list entry: carry it out, save the list, leave the audit line.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalAnswerRecorder {

	/**
	 * Finds and saves the destruction lists this instance holds.
	 *
	 * @var DestructionListRepositoryInterface
	 */
	private readonly DestructionListRepositoryInterface $lists;

	/**
	 * Assignment, sign-off and the decision history.
	 *
	 * @var DestructionReviewServiceInterface
	 */
	private readonly DestructionReviewServiceInterface $reviews;

	/**
	 * Settles the link conflicts an answer overrides.
	 *
	 * @var ArchivalAnswerChecks
	 */
	private readonly ArchivalAnswerChecks $checks;

	/**
	 * Carries an answer out against the record.
	 *
	 * @var ArchivalAnswerCarrier
	 */
	private readonly ArchivalAnswerCarrier $carrier;

	/**
	 * Constructor.
	 *
	 * @param ArchivalAccess             $access   Who is calling, and the audit line.
	 * @param ArchivalControllerServices $services The archival controller services.
	 */
	public function __construct(
		private readonly ArchivalAccess $access,
		ArchivalControllerServices $services,
	) {
		$this->lists = $services->mappers->lists;
		$this->reviews = $services->decisions->reviews;
		$this->checks = new ArchivalAnswerChecks(services: $services);
		$this->carrier = new ArchivalAnswerCarrier(services: $services);
	}//end __construct()

	/**
	 * Apply the answer to the record, then write it into the decision history.
	 *
	 * In that order: a transfer whose list could not be made must not leave a
	 * history saying the record was handed over.
	 *
	 * @param ArchivalReviewEntry                $target The list and the entry answered.
	 * @param ArchivalAnswerRequest|JSONResponse $asked  The answer the request gave, or why it is not one.
	 *
	 * @return JSONResponse The recorded decision.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-destroying-over-a-conflict-needs-an-explicit-acknowledgement
	 */
	public function record(ArchivalReviewEntry $target, ArchivalAnswerRequest|JSONResponse $asked): JSONResponse {
		if ($asked instanceof JSONResponse) {
			return $asked;
		}

		$answered = $this->answeredList(target: $target, asked: $asked);
		if ($answered instanceof JSONResponse) {
			return $answered;
		}

		$this->lists->save(list: $target->list, listData: $answered['listData']);
		$context = ['entry' => $target->entryId] + $asked->answer->decisionContext(overridden: $answered['overridden']);
		$this->access->recordAudit(event: new ObjectAuditEvent(object: $target->list, action: 'archival.review_decided', context: $context));

		return $this->decidedAnswer(listData: $answered['listData'], entryId: $target->entryId);
	}//end record()

	/**
	 * Carry out an answer once its link conflicts are settled.
	 *
	 * @param ArchivalReviewEntry   $target The list and the entry answered.
	 * @param ArchivalAnswerRequest $asked  The reviewer's answer and whether they acknowledged the conflicts.
	 *
	 * @return array{listData: array, overridden: array}|JSONResponse The list's new data and the overridden conflicts, or the refusal.
	 */
	private function answeredList(ArchivalReviewEntry $target, ArchivalAnswerRequest $asked): array|JSONResponse {
		// Before anything happens to the record: a destroy over a link
		// conflict is a stated decision, or it is refused.
		$overridden = $this->checks->acknowledgedConflicts(target: $target, asked: $asked);
		if ($overridden instanceof JSONResponse) {
			return $overridden;
		}

		$listData = $this->carrier->carryOutAnswer(
			target: $target,
			given: new ArchivalOverriddenAnswer(answer: $asked->answer, overridden: $overridden)
		);
		if ($listData instanceof JSONResponse) {
			return $listData;
		}

		return ['listData' => $listData, 'overridden' => $overridden];
	}//end answeredList()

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
}//end class
