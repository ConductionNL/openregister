<?php

/**
 * OpenRegister archival review queue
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

use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\PendingReviewQuery;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The entries waiting on a reviewer.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalReviewQueue {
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
	 * @var DestructionListConflictRefresh
	 */
	private readonly ?DestructionListConflictRefresh $conflictRefresh;


	/**
	 * Constructor.
	 *
	 * @param ArchivalAccessInterface    $access   Who is calling, and the audit line.
	 * @param ArchivalControllerServices $services The archival controller services.
	 */
	public function __construct(
		private readonly ArchivalAccessInterface $access,
		ArchivalControllerServices $services,
	) {
		$this->lists = $services->mappers->lists;
		$this->reviews = $services->decisions->reviews;
		$this->conflictRefresh = $services->decisions->conflictRefresh;
	}//end __construct()

	/**
	 * The entries waiting on the signed-in reviewer.
	 *
	 * @return JSONResponse The pending entries, or the refusal.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function pendingFor(): JSONResponse {
		$userId = $this->access->currentUserId();
		if ($userId === null) {
			return self::error(error: 'Not authenticated', status: Http::STATUS_UNAUTHORIZED);
		}

		$pending = $this->withCurrentEntryConflicts(pending: $this->pendingReviewsOf(userId: $userId));

		return new JSONResponse(
			data: [
				'reviewer' => $userId,
				'results' => $pending,
				'total' => count($pending),
			],
			statusCode: Http::STATUS_OK
		);
	}//end pendingFor()

	/**
	 * Each pending row's link conflicts as they stand now, with the moment of the check.
	 *
	 * @param array<int, array> $pending The pending entries.
	 *
	 * @return array<int, array> The entries, refreshed when a refresh is wired.
	 */
	private function withCurrentEntryConflicts(array $pending): array {
		if ($this->conflictRefresh === null || $pending === []) {
			return $pending;
		}

		return $this->conflictRefresh->refresh(entries: $pending)['entries'];
	}//end withCurrentEntryConflicts()

	/**
	 * The entries waiting for one reviewer, across every open destruction list.
	 *
	 * @param string $userId The reviewer.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function pendingReviewsOf(string $userId): array {
		$pending = [];
		foreach ($this->lists->findLists(statuses: DestructionListRepositoryInterface::OPEN_STATUSES) as $list) {
			$pending = array_merge(
				$pending,
				$this->reviews->pendingEntries(
					listData: ($list->getObject() ?? []),
					query: new PendingReviewQuery(listUuid: (string)$list->getUuid(), reviewer: $userId, waitingSince: null)
				)
			);
		}

		return $pending;
	}//end pendingReviewsOf()
}//end class
