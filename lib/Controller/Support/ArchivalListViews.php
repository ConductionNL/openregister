<?php

/**
 * OpenRegister archival list views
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
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Reads destruction lists: the overview, a summary per list and the detail of one.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalListViews {
	use ArchivalRepliesTrait;

	/**
	 * Finds the destruction lists this instance holds.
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
	 * Recomputes the entries' link conflicts on a read; null when not wired.
	 *
	 * @var DestructionListConflictRefresh|null
	 */
	private readonly ?DestructionListConflictRefresh $conflictRefresh;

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
		$this->conflictRefresh = $services->decisions->conflictRefresh;
	}//end __construct()

	/**
	 * Why the destruction lists cannot be read: not an archivist, or no list register configured.
	 *
	 * @param array $empty The empty result an unconfigured instance answers.
	 *
	 * @return JSONResponse|null The refusal, or null when the lists can be read.
	 */
	public function refuseListsRead(array $empty): ?JSONResponse {
		$authCheck = $this->access->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		if ($this->lists->isConfigured() === false) {
			return self::notConfigured(empty: $empty);
		}

		return null;
	}//end refuseListsRead()

	/**
	 * The overview answer: the summary rows and the filter they were read with.
	 *
	 * @param array<int, array> $results The summary rows.
	 * @param mixed             $status  The `status` query parameter.
	 *
	 * @return JSONResponse The overview.
	 */
	public function listsOverview(array $results, mixed $status): JSONResponse {
		return new JSONResponse(
			data: [
				'results' => $results,
				'total' => count($results),
				'configured' => true,
				'filter' => $status,
			],
			statusCode: Http::STATUS_OK
		);
	}//end listsOverview()

	/**
	 * The overview rows of the lists a `status` query parameter asks for.
	 *
	 * @param mixed $status The query parameter.
	 *
	 * @return array<int, array> The summary rows.
	 */
	public function listSummaries(mixed $status): array {
		$results = [];
		foreach ($this->lists->findLists(statuses: $this->statusFilter(status: $status)) as $list) {
			$results[] = $this->listSummary(list: $list);
		}

		return $results;
	}//end listSummaries()

	/**
	 * The statuses a `status` query parameter asks for.
	 *
	 * @param mixed $status The query parameter.
	 *
	 * @return array|null The one status, or null for every status.
	 */
	private function statusFilter(mixed $status): array|null {
		if (is_string($status) === true && $status !== '') {
			return [$status];
		}

		return null;
	}//end statusFilter()

	/**
	 * One destruction list as the overview lists it.
	 *
	 * @param ObjectEntity $list The destruction list object.
	 *
	 * @return array The summary row.
	 */
	private function listSummary(ObjectEntity $list): array {
		$listData = $list->getObject();
		$unassigned = $this->reviews->unassignedEntries(listData: $listData);

		return [
			'uuid' => $list->getUuid(),
			'status' => ($listData['status'] ?? null),
			'createdAt' => ($listData['createdAt'] ?? null),
			'createdBy' => ($listData['createdBy'] ?? null),
			'entryCount' => count($this->reviews->entries(listData: $listData)),
			'unassignedCount' => count($unassigned),
			'decisionCount' => count(($listData['decisions'] ?? [])),
		];
	}//end listSummary()

	/**
	 * One destruction list as its detail view reads it.
	 *
	 * @param ObjectEntity $list The destruction list object.
	 *
	 * @return array<string, mixed> The response data.
	 */
	public function listDetail(ObjectEntity $list): array {
		$listData = $list->getObject();
		$serialised = $list->jsonSerialize();

		// The entries nobody is accountable for are NAMED, not counted. "3 of
		// 15 unassigned" says there is work to do and not which work, and the
		// whole point of a named reviewer is that the list can be chased.
		$serialised['unassignedEntries'] = $this->reviews->unassignedEntries(listData: $listData);
		$serialised['decisions'] = ($listData['decisions'] ?? []);

		return $this->withCurrentConflicts(serialised: $serialised, listData: $listData);
	}//end listDetail()

	/**
	 * The list as read, with its entries' link conflicts recomputed now.
	 *
	 * Not saved: the stored list keeps the conflicts it was made with, and the
	 * read says when it checked them (`linkConflictsCheckedAt`).
	 *
	 * @param array<string, mixed> $serialised The list as the response carries it.
	 * @param array<string, mixed> $listData   The list's stored data.
	 *
	 * @return array<string, mixed> The response data.
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-conflicts-are-current-when-a-reviewer-reads-them
	 */
	private function withCurrentConflicts(array $serialised, array $listData): array {
		if ($this->conflictRefresh === null) {
			return $serialised;
		}

		$fresh = $this->conflictRefresh->refresh(entries: $this->reviews->entries(listData: $listData));
		$serialised['objects'] = $fresh['entries'];
		$serialised['linkConflictCount'] = $fresh['count'];
		$serialised['linkConflictsCheckedAt'] = $fresh['checkedAt'];

		return $serialised;
	}//end withCurrentConflicts()
}//end class
