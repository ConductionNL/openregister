<?php

/**
 * OpenRegister archival review desk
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\LinkConflictsNotAcknowledgedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Records a reviewer's answer on one destruction-list entry.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalReviewDesk {
	use ArchivalRepliesTrait;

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
	 * Reads an answer and carries it out.
	 *
	 * @var ArchivalAnswerSteps
	 */
	private readonly ArchivalAnswerSteps $steps;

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
		$this->steps = new ArchivalAnswerSteps(services: $services);
	}//end __construct()

	/**
	 * Record the signed-in reviewer's answer on one entry.
	 *
	 * @param string   $id      The list's uuid.
	 * @param string   $entryId The entry's uuid.
	 * @param IRequest $request The request, carrying the answer.
	 *
	 * @return JSONResponse The decision and the entry, or the refusal.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function decideEntryFor(string $id, string $entryId, IRequest $request): JSONResponse {
		$userId = $this->access->currentUserId();
		if ($userId === null) {
			return self::notAuthenticated();
		}

		$read = $this->readEntry(id: $id, entryId: $entryId);
		$refusal = $this->refusedEntry(read: $read, userId: $userId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->recordDecision(
			target: new ArchivalReviewEntry(list: $read['list'], entryId: $entryId, listData: $read['listData']),
			userId: $userId,
			request: $request
		);
	}//end decideEntryFor()

	/**
	 * Why a read entry cannot be answered by this user, if it cannot.
	 *
	 * @param array|JSONResponse $read   The entry as readEntry() returns it.
	 * @param string             $userId The answering user.
	 *
	 * @return JSONResponse|null The refusal, or null when the user may answer.
	 */
	private function refusedEntry(array|JSONResponse $read, string $userId): JSONResponse|null {
		if ($read instanceof JSONResponse) {
			return $read;
		}

		return $this->refuseAnswer(entry: $read['entry'], userId: $userId);
	}//end refusedEntry()

	/**
	 * Read the list and the entry an answer is about.
	 *
	 * @param string $id      The destruction list uuid.
	 * @param string $entryId The uuid of the record the entry is about.
	 *
	 * @return array|JSONResponse `{list, listData, entry}`, or 500 / 404.
	 */
	private function readEntry(string $id, string $entryId): array|JSONResponse {
		try {
			[$list, $listData, $entry] = $this->loadEntry(id: $id, entryId: $entryId);
		} catch (Throwable $e) {
			return $this->access->unreadableList(id: $id, e: $e);
		}

		if ($list === null) {
			return self::listNotFound();
		}

		if ($entry === null) {
			return self::error(error: 'This destruction list has no entry for that record', status: Http::STATUS_NOT_FOUND);
		}

		return ['list' => $list, 'listData' => $listData, 'entry' => $entry];
	}//end readEntry()

	/**
	 * The list, its data and one entry, as stored; any of them may be missing.
	 *
	 * @param string $id      The destruction list UUID.
	 * @param string $entryId The record UUID the entry is about.
	 *
	 * @return array{0: ObjectEntity|null, 1: array, 2: array|null} The list, its data and the entry.
	 *
	 * @throws Throwable When the list cannot be read.
	 */
	private function loadEntry(string $id, string $entryId): array {
		$list = $this->lists->find(uuid: $id);
		$listData = (($list?->getObject()) ?? []);

		return [$list, $listData, $this->reviews->entry(listData: $listData, entryUuid: $entryId)];
	}//end loadEntry()

	/**
	 * Refuse an answer from anybody but the entry's named reviewer.
	 *
	 * An entry nobody is accountable for is refused rather than thrown open.
	 *
	 * @param array  $entry  The entry.
	 * @param string $userId The user answering.
	 *
	 * @return JSONResponse|null 409 / 403, or null when the answer is the reviewer's.
	 */
	private function refuseAnswer(array $entry, string $userId): JSONResponse|null {
		$assigned = ($entry['reviewer'] ?? null);
		if (is_string($assigned) === false || $assigned === '') {
			return self::error(error: 'This entry has no reviewer; assign one before it can be answered', status: Http::STATUS_CONFLICT);
		}

		if ($assigned !== $userId) {
			return self::error(error: 'This entry is somebody else\'s to answer', status: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseAnswer()

	/**
	 * Apply the answer to the record, then write it into the decision history.
	 *
	 * In that order: a transfer whose list could not be made must not leave a
	 * history saying the record was handed over.
	 *
	 * @param ArchivalReviewEntry $target The list and the entry answered.
	 * @param string              $userId  The reviewer answering.
	 * @param IRequest            $request The request.
	 *
	 * @return JSONResponse The recorded decision.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-destroying-over-a-conflict-needs-an-explicit-acknowledgement
	 */
	private function recordDecision(ArchivalReviewEntry $target, string $userId, IRequest $request): JSONResponse {
		$answer = $this->steps->readAnswer(userId: $userId, request: $request);
		if ($answer instanceof JSONResponse) {
			return $answer;
		}

		$answered = $this->answeredList(target: $target, answer: $answer, request: $request);
		if ($answered instanceof JSONResponse) {
			return $answered;
		}

		$this->lists->save(list: $target->list, listData: $answered['listData']);
		$context = ['entry' => $target->entryId] + $this->steps->decisionContext(answer: $answer, overridden: $answered['overridden']);
		$this->access->recordAudit(object: $target->list, action: 'archival.review_decided', context: $context);

		return $this->steps->decidedAnswer(listData: $answered['listData'], entryId: $target->entryId);
	}//end recordDecision()

	/**
	 * Carry out an answer once its link conflicts are settled.
	 *
	 * @param ArchivalReviewEntry  $target The list and the entry answered.
	 * @param ArchivalReviewAnswer $answer  The reviewer's answer.
	 * @param IRequest             $request The request.
	 *
	 * @return array{listData: array, overridden: array}|JSONResponse The list's new data and the overridden conflicts, or the refusal.
	 */
	private function answeredList(ArchivalReviewEntry $target, ArchivalReviewAnswer $answer, IRequest $request): array|JSONResponse {
		// Before anything happens to the record: a destroy over a link
		// conflict is a stated decision, or it is refused.
		$overridden = $this->acknowledgedConflicts(target: $target, answer: $answer, request: $request);
		if ($overridden instanceof JSONResponse) {
			return $overridden;
		}

		$listData = $this->steps->carryOutAnswer(target: $target, answer: $answer, overridden: $overridden);
		if ($listData instanceof JSONResponse) {
			return $listData;
		}

		return ['listData' => $listData, 'overridden' => $overridden];
	}//end answeredList()

	/**
	 * The link conflicts a destroy answer overrides, or 422 when they were not acknowledged.
	 *
	 * @param ArchivalReviewEntry  $target The list and the entry answered.
	 * @param ArchivalReviewAnswer $answer The reviewer's answer.
	 * @param IRequest             $request The request.
	 *
	 * @return array|JSONResponse The overridden conflicts (empty when none), or 422 listing them.
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-destroying-over-a-conflict-needs-an-explicit-acknowledgement
	 */
	private function acknowledgedConflicts(ArchivalReviewEntry $target, ArchivalReviewAnswer $answer, IRequest $request): array|JSONResponse {
		$acknowledged = filter_var($request->getParam('acknowledgeConflicts', false), FILTER_VALIDATE_BOOLEAN);
		try {
			return $this->reviews->assertConflictsAcknowledged(
				entryUuid: $target->entryId,
				answer: $answer->answer,
				acknowledged: $acknowledged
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
