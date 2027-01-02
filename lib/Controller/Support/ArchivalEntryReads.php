<?php

/**
 * OpenRegister archival entry reads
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

use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Reads the entry of a destruction list an answer is about, and refuses a user who may not answer it.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalEntryReads {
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
	}//end __construct()

	/**
	 * The list and the entry an answer is about, or why the user may not answer it.
	 *
	 * @param ArchivalEntryRoute $route  The list and the entry.
	 * @param string             $userId The answering user.
	 *
	 * @return array|JSONResponse The list, its data and the entry, or the refusal.
	 */
	public function readFor(ArchivalEntryRoute $route, string $userId): array|JSONResponse {
		$read = $this->readEntry(id: $route->id, entryId: $route->entryId);
		$refusal = $this->refusedEntry(read: $read, userId: $userId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $read;
	}//end readFor()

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
}//end class
