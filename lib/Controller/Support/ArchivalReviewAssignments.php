<?php

/**
 * OpenRegister archival review assignments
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

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewerAssignment;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Assigns or unassigns the reviewer of one destruction-list entry.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalReviewAssignments {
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
	}//end __construct()

	/**
	 * Assign or unassign the reviewer of one entry of a destruction list.
	 *
	 * @param string       $id       The list's uuid.
	 * @param string       $entryId  The entry's uuid.
	 * @param IRequest     $request  The request, carrying `reviewer`.
	 *
	 * @return JSONResponse The entry and the entries still unassigned, or the refusal.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function assignReviewerFor(string $id, string $entryId, IRequest $request): JSONResponse {
		$list = $this->archivistList(id: $id);
		if ($list instanceof JSONResponse) {
			return $list;
		}

		$reviewer = $request->getParam('reviewer');
		if ($reviewer !== null && is_string($reviewer) === false) {
			return self::error(error: 'A reviewer is a user id, or null to unassign', status: Http::STATUS_BAD_REQUEST);
		}

		return $this->assignReviewerOn(
			target: new ArchivalReviewEntry(list: $list, entryId: $entryId, listData: $list->getObject()),
			reviewer: $reviewer
		);
	}//end assignReviewerFor()

	/**
	 * The destruction list an archivist asks for, or why it cannot be had.
	 *
	 * @param string $id The destruction list UUID.
	 *
	 * @return ObjectEntity|JSONResponse The list, or the refusal (not an archivist, or no such list).
	 */
	private function archivistList(string $id): ObjectEntity|JSONResponse {
		$authCheck = $this->access->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		return ($this->lists->find(uuid: $id) ?? self::listNotFound());
	}//end archivistList()

	/**
	 * Name the reviewer on the entry, save the list and record the act.
	 *
	 * @param ArchivalReviewEntry $target   The list and the entry to assign.
	 * @param string|null         $reviewer The reviewer's user id, or null to unassign.
	 *
	 * @return JSONResponse 200 with the entry, or 400 when the list holds no such entry.
	 */
	private function assignReviewerOn(ArchivalReviewEntry $target, string|null $reviewer): JSONResponse {
		$entryId = $target->entryId;

		try {
			$listData = $this->reviews->assignReviewer(
				listData: $target->listData,
				assignment: new ReviewerAssignment(entryUuid: $entryId, reviewer: $reviewer, assignedAt: new DateTimeImmutable())
			);
		} catch (InvalidArgumentException $e) {
			return self::error(error: $e->getMessage(), status: Http::STATUS_BAD_REQUEST);
		}

		$this->lists->save(list: $target->list, listData: $listData);
		$this->access->recordAudit(object: $target->list, action: 'archival.review_assigned', context: ['entry' => $entryId, 'reviewer' => $reviewer]);

		return $this->assignedAnswer(listData: $listData, entryId: $entryId);
	}//end assignReviewerOn()

	/**
	 * The answer to an assignment: the entry as it now stands and the entries still unassigned.
	 *
	 * @param array  $listData The list's data after the assignment.
	 * @param string $entryId  The record UUID the entry is about.
	 *
	 * @return JSONResponse The entry and the unassigned entries.
	 */
	private function assignedAnswer(array $listData, string $entryId): JSONResponse {
		return new JSONResponse(
			data: [
				'entry' => $this->reviews->entry(listData: $listData, entryUuid: $entryId),
				'unassignedEntries' => $this->reviews->unassignedEntries(listData: $listData),
			],
			statusCode: Http::STATUS_OK
		);
	}//end assignedAnswer()
}//end class
