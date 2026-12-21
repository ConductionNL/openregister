<?php

/**
 * OpenRegister note id sweep
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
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

namespace OCA\OpenRegister\Files\Service;

use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;

/**
 * The ids of every note on an object, read a page at a time.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class NoteIdSweep {

	/**
	 * The page size the sweep reads ids with.
	 */
	private const SWEEP_PAGE = 100;

	/**
	 * Build the sweep.
	 *
	 * @param ICommentsManager $commentsManager The comments the notes are stored as.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly ICommentsManager $commentsManager,
	) {
	}//end __construct()

	/**
	 * Every note id on an object, walked page by page.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 *
	 * @return int[] The note ids
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function idsFor(string $objectUuid): array {
		$ids = [];
		$offset = 0;

		do {
			$page = $this->noteIdsOnPage(objectUuid: $objectUuid, offset: $offset);
			$ids = array_merge($ids, $page);
			$offset += self::SWEEP_PAGE;
			$fullPage = (count($page) === self::SWEEP_PAGE);
		} while ($fullPage === true);

		return $ids;
	}//end idsFor()

	/**
	 * The note ids on one sweep page of an object.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 * @param int    $offset     The first note of the page.
	 *
	 * @return int[] The note ids
	 */
	private function noteIdsOnPage(string $objectUuid, int $offset): array {
		$comments = $this->commentsManager->getForObject(
			NoteService::OBJECT_TYPE,
			$objectUuid,
			self::SWEEP_PAGE,
			$offset
		);

		return array_map(static fn (IComment $comment): int => (int) $comment->getId(), $comments);
	}//end noteIdsOnPage()
}//end class
